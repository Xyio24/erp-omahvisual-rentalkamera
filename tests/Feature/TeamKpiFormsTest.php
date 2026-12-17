<?php

namespace Tests\Feature;

use App\Models\CsLead;
use App\Models\Customer;
use App\Models\Rental;
use App\Models\RentalHandover;
use App\Models\RentalHandoverItem;
use App\Models\RentalUnit;
use App\Models\User;
use App\Services\TeamKpiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Form pencatatan Monitoring Tim: konfirmasi booking, serah-terima, log prospek, verifikasi. Data fiktif. */
class TeamKpiFormsTest extends TestCase
{
    use RefreshDatabase;

    private array $u = [];

    private Rental $rental;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2026-12-14 10:00:00');
        foreach (['owner' => 'owner', 'super' => 'super_admin', 'kasir' => 'kasir', 'ani' => 'cs', 'bima' => 'cs', 'cahyo' => 'gudang', 'dewi' => 'gudang', 'pic' => 'pic', 'akuntan' => 'akuntan'] as $k => $role) {
            $this->u[$k] = User::create(['name' => "Uji $k", 'email' => "$k@contoh.test", 'password' => 'x-password', 'role' => $role]);
        }
        $c = Customer::create(['name' => 'Pelanggan Fiktif', 'phone' => '081200000009']);
        $this->rental = Rental::create(['number' => 'F-001', 'customer_id' => $c->id, 'pickup_at' => '2026-12-14 09:00', 'due_at' => '2026-12-15 09:00',
            'status' => 'booking', 'subtotal' => 3, 'total' => 3, 'user_id' => $this->u['akuntan']->id]);
        foreach (range(1, 3) as $i) {
            $unit = RentalUnit::create(['code' => "F-$i", 'name' => "Unit Fiktif $i", 'price_24h' => 1]);
            $this->rental->items()->create(['rental_unit_id' => $unit->id, 'unit_price' => 1, 'quantity' => 1, 'subtotal' => 1]);
        }
    }

    private function items(): array
    {
        return $this->rental->items()->orderBy('id')->pluck('id')->all();
    }

    private function storeHandover(string $who, string $dir, array $items, array $extra = [])
    {
        return $this->actingAs($this->u[$who])->post(route('handovers.store'), $extra + [
            'rental_id' => $this->rental->id, 'direction' => $dir, 'performed_at' => '2026-12-14 09:10', 'items' => $items,
            'checklist' => ['fisik', 'fungsi', 'baterai', 'memori', 'aksesoris'],
        ]);
    }

    public function test_role_access_for_new_roles(): void
    {
        // CS frontline mewarisi hak Kasir
        $this->actingAs($this->u['ani'])->get(route('rentals.index'))->assertOk();
        $this->actingAs($this->u['ani'])->get(route('leads.index'))->assertOk();
        $this->actingAs($this->u['ani'])->get(route('handovers.index'))->assertForbidden();
        $this->actingAs($this->u['ani'])->get(route('team-kpi.index'))->assertForbidden();
        $this->actingAs($this->u['ani'])->get(route('journals.index'))->assertForbidden();
        // Gudang hanya serah-terima
        $this->actingAs($this->u['cahyo'])->get(route('handovers.index'))->assertOk();
        $this->actingAs($this->u['cahyo'])->get('/')->assertRedirect(route('handovers.index'));
        foreach (['rentals.index', 'leads.index', 'customers.index', 'team-kpi.index', 'team-kpi.verify'] as $r) {
            $this->actingAs($this->u['cahyo'])->get(route($r))->assertForbidden();
        }
        $this->actingAs($this->u['cahyo'])->post(route('rentals.confirm', $this->rental))->assertForbidden();
        // PIC inventaris juga bisa serah-terima; akuntan tidak
        $this->actingAs($this->u['pic'])->get(route('handovers.index'))->assertOk();
        $this->actingAs($this->u['akuntan'])->get(route('handovers.index'))->assertForbidden();
        // Menu
        $this->actingAs($this->u['cahyo'])->get(route('handovers.index'))->assertSee('Serah-Terima Barang')->assertDontSee('Invoice Sewa')->assertDontSee('Monitoring Tim');
        $this->actingAs($this->u['ani'])->get(route('leads.index'))->assertSee('Log Prospek')->assertDontSee('Serah-Terima Barang');
    }

    public function test_booking_confirmation_records_the_clicker_once(): void
    {
        $this->actingAs($this->u['ani'])->get(route('rentals.show', $this->rental))->assertSee('Konfirmasi booking');
        $this->actingAs($this->u['ani'])->post(route('rentals.confirm', $this->rental))->assertSessionHas('success');
        $this->actingAs($this->u['bima'])->post(route('rentals.confirm', $this->rental))->assertSessionHas('info');
        $this->rental->refresh();
        $this->assertSame($this->u['ani']->id, $this->rental->confirmed_by);
        $this->actingAs($this->u['bima'])->get(route('rentals.show', $this->rental))->assertSee('dikonfirmasi oleh')->assertSee('Uji ani');

        $rep = app(TeamKpiService::class)->report(Carbon::parse('2026-12-14'), Carbon::parse('2026-12-14'));
        $this->assertSame(1.0, (float) $rep['cs']['rows'][$this->u['ani']->id]['metrics']['bookings']['value']);
        $this->assertSame(0.0, (float) $rep['cs']['rows'][$this->u['bima']->id]['metrics']['bookings']['value']);
    }

    public function test_handover_flow_prevents_duplicates_and_supports_partial_return(): void
    {
        [$a, $b, $c] = $this->items();
        $this->actingAs($this->u['cahyo'])->get(route('handovers.create', ['rental' => $this->rental->id, 'direction' => 'keluar']))
            ->assertOk()->assertSee('F-1')->assertSee('Tes fungsi')->assertDontSee('081200000009');
        $this->storeHandover('cahyo', 'keluar', [$a, $b, $c], ['handoff_from' => $this->u['dewi']->id])->assertRedirect(route('handovers.index'));
        $h = RentalHandover::first();
        $this->assertSame($this->u['cahyo']->id, $h->performed_by); // pelaksana = yang login
        $this->assertSame($this->u['dewi']->id, $h->handoff_from);
        $this->assertSame([7, 5], [$h->checklist_total, $h->checklist_done]);

        // Dewi mencoba mencatat ulang unit yang sama -> ditolak
        $this->storeHandover('dewi', 'keluar', [$a])->assertSessionHasErrors('items');
        $this->assertSame(1, RentalHandover::count());

        // Retur parsial: 2 unit lalu 1 unit dengan kerusakan
        $this->storeHandover('dewi', 'masuk', [$a, $b], ['performed_at' => '2026-12-14 09:40'])->assertSessionHasNoErrors();
        $this->storeHandover('cahyo', 'masuk', [$c], ['performed_at' => '2026-12-14 09:50', 'issue' => [$c => 'rusak'], 'issue_note' => [$c => 'Goresan']])->assertSessionHasNoErrors();
        $this->storeHandover('cahyo', 'masuk', [$a])->assertSessionHasErrors('items');
        $this->assertSame('belum', RentalHandoverItem::whereNotNull('issue_type')->value('issue_verification'));

        $rep = app(TeamKpiService::class)->report(Carbon::parse('2026-12-14'), Carbon::parse('2026-12-14'));
        $this->assertSame(4.0, (float) $rep['gudang']['rows'][$this->u['cahyo']->id]['metrics']['units']['value']);
        $this->assertSame(2.0, (float) $rep['gudang']['rows'][$this->u['dewi']->id]['metrics']['units']['value']);
        $this->assertSame(6.0, (float) $rep['gudang']['team']['metrics']['units']['value']);
        $this->assertCount(1, $rep['issues']);
    }

    public function test_cannot_record_handover_for_cancelled_rental_or_future_time(): void
    {
        $this->storeHandover('cahyo', 'keluar', $this->items(), ['performed_at' => '2026-12-14 12:00'])->assertSessionHasErrors('performed_at');
        $this->rental->update(['status' => 'batal']);
        $this->storeHandover('cahyo', 'keluar', $this->items())->assertSessionHasErrors('rental_id');
        $this->assertSame(0, RentalHandover::count());
    }

    public function test_void_rules(): void
    {
        $this->storeHandover('cahyo', 'keluar', $this->items());
        $h = RentalHandover::first();
        $this->actingAs($this->u['dewi'])->post(route('handovers.void', $h))->assertForbidden();
        $this->actingAs($this->u['cahyo'])->post(route('handovers.void', $h))->assertSessionHas('success');
        $this->assertSame('dibatalkan', $h->fresh()->status);
        // setelah dibatalkan, unit bisa dicatat ulang dengan benar
        $this->storeHandover('dewi', 'keluar', $this->items())->assertSessionHasNoErrors();

        Carbon::setTestNow('2026-12-16 10:00:00');
        $h2 = RentalHandover::where('status', 'selesai')->first();
        $this->actingAs($this->u['dewi'])->post(route('handovers.void', $h2))->assertForbidden(); // bukan hari yang sama
        $this->actingAs($this->u['super'])->post(route('handovers.void', $h2))->assertSessionHas('success');
    }

    public function test_lead_log_response_handoff_and_conversion(): void
    {
        $this->actingAs($this->u['ani'])->post(route('leads.store'), ['channel' => 'whatsapp', 'inbound_at' => '2026-12-14 09:00', 'note' => 'ISI-CHAT-RAHASIA'])->assertSessionHasNoErrors();
        $lead = CsLead::first();
        $this->assertSame($this->u['ani']->id, $lead->handled_by);
        $this->assertNull($lead->first_response_at);

        $this->actingAs($this->u['ani'])->post(route('leads.respond', $lead), ['first_response_at' => '2026-12-14 08:59'])->assertSessionHasErrors('first_response_at');
        $this->actingAs($this->u['ani'])->post(route('leads.respond', $lead), ['first_response_at' => '2026-12-14 09:05'])->assertSessionHasNoErrors();
        $this->actingAs($this->u['bima'])->post(route('leads.respond', $lead), ['first_response_at' => '2026-12-14 09:06'])->assertSessionHasErrors('first_response_at');

        $this->actingAs($this->u['ani'])->post(route('leads.handoff', $lead), ['to' => $this->u['bima']->id]);
        $lead->refresh();
        $this->assertSame([$this->u['bima']->id, $this->u['ani']->id], [$lead->handled_by, $lead->handoff_from]);

        $this->actingAs($this->u['bima'])->post(route('leads.status', $lead), ['status' => 'terkonversi', 'rental_number' => 'F-001'])->assertSessionHasNoErrors();
        // prospek lain tidak boleh mengklaim invoice yang sama
        $this->actingAs($this->u['ani'])->post(route('leads.store'), ['channel' => 'instagram', 'inbound_at' => '2026-12-14 09:30']);
        $other = CsLead::latest('id')->first();
        $this->actingAs($this->u['ani'])->post(route('leads.status', $other), ['status' => 'terkonversi', 'rental_number' => 'F-001'])->assertSessionHasErrors('rental_number');
        $this->actingAs($this->u['ani'])->post(route('leads.status', $other), ['status' => 'terkonversi', 'rental_number' => 'TIDAK-ADA'])->assertSessionHasErrors('rental_number');

        $rep = app(TeamKpiService::class)->report(Carbon::parse('2026-12-14'), Carbon::parse('2026-12-14'));
        $bima = $rep['cs']['rows'][$this->u['bima']->id]['metrics'];
        $ani = $rep['cs']['rows'][$this->u['ani']->id]['metrics'];
        $this->assertSame([1, 1], [$bima['conversion']['num'], $bima['conversion']['den']]);
        $this->assertSame([0, 1], [$ani['conversion']['num'], $ani['conversion']['den']]);
        $this->assertSame([1, 1], [$ani['sla']['num'], $ani['sla']['den']]); // 5 menit, dibalas Ani

        $this->actingAs($this->u['ani'])->get(route('leads.index'))->assertOk()->assertDontSee('Pelanggan Fiktif')->assertDontSee('ISI-CHAT-RAHASIA');
    }

    public function test_verification_by_owner_or_super_admin_changes_timeliness(): void
    {
        $this->storeHandover('cahyo', 'keluar', $this->items(), ['performed_at' => '2026-12-14 10:00']); // 60 menit > toleransi 30
        $h = RentalHandover::first();
        $metric = fn () => app(TeamKpiService::class)->report(Carbon::parse('2026-12-14'), Carbon::parse('2026-12-14'))['gudang']['rows'][$this->u['cahyo']->id]['metrics']['ontime'];
        $this->assertSame([0, 1], [$metric()['den'], $metric()['pending']]);

        $this->actingAs($this->u['super'])->get(route('team-kpi.verify'))->assertOk()->assertSee('F-001');
        $this->actingAs($this->u['cahyo'])->post(route('team-kpi.verify.delay', $h), ['delay_reason' => 'pelanggan'])->assertForbidden();
        $this->actingAs($this->u['super'])->post(route('team-kpi.verify.delay', $h), ['delay_reason' => 'internal'])->assertSessionHasNoErrors();
        $this->assertSame([0, 1, 0], [$metric()['num'], $metric()['den'], $metric()['pending']]);

        $this->storeHandover('cahyo', 'masuk', [$this->items()[0]], ['issue' => [$this->items()[0] => 'hilang']]);
        $item = RentalHandoverItem::whereNotNull('issue_type')->first();
        $this->actingAs($this->u['owner'])->post(route('team-kpi.verify.issue', $item), ['issue_verification' => 'bukan_petugas'])->assertSessionHasNoErrors();
        $this->assertSame('bukan_petugas', $item->fresh()->issue_verification);
    }
}
