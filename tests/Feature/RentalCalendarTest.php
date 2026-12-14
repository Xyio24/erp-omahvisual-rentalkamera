<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Rental;
use App\Models\RentalUnit;
use App\Models\User;
use App\Services\RentalCalendarService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Kalender Rental (Rental & Kasir). Semua data fiktif. "Sekarang" = Selasa 15/12/2026 10:00. */
class RentalCalendarTest extends TestCase
{
    use RefreshDatabase;

    private array $u = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('role', 'owner')->first());
        Carbon::setTestNow('2026-12-15 10:00:00');

        foreach ([['CAM-01', 'Kamera Uji A', 'KAMERA'], ['CAM-02', 'Kamera Uji B', 'KAMERA'], ['LEN-01', 'Lensa Uji 50mm', 'LENSA'], ['TRI-01', 'Tripod Uji', 'AKSESORIS']] as [$code, $name, $group]) {
            $this->u[$code] = RentalUnit::create(['code' => $code, 'name' => $name, 'group_name' => $group, 'price_24h' => 100000]);
        }
        RentalUnit::create(['code' => 'OLD-01', 'name' => 'Unit Nonaktif', 'group_name' => 'KAMERA', 'price_24h' => 1, 'is_active' => false]);

        $budi = Customer::create(['name' => 'Budi Fiktif', 'phone' => '081200000001']);
        $sari = Customer::create(['name' => 'Sari Fiktif', 'phone' => '081200000002']);

        // CAM-01: beruntun di hari yang sama (kembali 09:00, diambil lagi 12:00) -> BUKAN bentrok
        $this->rental('T-001', $budi, 'booking', 'CAM-01', '2026-12-16 09:00', '2026-12-18 09:00');
        $this->rental('T-002', $sari, 'booking', 'CAM-01', '2026-12-18 12:00', '2026-12-19 12:00');
        $this->rental('T-007', $sari, 'batal', 'CAM-01', '2026-12-16 09:00', '2026-12-17 09:00');
        $this->rental('T-009', $budi, 'booking', 'CAM-01', '2026-12-30 09:00', '2026-12-31 09:00'); // di luar 14 hari
        // CAM-02: jam tumpang tindih -> bentrok
        $this->rental('T-003', $budi, 'booking', 'CAM-02', '2026-12-20 10:00', '2026-12-21 10:00');
        $this->rental('T-004', $sari, 'booking', 'CAM-02', '2026-12-20 18:00', '2026-12-22 10:00');
        // LEN-01: sewa telat (jatuh tempo 14/12, belum kembali) menghalangi booking 15/12 08:00 yang belum diambil
        $this->rental('T-005', $budi, 'disewa', 'LEN-01', '2026-12-10 09:00', '2026-12-14 09:00', picked: '2026-12-10 09:00');
        $this->rental('T-006', $sari, 'booking', 'LEN-01', '2026-12-15 08:00', '2026-12-16 08:00');
        // selesai yang tumpang tindih tidak pernah dihitung bentrok
        $this->rental('T-008', $sari, 'selesai', 'LEN-01', '2026-12-14 09:00', '2026-12-15 09:00', picked: '2026-12-14 09:00', returned: '2026-12-15 09:30');
    }

    private function rental(string $no, Customer $c, string $status, string $code, string $pickup, string $due, ?string $picked = null, ?string $returned = null): Rental
    {
        $r = Rental::create(['number' => $no, 'customer_id' => $c->id, 'status' => $status, 'pickup_at' => $pickup, 'due_at' => $due,
            'picked_up_at' => $picked, 'returned_at' => $returned, 'subtotal' => 100000, 'total' => 100000]);
        $r->items()->create(['rental_unit_id' => $this->u[$code]->id, 'rate_type' => '24h', 'unit_price' => 100000, 'quantity' => 1, 'subtotal' => 100000]);

        return $r;
    }

    private function cal(array $filters = [], int $days = 14, string $start = '2026-12-14'): array
    {
        return app(RentalCalendarService::class)->build(Carbon::parse($start), $days, $filters);
    }

    private function row(array $cal, string $code): ?array
    {
        return collect($cal['rows'])->first(fn ($r) => $r['unit']->code === $code);
    }

    private function entries(array $row): array
    {
        return collect($row['lanes'])->flatMap(fn ($lane) => array_values($lane))->keyBy(fn ($e) => $e['rental']->number)->all();
    }

    public function test_back_to_back_same_day_is_not_a_clash_but_gets_its_own_lane(): void
    {
        $row = $this->row($this->cal(), 'CAM-01');
        $e = $this->entries($row);
        $this->assertSame(['T-001', 'T-002'], array_keys($e));           // batal & di luar periode tidak tampil
        $this->assertSame([], $e['T-001']['clash_with']);
        $this->assertSame([], $e['T-002']['clash_with']);
        $this->assertFalse($row['clash']);
        $this->assertCount(2, $row['lanes']);                             // sama-sama memakai tanggal 18
        $this->assertSame([2, 3], [$e['T-001']['si'], $e['T-001']['span']]); // 16,17,18
        $this->assertSame([4, 2], [$e['T-002']['si'], $e['T-002']['span']]); // 18,19
    }

    public function test_overlapping_hours_are_a_clash(): void
    {
        $cal = $this->cal();
        $e = $this->entries($this->row($cal, 'CAM-02'));
        $this->assertSame(['T-004'], $e['T-003']['clash_with']);
        $this->assertSame(['T-003'], $e['T-004']['clash_with']);
        $pairs = collect($cal['clashes'])->map(fn ($c) => $c['a']->number.'/'.$c['b']->number)->sort()->values()->all();
        $this->assertSame(['T-003/T-004', 'T-005/T-006'], $pairs);
        $this->assertSame(2, $cal['summary']['clashes']);
        $c = collect($cal['clashes'])->first(fn ($c) => $c['unit']->code === 'CAM-02');
        $this->assertSame('2026-12-20 18:00', $c['from']->format('Y-m-d H:i'));
        $this->assertSame('2026-12-21 10:00', $c['to']->format('Y-m-d H:i'));
    }

    public function test_overdue_rental_extends_to_now_and_blocks_next_booking(): void
    {
        $e = $this->entries($this->row($this->cal(), 'LEN-01'));
        $late = $e['T-005'];
        $this->assertTrue($late['overdue']);
        $this->assertTrue($late['clip_start']);                           // diambil 10/12, sebelum periode
        $this->assertSame('2026-12-15 10:00', $late['to']->format('Y-m-d H:i'));
        $this->assertSame([0, 2], [$late['si'], $late['span']]);          // 14 & 15
        $this->assertSame(['T-006'], $late['clash_with']);
        $this->assertTrue($e['T-006']['late_pickup']);                    // jadwal ambil 08:00 sudah lewat
        $this->assertSame([], $e['T-008']['clash_with']);                 // selesai tidak dihitung bentrok
    }

    public function test_day_stats_and_today_summary(): void
    {
        $cal = $this->cal();
        $this->assertSame(['pickups' => 2, 'returns' => 0], $cal['day_stats'][6]); // 20/12: T-003 & T-004 diambil
        $this->assertSame(1, $cal['day_stats'][1]['pickups']);                       // 15/12: T-006
        $this->assertSame(1, $cal['day_stats'][1]['returns']);                       // 15/12: T-008 dikembalikan
        $this->assertSame(['pickup_today' => 1, 'return_today' => 0, 'overdue' => 1, 'late_pickup' => 1],
            array_intersect_key($cal['summary'], array_flip(['pickup_today', 'return_today', 'overdue', 'late_pickup'])));
    }

    public function test_filters_and_idle_units(): void
    {
        $this->assertSame(['LEN-01'], collect($this->cal(['jenis' => 'LENSA'])['rows'])->map(fn ($r) => $r['unit']->code)->all());
        $this->assertSame(['CAM-02'], collect($this->cal(['q' => 'cam-02'])['rows'])->map(fn ($r) => $r['unit']->code)->all());
        $this->assertNull($this->row($this->cal(), 'TRI-01'));            // unit kosong disembunyikan bawaan
        $all = $this->cal(['semua' => true]);
        $this->assertNotNull($this->row($all, 'TRI-01'));
        $this->assertFalse($this->row($all, 'TRI-01')['busy']);
        $this->assertNull($this->row($all, 'OLD-01'));                    // unit nonaktif tidak ditampilkan
        $this->assertNotNull($this->row($this->cal([], 30), 'CAM-01')['lanes']); // 30 hari ikut T-009
        $this->assertArrayHasKey('T-009', $this->entries($this->row($this->cal([], 30), 'CAM-01')));
    }

    public function test_page_renders_with_links_and_nav_for_cashier(): void
    {
        $kasir = User::create(['name' => 'Kasir', 'email' => 'kasir-cal@x.test', 'password' => 'secret123', 'role' => 'kasir']);
        $this->actingAs($kasir);
        $res = $this->get(route('rental-calendar', ['start' => '2026-12-14']));
        $res->assertOk()->assertSee('Kalender Rental')->assertSee('T-001')->assertSee('T-005')
            ->assertSee('Bentrok jadwal (2)')->assertDontSee('T-007')->assertSee(route('rentals.show', Rental::where('number', 'T-003')->first()), false)
            ->assertSee('colspan="3"', false);
        // menu Invoice Sewa tetap bisa dibuka & menautkan kalender
        $this->get(route('rentals.index'))->assertOk()->assertSee(route('rental-calendar'), false);
    }

    public function test_only_cashier_accountant_and_owner_can_open_it(): void
    {
        $this->get(route('rental-calendar'))->assertOk(); // owner
        foreach (['akuntan' => 200, 'kasir' => 200, 'pic' => 403, 'marketing' => 403, 'ga' => 403] as $role => $code) {
            $user = User::create(['name' => ucfirst($role), 'email' => "$role-cal@x.test", 'password' => 'secret123', 'role' => $role]);
            $this->actingAs($user)->get(route('rental-calendar'))->assertStatus($code);
        }
    }

    public function test_invalid_parameters_fall_back_and_input_is_escaped(): void
    {
        $res = $this->get(route('rental-calendar', ['start' => '2026-02-31', 'days' => 99, 'q' => '<script>alert(1)</script>']));
        $res->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
        $res->assertSee('value="2026-12-15"', false); // kembali ke hari ini
        $this->get(route('rental-calendar', ['start' => '2026-12-14', 'days' => 7]))->assertOk()->assertSee('7 hari &rarr;', false);
        $this->get(route('rental-calendar', ['start' => 'abc', 'semua' => 'yes', 'jenis' => str_repeat('x', 500)]))->assertOk();
    }

    public function test_interval_rules(): void
    {
        $svc = app(RentalCalendarService::class);
        $now = now();
        $r = new Rental(['status' => 'booking', 'pickup_at' => '2026-12-20 10:00', 'due_at' => '2026-12-20 10:00']);
        [$from, $to] = $svc->interval($r, $now);
        $this->assertTrue($to->gt($from)); // data janggal tetap punya durasi
        $r = new Rental(['status' => 'disewa', 'pickup_at' => '2026-12-10 09:00', 'picked_up_at' => '2026-12-10 11:00', 'due_at' => '2026-12-20 09:00']);
        [$from, $to] = $svc->interval($r, $now);
        $this->assertSame(['2026-12-10 11:00', '2026-12-20 09:00'], [$from->format('Y-m-d H:i'), $to->format('Y-m-d H:i')]);
    }
}
