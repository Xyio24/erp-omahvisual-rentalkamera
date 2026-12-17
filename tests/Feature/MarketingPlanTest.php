<?php

namespace Tests\Feature;

use App\Models\BriefingAction;
use App\Models\Competitor;
use App\Models\Customer;
use App\Models\Investor;
use App\Models\KpiEntry;
use App\Models\KpiMetric;
use App\Models\PlanTask;
use App\Models\Rental;
use App\Models\RentalItem;
use App\Models\RentalPackage;
use App\Models\RentalUnit;
use App\Models\Setting;
use App\Models\User;
use App\Services\MarketingPlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MarketingPlanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::first()); // owner
        Carbon::setTestNow('2026-12-23 10:00:00'); // minggu 2
    }

    private function user(string $role): User
    {
        return User::forceCreate(['name' => ucfirst($role), 'email' => $role.'@test.local', 'password' => bcrypt('x'), 'role' => $role]);
    }

    private function svc(): MarketingPlanService
    {
        return app(MarketingPlanService::class);
    }

    public function test_target_path_and_status_rules(): void
    {
        $svc = $this->svc();
        $omzet = KpiMetric::create(['code' => 'o', 'name' => 'Omzet', 'unit' => 'rupiah', 'direction' => 'higher', 'target_mode' => 'pct_change', 'target_value' => 15]);
        $this->assertNull($svc->weekTarget($omzet, 1));
        $this->assertSame('abu', $svc->status($omzet, 1000000, 1), 'tanpa baseline = abu-abu');

        $omzet->update(['baseline' => 10000000]);
        $this->assertEqualsWithDelta(11500000, $omzet->finalTarget(), 0.01);
        $this->assertEqualsWithDelta(10000000 + 1500000 * 2 / 13, $svc->weekTarget($omzet, 2), 0.01);
        $this->assertSame('hijau', $svc->status($omzet, 10300000, 2));
        $this->assertSame('kuning', $svc->status($omzet, 8500000, 2));
        $this->assertSame('merah', $svc->status($omzet, 7000000, 2));
        $this->assertSame('abu', $svc->status($omzet, null, 2));

        $repeat = KpiMetric::create(['code' => 'r', 'name' => 'Repeat', 'unit' => 'persen', 'target_mode' => 'pts_change', 'target_value' => 5, 'baseline' => 20]);
        $this->assertEqualsWithDelta(25, $repeat->finalTarget(), 0.01);
        $this->assertSame('+0,0 poin', str_replace('.', ',', $svc->gap($repeat, 25, 13)));

        $chat = KpiMetric::create(['code' => 'c', 'name' => 'Chat', 'unit' => 'persen', 'target_mode' => 'absolute', 'target_value' => 90]);
        $this->assertSame('hijau', $svc->status($chat, 91, 1));
        $this->assertSame('kuning', $svc->status($chat, 75, 1));

        $double = KpiMetric::create(['code' => 'd', 'name' => 'Double', 'direction' => 'lower', 'target_mode' => 'absolute', 'target_value' => 0]);
        $this->assertSame('hijau', $svc->status($double, 0, 3));
        $this->assertSame('merah', $svc->status($double, 1, 3));

        $batal = KpiMetric::create(['code' => 'b', 'name' => 'Batal', 'unit' => 'persen', 'direction' => 'lower', 'target_mode' => 'keep_baseline', 'baseline' => 10]);
        $this->assertSame('hijau', $svc->status($batal, 9, 3));
        $this->assertSame('kuning', $svc->status($batal, 11.5, 3));
        $this->assertSame('merah', $svc->status($batal, 15, 3));
    }

    public function test_defaults_load_once_and_pages_render(): void
    {
        $this->post(route('marketing.scorecard.defaults'))->assertRedirect();
        $this->post(route('marketing.scorecard.defaults'));
        $this->assertSame(9, KpiMetric::count());
        $this->assertSame(0, KpiMetric::whereNotNull('baseline')->count(), 'baseline tidak diisi asumsi');

        $this->post(route('marketing.competitors.defaults'));
        $this->post(route('marketing.plan.defaults'));
        $this->assertSame(6, Competitor::count());
        $this->assertSame(12, PlanTask::count());
        $this->assertSame('2026-12-21', PlanTask::where('week_no', 1)->first()->due_date->toDateString());

        $this->get(route('marketing.scorecard'))->assertOk()->assertSee('Minggu 2')->assertSee('Belum ada baseline')->assertSee('Abu-abu');
        $this->get(route('marketing.competitors.index'))->assertOk()->assertSee('Swandudes');
        $this->get(route('marketing.plan'))->assertOk()->assertSee('Baseline + benchmark');
        $this->get(route('marketing.packages.index'))->assertOk();
        $this->get(route('marketing.packages.create'))->assertOk();
        $this->get(route('marketing.briefings.index'))->assertOk();
        $this->get(route('marketing.briefings.create'))->assertOk();
        $this->get(route('marketing.kpi.edit', KpiMetric::first()))->assertOk();
    }

    public function test_scorecard_entry_saved_and_status_shown(): void
    {
        $this->svc()->loadDefaultMetrics();
        $chat = KpiMetric::where('code', 'respons_chat')->first();
        $kasir = $this->user('kasir');

        $this->actingAs($kasir)->post(route('marketing.scorecard.save', 2), ['rows' => [
            $chat->id => ['actual' => 70, 'action' => 'Jadwal jaga chat', 'action_due' => '2026-12-28'],
        ]])->assertRedirect(route('marketing.scorecard', ['week' => 2]));

        $entry = KpiEntry::first();
        $this->assertSame('2026-12-22', $entry->week_start->toDateString());
        $this->assertEquals(70, (float) $entry->actual);
        $this->assertSame($kasir->id, $entry->user_id);
        $row = $this->svc()->scorecard(2)->firstWhere('metric.code', 'respons_chat');
        $this->assertSame('merah', $row->status);

        // kasir boleh isi scorecard tapi tidak boleh ke paket/benchmark atau mengubah definisi metrik
        $this->get(route('marketing.packages.index'))->assertForbidden();
        $this->get(route('marketing.competitors.index'))->assertForbidden();
        $this->get(route('marketing.kpi.edit', $chat))->assertForbidden();
    }

    public function test_only_accountant_can_enable_auto_metrics(): void
    {
        $this->actingAs($this->user('marketing'))->put(route('marketing.scorecard.settings'), [
            'plan90_start' => '2026-12-15', 'plan90_weeks' => 13, 'kpi_auto_enabled' => 1,
        ])->assertRedirect();
        $this->assertFalse($this->svc()->autoEnabled());

        $this->actingAs($this->user('akuntan'))->put(route('marketing.scorecard.settings'), [
            'plan90_start' => '2026-12-15', 'plan90_weeks' => 13, 'kpi_auto_enabled' => 1,
        ]);
        $this->assertTrue($this->svc()->autoEnabled());
    }

    public function test_auto_values_from_rentals(): void
    {
        $c1 = Customer::create(['name' => 'A']);
        $c2 = Customer::create(['name' => 'B']);
        $unit = RentalUnit::create(['name' => 'Sony A6400', 'price_24h' => 150000]);
        $n = 0;
        $make = function (Customer $c, string $pickup, string $status, float $subtotal = 150000, float $discount = 0, ?string $returned = null) use (&$n, $unit) {
            $p = Carbon::parse($pickup);
            $r = Rental::create(['number' => 'T'.(++$n), 'customer_id' => $c->id, 'pickup_at' => $p, 'due_at' => $p->copy()->addDay(),
                'status' => $status, 'subtotal' => $subtotal, 'discount' => $discount, 'total' => $subtotal - $discount,
                'returned_at' => $returned ? Carbon::parse($returned) : null]);
            RentalItem::create(['rental_id' => $r->id, 'rental_unit_id' => $unit->id, 'unit_price' => $subtotal, 'quantity' => 1, 'subtotal' => $subtotal]);

            return $r;
        };
        // minggu 2 = 22–28 Des 2026
        $make($c1, '2026-11-20 09:00', 'selesai', 150000, 0, '2026-11-21 09:00');
        $make($c1, '2026-12-22 09:00', 'selesai', 150000, 10000, '2026-12-23 09:00');
        $make($c2, '2026-12-22 15:00', 'selesai', 200000, 0, '2026-12-23 15:00'); // bertumpuk dengan sewa c1 di unit sama
        $make($c2, '2026-12-26 09:00', 'batal');

        $v = $this->svc()->autoValues(Carbon::parse('2026-12-22'));
        $this->assertEquals(340000, $v['omzet_bersih']);
        $this->assertEquals(2, $v['booking_selesai']);
        $this->assertEquals(33.3, $v['rasio_batal']);
        $this->assertEquals(50.0, $v['repeat']); // c1 dua kali, c2 sekali
        $this->assertEquals(1, $v['double_booking']);

        // nonaktif = scorecard tidak memakai angka sistem
        $this->svc()->loadDefaultMetrics();
        $this->assertNull($this->svc()->scorecard(2)->firstWhere('metric.code', 'omzet_bersih')->actual);
        Setting::put(['kpi_auto_enabled' => '1']);
        $this->assertEquals(340000, $this->svc()->scorecard(2)->firstWhere('metric.code', 'omzet_bersih')->actual);
    }

    public function test_package_economics_with_investor_unit_and_take_rate(): void
    {
        $inv = Investor::create(['name' => 'Investor X', 'share_percent' => 40]);
        $cam = RentalUnit::create(['name' => 'Sony A6400', 'price_24h' => 150000, 'owner_type' => 'investor', 'investor_id' => $inv->id]);
        $lens = RentalUnit::create(['name' => 'Lensa 35mm', 'price_24h' => 50000]);

        $this->post(route('marketing.packages.store'), [
            'name' => 'Paket Wisuda', 'purpose' => 'wisuda', 'price_24h' => 180000, 'consumable_cost' => 5000, 'payment_fee_percent' => 1,
            'status' => 'uji', 'items' => [
                ['rental_unit_id' => $cam->id, 'quantity' => 1], ['rental_unit_id' => $lens->id, 'quantity' => 1],
                ['item_name' => 'Reflektor', 'item_value' => 0, 'quantity' => 1], ['rental_unit_id' => '', 'item_name' => ''],
            ],
        ])->assertRedirect();
        $p = RentalPackage::first();
        $this->assertCount(3, $p->items);

        $this->post(route('marketing.packages.logs.store', $p), ['date' => '2026-12-22', 'offered' => 10, 'taken' => 3])->assertRedirect();
        $this->post(route('marketing.packages.logs.store', $p), ['date' => '2026-12-22', 'offered' => 1, 'taken' => 2])->assertSessionHasErrors('taken');

        $e = $p->fresh()->economics();
        $this->assertEquals(200000, $e['normal']);
        $this->assertEquals(10.0, $e['discount_percent']);
        $this->assertEquals(54000, $e['investor']); // 180.000 × 150/200 × 40%
        $this->assertEquals(1800, $e['fee']);
        $this->assertEquals(119200, $e['margin']);
        $this->assertEquals(30.0, $e['take_rate']);
        $this->get(route('marketing.packages.show', $p))->assertOk()->assertSee('Investor 40');
    }

    public function test_briefing_with_actions_and_toggle(): void
    {
        $this->post(route('marketing.briefings.store'), [
            'meeting_date' => '2026-12-21', 'leader' => 'Admin keuangan', 'decisions' => 'ACC jadwal jaga chat',
            'actions' => [['action' => 'Buat 10 template balasan', 'owner' => 'Admin / CS', 'due_date' => '2026-12-28'], ['action' => '']],
        ])->assertRedirect();
        $action = BriefingAction::first();
        $this->assertSame(1, BriefingAction::count());
        $this->get(route('marketing.plan'))->assertSee('Buat 10 template balasan');
        $this->post(route('marketing.briefings.actions.toggle', $action));
        $this->assertTrue($action->fresh()->is_done);
    }
}
