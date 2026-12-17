<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Customer;
use App\Models\JournalLine;
use App\Models\Rental;
use App\Models\RentalUnit;
use App\Models\Stocktake;
use App\Models\UnitBlock;
use App\Models\UnitRepair;
use App\Models\User;
use App\Services\RentalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Operasional rental: blokir jadwal, servis alat, stock opname, kebijakan transaksi. Data fiktif. */
class RentalOperationsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, User> */
    private array $u = [];

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2026-12-18 10:00:00');
        foreach (['owner' => 'owner', 'kasir' => 'kasir', 'pic' => 'pic', 'gudang' => 'gudang', 'akuntan' => 'akuntan'] as $k => $role) {
            $this->u[$k] = User::create(['name' => "Uji $k", 'email' => "$k@contoh.test", 'password' => 'x-password', 'role' => $role]);
        }
        $this->customer = Customer::create(['name' => 'Pelanggan Fiktif', 'phone' => '081200000001']);
    }

    private function unit(string $code, array $extra = []): RentalUnit
    {
        return RentalUnit::create($extra + ['code' => $code, 'name' => "Kamera $code", 'price_24h' => 240000]);
    }

    private function book(RentalUnit $unit, string $from, string $to, array $extra = [])
    {
        return $this->actingAs($this->u['kasir'])->post(route('rentals.store'), $extra + [
            'customer_id' => $this->customer->id, 'pickup_at' => $from, 'due_at' => $to,
            'items' => [['rental_unit_id' => $unit->id, 'rate_type' => '24h', 'quantity' => 1]],
        ]);
    }

    public function test_blocked_unit_cannot_be_booked_even_when_ignoring_conflicts(): void
    {
        $blocked = $this->unit('B1');
        $free = $this->unit('B2');
        $this->actingAs($this->u['pic'])->post(route('unit-blocks.store'), [
            'rental_unit_ids' => [$blocked->id], 'starts_at' => '2026-12-20 00:00', 'ends_at' => '2026-12-22 00:00', 'reason' => 'Produksi internal',
        ])->assertRedirect(route('unit-blocks.index'));

        $this->book($blocked, '2026-12-21 09:00', '2026-12-22 09:00', ['ignore_conflict' => 1])->assertSessionHasErrors('items');
        $this->book($free, '2026-12-21 09:00', '2026-12-22 09:00')->assertSessionHasNoErrors();
        $this->book($blocked, '2026-12-22 09:00', '2026-12-23 09:00')->assertSessionHasNoErrors();
        $this->assertSame(2, Rental::count());

        $this->actingAs($this->u['kasir'])->delete(route('unit-blocks.destroy', UnitBlock::first()))->assertRedirect();
        $this->book($blocked, '2026-12-20 09:00', '2026-12-21 09:00')->assertSessionHasNoErrors();
    }

    public function test_repair_sets_maintenance_and_finishing_posts_cost_to_maintenance_expense(): void
    {
        $unit = $this->unit('S1');
        $cash = Account::cash()->first();
        $this->actingAs($this->u['gudang'])->post(route('unit-repairs.store'), [
            'rental_unit_id' => $unit->id, 'sent_at' => '2026-12-18', 'workshop' => 'Servis Fiktif', 'complaint' => 'Shutter macet',
        ])->assertSessionHasNoErrors();
        $this->assertSame('maintenance', $unit->fresh()->status);
        $repair = UnitRepair::firstOrFail();

        // Biaya tanpa akun pembayaran ditolak
        $this->actingAs($this->u['gudang'])->post(route('unit-repairs.finish', $repair), ['status' => 'selesai', 'finished_at' => '2026-12-19', 'cost' => 150000])
            ->assertSessionHasErrors('payment_account_id');

        $this->actingAs($this->u['gudang'])->post(route('unit-repairs.finish', $repair), [
            'status' => 'selesai', 'finished_at' => '2026-12-19', 'cost' => 150000, 'payment_account_id' => $cash->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame('tersedia', $unit->fresh()->status);
        $this->assertSame('selesai', $repair->fresh()->status);
        $expense = Account::where('code', config('erp.accounts.maintenance_expense'))->first();
        $this->assertEquals(150000, JournalLine::where('account_id', $expense->id)->sum('debit'));
        $this->assertEquals(150000, JournalLine::where('account_id', $cash->id)->sum('credit'));
    }

    public function test_failed_repair_marks_unit_broken_and_rented_unit_cannot_be_sent(): void
    {
        $unit = $this->unit('S2');
        $this->actingAs($this->u['pic'])->post(route('unit-repairs.store'), ['rental_unit_id' => $unit->id, 'sent_at' => '2026-12-18', 'complaint' => 'Sensor bergaris']);
        $this->actingAs($this->u['pic'])->post(route('unit-repairs.finish', UnitRepair::first()), ['status' => 'gagal', 'finished_at' => '2026-12-19'])->assertSessionHasNoErrors();
        $this->assertSame('rusak', $unit->fresh()->status);

        $rented = $this->unit('S3', ['status' => 'disewa']);
        $this->actingAs($this->u['pic'])->post(route('unit-repairs.store'), ['rental_unit_id' => $rented->id, 'sent_at' => '2026-12-18', 'complaint' => 'x'])
            ->assertSessionHasErrors('rental_unit_id');
    }

    public function test_stocktake_requires_all_checks_ignores_rented_units_and_applies_positions(): void
    {
        $a = $this->unit('O1', ['position' => 'Rak A']);
        $b = $this->unit('O2', ['position' => 'Rak A']);
        $this->unit('O3', ['status' => 'disewa']);
        $this->unit('O4', ['is_active' => false]);

        $this->actingAs($this->u['gudang'])->post(route('stocktakes.store'), ['date' => '2026-12-18'])->assertSessionHasNoErrors();
        $stocktake = Stocktake::firstOrFail();
        $this->assertSame(3, $stocktake->items()->count());
        $items = $stocktake->items()->get()->keyBy('rental_unit_id');

        $this->actingAs($this->u['gudang'])->put(route('stocktakes.update', $stocktake), [
            'rows' => [$items[$a->id]->id => ['result' => 'ada', 'position' => 'Rak B']], 'finish' => 1,
        ])->assertSessionHasErrors('items');

        $this->actingAs($this->u['gudang'])->put(route('stocktakes.update', $stocktake), [
            'rows' => [$items[$b->id]->id => ['result' => 'tidak_ada', 'notes' => 'Dicari']], 'finish' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame('selesai', $stocktake->fresh()->status);
        $this->assertSame('Rak B', $a->fresh()->position);
        $this->assertSame('tersedia', $b->fresh()->status);
        $this->assertSame(1, $stocktake->items()->get()->filter->isDiscrepancy()->count());
    }

    public function test_policy_is_owner_only_and_drives_late_fee_guarantee_and_terms(): void
    {
        $this->actingAs($this->u['akuntan'])->get(route('rental-policy.edit'))->assertForbidden();
        $this->actingAs($this->u['owner'])->put(route('rental-policy.update'), [
            'policy_late_grace_minutes' => 120, 'policy_late_round_to' => 5000,
            'policy_default_guarantee' => 'KTP asli', 'policy_terms' => "Alat dicek bersama\nKerusakan ditanggung penyewa",
            'policy_online_payment_hours' => 3, 'policy_online_min_dp_percent' => 50, 'policy_online_min_lead_hours' => 3,
        ])->assertSessionHasNoErrors();

        $unit = $this->unit('P1');
        $rental = app(RentalService::class)->save(
            ['customer_id' => $this->customer->id, 'pickup_at' => '2026-12-18 09:00', 'due_at' => '2026-12-19 09:00', 'discount' => 0],
            [['rental_unit_id' => $unit->id, 'rate_type' => '24h', 'quantity' => 1]],
        );
        $service = app(RentalService::class);
        $this->assertSame(0.0, $service->lateFee($rental, '2026-12-19 10:30')['fee']);
        // 3 jam x 10.000/jam = 30.000 (kelipatan 5.000)
        $this->assertSame(30000.0, $service->lateFee($rental, '2026-12-19 11:30')['fee']);

        $this->actingAs($this->u['kasir'])->get(route('rentals.create'))->assertSee('value="KTP asli"', false);
        $this->actingAs($this->u['kasir'])->get(route('rentals.print', $rental))->assertSee('Kerusakan ditanggung penyewa');
    }

    public function test_unit_log_without_cost_is_saved(): void
    {
        $unit = $this->unit('L1');
        $this->actingAs($this->u['pic'])->post(route('units.logs.store', $unit), ['date' => '2026-12-18', 'type' => 'rusak', 'cost' => '', 'notes' => 'Lensa jamur'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('rusak', $unit->fresh()->status);
        $this->assertEquals(0, $unit->logs()->first()->cost);
    }

    public function test_role_access(): void
    {
        $this->actingAs($this->u['gudang'])->get(route('unit-repairs.index'))->assertOk();
        $this->actingAs($this->u['gudang'])->get(route('stocktakes.index'))->assertOk();
        $this->actingAs($this->u['gudang'])->get(route('unit-blocks.index'))->assertForbidden();
        $this->actingAs($this->u['kasir'])->get(route('unit-blocks.index'))->assertOk();
        $this->actingAs($this->u['kasir'])->get(route('unit-repairs.index'))->assertForbidden();
        $this->actingAs($this->u['owner'])->get(route('rental-policy.edit'))->assertOk()->assertSee('Toleransi terlambat');

        $this->unit('R1');
        $this->actingAs($this->u['gudang'])->post(route('stocktakes.store'), ['date' => '2026-12-18']);
        $this->actingAs($this->u['gudang'])->get(route('stocktakes.show', Stocktake::firstOrFail()))->assertOk()->assertSee('Kamera R1');
    }
}
