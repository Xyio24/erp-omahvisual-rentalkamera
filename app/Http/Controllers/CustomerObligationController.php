<?php

namespace App\Http\Controllers;

use App\Models\Rental;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Tanggungan customer: denda/kerusakan yang belum dibayar dan jaminan yang masih dipegang toko. */
class CustomerObligationController extends Controller
{
    public function index(): View
    {
        $unpaidFees = Rental::with('customer:id,name,phone,is_blacklisted')->where('status', 'selesai')->whereColumn('paid', '<', 'total')
            ->whereRaw('(late_fee + damage_fee) > 0')->get();
        $heldGuarantees = Rental::with('customer:id,name,phone,is_blacklisted')->whereIn('status', ['disewa', 'selesai'])
            ->whereNotNull('guarantee')->where('guarantee', '!=', '')->whereNull('guarantee_returned_at')->get();

        $customers = $unpaidFees->concat($heldGuarantees)->unique('id')->groupBy('customer_id')
            ->map(fn (Collection $rentals) => [
                'customer' => $rentals->first()->customer,
                'rentals' => $rentals->sortBy('pickup_at')->values(),
                'owed' => $rentals->where('status', 'selesai')->filter(fn (Rental $r) => (float) $r->late_fee + (float) $r->damage_fee > 0)->sum(fn (Rental $r) => max(0, $r->balance())),
                'guarantees' => $rentals->filter(fn (Rental $r) => $r->isGuaranteeHeld())->count(),
            ])
            ->sortByDesc('owed')->values();

        return view('customer-obligations.index', [
            'title' => 'Tanggungan Customer',
            'customers' => $customers,
            'totalOwed' => $customers->sum('owed'),
            'totalGuarantees' => $customers->sum('guarantees'),
        ]);
    }

    public function returnGuarantee(Request $request, Rental $rental): RedirectResponse
    {
        if (! $rental->isGuaranteeHeld()) {
            throw ValidationException::withMessages(['guarantee' => 'Tidak ada jaminan yang sedang dipegang untuk invoice ini.']);
        }
        if ($rental->status === 'disewa') {
            throw ValidationException::withMessages(['guarantee' => 'Alat belum kembali. Jaminan dikembalikan setelah pengembalian alat.']);
        }
        $rental->update(['guarantee_returned_at' => now()]);

        return back()->with('success', "Jaminan {$rental->number} ({$rental->guarantee}) dicatat sudah dikembalikan.");
    }
}
