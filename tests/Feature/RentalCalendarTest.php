<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Rental;
use App\Models\RentalUnit;
use App\Models\User;
use App\Services\RentalCalendarService;
use App\Services\RentalService;
use DOMDocument;
use DOMXPath;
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
            $this->unit($code, $group, $name);
        }
        $this->unit('OLD-01', 'KAMERA', 'Kamera Lama', active: false);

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

    private function unit(string $code, string $group = 'AKSESORIS', ?string $name = null, bool $active = true): RentalUnit
    {
        return $this->u[$code] = RentalUnit::create(['code' => $code, 'name' => $name ?? "Unit Uji $code", 'group_name' => $group, 'price_24h' => 100000, 'is_active' => $active]);
    }

    /** @param  string|string[]  $codes  satu item per kode (kode boleh berulang) */
    private function rental(string $no, Customer $c, string $status, string|array $codes, string $pickup, string $due, ?string $picked = null, ?string $returned = null): Rental
    {
        $r = Rental::create(['number' => $no, 'customer_id' => $c->id, 'status' => $status, 'pickup_at' => $pickup, 'due_at' => $due,
            'picked_up_at' => $picked, 'returned_at' => $returned, 'subtotal' => 100000, 'total' => 100000]);
        foreach ((array) $codes as $code) {
            $r->items()->create(['rental_unit_id' => $this->u[$code]->id, 'rate_type' => '24h', 'unit_price' => 100000, 'quantity' => 1, 'subtotal' => 100000]);
        }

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

    /** Entri satu baris per nomor invoice. */
    private function entries(array $row): array
    {
        return collect($this->lanes($row))->keyBy(fn ($e) => $e['rental']->number)->all();
    }

    /** Entri satu baris apa adanya (tanpa digabung per nomor), supaya duplikat terlihat. */
    private function lanes(array $row): array
    {
        return collect($row['lanes'])->flatMap(fn ($lane) => array_values($lane))->values()->all();
    }

    private function codes(array $cal): array
    {
        return collect($cal['rows'])->map(fn ($r) => $r['unit']->code)->all();
    }

    /**
     * Periksa struktur tabel Gantt seperti browser: setiap baris tbody harus terisi tepat sejumlah <col>
     * (colspan + sel rowspan dari baris di atasnya), tanpa tumpang tindih dan tanpa rowspan melewati tbody.
     */
    private function gridProblems(string $html): array
    {
        $prev = libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $xp = new DOMXPath($dom);
        $table = $xp->query('//table[colgroup]')->item(0);
        if (! $table) {
            return ['tabel kalender tidak ditemukan'];
        }
        $cols = $xp->query('colgroup/col', $table)->length;
        $trs = $xp->query('tbody/tr', $table);
        $carry = [];
        $problems = [];
        foreach ($trs as $ri => $tr) {
            $filled = $carry[$ri] ?? [];
            $col = 0;
            foreach ($xp->query('td|th', $tr) as $cell) {
                while (isset($filled[$col])) {
                    $col++;
                }
                $cs = (int) ($cell->getAttribute('colspan') ?: 1);
                $rs = (int) ($cell->getAttribute('rowspan') ?: 1);
                if ($cs < 1 || $rs < 1) {
                    $problems[] = "baris $ri: colspan/rowspan $cs/$rs";
                    [$cs, $rs] = [max(1, $cs), max(1, $rs)];
                }
                for ($c = $col; $c < $col + $cs; $c++) {
                    if (isset($filled[$c])) {
                        $problems[] = "baris $ri: kolom $c terisi dua kali";
                    }
                    $filled[$c] = true;
                    for ($k = 1; $k < $rs; $k++) {
                        $carry[$ri + $k][$c] = true;
                    }
                }
                $col += $cs;
            }
            ksort($filled);
            if (array_keys($filled) !== range(0, $cols - 1)) {
                $problems[] = "baris $ri: lebar ".count($filled)." seharusnya $cols";
            }
        }
        foreach (array_keys($carry) as $ri) {
            if ($ri >= $trs->length) {
                $problems[] = "rowspan melewati akhir tbody (baris $ri)";
            }
        }

        return $problems;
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

    public function test_touching_intervals_are_not_a_clash_and_match_the_booking_rule(): void
    {
        $c = Customer::first();
        $this->rental('T-015', $c, 'booking', 'TRI-01', '2026-12-23 09:00', '2026-12-24 09:00');
        $this->rental('T-016', $c, 'booking', 'TRI-01', '2026-12-24 09:00', '2026-12-25 09:00'); // serah terima tepat 09:00
        $this->unit('TRI-02');
        $this->rental('T-017', $c, 'booking', 'TRI-02', '2026-12-23 09:00', '2026-12-24 09:01'); // lewat 1 menit
        $this->rental('T-018', $c, 'booking', 'TRI-02', '2026-12-24 09:00', '2026-12-25 09:00');

        $cal = $this->cal();
        $touch = $this->entries($this->row($cal, 'TRI-01'));
        $this->assertSame([[], []], [$touch['T-015']['clash_with'], $touch['T-016']['clash_with']]);
        $overlap = $this->entries($this->row($cal, 'TRI-02'));
        $this->assertSame([['T-018'], ['T-017']], [$overlap['T-017']['clash_with'], $overlap['T-018']['clash_with']]);

        // aturan yang sama dengan pengecekan saat membuat booking
        $svc = app(RentalService::class);
        $this->assertCount(0, $svc->conflicts([$this->u['TRI-01']->id], Carbon::parse('2026-12-24 09:00'), Carbon::parse('2026-12-25 09:00'), Rental::where('number', 'T-016')->value('id')));
        $this->assertCount(1, $svc->conflicts([$this->u['TRI-02']->id], Carbon::parse('2026-12-24 09:00'), Carbon::parse('2026-12-25 09:00'), Rental::where('number', 'T-018')->value('id')));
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
        $this->assertFalse($c['open_end']);
        // sewa telat: tumpang tindih belum berakhir selama unit belum kembali (bukan berakhir "jam sekarang")
        $late = collect($cal['clashes'])->first(fn ($c) => $c['unit']->code === 'LEN-01');
        $this->assertSame('2026-12-15 08:00', $late['from']->format('Y-m-d H:i'));
        $this->assertTrue($late['open_end']);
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

    public function test_overdue_rental_due_before_the_window_is_still_shown(): void
    {
        // tampilan bawaan (tanpa ?start) mulai hari ini 15/12, sedangkan T-005 jatuh tempo 14/12
        $this->get(route('rental-calendar'))->assertOk()->assertSee('T-005')->assertSee('– belum kembali');
        $this->rental('T-010', Customer::first(), 'disewa', 'TRI-01', '2026-12-01 09:00', '2026-12-05 09:00', picked: '2026-12-01 09:00');
        $e = $this->entries($this->row($this->cal(), 'TRI-01'))['T-010'];
        $this->assertSame([true, true, 0, 2, '2026-12-15 10:00'],
            [$e['overdue'], $e['clip_start'], $e['si'], $e['span'], $e['to']->format('Y-m-d H:i')]);
    }

    public function test_overdue_rental_right_after_midnight_never_gets_zero_width(): void
    {
        // dulu: pada 00:00:00,x span = 0 sehingga loop tabel tidak pernah maju (halaman macet / kehabisan memori)
        Carbon::setTestNow('2026-12-14 00:00:00.500000');
        $this->rental('T-030', Customer::first(), 'disewa', 'TRI-01', '2026-12-10 09:00', '2026-12-13 09:00', picked: '2026-12-10 09:00');
        $e = $this->entries($this->row($this->cal([], 14, '2026-12-14'), 'TRI-01'))['T-030'];
        $this->assertSame([0, 1, true], [$e['si'], $e['span'], $e['overdue']]);
        $this->get(route('rental-calendar'))->assertOk()->assertSee('T-030');
    }

    public function test_window_end_clamp_and_table_structure(): void
    {
        $e = $this->entries($this->row($this->cal([], 7), 'CAM-02'));    // 14/12–20/12
        $this->assertSame([6, 1, true], [$e['T-004']['si'], $e['T-004']['span'], $e['T-004']['clip_end']]);
        $this->assertSame([6, 1, true], [$e['T-003']['si'], $e['T-003']['span'], $e['T-003']['clip_end']]);

        // data padat: 3 lajur, sewa panjang melewati seluruh jendela, multi-unit, jam kembali = jam ambil
        $c = Customer::first();
        $this->rental('G-001', $c, 'booking', 'TRI-01', '2026-12-26 09:00', '2026-12-29 09:00');
        $this->rental('G-002', $c, 'booking', 'TRI-01', '2026-12-27 09:00', '2026-12-28 09:00');
        $this->rental('G-003', $c, 'booking', 'TRI-01', '2026-12-27 12:00', '2027-01-03 09:00');
        $this->rental('G-004', $c, 'disewa', ['LEN-01', 'CAM-02'], '2026-11-20 09:00', '2027-02-01 09:00', picked: '2026-11-20 09:00');
        $this->rental('G-005', $c, 'booking', 'CAM-01', '2026-12-29 10:00', '2026-12-29 10:00');
        foreach ([7, 14, 30] as $d) {
            foreach (['2026-12-14', '2026-12-28'] as $s) {
                foreach ([[], ['semua' => 1]] as $extra) {
                    $html = $this->get(route('rental-calendar', ['start' => $s, 'days' => $d] + $extra))->assertOk()->getContent();
                    $this->assertSame([], $this->gridProblems($html), "start=$s days=$d ".json_encode($extra));
                }
            }
        }
        // pergantian tahun pada navigasi
        $this->get(route('rental-calendar', ['start' => '2026-12-28']))
            ->assertSee('start=2027-01-04', false)->assertSee('start=2026-12-21', false);
    }

    public function test_actual_times_win_over_the_schedule(): void
    {
        $c = Customer::first();
        $this->unit('TRI-02');
        $this->unit('TRI-03');
        $this->rental('T-011', $c, 'selesai', 'TRI-01', '2026-12-08 09:00', '2026-12-10 09:00', picked: '2026-12-08 09:00', returned: '2026-12-12 15:00'); // kembali telat
        $this->rental('T-012', $c, 'disewa', 'TRI-02', '2026-12-08 09:00', '2026-12-17 09:00', picked: '2026-12-09 11:00');                         // diambil sehari telat
        $this->rental('T-013', $c, 'selesai', 'TRI-01', '2026-12-10 09:00', '2026-12-12 09:00', picked: '2026-12-10 09:00', returned: '2026-12-14 15:00');
        $this->rental('T-019', $c, 'disewa', 'TRI-03', '2026-12-15 09:00', '2026-12-17 09:00', picked: '2026-12-14 18:00');                         // diambil lebih awal

        $a = $this->cal([], 14, '2026-12-07');
        $this->assertSame(['pickups' => 1, 'returns' => 0], $a['day_stats'][1]); // 08/12: T-011 (T-012 baru diambil 09/12)
        $this->assertSame(['pickups' => 1, 'returns' => 0], $a['day_stats'][2]); // 09/12: T-012 aktual
        $this->assertSame(['pickups' => 2, 'returns' => 0], $a['day_stats'][3]); // 10/12: T-005, T-013; jadwal kembali T-011 tidak dihitung
        $this->assertSame(['pickups' => 0, 'returns' => 1], $a['day_stats'][5]); // 12/12: T-011 dikembalikan; jadwal T-013 tidak dihitung
        $this->assertSame(['pickups' => 2, 'returns' => 1], $a['day_stats'][7]); // 14/12: T-008 & T-019 diambil, T-013 dikembalikan
        $this->assertSame([1, 5], [$this->entries($this->row($a, 'TRI-01'))['T-011']['si'], $this->entries($this->row($a, 'TRI-01'))['T-011']['span']]);

        $t13 = $this->entries($this->row($this->cal(), 'TRI-01'))['T-013'];   // kembali 14/12 -> tampil mulai 14/12
        $this->assertSame([0, 1, true], [$t13['si'], $t13['span'], $t13['clip_start']]);

        $b = $this->cal([], 7, '2026-12-08');                                   // 08/12–14/12: T-019 dijadwalkan 15/12, diambil 14/12
        $t19 = $this->entries($this->row($b, 'TRI-03'))['T-019'];
        $this->assertSame([6, 1, true], [$t19['si'], $t19['span'], $t19['clip_end']]);
        $this->assertSame(['pickups' => 2, 'returns' => 1], $b['day_stats'][6]);
    }

    public function test_day_stats_and_today_summary(): void
    {
        $cal = $this->cal();
        // jadwal yang sudah lewat tetapi belum terjadi tidak dihitung (T-005 belum kembali -> kartu Telat kembali)
        $this->assertSame(['pickups' => 1, 'returns' => 0], $cal['day_stats'][0]); // 14/12: T-008 diambil
        $this->assertSame(['pickups' => 1, 'returns' => 1], $cal['day_stats'][1]); // 15/12: T-006 (jadwal hari ini), T-008 dikembalikan
        $this->assertSame(['pickups' => 1, 'returns' => 1], $cal['day_stats'][2]); // 16/12: T-001 diambil, T-006 kembali
        $this->assertSame(['pickups' => 2, 'returns' => 0], $cal['day_stats'][6]); // 20/12: T-003 & T-004 diambil
        $this->assertSame(['pickup_today' => 1, 'return_today' => 0, 'overdue' => 1, 'late_pickup' => 1],
            array_intersect_key($cal['summary'], array_flip(['pickup_today', 'return_today', 'overdue', 'late_pickup'])));
        $this->assertSame([3, 3, 7], [$cal['summary']['units'], $cal['summary']['busy_units'], $cal['summary']['rentals']]);

        // disewa yang jatuh tempo hari ini (17:00) masuk "Kembali hari ini" dan ↓ hari ini
        $this->rental('T-020', Customer::first(), 'disewa', 'TRI-01', '2026-12-13 09:00', '2026-12-15 17:00', picked: '2026-12-13 09:00');
        $cal = $this->cal();
        $this->assertSame(1, $cal['summary']['return_today']);
        $this->assertSame(['pickups' => 1, 'returns' => 2], $cal['day_stats'][1]);
    }

    public function test_return_exactly_at_midnight_on_the_first_day_is_counted(): void
    {
        $c = Customer::first();
        $this->rental('T-026', $c, 'booking', 'TRI-01', '2026-12-19 10:00', '2026-12-20 00:00');
        $this->assertSame(1, $this->cal([], 14, '2026-12-20')['day_stats'][0]['returns']);
        $this->assertSame(1, $this->cal([], 14, '2026-12-19')['day_stats'][1]['returns']);
        $this->assertNull($this->row($this->cal([], 14, '2026-12-20'), 'TRI-01'));   // bar tidak memakai tanggal 20

        $this->unit('TRI-02');
        $this->rental('T-027', $c, 'selesai', 'TRI-02', '2026-12-14 10:00', '2026-12-15 00:00', picked: '2026-12-14 10:00', returned: '2026-12-15 00:00');
        $this->assertSame(['pickups' => 1, 'returns' => 2], $this->cal([], 14, '2026-12-15')['day_stats'][0]);
        $this->assertSame(['pickups' => 1, 'returns' => 2], $this->cal([], 14, '2026-12-14')['day_stats'][1]);
    }

    public function test_inconsistent_times_stay_visible_and_are_flagged(): void
    {
        $c = Customer::first();
        // booking dengan jam kembali sebelum jam ambil (hanya mungkin lewat impor/sinkronisasi)
        $this->rental('T-024', $c, 'booking', 'TRI-01', '2026-12-16 10:00', '2026-12-13 10:00');
        // selesai: diambil 15/12 10:00, jam kembali tercatat 13/12 (salah ketik lewat form pengembalian)
        $this->unit('TRI-02');
        $this->rental('T-025', $c, 'selesai', 'TRI-02', '2026-12-10 09:00', '2026-12-12 09:00', picked: '2026-12-15 10:00', returned: '2026-12-13 18:00');

        $t24 = $this->entries($this->row($this->cal(), 'TRI-01'))['T-024'];
        $this->assertSame([2, 1, true], [$t24['si'], $t24['span'], $t24['bad_times']]);
        $cal15 = $this->cal([], 14, '2026-12-15');
        $t25 = $this->entries($this->row($cal15, 'TRI-02'))['T-025'];
        $this->assertSame([0, 1, true], [$t25['si'], $t25['span'], $t25['bad_times']]);
        $this->assertSame(['pickups' => 2, 'returns' => 1], $cal15['day_stats'][0]); // T-006 (jadwal) + T-025 (aktual); T-008 kembali
        $this->assertFalse($this->entries($this->row($this->cal(), 'CAM-01'))['T-001']['bad_times']);
        $this->get(route('rental-calendar', ['start' => '2026-12-15']))->assertOk()->assertSee('T-025')->assertSee('· cek jadwal');
    }

    public function test_flags_are_false_for_normal_entries_and_labels_render_once(): void
    {
        $e = $this->entries($this->row($this->cal(), 'CAM-01'));
        $this->assertSame([false, false], [$e['T-001']['late_pickup'], $e['T-001']['overdue']]);
        $this->rental('T-014', Customer::first(), 'disewa', 'TRI-01', '2026-12-14 08:00', '2026-12-16 08:00', picked: '2026-12-14 08:30');
        $t = $this->entries($this->row($this->cal(), 'TRI-01'))['T-014'];
        $this->assertSame([false, false], [$t['overdue'], $t['late_pickup']]);

        $html = $this->get(route('rental-calendar', ['start' => '2026-12-14']))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, '– belum kembali'));     // hanya T-005
        $this->assertSame(1, substr_count($html, '· belum diambil'));     // hanya T-006
        $this->assertStringContainsString('14/12 08:30 – 16/12 08:00', $html);
    }

    public function test_multi_unit_invoice_appears_once_per_unit(): void
    {
        $this->rental('T-023', Customer::first(), 'booking', ['TRI-01', 'LEN-01', 'TRI-01'], '2026-12-23 09:00', '2026-12-24 09:00');
        $cal = $this->cal();
        $tri = $this->lanes($this->row($cal, 'TRI-01'));
        $this->assertCount(1, $tri);                                      // unit dobel di satu invoice = satu bar
        $this->assertSame([], $tri[0]['clash_with']);                     // tidak bentrok dengan dirinya sendiri
        $this->assertArrayHasKey('T-023', $this->entries($this->row($cal, 'LEN-01')));
        $this->assertSame(['pickups' => 1, 'returns' => 0], $cal['day_stats'][9]);  // dihitung per invoice
        $this->assertSame(['pickups' => 0, 'returns' => 1], $cal['day_stats'][10]);
        $html = $this->get(route('rental-calendar', ['start' => '2026-12-14']))->getContent();
        $this->assertSame(2, substr_count($html, '<b>T-023</b>'));
    }

    public function test_filters_and_idle_units(): void
    {
        $this->assertSame(['LEN-01'], $this->codes($this->cal(['jenis' => 'LENSA'])));
        $this->assertSame(['CAM-02'], $this->codes($this->cal(['q' => 'cam-02'])));
        $this->assertNull($this->row($this->cal(), 'TRI-01'));            // unit kosong disembunyikan bawaan
        $all = $this->cal(['semua' => true]);
        $this->assertNotNull($this->row($all, 'TRI-01'));
        $this->assertFalse($this->row($all, 'TRI-01')['busy']);
        $this->assertNull($this->row($all, 'OLD-01'));                    // unit nonaktif tanpa sewa tidak ditampilkan
        $this->assertNotNull($this->row($this->cal([], 30), 'CAM-01'));
        $this->assertArrayHasKey('T-009', $this->entries($this->row($this->cal([], 30), 'CAM-01'))); // 30 hari ikut T-009
    }

    public function test_inactive_unit_with_an_invoice_is_still_shown(): void
    {
        $this->rental('T-021', Customer::first(), 'booking', 'OLD-01', '2026-12-22 09:00', '2026-12-23 09:00');
        $this->assertArrayHasKey('T-021', $this->entries($this->row($this->cal(), 'OLD-01')));
        $this->assertCount(1, collect($this->cal(['semua' => true])['rows'])->filter(fn ($r) => $r['unit']->code === 'OLD-01'));
        $this->get(route('rental-calendar', ['start' => '2026-12-14']))->assertSee('T-021')->assertSee('· nonaktif');
    }

    public function test_unit_type_filter_ignores_letter_case_and_shows_unknown_values(): void
    {
        $this->unit('CAM-09', 'Kamera');                                  // diketik manual, huruf berbeda
        $this->rental('T-022', Customer::first(), 'booking', 'CAM-09', '2026-12-17 09:00', '2026-12-18 09:00');
        $this->assertSame(['CAM-01', 'CAM-02', 'CAM-09'], $this->codes($this->cal(['jenis' => 'KAMERA'])));
        $this->assertSame(['CAM-01', 'CAM-02', 'CAM-09'], $this->codes($this->cal(['jenis' => 'kamera'])));
        $this->assertSame(['AKSESORIS', 'KAMERA', 'LENSA'], $this->cal()['groups']); // satu pilihan per jenis
        $this->get(route('rental-calendar', ['jenis' => 'kamera']))->assertOk()->assertSee('<option value="KAMERA" selected>', false);
        $this->get(route('rental-calendar', ['jenis' => 'TIDAKADA']))->assertOk()
            ->assertSee('<option value="TIDAKADA" selected>TIDAKADA (tidak ada di daftar)</option>', false)
            ->assertSee('Tidak ada unit aktif yang cocok dengan jenis/pencarian ini.');
    }

    public function test_empty_state_explains_why_nothing_is_shown(): void
    {
        $this->get(route('rental-calendar', ['q' => 'zzz']))->assertOk()
            ->assertSee('Tidak ada unit aktif yang cocok dengan jenis/pencarian ini.')
            ->assertDontSee('untuk melihat semua unit aktif');
        $this->get(route('rental-calendar', ['q' => 'zzz', 'semua' => 1]))->assertOk()
            ->assertSee('Tidak ada unit aktif yang cocok dengan jenis/pencarian ini.');
        $this->get(route('rental-calendar', ['jenis' => 'AKSESORIS', 'start' => '2027-03-01']))->assertOk()
            ->assertSee('Tidak ada booking/sewa pada periode ini untuk filter yang dipilih.')
            ->assertSee('Centang “Tampilkan unit kosong” untuk melihat semua unit aktif.');
    }

    public function test_page_renders_with_links_and_nav_for_cashier(): void
    {
        $kasir = User::create(['name' => 'Kasir', 'email' => 'kasir-cal@x.test', 'password' => 'secret123', 'role' => 'kasir']);
        $this->actingAs($kasir);
        $res = $this->get(route('rental-calendar', ['start' => '2026-12-14']));
        $res->assertOk()->assertSee('Kalender Rental')->assertSee('T-001')->assertSee('T-005')
            ->assertSee('Bentrok jadwal (2)')->assertDontSee('T-007')->assertSee(route('rentals.show', Rental::where('number', 'T-003')->first()), false)
            ->assertSee('colspan="3"', false)
            ->assertSee('15/12/2026 08:00 – masih berlangsung (unit belum kembali)')
            ->assertDontSee('– 15/12/2026 10:00')                        // jam "sekarang" bukan akhir bentrok
            ->assertSee('20/12/2026 18:00 – 21/12/2026 10:00')
            ->assertSee('title="14/12/2026: 1 ambil, 0 kembali"', false)
            ->assertSee('3 unit terpakai, 7 invoice')
            ->assertSee('invoice disewa jatuh tempo hari ini')
            ->assertSee('pasangan invoice, periode &amp; filter ini', false);
        // menu Invoice Sewa tetap bisa dibuka & menautkan kalender
        $this->get(route('rentals.index'))->assertOk()->assertSee(route('rental-calendar'), false);
    }

    public function test_cashier_accountant_owner_and_inventory_pic_can_open_it(): void
    {
        $this->get(route('rental-calendar'))->assertOk(); // owner
        foreach (['akuntan' => 200, 'kasir' => 200, 'pic' => 200, 'marketing' => 403, 'ga' => 403] as $role => $code) {
            $user = User::create(['name' => ucfirst($role), 'email' => "$role-cal@x.test", 'password' => 'secret123', 'role' => $role]);
            $this->actingAs($user)->get(route('rental-calendar'))->assertStatus($code);
            // menu hanya tampil bagi yang boleh membuka
            $page = $this->actingAs($user)->followingRedirects()->get(route('dashboard'))->assertOk();
            $code === 200 ? $page->assertSee(route('rental-calendar'), false) : $page->assertDontSee(route('rental-calendar'), false);
        }
        // pengguna nonaktif tidak sekadar ditolak, tetapi dikeluarkan dari sesinya
        $off = User::create(['name' => 'Kasir Nonaktif', 'email' => 'kasir-off-cal@x.test', 'password' => 'secret123', 'role' => 'kasir', 'is_active' => false]);
        $this->actingAs($off)->get(route('rental-calendar'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_inventory_pic_sees_the_schedule_but_no_invoice_links(): void
    {
        $pic = User::create(['name' => 'PIC Gudang', 'email' => 'pic-view@x.test', 'password' => 'secret123', 'role' => 'pic']);
        $res = $this->actingAs($pic)->get(route('rental-calendar', ['start' => '2026-12-14']));
        $res->assertOk()->assertSee('T-001')->assertSee('Budi Fiktif')->assertSee('T-005')->assertSee('TELAT')
            ->assertSee('Bentrok jadwal (2)')->assertSee('T-003')->assertSee('T-004')
            ->assertSee(route('units.show', $this->u['CAM-01']), false)          // halaman unit memang hak PIC
            ->assertDontSee('+ Invoice Baru')->assertDontSee(route('rentals.create'), false)
            ->assertDontSee('href="'.route('rentals.index').'"', false);         // menu Invoice Sewa tidak tampil
        $html = $res->getContent();
        $this->assertDoesNotMatchRegularExpression('#/rentals/\d#', $html, 'PIC tidak boleh diberi tautan ke detail invoice');
        $this->assertDoesNotMatchRegularExpression('#<a\b[^>]*\bclass="badge-#', $html);
        $this->assertSame(4, preg_match_all('#<div\b[^>]*\bclass="badge-red"#', $html), 'keempat chip BENTROK tetap tampil, sebagai kotak tanpa tautan');
        $this->assertSame([], $this->gridProblems($html));
        // hak akses invoice tetap tertutup bagi PIC
        $this->get(route('rentals.show', Rental::where('number', 'T-001')->first()))->assertForbidden();

        // pembanding: kasir mendapat tautan & tombol yang sama di halaman yang sama
        $kasir = User::create(['name' => 'Kasir', 'email' => 'kasir-view@x.test', 'password' => 'secret123', 'role' => 'kasir']);
        $this->actingAs($kasir)->get(route('rental-calendar', ['start' => '2026-12-14']))->assertOk()
            ->assertSee('+ Invoice Baru')->assertSee(route('rentals.show', Rental::where('number', 'T-001')->first()), false)
            ->assertSee(route('rentals.show', Rental::where('number', 'T-004')->first()), false);
    }

    public function test_invalid_parameters_fall_back_and_input_is_escaped(): void
    {
        $res = $this->get(route('rental-calendar', ['start' => '2026-02-31', 'days' => 99, 'q' => '<script>alert(1)</script>']));
        $res->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
        $res->assertSee('value="2026-12-15"', false)                     // kembali ke hari ini
            ->assertSee('<option value="14" selected', false)->assertDontSee('days=99', false);
        $this->get(route('rental-calendar', ['start' => '2026-12-14', 'days' => 7]))->assertOk()->assertSee('7 hari &rarr;', false);
        $this->get(route('rental-calendar', ['start' => 'abc', 'semua' => 'yes', 'jenis' => str_repeat('x', 500)]))->assertOk();
    }

    public function test_array_and_odd_parameters_fall_back_instead_of_erroring(): void
    {
        foreach (['q[]=x', 'q[a]=x', 'jenis[]=KAMERA', 'start[]=2026-12-14', 'days[]=7', 'semua[]=1', 'days=7abc'] as $qs) {
            $this->get('/kalender-rental?'.$qs)->assertOk()
                ->assertSee('value="2026-12-15"', false)->assertSee('<option value="14" selected', false);
        }
        // q = "0" tetap ikut di tautan navigasi
        $this->get(route('rental-calendar', ['start' => '2026-12-14', 'q' => '0']))->assertOk()
            ->assertSee(e(route('rental-calendar', ['q' => '0', 'start' => '2026-12-21'])), false)
            ->assertSee('href="'.e(route('rental-calendar', ['q' => '0'])).'"', false);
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
        $r = new Rental(['status' => 'selesai', 'pickup_at' => '2026-12-10 09:00', 'picked_up_at' => '2026-12-10 09:30', 'due_at' => '2026-12-12 09:00', 'returned_at' => '2026-12-13 15:00']);
        [$from, $to] = $svc->interval($r, $now);
        $this->assertSame(['2026-12-10 09:30', '2026-12-13 15:00'], [$from->format('Y-m-d H:i'), $to->format('Y-m-d H:i')]);
    }

    public function test_calendar_colors_come_from_the_app_theme(): void
    {
        // Kalender tidak punya palet sendiri: warna diambil dari tema (resources/css/app.css) lewat kelas badge-*
        // dan variabel --color-*, sehingga ikut berubah bila tema aplikasi diganti.
        $src = file_get_contents(resource_path('views/rentals/calendar.blade.php'));
        $css = file_get_contents(resource_path('css/app.css'));
        preg_match_all('/#[0-9a-fA-F]{3,8}\b|\brgba?\(|\bhsla?\(|\boklch\(/', $src, $raw);
        $this->assertSame([], $raw[0], 'warna kalender harus dari tema, bukan kode warna langsung');
        preg_match_all('/var\(--color-([a-z0-9-]+)\)/', $src, $vars);
        $this->assertNotEmpty($vars[1]);
        foreach (array_unique($vars[1]) as $name) {
            $this->assertMatchesRegularExpression('/--color-'.preg_quote($name, '/').'\s*:/', $css, "--color-$name tidak didefinisikan di tema");
        }
        preg_match_all('/\bbadge-[a-z]+\b/', $src, $badges);
        $this->assertNotEmpty($badges[0]);
        foreach (array_unique($badges[0]) as $class) {
            $this->assertMatchesRegularExpression('/\.'.preg_quote($class, '/').'\s*\{/', $css, ".$class tidak didefinisikan di tema");
        }
    }
}
