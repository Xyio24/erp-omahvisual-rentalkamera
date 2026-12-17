<?php

namespace Tests\Feature;

use App\Models\CsLead;
use App\Models\Customer;
use App\Models\CustomerInteraction;
use App\Models\KpiTarget;
use App\Models\Rental;
use App\Models\RentalHandover;
use App\Models\RentalUnit;
use App\Models\Setting;
use App\Models\User;
use App\Services\TeamKpiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Monitoring Tim (KPI CS & Gudang). Semua data fiktif. Rentang uji: 01/12/2026 – 14/12/2026 (Senin–Senin). */
class TeamKpiTest extends TestCase
{
    use RefreshDatabase;

    private array $u = [];

    private array $units = [];

    private Customer $c1;

    private Customer $c2;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2026-12-14 12:00:00');
        foreach (['owner' => 'owner', 'super' => 'super_admin', 'akuntan' => 'akuntan', 'ani' => 'cs', 'bima' => 'cs', 'cahyo' => 'gudang', 'dewi' => 'gudang', 'mkt' => 'marketing', 'ga' => 'ga'] as $k => $role) {
            $this->u[$k] = User::create(['name' => "Uji $k", 'email' => "$k@contoh.test", 'password' => 'x-password', 'role' => $role]);
        }
        foreach (range(1, 4) as $i) {
            $this->units[] = RentalUnit::create(['code' => "U-$i", 'name' => "Unit $i", 'price_24h' => 100000]);
        }
        $this->c1 = Customer::create(['name' => 'Pelanggan Rahasia Satu', 'phone' => '081299990001']);
        $this->c2 = Customer::create(['name' => 'Pelanggan Rahasia Dua', 'phone' => '081299990002']);
    }

    private function report(?int $userId = null): array
    {
        return app(TeamKpiService::class)->report(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-14'), $userId);
    }

    private function rental(string $pickup, int $n = 1, ?string $confirmedBy = null, string $status = 'disewa', ?string $creator = 'akuntan'): Rental
    {
        $r = Rental::create(['number' => sprintf('T-%03d', ++$this->seq), 'customer_id' => $this->c1->id, 'pickup_at' => $pickup,
            'due_at' => Carbon::parse($pickup)->addDay(), 'status' => $status, 'subtotal' => 1, 'total' => 1,
            'user_id' => $creator ? $this->u[$creator]->id : null,
            'confirmed_by' => $confirmedBy ? $this->u[$confirmedBy]->id : null, 'confirmed_at' => $confirmedBy ? Carbon::parse($pickup)->subHour() : null]);
        foreach (array_slice($this->units, 0, $n) as $unit) {
            $r->items()->create(['rental_unit_id' => $unit->id, 'unit_price' => 1, 'quantity' => 1, 'subtotal' => 1]);
        }

        return $r;
    }

    private function handover(Rental $r, string $dir, ?string $by, string $at, array $extra = [], ?array $itemIds = null): RentalHandover
    {
        $h = RentalHandover::create($extra + ['rental_id' => $r->id, 'direction' => $dir, 'performed_by' => $by ? $this->u[$by]->id : null,
            'scheduled_at' => $dir === 'keluar' ? $r->pickup_at : $r->due_at, 'performed_at' => $at, 'checklist_total' => 10, 'checklist_done' => 10]);
        foreach ($r->items()->when($itemIds, fn ($q) => $q->whereIn('id', $itemIds))->get() as $it) {
            $h->items()->create(['rental_item_id' => $it->id, 'rental_unit_id' => $it->rental_unit_id] + ($extra['_issue'] ?? []));
        }

        return $h;
    }

    private function row(array $r, string $team, string $who): array
    {
        return $r[$team]['rows'][$this->u[$who]->id];
    }

    // ------------------------------------------------------------ akses role

    public function test_only_owner_and_super_admin_can_open_monitoring(): void
    {
        foreach (['owner', 'super'] as $k) {
            $this->actingAs($this->u[$k])->get(route('team-kpi.index'))->assertOk();
            $this->actingAs($this->u[$k])->get(route('team-kpi.settings'))->assertOk();
        }
        foreach (['akuntan', 'ani', 'cahyo', 'mkt', 'ga'] as $k) {
            $this->actingAs($this->u[$k])->get(route('team-kpi.index'))->assertForbidden();
            $this->actingAs($this->u[$k])->post(route('team-kpi.settings.save'), [])->assertForbidden();
        }
        auth()->logout();
        $this->get(route('team-kpi.index'))->assertRedirect('/login');
    }

    public function test_menu_link_only_for_owner_and_super_admin(): void
    {
        $this->actingAs($this->u['owner'])->get(route('rentals.index'))->assertSee('Monitoring Tim');
        $this->actingAs($this->u['akuntan'])->get(route('rentals.index'))->assertDontSee('Monitoring Tim');
        $this->actingAs($this->u['super'])->get('/')->assertRedirect(route('team-kpi.index'));
    }

    public function test_super_admin_does_not_get_other_modules(): void
    {
        $this->actingAs($this->u['super'])->get(route('rentals.index'))->assertForbidden();
        $this->actingAs($this->u['super'])->get(route('customers.index'))->assertForbidden();
        $this->actingAs($this->u['super'])->get(route('journals.index'))->assertForbidden();
    }

    public function test_transaction_links_only_for_roles_allowed_to_open_invoices_and_no_personal_data(): void
    {
        $r = $this->rental('2026-12-05 10:00', 1, 'ani');
        $this->handover($r, 'masuk', 'cahyo', '2026-12-06 10:00', ['_issue' => ['issue_type' => 'rusak', 'issue_verification' => 'belum']]);
        CustomerInteraction::create(['customer_id' => $this->c1->id, 'user_id' => $this->u['ani']->id, 'channel' => 'whatsapp', 'purpose' => 'follow_up', 'note' => 'ISI-RAHASIA', 'interacted_at' => '2026-12-05 10:00']);
        $q = ['from' => '2026-12-01', 'to' => '2026-12-14'];

        $owner = $this->actingAs($this->u['owner'])->get(route('team-kpi.index', $q))->assertOk();
        $owner->assertSee(route('rentals.show', $r), false)->assertSee('Belum diverifikasi');
        $super = $this->actingAs($this->u['super'])->get(route('team-kpi.index', $q))->assertOk();
        $super->assertSee('T-001')->assertDontSee(route('rentals.show', $r), false);
        foreach ([$owner, $super] as $page) {
            $page->assertDontSee('Pelanggan Rahasia')->assertDontSee('081299990001')->assertDontSee('ISI-RAHASIA');
        }
    }

    // ------------------------------------------------------------ hitungan CS

    public function test_cs_attribution_uses_confirmer_not_invoice_creator_and_excludes_cancelled(): void
    {
        $this->rental('2026-12-02 10:00', 1, 'ani', creator: 'bima');
        $this->rental('2026-12-03 10:00', 1, 'ani');
        $this->rental('2026-12-04 10:00', 1, 'ani', status: 'batal');
        $this->rental('2026-12-05 10:00', 1, 'bima');
        $this->rental('2026-12-06 10:00', 1, null, creator: 'ani'); // historis tanpa pelaksana konfirmasi

        $r = $this->report();
        $this->assertSame(2.0, (float) $this->row($r, 'cs', 'ani')['metrics']['bookings']['value']);
        $this->assertSame(1.0, (float) $this->row($r, 'cs', 'bima')['metrics']['bookings']['value']);
        $this->assertSame(3.0, (float) $r['cs']['team']['metrics']['bookings']['value']);
        $this->assertSame(['Booking tanpa pelaksana konfirmasi (historis/impor)', 1, 'rental'], $r['cs']['unattributed'][1]);
        $this->assertSame(1, $r['quality']['Booking terkonfirmasi lalu dibatalkan — dikecualikan']);
    }

    public function test_unique_customers_counted_once_and_team_total_is_distinct(): void
    {
        $i = fn ($c, $u, $at) => CustomerInteraction::create(['customer_id' => $c->id, 'user_id' => $u ? $this->u[$u]->id : null, 'channel' => 'whatsapp', 'purpose' => 'follow_up', 'interacted_at' => $at]);
        $i($this->c1, 'ani', '2026-12-02 10:00');
        $i($this->c1, 'ani', '2026-12-02 10:00'); // duplikat persis
        $i($this->c1, 'ani', '2026-12-03 10:00');
        $i($this->c2, 'ani', '2026-12-03 11:00');
        $i($this->c1, 'bima', '2026-12-04 10:00'); // handoff: pelanggan yang sama ditangani Bima
        $i($this->c2, null, '2026-12-04 10:00');
        $i($this->c2, 'ani', '2026-11-20 10:00'); // di luar rentang

        $r = $this->report();
        $ani = $this->row($r, 'cs', 'ani')['metrics']['customers'];
        $this->assertSame(2.0, (float) $ani['value']);
        $this->assertSame(4, $ani['n']);
        $this->assertSame(1.0, (float) $this->row($r, 'cs', 'bima')['metrics']['customers']['value']);
        $this->assertSame(2.0, (float) $r['cs']['team']['metrics']['customers']['value']); // c1 & c2, bukan 2+1
        $this->assertSame(1, $r['cs']['unattributed'][0][1]);
    }

    public function test_conversion_handoff_duplicates_and_cancelled_leads(): void
    {
        $ok = $this->rental('2026-12-05 10:00', 1, 'bima');
        $cancelled = $this->rental('2026-12-06 10:00', 1, 'bima', status: 'batal');
        $lead = fn (array $a) => CsLead::create($a + ['inbound_at' => '2026-12-03 10:00']);
        // Ani balas pertama, Bima lanjut & konversi
        $lead(['first_response_at' => '2026-12-03 10:05', 'first_response_by' => $this->u['ani']->id, 'handled_by' => $this->u['bima']->id,
            'handoff_from' => $this->u['ani']->id, 'status' => 'terkonversi', 'converted_rental_id' => $ok->id]);
        $lead(['handled_by' => $this->u['ani']->id, 'status' => 'terkonversi', 'converted_rental_id' => $ok->id]); // duplikat
        $lead(['handled_by' => $this->u['bima']->id, 'status' => 'terkonversi', 'converted_rental_id' => $cancelled->id]); // rental batal
        $lead(['handled_by' => $this->u['bima']->id, 'status' => 'gugur']);
        $lead(['handled_by' => $this->u['bima']->id, 'status' => 'dibatalkan']); // data tidak valid

        $r = $this->report();
        $bima = $this->row($r, 'cs', 'bima')['metrics']['conversion'];
        $this->assertSame([1, 3], [$bima['num'], $bima['den']]);
        $this->assertEqualsWithDelta(33.33, $bima['value'], 0.01);
        $this->assertNull($this->row($r, 'cs', 'ani')['metrics']['conversion']['value']); // pembagi 0 -> N/A
        $this->assertSame(1, $this->row($r, 'cs', 'ani')['metrics']['sla']['den']); // SLA milik yang membalas pertama
        $this->assertSame(1, $r['quality']['Prospek duplikat (rental konversi sama) — dikecualikan']);
        $this->assertSame(1, $r['quality']['Prospek dibatalkan (data tidak valid) — dikecualikan']);
    }

    public function test_sla_uses_business_hours(): void
    {
        $svc = app(TeamKpiService::class);
        Setting::put(['kpi.work_start' => '09:00', 'kpi.work_end' => '21:00', 'kpi.work_days' => '1,2,3,4,5,6,7']);
        $this->assertSame(10, $svc->businessMinutes(Carbon::parse('2026-12-12 22:30'), Carbon::parse('2026-12-13 09:10')));
        $this->assertSame(5, $svc->businessMinutes(Carbon::parse('2026-12-12 20:55'), Carbon::parse('2026-12-13 08:00')));
        $this->assertSame(0, $svc->businessMinutes(Carbon::parse('2026-12-12 10:00'), Carbon::parse('2026-12-12 09:00')));
        Setting::put(['kpi.work_days' => '1,2,3,4,5']); // Sabtu 12/12 & Minggu 13/12 libur
        $this->assertSame(10, $svc->businessMinutes(Carbon::parse('2026-12-12 10:00'), Carbon::parse('2026-12-14 09:10')));

        Setting::put(['kpi.work_days' => '1,2,3,4,5,6,7', 'kpi.sla_minutes' => 15]);
        $mk = fn ($in, $out) => CsLead::create(['inbound_at' => $in, 'first_response_at' => $out, 'first_response_by' => $this->u['ani']->id, 'handled_by' => $this->u['ani']->id]);
        $mk('2026-12-12 22:30', '2026-12-13 09:10'); // 10 menit jam kerja -> tepat
        $mk('2026-12-10 10:00', '2026-12-10 10:20'); // 20 menit -> lewat
        CsLead::create(['inbound_at' => '2026-12-10 11:00', 'handled_by' => $this->u['ani']->id]); // belum ada log respons -> tidak dihitung
        $sla = $this->row($this->report(), 'cs', 'ani')['metrics']['sla'];
        $this->assertSame([1, 2], [$sla['num'], $sla['den']]);
    }

    // ------------------------------------------------------------ hitungan Gudang

    public function test_handoff_and_duplicate_handover_count_units_once(): void
    {
        $r = $this->rental('2026-12-08 10:00', 2, 'ani');
        $this->handover($r, 'keluar', 'dewi', '2026-12-08 10:10', ['handoff_from' => $this->u['cahyo']->id]);
        $this->handover($r, 'keluar', 'cahyo', '2026-12-08 10:20'); // dicatat ulang
        $this->handover($r, 'keluar', 'cahyo', '2026-12-08 10:00', ['status' => 'dibatalkan']); // salah input

        $rep = $this->report();
        $this->assertSame(2.0, (float) $this->row($rep, 'gudang', 'dewi')['metrics']['units']['value']);
        $this->assertSame(0.0, (float) $this->row($rep, 'gudang', 'cahyo')['metrics']['units']['value']);
        $this->assertNull($this->row($rep, 'gudang', 'cahyo')['metrics']['ontime']['value']); // tidak ada serah-terima sah -> N/A
        $this->assertSame(2.0, (float) $rep['gudang']['team']['metrics']['units']['value']);
        $this->assertSame(1, $rep['quality']['Serah-terima duplikat (unit sudah tercatat) — dikecualikan']);
        $this->assertSame(1, $rep['quality']['Serah-terima dibatalkan — dikecualikan']);
    }

    public function test_duplicate_of_handover_before_range_is_not_counted(): void
    {
        $r = $this->rental('2026-11-30 10:00', 1, 'ani');
        $this->handover($r, 'keluar', 'dewi', '2026-11-30 10:00');
        $this->handover($r, 'keluar', 'cahyo', '2026-12-01 09:00'); // pencatatan ulang di dalam rentang
        $this->assertSame(0.0, (float) $this->report()['gudang']['team']['metrics']['units']['value']);
    }

    public function test_partial_return_counts_each_unit_once_and_each_handover_for_timeliness(): void
    {
        $r = $this->rental('2026-12-10 09:00', 3, 'ani'); // jatuh tempo 11/12 09:00
        $ids = $r->items()->orderBy('id')->pluck('id');
        $this->handover($r, 'masuk', 'cahyo', '2026-12-11 09:00', [], $ids->take(2)->all());
        $this->handover($r, 'masuk', 'dewi', '2026-12-11 16:00', ['delay_reason' => 'pelanggan'], $ids->slice(2)->all());
        $this->handover($r, 'masuk', 'dewi', '2026-12-11 17:00', [], $ids->all()); // catat ulang semua -> duplikat

        $rep = $this->report();
        $this->assertSame(2.0, (float) $this->row($rep, 'gudang', 'cahyo')['metrics']['units']['value']);
        $this->assertSame(1.0, (float) $this->row($rep, 'gudang', 'dewi')['metrics']['units']['value']);
        $this->assertSame(3.0, (float) $rep['gudang']['team']['metrics']['units']['value']);
        // keterlambatan karena pelanggan tidak masuk pembagi petugas
        $this->assertSame(0, $this->row($rep, 'gudang', 'dewi')['metrics']['ontime']['den']);
    }

    public function test_lateness_is_not_blamed_without_verification(): void
    {
        $a = $this->rental('2026-12-02 09:00', 1, 'ani');
        $b = $this->rental('2026-12-03 09:00', 1, 'ani');
        $c = $this->rental('2026-12-04 09:00', 1, 'ani');
        $this->handover($a, 'keluar', 'cahyo', '2026-12-02 09:20'); // dalam toleransi 30 menit
        $this->handover($b, 'keluar', 'cahyo', '2026-12-03 11:00'); // telat, belum diverifikasi
        $this->handover($c, 'keluar', 'cahyo', '2026-12-04 11:00', ['delay_reason' => 'internal']);

        $m = $this->row($this->report(), 'gudang', 'cahyo')['metrics']['ontime'];
        $this->assertSame([1, 2, 1], [$m['num'], $m['den'], $m['pending']]);
    }

    public function test_cancelled_rental_handover_and_checklist_na(): void
    {
        $x = $this->rental('2026-12-02 09:00', 2, 'ani', status: 'batal');
        $this->handover($x, 'keluar', 'cahyo', '2026-12-02 09:00');
        $y = $this->rental('2026-12-03 09:00', 1, 'ani');
        $this->handover($y, 'keluar', 'cahyo', '2026-12-03 09:00', ['checklist_total' => null, 'checklist_done' => null]);

        $row = $this->row($this->report(), 'gudang', 'cahyo')['metrics'];
        $this->assertSame(1.0, (float) $row['units']['value']);
        $this->assertNull($row['checklist']['value']); // tidak ada checklist tercatat -> N/A, bukan 0
        $this->assertSame(0, $row['checklist']['den']);
    }

    public function test_damage_and_discrepancy_reported_separately_without_affecting_score(): void
    {
        $r = $this->rental('2026-12-02 09:00', 1, 'ani');
        $this->handover($r, 'masuk', 'cahyo', '2026-12-03 09:00', ['_issue' => ['issue_type' => 'hilang', 'issue_verification' => 'belum']]);
        $rep = $this->report();
        $this->assertCount(1, $rep['issues']);
        $this->assertSame('belum', $rep['issues'][0]->verification);
        $row = $this->row($rep, 'gudang', 'cahyo')['metrics'];
        $this->assertSame(1.0, (float) $row['units']['value']);
        $this->assertSame(100.0, (float) $row['checklist']['value']);
    }

    // ------------------------------------------------------------ data belum lengkap & skor

    public function test_missing_sources_are_na_not_zero_and_no_total_score(): void
    {
        $rep = $this->report();
        foreach (['customers', 'bookings', 'conversion', 'sla'] as $k) {
            $this->assertNull($rep['cs']['team']['metrics'][$k]['value'], $k);
        }
        $this->assertNull($rep['gudang']['team']['metrics']['units']['value']);
        $this->assertNull($rep['cs']['team']['total']);
        $this->assertNotEmpty($rep['cs']['team']['missing']);
    }

    public function test_historical_without_pic_goes_to_unattributed(): void
    {
        $r = $this->rental('2026-12-02 09:00', 2, null, status: 'selesai');
        $r->update(['picked_up_at' => '2026-12-02 09:00', 'returned_at' => '2026-12-03 09:00']);
        $imp = $this->rental('2026-12-04 09:00', 1, 'ani');
        $this->handover($imp, 'keluar', null, '2026-12-04 09:00', ['source' => 'impor']);

        $u = collect($this->report()['gudang']['unattributed'])->keyBy(0);
        $this->assertSame(1, $u['Serah-terima tercatat tanpa pelaksana'][1]);
        $this->assertSame(1, $u['Pengambilan historis tanpa catatan serah-terima'][1]);
        $this->assertSame('rental · 2 unit', $u['Pengambilan historis tanpa catatan serah-terima'][2]);
        $this->assertSame(1, $u['Pengembalian historis tanpa catatan serah-terima'][1]);
    }

    public function test_total_score_requires_targets_and_minimum_sample_and_follows_weights(): void
    {
        foreach (['units' => 30, 'ontime' => 90, 'checklist' => 100] as $m => $v) {
            KpiTarget::create(['team' => 'gudang', 'metric' => $m, 'value' => $v]);
        }
        Setting::put(['kpi.min_sample' => 5]);
        foreach (range(1, 4) as $d) {
            $this->handover($this->rental("2026-12-0{$d} 09:00", 1, 'ani'), 'keluar', 'cahyo', "2026-12-0{$d} 09:00");
        }
        $row = $this->row($this->report(), 'gudang', 'cahyo');
        $this->assertNull($row['total']); // sampel 4 < 5
        $this->assertStringContainsString('sampel 4 < 5', implode(';', $row['missing']));

        $this->handover($this->rental('2026-12-05 09:00', 1, 'ani'), 'keluar', 'cahyo', '2026-12-05 09:00', ['checklist_done' => 5]);
        // 14 hari: target unit = 30 × 14/30 = 14. Aktual 5 -> 35,71. Tepat 5/5 -> 100. Checklist lengkap 4/5 = 80% -> 80.
        $row = $this->row($this->report(), 'gudang', 'cahyo');
        $this->assertSame(14.0, $row['metrics']['units']['target']);
        $this->assertEqualsWithDelta(0.4 * 35.714 + 0.3 * 100 + 0.3 * 80, $row['total'], 0.01);

        Setting::put(['kpi.weight.gudang.volume' => 20, 'kpi.weight.gudang.ontime' => 40, 'kpi.weight.gudang.checklist' => 40]);
        $this->assertEqualsWithDelta(0.2 * 35.714 + 0.4 * 100 + 0.4 * 80, $this->row($this->report(), 'gudang', 'cahyo')['total'], 0.01);
    }

    public function test_settings_validation_requires_weights_summing_to_100(): void
    {
        $payload = ['sla_minutes' => 15, 'min_sample' => 5, 'ontime_tolerance' => 30, 'work_start' => '09:00', 'work_end' => '21:00', 'work_days' => [1, 2, 3, 4, 5, 6, 7],
            'weights' => ['cs' => ['volume' => 40, 'sla' => 30, 'conversion' => 30], 'gudang' => ['volume' => 50, 'ontime' => 30, 'checklist' => 30]],
            'targets' => ['cs' => ['customers' => 30, 'bookings' => '', 'sla' => 80, 'conversion' => 35], 'gudang' => ['units' => 40, 'ontime' => 90, 'checklist' => 95]]];
        $this->actingAs($this->u['owner'])->post(route('team-kpi.settings.save'), $payload)->assertSessionHasErrors('weights.gudang');

        $payload['weights']['gudang']['volume'] = 40;
        $this->actingAs($this->u['super'])->post(route('team-kpi.settings.save'), $payload)->assertRedirect(route('team-kpi.settings'));
        $this->assertSame(40.0, app(TeamKpiService::class)->settings()['weights']['gudang']['volume']);
        $this->assertSame(30.0, KpiTarget::where(['team' => 'cs', 'metric' => 'customers'])->value('value'));
        $this->assertNull(KpiTarget::where(['team' => 'cs', 'metric' => 'bookings'])->first()); // kosong = belum diatur
    }

    public function test_filter_by_staff_and_trend(): void
    {
        $this->handover($this->rental('2026-12-02 09:00', 1, 'ani'), 'keluar', 'cahyo', '2026-12-02 09:00');
        $this->handover($this->rental('2026-12-09 09:00', 2, 'bima'), 'keluar', 'dewi', '2026-12-09 09:00');

        $rep = $this->report($this->u['dewi']->id);
        $this->assertSame([$this->u['dewi']->id], $rep['gudang']['rows']->keys()->all());

        $trend = app(TeamKpiService::class)->trend(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-14'), $this->u['dewi']->id);
        $this->assertSame(['01/12–06/12', '07/12–13/12', '14/12–14/12'], array_column($trend, 'label'));
        $this->assertSame([0.0, 2.0, 0.0], array_map(fn ($b) => (float) $b['gudang']['units']['value'], $trend));

        $this->actingAs($this->u['owner'])->get(route('team-kpi.index', ['from' => '2026-12-01', 'to' => '2026-12-14', 'user_id' => $this->u['dewi']->id]))
            ->assertOk()->assertSee('Uji dewi')->assertSee('01/12–06/12');
    }
}
