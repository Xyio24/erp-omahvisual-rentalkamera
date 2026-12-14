<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Investor;
use App\Models\Period;
use App\Models\RentalUnit;
use App\Models\User;
use App\Services\AssetService;
use App\Services\ExpenseService;
use App\Services\PayrollService;
use App\Services\InvestorService;
use App\Services\LedgerService;
use App\Services\OpeningBalanceService;
use App\Services\PeriodService;
use App\Services\RentalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AccountingFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::first());
        Carbon::setTestNow('2026-12-15 10:00:00');
    }

    private function bal(string $code, ?string $to = null): float
    {
        return app(LedgerService::class)->balance(Account::byCode($code), null, $to ?? '2026-12-31');
    }

    private function assertBalanced(): void
    {
        $t = app(LedgerService::class)->totals(null, null);
        $this->assertEqualsWithDelta($t->sum('debit'), $t->sum('credit'), 0.01, 'Total debet harus sama dengan kredit');
    }

    public function test_depreciation_schedule_matches_spreadsheet_rules(): void
    {
        // Sony NX100: 13.090.000, nilai sisa 7.000.000, 36 bulan -> 169.166 dibulatkan 170.000
        $asset = new Asset([
            'purchase_date' => '2025-01-01', 'cost' => 13090000, 'residual_value' => 7000000,
            'useful_life_months' => 36, 'is_depreciable' => true,
        ]);
        $this->assertSame(170000.0, $asset->monthlyDepreciation());
        $this->assertSame(0.0, $asset->depreciationFor(2025, 1));   // bulan pembelian: belum disusutkan
        $this->assertSame(170000.0, $asset->depreciationFor(2025, 2));
        $this->assertSame(3740000.0, $asset->scheduledAccumulated(2026, 11));
        // total tidak pernah melebihi (perolehan - nilai sisa)
        $this->assertSame(6090000.0, $asset->scheduledAccumulated(2028, 1));
        $this->assertSame(6090000.0, $asset->scheduledAccumulated(2030, 1));
        $this->assertEqualsWithDelta(6090000 - 35 * 170000, $asset->depreciationFor(2028, 1), 0.01); // bulan terakhir = sisa
    }

    public function test_full_rental_and_accounting_cycle_stays_balanced(): void
    {
        $rentalCat = AssetCategory::where('name', 'Alat Rental')->first();
        $bca = Account::byCode('11200');
        $cash = Account::byCode('11100');

        // Aset saldo awal (dibeli sebelum ERP)
        $asset = Asset::create([
            'name' => 'Sony NX100 No.1', 'purchase_date' => '2025-01-01', 'asset_category_id' => $rentalCat->id,
            'quantity' => 1, 'unit_price' => 13090000, 'cost' => 13090000, 'residual_value' => 7000000,
            'useful_life_months' => 36, 'is_depreciable' => true, 'payment_account_id' => $bca->id,
            'opening_date' => '2026-11-30', 'opening_accumulated' => 3740000,
        ]);

        // Saldo awal: BCA 702.213 + kas 5.000.000, aset dari data aset, modal = penyeimbang
        app(OpeningBalanceService::class)->save(Carbon::parse('2026-12-01'), [$bca->id => 702213, $cash->id => 5000000]);
        $this->assertSame(13090000.0, $this->bal('12200'));
        $this->assertSame(3740000.0, $this->bal('12210'));
        $this->assertSame(702213 + 5000000 + 13090000 - 3740000.0, $this->bal('31000'));
        $this->assertBalanced();

        // Pembelian aset baru di periode ERP
        $newAsset = app(AssetService::class)->purchase([
            'name' => 'Lensa Sigma 35mm', 'purchase_date' => '2026-12-05', 'asset_category_id' => $rentalCat->id,
            'quantity' => 1, 'unit_price' => 600000, 'residual_value' => 0, 'useful_life_months' => 24,
            'is_depreciable' => true, 'payment_account_id' => $cash->id,
        ]);
        $this->assertNotNull($newAsset->purchase_journal_id);
        $this->assertSame(4400000.0, $this->bal('11100'));

        // Booking dengan unit milik investor
        $investor = Investor::create(['name' => 'Pak Budi', 'share_percent' => 40]);
        $unit = RentalUnit::create(['name' => 'Sony NX100 HDMI no.1', 'price_24h' => 250000, 'price_12h' => 225000, 'owner_type' => 'investor', 'investor_id' => $investor->id]);
        $unit2 = RentalUnit::create(['name' => 'Tripod', 'price_24h' => 50000]);
        $customer = Customer::create(['name' => 'Andi', 'phone' => '08123']);
        $svc = app(RentalService::class);

        $rental = $svc->save(['customer_id' => $customer->id, 'pickup_at' => '2026-12-10 09:00', 'due_at' => '2026-12-12 09:00', 'discount' => 30000], [
            ['rental_unit_id' => $unit->id, 'rate_type' => '24h', 'quantity' => 2],
            ['rental_unit_id' => $unit2->id, 'rate_type' => '24h', 'quantity' => 2],
        ]);
        $this->assertSame(600000.0, (float) $rental->subtotal);
        $this->assertSame(570000.0, (float) $rental->total);

        // Bentrok jadwal ditolak
        try {
            $svc->save(['customer_id' => $customer->id, 'pickup_at' => '2026-12-11 09:00', 'due_at' => '2026-12-13 09:00', 'discount' => 0], [['rental_unit_id' => $unit->id, 'rate_type' => '24h', 'quantity' => 1]]);
            $this->fail('Seharusnya bentrok');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('bentrok', $e->getMessage());
        }

        // DP 200.000 via BCA -> Uang muka pelanggan
        $svc->addPayment($rental, 200000, $bca->id, '2026-12-09 15:00');
        $this->assertSame(200000.0, $this->bal('21200'));

        // Ambil alat -> pendapatan diakui, DP dipakai, sisa jadi piutang
        $svc->pickup($rental->fresh(), '2026-12-10 09:15');
        $this->assertSame(0.0, $this->bal('21200'));
        $this->assertSame(370000.0, $this->bal('11400'));
        $this->assertSame(600000.0, $this->bal('41000'));
        $this->assertSame('disewa', $unit->fresh()->status);

        // Kembali terlambat: denda 50.000, tripod rusak
        $rental = $rental->fresh('items');
        $tripodItem = $rental->items->firstWhere('rental_unit_id', $unit2->id);
        $svc->returnItems($rental, '2026-12-12 12:00', 50000, 0, [$tripodItem->id => 'rusak']);
        $this->assertSame(420000.0, $this->bal('11400'));
        $this->assertSame('tersedia', $unit->fresh()->status);
        $this->assertSame('rusak', $unit2->fresh()->status);

        // Pelunasan tunai
        $svc->addPayment($rental->fresh(), 420000, $cash->id, '2026-12-12 12:05');
        $this->assertSame(0.0, $this->bal('11400'));
        $this->assertSame(0.0, $rental->fresh()->balance());
        $this->assertSame('Aman Lunas', $rental->fresh()->status_label);

        // Booking lain dibatalkan, DP hangus
        $r2 = $svc->save(['customer_id' => $customer->id, 'pickup_at' => '2026-12-20 09:00', 'due_at' => '2026-12-21 09:00', 'discount' => 0], [['rental_unit_id' => $unit->id, 'rate_type' => '12h', 'quantity' => 1]]);
        $svc->addPayment($r2, 100000, $cash->id, '2026-12-18 10:00');
        $svc->cancel($r2->fresh(), 'forfeit', null, '2026-12-19 10:00');
        $this->assertSame(100000.0, $this->bal('43000'));
        $this->assertSame(0.0, $this->bal('21200'));

        // Penyusutan Desember
        $period = Period::forDate('2026-12-01');
        $journal = app(AssetService::class)->postDepreciation($period);
        $this->assertNotNull($journal);
        // NX100 170.000; lensa dibeli Desember -> mulai Januari
        $this->assertSame(170000.0, $this->bal('51000'));
        $this->assertSame(3910000.0, $this->bal('12210'));

        // Bagi hasil investor: unit 500.000 x (1 - 30.000/600.000) = 475.000 x 40% = 190.000
        $settlement = app(InvestorService::class)->settle($investor, $period);
        $this->assertSame(190000.0, (float) $settlement->amount);
        app(InvestorService::class)->pay($settlement, $bca->id, '2026-12-31');
        $this->assertSame(0.0, $this->bal('21400'));
        $this->assertSame(190000.0, $this->bal('56000'));

        $this->assertBalanced();

        // Laba rugi Desember: 600.000 - 30.000 diskon + 50.000 denda + 100.000 DP hangus - 170.000 - 190.000
        $net = app(LedgerService::class)->netIncome('2026-12-01', '2026-12-31');
        $this->assertSame(360000.0, $net);

        // Neraca balance lewat halaman laporan
        $this->get(route('reports.balance', ['to' => '2026-12-31']))->assertOk()->assertSee('Neraca balance');
        $this->get(route('reports.trial', ['from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk()->assertSee('Balance');

        // Tutup buku Desember -> jurnal penutup, laba masuk Laba Ditahan, periode terkunci
        app(PeriodService::class)->close($period->fresh());
        $this->assertSame(360000.0, $this->bal('32000'));
        $this->get(route('reports.balance', ['to' => '2026-12-31']))->assertOk()->assertSee('Neraca balance');
        $this->expectException(ValidationException::class);
        $svc->addPayment($rental->fresh(), 1000, $cash->id, '2026-12-31 10:00');
    }

    public function test_asset_disposal_records_loss(): void
    {
        $cat = AssetCategory::where('name', 'Alat Rental')->first();
        $asset = Asset::create([
            'name' => 'A7 Mark II', 'purchase_date' => '2025-06-10', 'asset_category_id' => $cat->id, 'quantity' => 1,
            'unit_price' => 10000000, 'cost' => 10000000, 'residual_value' => 4000000, 'useful_life_months' => 24,
            'is_depreciable' => true, 'opening_date' => '2026-11-30', 'opening_accumulated' => 4250000,
        ]);
        app(OpeningBalanceService::class)->save(Carbon::parse('2026-12-01'), []);
        app(AssetService::class)->dispose($asset, 'hilang', '2026-12-14');
        $this->assertSame(5750000.0, $this->bal('57000'));
        $this->assertSame(0.0, $this->bal('12200'));
        $this->assertSame(0.0, $this->bal('12210'));
        $this->assertBalanced();
    }

    public function test_every_page_renders_for_owner(): void
    {
        foreach (['dashboard', 'rentals.index', 'rentals.create', 'customers.index', 'customers.create', 'units.index', 'units.create',
            'assets.index', 'assets.create', 'depreciation.index', 'journals.index', 'journals.create', 'reports.ledger', 'reports.trial',
            'reports.income', 'reports.balance', 'reports.rental', 'periods.index', 'opening.edit', 'accounts.index', 'accounts.create',
            'master.index', 'import.index', 'users.index', 'users.create', 'investors.index', 'investors.create',
            'expenses.index', 'expenses.create', 'employees.index', 'employees.create', 'payrolls.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_cashier_cannot_open_accounting(): void
    {
        $kasir = User::create(['name' => 'Kasir', 'email' => 'k@x.test', 'password' => 'password123', 'role' => 'kasir']);
        $this->actingAs($kasir);
        $this->get(route('rentals.index'))->assertOk();
        $this->get(route('journals.index'))->assertForbidden();
        $this->get(route('reports.balance'))->assertForbidden();
        $this->get(route('users.index'))->assertForbidden();
    }

    public function test_late_fee_is_calculated_per_hour(): void
    {
        $unit = RentalUnit::create(['name' => 'Sony A7', 'price_24h' => 240000]);
        $unit2 = RentalUnit::create(['name' => 'Lensa', 'price_24h' => 120000]);
        $customer = Customer::create(['name' => 'Budi', 'phone' => '0811']);
        $svc = app(RentalService::class);
        $rental = $svc->save(['customer_id' => $customer->id, 'pickup_at' => '2026-12-10 09:00', 'due_at' => '2026-12-11 09:00', 'discount' => 0], [
            ['rental_unit_id' => $unit->id, 'rate_type' => '24h', 'quantity' => 1],
            ['rental_unit_id' => $unit2->id, 'rate_type' => '24h', 'quantity' => 1],
        ]);
        // tarif per jam = 10.000 + 5.000 = 15.000
        $this->assertSame(15000.0, $svc->hourlyLateRate($rental));
        $this->assertSame(0.0, $svc->lateFee($rental, '2026-12-11 09:20')['fee']);      // dalam toleransi 30 menit
        $this->assertSame(15000.0, $svc->lateFee($rental, '2026-12-11 09:45')['fee']);  // 45 menit -> 1 jam
        $this->assertSame(45000.0, $svc->lateFee($rental, '2026-12-11 11:10')['fee']);  // 2j10m -> 3 jam
        $this->assertSame(0.0, $svc->lateFee($rental, '2026-12-11 08:00')['fee']);      // kembali lebih awal
    }

    public function test_priceless_imported_asset_has_no_journal_or_depreciation(): void
    {
        $cat = AssetCategory::where('name', 'Alat Rental')->first();
        $asset = app(AssetService::class)->purchase([
            'name' => 'Tote bag', 'purchase_date' => '2026-12-05', 'asset_category_id' => $cat->id, 'quantity' => 1,
            'unit_price' => 0, 'residual_value' => 0, 'useful_life_months' => 24, 'is_depreciable' => true,
            'payment_account_id' => Account::byCode('11200')->id,
        ]);
        $this->assertNull($asset->purchase_journal_id);
        $this->assertSame(0.0, $asset->depreciationFor(2027, 1));
    }

    public function test_operational_expense_is_journaled_and_can_be_deleted(): void
    {
        $listrik = Account::byCode('62000');
        $svc = app(ExpenseService::class);
        $e = $svc->save(['date' => '2026-12-05', 'expense_account_id' => $listrik->id, 'payment_account_id' => Account::byCode('11100')->id,
            'amount' => 503500, 'description' => 'Token listrik', 'vendor' => 'PLN']);
        $this->assertStringStartsWith('BY2612-', $e->number);
        $this->assertSame(503500.0, $this->bal('62000'));
        $this->assertSame(-503500.0, $this->bal('11100'));

        // ubah nominal -> jurnal ikut berubah
        $svc->save(['date' => '2026-12-05', 'expense_account_id' => $listrik->id, 'payment_account_id' => Account::byCode('11100')->id,
            'amount' => 506500, 'description' => 'Token listrik + admin'], null, $e);
        $this->assertSame(506500.0, $this->bal('62000'));

        // akun otomatis (gaji) ditolak lewat form pengeluaran
        $this->expectException(ValidationException::class);
        try {
            $svc->save(['date' => '2026-12-05', 'expense_account_id' => Account::byCode('61000')->id, 'payment_account_id' => Account::byCode('11100')->id, 'amount' => 1, 'description' => 'x']);
        } finally {
            $svc->delete($e->fresh());
            $this->assertSame(0.0, $this->bal('62000'));
            $this->get(route('expenses.index', ['from' => '2026-12-01', 'to' => '2026-12-31', 'q' => 'listrik']))->assertOk();
        }
    }

    public function test_payroll_with_advance_deduction(): void
    {
        $cash = Account::byCode('11100');
        $burhan = Employee::create(['name' => 'Burhan', 'base_salary' => 3000000, 'allowance' => 500000]);
        $diva = Employee::create(['name' => 'Diva', 'base_salary' => 2000000]);
        $svc = app(PayrollService::class);

        $svc->recordAdvance($burhan, 750000, $cash->id, '2026-12-03', 'Keperluan keluarga');
        $this->assertSame(750000.0, $this->bal('11420'));

        $payroll = $svc->createDraft(Period::forDate('2026-12-01'));
        $item = $payroll->items()->where('employee_id', $burhan->id)->first();
        $this->assertSame(750000.0, (float) $item->advance_deduction); // kasbon otomatis diusulkan dipotong

        // tambah bonus Diva 250.000
        $dItem = $payroll->items()->where('employee_id', $diva->id)->first();
        $svc->updateItems($payroll, [$dItem->id => ['base_salary' => 2000000, 'allowance' => 0, 'bonus' => 250000, 'advance_deduction' => 0, 'other_deduction' => 0]]);

        $svc->post($payroll->fresh(), '2026-12-31');
        $this->assertSame(5750000.0, $this->bal('61000'));   // 3.500.000 + 2.250.000
        $this->assertSame(0.0, $this->bal('11420'));          // kasbon lunas lewat potongan
        $this->assertSame(5000000.0, $this->bal('21300'));    // bersih: 2.750.000 + 2.250.000
        $this->assertSame(0.0, $burhan->fresh()->outstandingAdvance());

        $svc->pay($payroll->fresh(), $cash->id, '2026-12-31');
        $this->assertSame(0.0, $this->bal('21300'));
        $this->assertSame(-750000.0 - 5000000.0, $this->bal('11100'));
        $this->assertBalanced();

        $this->get(route('payrolls.show', $payroll))->assertOk()->assertSee('Burhan');
        $this->get(route('payrolls.slip', $payroll))->assertOk()->assertSee('SLIP GAJI');
        $this->get(route('employees.show', $burhan))->assertOk();
    }
}
