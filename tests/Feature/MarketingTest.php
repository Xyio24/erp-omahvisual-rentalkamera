<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Campaign;
use App\Models\Content;
use App\Models\Customer;
use App\Models\HamperProgram;
use App\Models\Promo;
use App\Models\Rental;
use App\Models\RentalUnit;
use App\Models\User;
use App\Services\CustomerAnalytics;
use App\Services\LedgerService;
use App\Services\MarketingService;
use App\Services\RentalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MarketingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::first());
        Carbon::setTestNow('2026-12-15 10:00:00');
    }

    /** Buat sewa yang sudah diambil (status disewa) senilai $days x 100.000. */
    private function rent(Customer $c, string $pickup, int $days = 1, array $extra = []): Rental
    {
        $svc = app(RentalService::class);
        $p = Carbon::parse($pickup);
        // unit baru tiap sewa supaya tidak bentrok jadwal
        $unit = RentalUnit::create(['name' => 'Sony A6400 #'.uniqid(), 'price_24h' => 100000]);
        $r = $svc->save($extra + ['customer_id' => $c->id, 'pickup_at' => $p, 'due_at' => $p->copy()->addDays($days), 'discount' => 0],
            [['rental_unit_id' => $unit->id, 'rate_type' => '24h', 'quantity' => $days]]);
        $svc->pickup($r, $p);

        return $r->fresh();
    }

    public function test_rfm_segments_and_loyalty_tier(): void
    {
        $vip = Customer::create(['name' => 'VIP', 'phone' => '0811']);
        for ($i = 0; $i < 8; $i++) {
            $this->rent($vip, '2026-'.str_pad((string) (4 + $i), 2, '0', STR_PAD_LEFT).'-01 09:00');
        }
        $this->rent($vip, '2026-12-01 09:00');
        $new = Customer::create(['name' => 'Baru', 'phone' => '0812']);
        $this->rent($new, '2026-12-05 09:00');
        $old = Customer::create(['name' => 'Lama', 'phone' => '0813']);
        $this->rent($old, '2026-01-05 09:00');
        $risk = Customer::create(['name' => 'Risiko', 'phone' => '0814']);
        foreach (['2026-06-01', '2026-06-10', '2026-07-01'] as $d) {
            $this->rent($risk, $d.' 09:00');
        }
        $prospect = Customer::create(['name' => 'Prospek', 'phone' => '0815']);

        $a = app(CustomerAnalytics::class);
        $all = $a->all()->keyBy('id');
        $this->assertSame('vip', $all[$vip->id]->segment_key);
        $this->assertSame('new', $all[$new->id]->segment_key);
        $this->assertSame('lost', $all[$old->id]->segment_key);
        $this->assertSame('at_risk', $all[$risk->id]->segment_key);
        $this->assertSame('prospect', $all[$prospect->id]->segment_key);

        // Tier: 9 sewa -> Silver (min 6 sewa), Bronze butuh 3 sewa
        $this->assertSame('Silver', $all[$vip->id]->tier?->name);
        $this->assertSame('Bronze', $all[$risk->id]->tier?->name);
        $this->assertNull($all[$new->id]->tier);

        // Pencarian customer di form sewa membawa tier & saran diskon
        $res = $this->getJson(route('api.customers.search', ['q' => 'VIP']))->assertOk()->json();
        $this->assertSame('Silver', $res[0]['tier']);
        $this->assertEquals(5, $res[0]['tier_discount']);
    }

    public function test_promo_code_reduces_invoice_and_is_validated(): void
    {
        $customer = Customer::create(['name' => 'Andi', 'phone' => '0812']);
        Promo::create(['code' => 'wisuda10', 'name' => 'Wisuda', 'type' => 'percent', 'value' => 10, 'max_discount' => 25000, 'quota' => 1,
            'start_date' => '2026-12-01', 'end_date' => '2026-12-31']);

        // 3 hari = 300.000, promo 10% = 30.000 tapi maks 25.000, plus diskon manual 5.000
        $r = $this->rent($customer, '2026-12-10 09:00', 3, ['promo_code' => 'WISUDA10', 'discount' => 5000]);
        $this->assertSame(25000.0, (float) $r->promo_discount);
        $this->assertSame(30000.0, (float) $r->discount);
        $this->assertSame(270000.0, (float) $r->total);
        // Diskon masuk ke akun Diskon Sewa saat alat diambil
        $this->assertSame(30000.0, app(LedgerService::class)->balance(Account::byCode('41100'), null, '2026-12-31'));

        // Kuota habis
        try {
            $this->rent($customer, '2026-12-20 09:00', 1, ['promo_code' => 'WISUDA10']);
            $this->fail('Kuota promo seharusnya habis');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Kuota', $e->errors()['promo_code'][0]);
        }

        // Cek promo lewat API
        Promo::create(['code' => 'MIN500', 'name' => 'Min', 'type' => 'nominal', 'value' => 50000, 'min_total' => 500000]);
        $this->getJson(route('api.promos.check', ['code' => 'min500', 'subtotal' => 100000]))->assertJson(['ok' => false]);
        $this->getJson(route('api.promos.check', ['code' => 'min500', 'subtotal' => 600000]))->assertJson(['ok' => true, 'discount' => 50000]);
    }

    public function test_hampers_candidates_follow_criteria(): void
    {
        $loyal = Customer::create(['name' => 'Loyal', 'phone' => '0811', 'address' => 'Jl. Mawar']);
        $few = Customer::create(['name' => 'Sedikit', 'phone' => '0812']);
        $banned = Customer::create(['name' => 'Blacklist', 'phone' => '0813', 'is_blacklisted' => true]);
        foreach (['2026-09-01', '2026-10-01', '2026-11-01'] as $d) {
            $this->rent($loyal, $d.' 09:00');
            $this->rent($banned, $d.' 12:00');
        }
        $this->rent($few, '2026-11-05 09:00');
        $this->rent($few, '2025-06-01 09:00'); // di luar periode

        $program = HamperProgram::create(['name' => 'Akhir Tahun', 'min_rentals' => 2, 'count_from' => '2026-01-01', 'count_to' => '2026-12-31', 'budget_per_package' => 150000]);
        $svc = app(MarketingService::class);
        $this->assertSame(['Loyal'], $svc->hamperCandidates($program)->pluck('name')->all());
        $this->assertSame(1, $svc->generateRecipients($program));
        $this->assertSame(0, $svc->generateRecipients($program)); // tidak dobel

        $this->post(route('marketing.hampers.recipients.store', $program), ['customer_id' => $few->id])->assertRedirect();
        $ids = $program->recipients()->pluck('id')->all();
        $this->post(route('marketing.hampers.recipients.status', $program), ['ids' => $ids, 'status' => 'dikirim'])->assertRedirect();
        $summary = $svc->hamperSummary($program->fresh());
        $this->assertSame(2, $summary['sent']);
        $this->assertSame(300000.0, $summary['planned_budget']);
    }

    public function test_marketing_cost_is_journaled_to_ad_or_marketing_account(): void
    {
        $campaign = Campaign::create(['name' => 'IG Ads Wisuda', 'channel' => 'instagram_ads', 'start_date' => '2026-12-01', 'budget' => 1000000]);
        $cash = Account::byCode('11100');
        $this->post(route('marketing.costs.store'), ['date' => '2026-12-02', 'amount' => 400000, 'marketing_type' => 'iklan',
            'payment_account_id' => $cash->id, 'description' => 'Boost reels', 'campaign_id' => $campaign->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('marketing.costs.store'), ['date' => '2026-12-03', 'amount' => 250000, 'marketing_type' => 'hampers',
            'payment_account_id' => $cash->id, 'description' => 'Isi hampers'])->assertRedirect()->assertSessionHasNoErrors();

        $ledger = app(LedgerService::class);
        $this->assertSame(400000.0, $ledger->balance(Account::byCode('54000'), null, '2026-12-31'));
        $this->assertSame(250000.0, $ledger->balance(Account::byCode('55000'), null, '2026-12-31'));
        $this->assertSame(-650000.0, $ledger->balance($cash, null, '2026-12-31'));

        // ROI kampanye: 2 customer dari kampanye, omzet 300.000 + 200.000
        $c1 = Customer::create(['name' => 'A', 'phone' => '1', 'campaign_id' => $campaign->id]);
        $c2 = Customer::create(['name' => 'B', 'phone' => '2', 'campaign_id' => $campaign->id]);
        $this->rent($c1, '2026-12-05 09:00', 3);
        $this->rent($c2, '2026-12-06 09:00', 2);
        $s = app(MarketingService::class)->campaignStats($campaign);
        $this->assertSame(500000.0, $s['revenue']);
        $this->assertSame(200000.0, $s['cac']);
        $this->assertEqualsWithDelta(25.0, $s['roi'], 0.001);
    }

    public function test_marketing_pages_render_and_role_access(): void
    {
        $customer = Customer::create(['name' => 'Andi', 'phone' => '081234', 'birth_date' => '2000-12-18']);
        $this->rent($customer, '2026-12-10 09:00');
        $campaign = Campaign::create(['name' => 'Endorse', 'channel' => 'endorse', 'start_date' => '2026-12-01']);
        $promo = Promo::create(['code' => 'HEMAT', 'name' => 'Hemat', 'type' => 'nominal', 'value' => 10000, 'campaign_id' => $campaign->id]);
        $program = HamperProgram::create(['name' => 'Akhir Tahun', 'min_rentals' => 1]);
        $content = Content::create(['title' => 'Tips', 'platform' => 'instagram', 'format' => 'reels', 'planned_at' => '2026-12-16', 'status' => 'terbit', 'reach' => 1000, 'likes' => 50]);

        $marketing = User::create(['name' => 'Mkt', 'email' => 'mkt@x.test', 'password' => 'secret123', 'role' => 'marketing']);
        $this->actingAs($marketing);
        $this->get('/')->assertRedirect(route('marketing.dashboard'));
        foreach ([
            route('marketing.dashboard'), route('marketing.crm'), route('marketing.crm', ['segment' => 'new']), route('marketing.loyalty.index'),
            route('marketing.campaigns.index'), route('marketing.campaigns.create'), route('marketing.campaigns.show', $campaign),
            route('marketing.promos.index'), route('marketing.promos.create'), route('marketing.promos.edit', $promo),
            route('marketing.costs.index'), route('marketing.costs.create'),
            route('marketing.hampers.index'), route('marketing.hampers.create'), route('marketing.hampers.show', $program),
            route('marketing.contents.index'), route('marketing.contents.create'), route('marketing.contents.edit', $content),
            route('marketing.contents.performance'), route('reminders.index'), route('reminders.index', ['days' => 30]),
            route('customers.index'), route('customers.show', $customer), route('customers.edit', $customer),
        ] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get(route('marketing.crm', ['export' => 1]))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->get(route('reminders.index'))->assertSee('Andi'); // ulang tahun 18 Des

        // Marketing tidak boleh membuka akuntansi & kasir
        $this->get(route('journals.index'))->assertForbidden();
        $this->get(route('rentals.index'))->assertForbidden();

        // Kasir boleh CRM customer & pengingat, tapi tidak menu marketing
        $kasir = User::create(['name' => 'Kasir', 'email' => 'k@x.test', 'password' => 'secret123', 'role' => 'kasir']);
        $this->actingAs($kasir);
        $this->get(route('reminders.index'))->assertOk();
        $this->post(route('customers.interactions.store', $customer), ['channel' => 'whatsapp', 'purpose' => 'review', 'follow_up_date' => '2026-12-20'])->assertRedirect();
        $this->assertSame(1, $customer->interactions()->count());
        $this->assertSame(1, $customer->reminders()->count());
        $this->get(route('marketing.dashboard'))->assertForbidden();
    }

    public function test_loyalty_points_earn_redeem_and_refund(): void
    {
        $svc = app(RentalService::class);
        $points = app(\App\Services\LoyaltyPointService::class);
        $customer = Customer::create(['name' => 'Rina', 'phone' => '0819']);

        // 2x sewa 3 hari @100.000 -> masing-masing 30 poin (1 poin / Rp10.000), denda tidak dihitung
        foreach (['2026-12-01 09:00', '2026-12-05 09:00'] as $d) {
            $r = $this->rent($customer, $d, 3);
            $svc->returnItems($r->fresh('items.unit'), Carbon::parse($d)->addDays(3)->addHours(2)->toDateTimeString(), 20000, 0, []);
        }
        $this->assertSame(60, $points->balance($customer));
        // Selesai sekali lagi tidak menggandakan poin
        $points->earn($r->fresh());
        $this->assertSame(60, $points->balance($customer));

        // Tukar 60 poin = Rp6.000 di booking baru (subtotal 200.000)
        $unit = RentalUnit::create(['name' => 'Lensa', 'price_24h' => 100000]);
        $booking = $svc->save(['customer_id' => $customer->id, 'pickup_at' => '2026-12-20 09:00', 'due_at' => '2026-12-22 09:00', 'discount' => 0, 'points_redeemed' => 60],
            [['rental_unit_id' => $unit->id, 'rate_type' => '24h', 'quantity' => 2]]);
        $this->assertSame(6000.0, (float) $booking->points_discount);
        $this->assertSame(194000.0, (float) $booking->total);
        $this->assertSame(0, $points->balance($customer));

        // Edit booking: poin yang sudah dipakai invoice ini tetap bisa dipakai lagi (tidak dobel potong)
        $booking = $svc->save(['customer_id' => $customer->id, 'pickup_at' => '2026-12-20 09:00', 'due_at' => '2026-12-22 09:00', 'discount' => 0, 'points_redeemed' => 50],
            [['rental_unit_id' => $unit->id, 'rate_type' => '24h', 'quantity' => 2]], $booking);
        $this->assertSame(10, $points->balance($customer));

        // Poin kurang / di bawah minimal
        $unit2 = RentalUnit::create(['name' => 'Tripod', 'price_24h' => 100000]);
        try {
            $svc->save(['customer_id' => $customer->id, 'pickup_at' => '2026-12-20 09:00', 'due_at' => '2026-12-21 09:00', 'discount' => 0, 'points_redeemed' => 10],
                [['rental_unit_id' => $unit2->id, 'rate_type' => '24h', 'quantity' => 1]]);
            $this->fail('Seharusnya ditolak karena di bawah minimal tukar');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Minimal', $e->errors()['points_redeemed'][0]);
        }

        // Booking batal -> poin kembali
        $svc->cancel($booking, 'refund', null, '2026-12-16 10:00');
        $this->assertSame(60, $points->balance($customer));

        // Penyesuaian manual oleh marketing & program dinonaktifkan
        $this->post(route('marketing.points.adjust', $customer), ['points' => -20, 'note' => 'koreksi'])->assertRedirect();
        $this->assertSame(40, $points->balance($customer));
        $this->put(route('marketing.points.settings'), ['earn_per' => 10000, 'value' => 100, 'min_redeem' => 50, 'max_percent' => 50])->assertRedirect();
        $r3 = $this->rent($customer, '2026-12-10 09:00', 1);
        $svc->returnItems($r3->fresh('items.unit'), '2026-12-11 09:00', 0, 0, []);
        $this->assertSame(40, $points->balance($customer));
        $this->get(route('customers.show', $customer))->assertOk()->assertSee('Riwayat poin');
        $this->get(route('marketing.loyalty.index'))->assertOk()->assertSee('Aturan poin');
    }
}
