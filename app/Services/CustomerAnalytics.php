<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\LoyaltyTier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Analisa customer berbasis RFM dari riwayat sewa yang sudah terjadi (status disewa/selesai).
 *  R (recency)   = hari sejak sewa terakhir
 *  F (frequency) = jumlah invoice sewa
 *  M (monetary)  = total nilai invoice
 */
class CustomerAnalytics
{
    public const SEGMENTS = [
        'vip' => ['label' => 'VIP / Champion', 'badge' => 'badge-red', 'desc' => 'Sering sewa & baru saja sewa', 'action' => 'Jaga hubungan: prioritas hampers, akses alat baru lebih dulu, minta testimoni & referral.'],
        'loyal' => ['label' => 'Loyal', 'badge' => 'badge-blue', 'desc' => 'Sewa rutin, masih aktif', 'action' => 'Tawarkan member / tier diskon, ajak ikut program referral.'],
        'potential' => ['label' => 'Potensial', 'badge' => 'badge-green', 'desc' => '2–3x sewa, masih aktif', 'action' => 'Dorong sewa ke-4: promo bundling atau diskon sewa berikutnya.'],
        'new' => ['label' => 'Baru', 'badge' => 'badge-green', 'desc' => 'Baru sekali sewa, belum lama', 'action' => 'Follow-up pengalaman sewa, minta review, kirim voucher sewa kedua.'],
        'at_risk' => ['label' => 'Berisiko hilang', 'badge' => 'badge-amber', 'desc' => 'Dulu sering sewa, sekarang lama tidak', 'action' => 'Hubungi personal via WA, tawarkan promo comeback.'],
        'attention' => ['label' => 'Perlu perhatian', 'badge' => 'badge-amber', 'desc' => 'Jarang sewa & mulai pasif', 'action' => 'Kirim info alat/promo terbaru yang relevan.'],
        'lost' => ['label' => 'Tidak aktif', 'badge' => 'badge-gray', 'desc' => 'Tidak sewa lebih dari batas hari', 'action' => 'Broadcast promo comeback berkala; jangan terlalu sering.'],
        'prospect' => ['label' => 'Belum pernah sewa', 'badge' => 'badge-gray', 'desc' => 'Terdaftar tapi belum ada transaksi', 'action' => 'Tawarkan promo sewa pertama.'],
    ];

    private ?Collection $tiers = null;

    /** Agregat transaksi per customer (opsional dibatasi periode pickup). */
    public static function aggregateQuery($from = null, $to = null)
    {
        return DB::table('rentals')
            ->whereIn('status', ['disewa', 'selesai'])
            ->when($from, fn ($q) => $q->where('pickup_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($to, fn ($q) => $q->where('pickup_at', '<=', Carbon::parse($to)->endOfDay()))
            ->groupBy('customer_id')
            ->select('customer_id', DB::raw('COUNT(*) as rental_count'), DB::raw('SUM(total) as total_spent'),
                DB::raw('MAX(pickup_at) as last_rental_at'), DB::raw('MIN(pickup_at) as first_rental_at'));
    }

    /** Query customer + kolom agregat (rental_count, total_spent, last_rental_at, first_rental_at). */
    public static function customersQuery($from = null, $to = null)
    {
        return Customer::query()
            ->leftJoinSub(static::aggregateQuery($from, $to), 'agg', 'agg.customer_id', '=', 'customers.id')
            ->select('customers.*', DB::raw('COALESCE(agg.rental_count, 0) as rental_count'), DB::raw('COALESCE(agg.total_spent, 0) as total_spent'),
                'agg.last_rental_at', 'agg.first_rental_at');
    }

    /** Semua customer lengkap dengan segment, tier, recency. */
    public function all(): Collection
    {
        return static::customersQuery()->get()->map(fn ($c) => $this->enrich($c));
    }

    /** Tambahkan atribut segment, segment_label, tier, recency_days ke customer hasil customersQuery(). */
    public function enrich(Customer $c): Customer
    {
        $count = (int) $c->rental_count;
        $spent = (float) $c->total_spent;
        $recency = $c->last_rental_at ? (int) Carbon::parse($c->last_rental_at)->startOfDay()->diffInDays(now()->startOfDay()) : null;
        $c->setAttribute('recency_days', $recency);
        $c->setAttribute('segment_key', $this->segment($count, $recency));
        $c->setAttribute('tier', $this->tierFor($count, $spent));

        return $c;
    }

    public function segment(int $count, ?int $recency): string
    {
        $cfg = config('erp.marketing.rfm');
        if ($count === 0 || $recency === null) {
            return 'prospect';
        }
        if ($recency > $cfg['risk_days']) {
            return 'lost';
        }
        if ($count >= $cfg['vip_rentals'] && $recency <= $cfg['active_days']) {
            return 'vip';
        }
        if ($count >= $cfg['loyal_rentals'] && $recency <= $cfg['loyal_days']) {
            return 'loyal';
        }
        if ($count >= 2 && $recency <= $cfg['active_days']) {
            return 'potential';
        }
        if ($count === 1 && $recency <= $cfg['active_days']) {
            return 'new';
        }
        if ($count >= 3) {
            return 'at_risk';
        }

        return 'attention';
    }

    public function tiers(): Collection
    {
        return $this->tiers ??= LoyaltyTier::ordered();
    }

    public function tierFor(int $count, float $spent): ?LoyaltyTier
    {
        return $this->tiers()->first(fn ($t) => $t->qualifies($count, $spent));
    }

    /** Statistik satu customer. */
    public function forCustomer(Customer $customer): Customer
    {
        $c = static::customersQuery()->where('customers.id', $customer->id)->first();

        return $this->enrich($c);
    }

    /** Statistik untuk sekumpulan id (dipakai pencarian customer di form sewa). */
    public function forIds(array $ids): Collection
    {
        return static::customersQuery()->whereIn('customers.id', $ids)->get()->map(fn ($c) => $this->enrich($c))->keyBy('id');
    }
}
