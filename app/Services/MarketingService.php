<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Campaign;
use App\Models\Content;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\HamperProgram;
use App\Models\HamperRecipient;
use App\Models\Rental;
use App\Models\Reminder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MarketingService
{
    public function __construct(private ExpenseService $expenses, private CustomerAnalytics $analytics) {}

    // ================= Biaya marketing =================

    /** Akun beban sesuai jenis biaya: iklan -> 54000 Beban Iklan, lainnya -> 55000 Beban Pemasaran. */
    public static function accountFor(string $type): Account
    {
        $code = $type === 'iklan' ? config('erp.marketing.ad_account') : config('erp.marketing.marketing_account');

        return Account::byCode($code);
    }

    /** Catat biaya marketing: tersimpan di Pengeluaran + jurnal otomatis Dr Beban Iklan/Pemasaran, Kr Kas/Bank. */
    public function saveCost(array $data, ?UploadedFile $receipt = null, ?Expense $expense = null): Expense
    {
        $data['expense_account_id'] = static::accountFor($data['marketing_type'])->id;

        return $this->expenses->save($data, $receipt, $expense);
    }

    // ================= Hampers =================

    /** Customer yang memenuhi kriteria program hampers (belum termasuk yang sudah ada di daftar). */
    public function hamperCandidates(HamperProgram $program): Collection
    {
        $existing = $program->recipients()->pluck('customer_id')->all();
        $inPeriod = CustomerAnalytics::aggregateQuery($program->count_from, $program->count_to)->get()->keyBy('customer_id');

        $segments = $program->segments ?: [];
        $all = $segments ? $this->analytics->all()->keyBy('id') : null;

        return Customer::whereIn('id', $inPeriod->keys())->where('is_blacklisted', false)
            ->whereNotIn('id', $existing)->get()
            ->filter(function ($c) use ($program, $inPeriod, $segments, $all) {
                $agg = $inPeriod[$c->id];
                if ($program->min_rentals && $agg->rental_count < $program->min_rentals) {
                    return false;
                }
                if ((float) $program->min_spent > 0 && (float) $agg->total_spent < (float) $program->min_spent) {
                    return false;
                }
                if ($segments && ! in_array($all[$c->id]->segment_key ?? null, $segments, true)) {
                    return false;
                }

                return true;
            })
            ->map(function ($c) use ($inPeriod) {
                $c->setAttribute('period_rentals', (int) $inPeriod[$c->id]->rental_count);
                $c->setAttribute('period_spent', (float) $inPeriod[$c->id]->total_spent);

                return $c;
            })
            ->sortByDesc('period_spent')->values();
    }

    /** Masukkan semua customer yang memenuhi kriteria sebagai "calon" penerima. */
    public function generateRecipients(HamperProgram $program): int
    {
        $candidates = $this->hamperCandidates($program);
        DB::transaction(function () use ($program, $candidates) {
            foreach ($candidates as $c) {
                $program->recipients()->create(['customer_id' => $c->id, 'status' => 'calon']);
            }
        });

        return $candidates->count();
    }

    public function hamperSummary(HamperProgram $program): array
    {
        $byStatus = $program->recipients()->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status');
        $active = $byStatus->except('batal')->sum();
        $cost = (float) $program->expenses()->sum('amount');
        $sent = (int) (($byStatus['dikirim'] ?? 0) + ($byStatus['diterima'] ?? 0));

        return [
            'by_status' => $byStatus, 'active' => $active, 'sent' => $sent, 'cost' => $cost,
            'planned_budget' => $active * (float) $program->budget_per_package,
            'cost_per_package' => $sent ? $cost / $sent : null,
        ];
    }

    // ================= Kampanye =================

    /** Biaya, customer baru, omzet terkait & ROI kampanye. */
    public function campaignStats(Campaign $campaign): array
    {
        $cost = (float) $campaign->expenses()->sum('amount');
        $promoIds = $campaign->promos()->pluck('id');
        $promoRentals = Rental::whereIn('promo_id', $promoIds)->whereIn('status', ['disewa', 'selesai']);
        $promoRevenue = (float) (clone $promoRentals)->sum('total');
        $promoUses = (clone $promoRentals)->count();

        $customerIds = $campaign->customers()->pluck('id');
        // Omzet dari customer hasil kampanye, tanpa menghitung dua kali invoice yang sudah memakai promo kampanye
        $acquiredRevenue = (float) Rental::whereIn('customer_id', $customerIds)->whereIn('status', ['disewa', 'selesai'])
            ->where(fn ($q) => $q->whereNull('promo_id')->orWhereNotIn('promo_id', $promoIds))->sum('total');
        $revenue = $promoRevenue + $acquiredRevenue;

        return [
            'cost' => $cost, 'new_customers' => $customerIds->count(), 'promo_uses' => $promoUses,
            'promo_revenue' => $promoRevenue, 'acquired_revenue' => $acquiredRevenue, 'revenue' => $revenue,
            'cac' => $customerIds->count() ? $cost / $customerIds->count() : null,
            'roi' => $cost > 0 ? ($revenue - $cost) / $cost * 100 : null,
            'contents' => $campaign->contents()->count(),
        ];
    }

    // ================= Pengingat =================

    /**
     * Pengingat otomatis + manual. Tiap item: [type, title, detail, customer, wa (template), date, url].
     */
    public function reminders(int $daysAhead = 7): array
    {
        $today = now()->startOfDay();
        $until = $today->copy()->addDays($daysAhead);
        $recentlyContacted = fn (string $purpose, int $days) => DB::table('customer_interactions')
            ->where('purpose', $purpose)->where('interacted_at', '>=', now()->subDays($days))->pluck('customer_id')->all();

        // 1. Ulang tahun dalam N hari ke depan
        $birthdays = Customer::whereNotNull('birth_date')->where('is_blacklisted', false)->get()
            ->map(function ($c) use ($today) {
                $next = $c->birth_date->copy()->year($today->year);
                if ($next->lt($today)) {
                    $next->addYear();
                }
                $c->setAttribute('next_birthday', $next);

                return $c;
            })
            ->filter(fn ($c) => $c->next_birthday->lte($until))
            ->reject(fn ($c) => in_array($c->id, $recentlyContacted('ulang_tahun', 14)))
            ->sortBy('next_birthday')->values();

        // 2. Booking yang diambil besok -> konfirmasi
        $confirm = Rental::with('customer')->where('status', 'booking')
            ->whereBetween('pickup_at', [$today->copy()->addDay(), $today->copy()->addDays(2)->subSecond()])->orderBy('pickup_at')->get();

        // 3. Selesai sewa 1-3 hari lalu & belum dimintai review
        $reviewed = $recentlyContacted('review', 14);
        $review = Rental::with('customer')->where('status', 'selesai')
            ->whereBetween('returned_at', [$today->copy()->subDays(3), now()])
            ->whereNotIn('customer_id', $reviewed)->orderByDesc('returned_at')->get()->unique('customer_id')->values();

        // 4. Tagihan belum lunas
        $unpaid = Rental::with('customer')->whereIn('status', ['disewa', 'selesai'])
            ->whereColumn('paid', '<', 'total')->orderBy('due_at')->get();

        // 5. Customer berisiko hilang / VIP-loyal yang lama tidak sewa -> ajak sewa lagi
        $contactedWinback = $recentlyContacted('winback', 30);
        $winback = $this->analytics->all()
            ->filter(fn ($c) => in_array($c->segment_key, ['at_risk', 'attention']) && $c->rental_count >= 2 && ! $c->is_blacklisted)
            ->reject(fn ($c) => in_array($c->id, $contactedWinback))
            ->sortByDesc('total_spent')->take(15)->values();

        // 6. Hampers yang sudah disetujui tapi belum dikirim
        $hampers = HamperRecipient::with(['customer', 'program'])->where('status', 'disetujui')
            ->whereHas('program', fn ($q) => $q->where(fn ($w) => $w->whereNull('send_date')->orWhere('send_date', '<=', $until)))->get();

        // 7. Konten yang jadwalnya dekat tapi belum terbit
        $contents = Content::with('pic')->whereIn('status', ['ide', 'produksi', 'terjadwal'])
            ->where('planned_at', '<=', $today->copy()->addDays(3))->orderBy('planned_at')->get();

        // 8. Pengingat manual
        $manual = Reminder::with(['customer', 'assignee'])->where('is_done', false)
            ->where('due_date', '<=', $until)->orderBy('due_date')->get();

        return compact('birthdays', 'confirm', 'review', 'unpaid', 'winback', 'hampers', 'contents', 'manual');
    }

    /** Jumlah pengingat yang perlu ditangani hari ini (untuk badge). */
    public function remindersTodayCount(): int
    {
        $r = $this->reminders(0);

        return $r['birthdays']->count() + $r['confirm']->count() + $r['review']->count() + $r['manual']->count()
            + $r['hampers']->count() + $r['contents']->count();
    }

    // ================= Dashboard =================

    public function dashboard(): array
    {
        $customers = $this->analytics->all();
        $monthStart = now()->startOfMonth();
        $active = $customers->filter(fn ($c) => $c->recency_days !== null && $c->recency_days <= 90);
        $buyers = $customers->filter(fn ($c) => $c->rental_count > 0);

        $newThisMonth = $customers->filter(fn ($c) => $c->first_rental_at && Carbon::parse($c->first_rental_at)->gte($monthStart));
        $costMonth = (float) Expense::whereNotNull('marketing_type')->where('date', '>=', $monthStart->toDateString())->sum('amount');
        $revenueMonth = (float) Rental::whereIn('status', ['disewa', 'selesai'])->where('pickup_at', '>=', $monthStart)->sum('total');

        $segments = collect(CustomerAnalytics::SEGMENTS)->map(fn ($s, $k) => $s + [
            'count' => $customers->where('segment_key', $k)->count(),
            'revenue' => (float) $customers->where('segment_key', $k)->sum('total_spent'),
        ]);

        $tiers = $this->analytics->tiers()->map(fn ($t) => [
            'tier' => $t, 'count' => $customers->filter(fn ($c) => $c->tier?->id === $t->id)->count(),
        ]);

        $sources = $customers->groupBy(fn ($c) => $c->source ?: '-')->map(fn ($g, $k) => [
            'label' => Customer::SOURCES[$k] ?? 'Belum diisi', 'count' => $g->count(),
            'buyers' => $g->where('rental_count', '>', 0)->count(), 'revenue' => (float) $g->sum('total_spent'),
        ])->sortByDesc('revenue');

        $newTrend = collect(range(5, 0))->map(function ($i) use ($customers) {
            $m = now()->startOfMonth()->subMonths($i);

            return ['label' => $m->translatedFormat('M Y'), 'value' => $customers->filter(fn ($c) => $c->first_rental_at
                && Carbon::parse($c->first_rental_at)->format('Y-m') === $m->format('Y-m'))->count()];
        });

        $contentMonth = Content::where('status', 'terbit')->where('published_at', '>=', $monthStart->toDateString())->get();

        return [
            'totalCustomers' => $customers->count(),
            'activeCustomers' => $active->count(),
            'buyers' => $buyers->count(),
            'repeatRate' => $buyers->count() ? $buyers->where('rental_count', '>=', 2)->count() / $buyers->count() * 100 : 0,
            'newThisMonth' => $newThisMonth->count(),
            'costMonth' => $costMonth, 'revenueMonth' => $revenueMonth,
            'cac' => $newThisMonth->count() ? $costMonth / $newThisMonth->count() : null,
            'segments' => $segments, 'tiers' => $tiers, 'sources' => $sources, 'newTrend' => $newTrend,
            'topCustomers' => $buyers->sortByDesc('total_spent')->take(10)->values(),
            'contentPublished' => $contentMonth->count(),
            'contentReach' => (int) $contentMonth->sum('reach'),
            'contentLeads' => (int) $contentMonth->sum('leads'),
            'remindersToday' => $this->remindersTodayCount(),
        ];
    }
}
