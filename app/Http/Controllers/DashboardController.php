<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Rental;
use App\Models\RentalPayment;
use App\Models\RentalUnit;
use App\Services\GaService;
use App\Services\LedgerService;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(LedgerService $ledger, GaService $ga)
    {
        $user = auth()->user();
        if ($user->role === 'marketing') {
            return redirect()->route('marketing.dashboard');
        }
        if ($user->role === 'super_admin') {
            return redirect()->route('team-kpi.index');
        }
        if ($user->role === 'gudang') {
            return redirect()->route('handovers.index');
        }
        $monthStart = now()->startOfMonth()->toDateString();
        $today = now()->toDateString();

        $data = [
            'title' => 'Dashboard',
            'unitStatus' => RentalUnit::where('is_active', true)->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status'),
            'pickupsToday' => Rental::with('customer')->where('status', 'booking')->whereDate('pickup_at', $today)->orderBy('pickup_at')->get(),
            'returnsToday' => Rental::with('customer')->where('status', 'disewa')->whereDate('due_at', '<=', $today)->orderBy('due_at')->get(),
            'cashInToday' => (float) RentalPayment::whereDate('paid_at', $today)->sum('amount'),
            'ga' => $ga->reminders($user),
        ];

        if ($user->hasRole('akuntan')) {
            $revenueCodes = Account::where('type', 'pendapatan')->pluck('id');
            $data['openingMissing'] = ! \App\Models\Journal::where('source', 'opening')->exists();
            $data['cashAccounts'] = Account::cash()->get()->map(fn ($a) => ['account' => $a, 'balance' => $ledger->balance($a, null, $today)]);
            $data['netIncomeMonth'] = $ledger->netIncome($monthStart, $today);
            $data['revenueMonth'] = $ledger->totals($monthStart, $today)->only($revenueCodes->all())->sum(fn ($t) => $t->credit - $t->debit);
            $data['receivable'] = $ledger->balance(Account::byCode(config('erp.accounts.receivable')), null, $today);
            $data['assetCount'] = Asset::where('status', 'aktif')->count();
            $data['assetCost'] = (float) Asset::where('status', 'aktif')->sum('cost');

            // Omzet 6 bulan terakhir (pendapatan sewa diakui)
            $data['trend'] = collect(range(5, 0))->map(function ($i) use ($ledger, $revenueCodes) {
                $m = now()->startOfMonth()->subMonths($i);
                $t = $ledger->totals($m->toDateString(), $m->copy()->endOfMonth()->toDateString());

                return ['label' => $m->translatedFormat('M Y'), 'value' => $t->only($revenueCodes->all())->sum(fn ($x) => $x->credit - $x->debit)];
            });
        }

        return view('dashboard', $data);
    }
}
