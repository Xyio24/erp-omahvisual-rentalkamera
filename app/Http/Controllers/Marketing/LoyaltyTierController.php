<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\LoyaltyPoint;
use App\Models\LoyaltyTier;
use App\Models\Setting;
use App\Services\LoyaltyPointService;
use Illuminate\Support\Facades\DB;
use App\Services\CustomerAnalytics;
use Illuminate\Http\Request;

class LoyaltyTierController extends Controller
{
    public function index(CustomerAnalytics $analytics)
    {
        $customers = $analytics->all();
        $tiers = $analytics->tiers()->map(function ($t) use ($customers) {
            $members = $customers->filter(fn ($c) => $c->tier?->id === $t->id);
            $t->setAttribute('member_count', $members->count());
            $t->setAttribute('member_spent', (float) $members->sum('total_spent'));

            return $t;
        });

        $balances = LoyaltyPoint::groupBy('customer_id')->select('customer_id', DB::raw('SUM(points) as balance'))->pluck('balance', 'customer_id');
        $s = LoyaltyPointService::settings();

        return view('marketing.loyalty', [
            'title' => 'Program Loyalitas', 'tiers' => $tiers, 'pointSettings' => $s,
            'pointsOutstanding' => (int) $balances->sum(),
            'pointsEarnedMonth' => (int) LoyaltyPoint::where('type', 'earn')->where('created_at', '>=', now()->startOfMonth())->sum('points'),
            'pointsRedeemedMonth' => (int) -LoyaltyPoint::where('type', 'redeem')->where('created_at', '>=', now()->startOfMonth())->sum('points'),
            'topHolders' => $customers->filter(fn ($c) => ($balances[$c->id] ?? 0) > 0)
                ->map(fn ($c) => $c->setAttribute('points', (int) $balances[$c->id]))->sortByDesc('points')->take(15)->values(),
            'noTier' => $customers->filter(fn ($c) => ! $c->tier && $c->rental_count > 0)->count(),
            // Hampir naik tier: kurang 1 sewa dari tier berikutnya
            'nearNext' => $this->nearNext($customers, $tiers),
        ]);
    }

    private function nearNext($customers, $tiers)
    {
        $asc = $tiers->sortBy('min_rentals')->values();

        return $customers->filter(fn ($c) => $c->rental_count > 0 && ! $c->is_blacklisted)->map(function ($c) use ($asc) {
            $next = $asc->first(fn ($t) => $t->min_rentals > $c->rental_count && (! $c->tier || $t->min_rentals > $c->tier->min_rentals));
            if ($next && $next->min_rentals - $c->rental_count === 1) {
                $c->setAttribute('next_tier', $next);

                return $c;
            }

            return null;
        })->filter()->sortByDesc('total_spent')->take(20)->values();
    }

    public function pointSettings(Request $request)
    {
        $d = $request->validate([
            'earn_per' => 'required|integer|min:1000', 'value' => 'required|numeric|min:1',
            'min_redeem' => 'required|integer|min:0', 'max_percent' => 'required|numeric|min:1|max:100',
        ]);
        Setting::put([
            'points.enabled' => $request->boolean('enabled') ? '1' : '0', 'points.earn_per' => $d['earn_per'],
            'points.value' => $d['value'], 'points.min_redeem' => $d['min_redeem'], 'points.max_percent' => $d['max_percent'],
        ]);

        return back()->with('success', 'Aturan poin disimpan.');
    }

    public function adjustPoints(Request $request, Customer $customer, LoyaltyPointService $points)
    {
        $d = $request->validate(['points' => 'required|integer', 'note' => 'required|string|max:255']);
        $points->adjust($customer, (int) $d['points'], $d['note']);

        return back()->with('success', 'Poin '.$customer->name.' disesuaikan.');
    }

    public function store(Request $request)
    {
        LoyaltyTier::create($this->validated($request));

        return back()->with('success', 'Tier ditambahkan.');
    }

    public function update(Request $request, LoyaltyTier $tier)
    {
        $tier->update($this->validated($request));

        return back()->with('success', 'Tier '.$tier->name.' diperbarui.');
    }

    public function destroy(LoyaltyTier $tier)
    {
        $tier->delete();

        return back()->with('success', 'Tier dihapus.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:50', 'min_rentals' => 'nullable|integer|min:0', 'min_spent' => 'nullable|numeric|min:0',
            'discount_percent' => 'nullable|numeric|min:0|max:100', 'benefit' => 'nullable|string|max:255',
        ]);
        $data['min_rentals'] = (int) ($data['min_rentals'] ?? 0);
        $data['min_spent'] = (float) ($data['min_spent'] ?? 0);
        $data['discount_percent'] = (float) ($data['discount_percent'] ?? 0);
        if (! $data['min_rentals'] && ! $data['min_spent']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['min_rentals' => 'Isi minimal jumlah sewa atau minimal total belanja.']);
        }

        return $data;
    }
}
