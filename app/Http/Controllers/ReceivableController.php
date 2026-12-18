<?php

namespace App\Http\Controllers;

use App\Models\CustomerInteraction;
use App\Models\Rental;
use App\Services\ReceivableService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Piutang & follow-up: tagihan terbuka per umur, catatan follow-up & janji bayar, saldo piutang akhir bulan. */
class ReceivableController extends Controller
{
    public function __construct(private ReceivableService $receivables) {}

    public function index(Request $request): View
    {
        $all = $this->receivables->outstanding();
        $bucket = $request->query('umur');

        return view('receivables.index', [
            'title' => 'Piutang & Follow-up',
            'rentals' => $bucket ? $all->where('bucket', $bucket)->values() : $all,
            'bucket' => $bucket,
            'totals' => collect(ReceivableService::BUCKETS)->map(fn ($label, $key) => [
                'label' => $label, 'count' => $all->where('bucket', $key)->count(), 'amount' => $all->where('bucket', $key)->sum(fn (Rental $r) => $r->balance()),
            ]),
            'grandTotal' => $all->sum(fn (Rental $r) => $r->balance()),
            'promisedToday' => $all->filter(fn (Rental $r) => $r->interactions->first()?->promised_at?->lte(today()))->count(),
        ]);
    }

    public function followUp(Request $request, Rental $rental): RedirectResponse
    {
        $v = $request->validate([
            'channel' => 'required|in:'.implode(',', array_keys(CustomerInteraction::CHANNELS)),
            'note' => 'required|string|max:1000', 'promised_at' => 'nullable|date|after_or_equal:today',
        ], [], ['note' => 'catatan', 'promised_at' => 'janji bayar']);
        $rental->interactions()->create($v + [
            'customer_id' => $rental->customer_id, 'user_id' => $request->user()->id, 'purpose' => 'tagihan', 'interacted_at' => now(),
        ]);

        return back()->with('success', "Follow-up {$rental->number} dicatat.");
    }

    public function monthly(Request $request): View
    {
        $month = Carbon::parse(($request->query('bulan') ?: now()->format('Y-m')).'-01')->endOfMonth();

        return view('receivables.monthly', ['title' => 'Saldo Piutang Akhir Bulan', 'month' => $month] + $this->receivables->balanceAsOf($month));
    }
}
