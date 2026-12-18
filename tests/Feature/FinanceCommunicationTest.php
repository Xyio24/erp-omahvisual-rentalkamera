<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\BankStatementLine;
use App\Models\Customer;
use App\Models\CustomerInteraction;
use App\Models\Rental;
use App\Models\RentalUnit;
use App\Models\User;
use App\Services\BankStatementParser;
use App\Services\MessageTemplates;
use App\Services\ReceivableService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Keuangan & komunikasi: piutang, tanggungan, mutasi rekening BCA/BRI, WhatsApp. Semua data fiktif. */
class FinanceCommunicationTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, User> */
    private array $u = [];

    private Customer $customer;

    private Account $bca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2026-12-10 10:00:00');
        foreach (['owner' => 'owner', 'kasir' => 'kasir', 'akuntan' => 'akuntan', 'gudang' => 'gudang'] as $k => $role) {
            $this->u[$k] = User::create(['name' => "Uji $k", 'email' => "$k@contoh.test", 'password' => 'x-password', 'role' => $role]);
        }
        $this->customer = Customer::create(['name' => 'Pelanggan Fiktif', 'phone' => '0812-0000-0001']);
        $this->bca = Account::byCode('11200');
    }

    /** Invoice 1 hari Rp240.000 yang sudah diambil. */
    private function pickedUpRental(string $code = 'K1', string $guarantee = 'KTP'): Rental
    {
        $unit = RentalUnit::create(['code' => $code, 'name' => "Kamera $code", 'price_24h' => 240000]);
        $this->actingAs($this->u['kasir'])->post(route('rentals.store'), [
            'customer_id' => $this->customer->id, 'pickup_at' => '2026-12-01 10:00', 'due_at' => '2026-12-02 10:00', 'guarantee' => $guarantee,
            'items' => [['rental_unit_id' => $unit->id, 'rate_type' => '24h', 'quantity' => 1]],
        ])->assertSessionHasNoErrors();
        $rental = Rental::latest('id')->first();
        $this->post(route('rentals.pickup', $rental), ['picked_up_at' => '2026-12-01 10:00'])->assertSessionHasNoErrors();

        return $rental->fresh();
    }

    private function pay(Rental $rental, float $amount, string $at): void
    {
        $this->actingAs($this->u['kasir'])->post(route('rentals.payments.store', $rental), ['amount' => $amount, 'account_id' => $this->bca->id, 'paid_at' => $at])->assertSessionHasNoErrors();
    }

    private function returnRental(Rental $rental, float $damage = 0): void
    {
        $this->actingAs($this->u['kasir'])->post(route('rentals.return', $rental), ['returned_at' => '2026-12-02 10:00', 'late_fee' => 0, 'damage_fee' => $damage])->assertSessionHasNoErrors();
    }

    public function test_parser_reads_klikbca_csv_with_separate_cr_db_column_and_year_from_period(): void
    {
        $csv = "No. rekening : ,'0000000000\nNama : ,CONTOH USAHA\nPeriode : ,01/12/2026 - 31/12/2026\nKode Mata Uang : ,Rp\n\n"
            ."Tanggal Transaksi,Keterangan,Cabang,Jumlah,,Saldo\n"
            ."'03/12,TRSF E-BANKING CR 0312/FTSCY/WS95051 240000.00 PELANGGAN FIKTIF,'0000,240000.00,CR,1240000.00\n"
            ."'04/12,BIAYA ADM,'0000,10000.00,DB,1230000.00\n"
            ."PEND,TRANSAKSI PENDING,'0000,5000.00,DB,\n"
            ."Saldo Awal : ,1000000.00\n";
        $path = tempnam(sys_get_temp_dir(), 'bca');
        file_put_contents($path, $csv);

        $lines = app(BankStatementParser::class)->parse($path, 'csv');

        $this->assertSame([
            ['date' => '2026-12-03', 'description' => 'TRSF E-BANKING CR 0312/FTSCY/WS95051 240000.00 PELANGGAN FIKTIF', 'amount' => 240000.0, 'balance' => 1240000.0],
            ['date' => '2026-12-04', 'description' => 'BIAYA ADM', 'amount' => -10000.0, 'balance' => 1230000.0],
        ], $lines);
    }

    public function test_parser_reads_bri_export_with_debet_kredit_columns_and_indonesian_numbers(): void
    {
        $csv = "Tanggal Transaksi;Uraian Transaksi;Teller;Debet;Kredit;Saldo\n"
            ."05/12/26 08:15:22;NBMB PELANGGAN FIKTIF TO OMAH;8888;0,00;1.250.000,00;2.250.000,00\n"
            ."06/12/26 09:00:00;BIAYA TRANSFER;8888;6.500,00;0,00;2.243.500,00\n";
        $path = tempnam(sys_get_temp_dir(), 'bri');
        file_put_contents($path, $csv);

        $lines = app(BankStatementParser::class)->parse($path, 'csv');

        $this->assertSame([['2026-12-05', 1250000.0, 2250000.0], ['2026-12-06', -6500.0, 2243500.0]], array_map(fn ($l) => [$l['date'], $l['amount'], $l['balance']], $lines));
    }

    public function test_statement_upload_auto_matches_payments_skips_reimports_and_leaves_unrecorded_lines_open(): void
    {
        $rental = $this->pickedUpRental();
        $this->pay($rental, 240000, '2026-12-02 09:00');
        $csv = "Periode : ,01/12/2026 - 31/12/2026\nTanggal Transaksi,Keterangan,Cabang,Jumlah,,Saldo\n"
            ."'03/12,TRSF E-BANKING CR PELANGGAN FIKTIF,'0000,240000.00,CR,240000.00\n"
            ."'04/12,BIAYA ADM,'0000,10000.00,DB,230000.00\n";
        $upload = fn () => UploadedFile::fake()->createWithContent('mutasi-bca.csv', $csv);

        $this->actingAs($this->u['akuntan'])->post(route('bank-statements.store'), ['account_id' => $this->bca->id, 'bank' => 'bca', 'file' => $upload()])->assertSessionHasNoErrors();
        $incoming = BankStatementLine::where('amount', '>', 0)->first();
        $fee = BankStatementLine::where('amount', '<', 0)->first();
        $this->assertSame('cocok', $incoming->status);
        $this->assertSame($rental->payments()->first()->journal_id, $incoming->journalLine->journal_id);
        $this->assertSame('belum', $fee->status);

        $this->post(route('bank-statements.store'), ['account_id' => $this->bca->id, 'bank' => 'bca', 'file' => $upload()])->assertSessionHasNoErrors();
        $this->assertSame(2, BankStatementLine::count());

        $this->post(route('bank-statements.match', $fee), ['journal_line_id' => $incoming->journal_line_id])->assertSessionHasErrors('journal_line_id');
        $this->post(route('bank-statements.ignore', $fee), ['notes' => 'Biaya admin, dicatat akhir bulan'])->assertSessionHasNoErrors();
        $this->assertSame('abaikan', $fee->fresh()->status);

        $this->get(route('bank-statements.index'))->assertOk()->assertSee('Biaya admin, dicatat akhir bulan');
        $this->actingAs($this->u['kasir'])->get(route('bank-statements.index'))->assertForbidden();
    }

    public function test_guarantee_is_held_while_damage_is_unpaid_and_released_on_full_return(): void
    {
        $damaged = $this->pickedUpRental('K1', 'KTP asli');
        $this->pay($damaged, 240000, '2026-12-01 10:00');
        $this->returnRental($damaged, 150000);
        $damaged->refresh();
        $this->assertTrue($damaged->isGuaranteeHeld());

        $this->actingAs($this->u['kasir'])->get(route('customer-obligations.index'))->assertOk()->assertSee('KTP asli')->assertSee('150.000');
        $this->post(route('customer-obligations.return-guarantee', $damaged))->assertSessionHasNoErrors();
        $this->assertNotNull($damaged->fresh()->guarantee_returned_at);

        $clean = $this->pickedUpRental('K2', 'SIM');
        $this->post(route('customer-obligations.return-guarantee', $clean))->assertSessionHasErrors('guarantee');
        $this->pay($clean, 240000, '2026-12-01 10:00');
        $this->returnRental($clean);
        $this->assertNotNull($clean->fresh()->guarantee_returned_at);
    }

    public function test_receivables_age_follow_up_and_month_end_balance_from_ledger(): void
    {
        $rental = $this->pickedUpRental();
        $this->pay($rental, 100000, '2026-12-01 10:00');
        $this->returnRental($rental);

        $outstanding = app(ReceivableService::class)->outstanding();
        $this->assertSame(['8-30', 8], [$outstanding->first()->bucket, $outstanding->first()->age_days]);

        $this->actingAs($this->u['kasir'])->post(route('receivables.follow-up', $rental), [
            'channel' => 'whatsapp', 'note' => 'Janji transfer Jumat', 'promised_at' => '2026-12-12',
        ])->assertSessionHasNoErrors();
        $this->get(route('receivables.index'))->assertOk()->assertSee('Janji transfer Jumat');

        $november = app(ReceivableService::class)->balanceAsOf(Carbon::parse('2026-11-30'));
        $december = app(ReceivableService::class)->balanceAsOf(Carbon::parse('2026-12-31'));
        $this->assertSame(0.0, $november['ledger']);
        $this->assertEquals(140000, $december['rows']->first()['balance']);
        $this->assertEquals(140000, $december['ledger']);
    }

    public function test_whatsapp_button_logs_message_and_opens_wa_with_filled_template(): void
    {
        $rental = $this->pickedUpRental();

        $response = $this->actingAs($this->u['kasir'])->post(route('communications.whatsapp'), [
            'customer_id' => $this->customer->id, 'rental_id' => $rental->id, 'template' => 'tagihan',
        ]);

        $response->assertRedirect();
        $this->assertStringStartsWith('https://wa.me/6281200000001?text=', $response->headers->get('Location'));
        $text = rawurldecode(explode('?text=', $response->headers->get('Location'))[1]);
        $this->assertStringContainsString($rental->number, $text);
        $this->assertStringContainsString('Rp 240.000', $text);
        $log = CustomerInteraction::first();
        $this->assertSame([$rental->id, 'tagihan', 'whatsapp'], [$log->rental_id, $log->purpose, $log->channel]);

        $silent = Customer::create(['name' => 'Tanpa Nomor']);
        $this->post(route('communications.whatsapp'), ['customer_id' => $silent->id, 'template' => 'terima_kasih'])->assertSessionHasErrors('phone');
    }

    public function test_finance_pages_render_for_allowed_roles(): void
    {
        $rental = $this->pickedUpRental();
        $this->actingAs($this->u['akuntan']);
        foreach (['receivables.index', 'receivables.monthly', 'customer-obligations.index', 'communications.index', 'bank-statements.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('rentals.show', $rental))->assertOk()->assertSee('Masih dipegang toko');
        $this->get(route('message-templates.edit'))->assertForbidden();
        $this->actingAs($this->u['owner'])->put(route('message-templates.update'), array_fill_keys(array_keys(MessageTemplates::TEMPLATES), 'Halo {nama}'))->assertSessionHasNoErrors();
        $this->actingAs($this->u['gudang'])->get(route('receivables.index'))->assertForbidden();
    }
}
