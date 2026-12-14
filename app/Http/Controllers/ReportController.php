<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\JournalLine;
use App\Models\Rental;
use App\Models\RentalItem;
use App\Services\LedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function __construct(private LedgerService $ledger) {}

    private function range(Request $request): array
    {
        return [
            $request->input('from', now()->startOfMonth()->toDateString()),
            $request->input('to', now()->endOfMonth()->toDateString()),
        ];
    }

    /** Buku besar per akun dengan saldo berjalan. */
    public function ledger(Request $request)
    {
        [$from, $to] = $this->range($request);
        $accounts = Account::orderBy('code')->get();
        $account = $request->account ? Account::findOrFail($request->account) : $accounts->firstWhere('code', config('erp.accounts.cash'));
        $before = Carbon::parse($from)->subDay()->toDateString();
        $opening = $account->isIncomeStatement()
            ? $this->ledger->balance($account, Carbon::parse($from)->startOfYear()->toDateString(), $before)
            : $this->ledger->balance($account, null, $before);

        $lines = JournalLine::with('journal')->where('account_id', $account->id)
            ->whereHas('journal', fn ($q) => $q->whereBetween('date', [$from, $to.' 23:59:59']))
            ->get()->sortBy(fn ($l) => $l->journal->date->format('Ymd').str_pad($l->journal_id, 10, '0', STR_PAD_LEFT));

        return view('reports.ledger', ['title' => 'Buku Besar'] + compact('from', 'to', 'accounts', 'account', 'opening', 'lines'));
    }

    /** Neraca saldo / neraca lajur: saldo awal, mutasi, saldo akhir, kolom laba rugi & neraca. */
    public function trialBalance(Request $request)
    {
        [$from, $to] = $this->range($request);
        $before = Carbon::parse($from)->subDay()->toDateString();
        $yearStart = Carbon::parse($from)->startOfYear()->toDateString();
        $openBs = $this->ledger->totals(null, $before);
        $openIs = $this->ledger->totals($yearStart, $before, ['closing']);
        $move = $this->ledger->totals($from, $to, ['closing']);

        $rows = Account::orderBy('code')->get()->map(function ($a) use ($openBs, $openIs, $move) {
            $o = $a->isIncomeStatement() ? $openIs->get($a->id) : $openBs->get($a->id);
            $m = $move->get($a->id);
            $open = $o ? (float) $o->debit - (float) $o->credit : 0; // saldo debet (+) / kredit (-)
            $md = $m ? (float) $m->debit : 0;
            $mc = $m ? (float) $m->credit : 0;
            $end = $open + $md - $mc;

            return (object) ['account' => $a, 'open' => $open, 'debit' => $md, 'credit' => $mc, 'end' => $end];
        })->filter(fn ($r) => $r->open != 0 || $r->debit != 0 || $r->credit != 0);

        return view('reports.trial', ['title' => 'Neraca Saldo (Neraca Lajur)'] + compact('from', 'to', 'rows'));
    }

    public function incomeStatement(Request $request)
    {
        [$from, $to] = $this->range($request);
        $totals = $this->ledger->totals($from, $to, ['closing']);
        $groups = Account::whereIn('type', ['pendapatan', 'beban'])->orderBy('code')->get()
            ->map(function ($a) use ($totals) {
                $t = $totals->get($a->id);
                // pendapatan: kredit - debet; beban: debet - kredit
                $a->amount = $t ? ($a->type === 'pendapatan' ? (float) $t->credit - (float) $t->debit : (float) $t->debit - (float) $t->credit) : 0;

                return $a;
            })->groupBy('group');

        $revenue = $groups->get('PENDAPATAN', collect())->sum('amount');
        $direct = $groups->get('BEBAN LANGSUNG', collect())->sum('amount');
        $indirect = $groups->get('BEBAN TIDAK LANGSUNG', collect())->sum('amount');

        return view('reports.income', ['title' => 'Laporan Laba Rugi'] + compact('from', 'to', 'groups', 'revenue', 'direct', 'indirect'));
    }

    public function balanceSheet(Request $request)
    {
        $to = $request->input('to', now()->toDateString());
        $yearStart = Carbon::parse($to)->startOfYear()->toDateString();
        $totals = $this->ledger->totals(null, $to);
        $accounts = Account::whereIn('type', ['aset', 'kewajiban', 'ekuitas'])->orderBy('code')->get()
            ->map(function ($a) use ($totals) {
                $t = $totals->get($a->id);
                $a->amount = $t ? LedgerService::signed($a, (float) $t->debit, (float) $t->credit) : 0;

                return $a;
            });

        // Laba tahun berjalan & laba tahun lalu yang belum ditutup
        $currentYear = $this->ledger->netIncome($yearStart, $to);
        $allPl = 0;
        foreach (Account::whereIn('type', ['pendapatan', 'beban'])->get() as $a) {
            $t = $totals->get($a->id);
            $allPl += $t ? (float) $t->credit - (float) $t->debit : 0;
        }
        $unclosedPrior = $allPl - $currentYear;
        foreach ($accounts as $a) {
            if ($a->code === config('erp.accounts.current_earnings')) {
                $a->amount += $currentYear;
            }
            if ($a->code === config('erp.accounts.retained_earnings')) {
                $a->amount += $unclosedPrior;
            }
        }

        $sections = [
            'ASET' => $accounts->where('type', 'aset')->groupBy('group'),
            'KEWAJIBAN' => $accounts->where('type', 'kewajiban')->groupBy('group'),
            'EKUITAS' => $accounts->where('type', 'ekuitas')->groupBy('group'),
        ];
        // akun kontra (akumulasi penyusutan, saldo normal K di kelompok aset) dikurangkan
        $assetTotal = $accounts->where('type', 'aset')->sum(fn ($a) => $a->normal_balance === 'D' ? $a->amount : -$a->amount);
        $liabTotal = $accounts->where('type', 'kewajiban')->sum('amount');
        $equityTotal = $accounts->where('type', 'ekuitas')->sum(fn ($a) => $a->normal_balance === 'K' ? $a->amount : -$a->amount);

        return view('reports.balance', ['title' => 'Neraca'] + compact('to', 'sections', 'assetTotal', 'liabTotal', 'equityTotal'));
    }

    /** Rekap rental: omzet per bulan seperti sheet "Pembukuan Pendapatan" + unit terlaris. */
    public function rental(Request $request)
    {
        [$from, $to] = $this->range($request);
        $rentals = Rental::whereIn('status', ['disewa', 'selesai'])
            ->whereBetween('picked_up_at', [$from.' 00:00:00', $to.' 23:59:59']);

        $summary = (clone $rentals)->selectRaw('COUNT(*) as trx, SUM(subtotal) as gross, SUM(discount) as discount, SUM(late_fee + damage_fee) as fees, SUM(total) as total, SUM(paid) as paid')->first();
        $topUnits = RentalItem::join('rentals', 'rentals.id', '=', 'rental_items.rental_id')
            ->join('rental_units', 'rental_units.id', '=', 'rental_items.rental_unit_id')
            ->whereIn('rentals.status', ['disewa', 'selesai'])
            ->whereBetween('rentals.picked_up_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->groupBy('rental_units.id', 'rental_units.name')
            ->selectRaw('rental_units.id, rental_units.name, COUNT(*) as times, SUM(rental_items.subtotal) as revenue')
            ->orderByDesc('revenue')->limit(20)->get();
        $byMethod = DB::table('rental_payments')->join('accounts', 'accounts.id', '=', 'rental_payments.account_id')
            ->whereBetween('paid_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->groupBy('accounts.name')->selectRaw('accounts.name, SUM(amount) as total')->get();
        $bySegment = (clone $rentals)->join('customers', 'customers.id', '=', 'rentals.customer_id')
            ->groupBy('customers.segment')->selectRaw('customers.segment, COUNT(*) as trx')->pluck('trx', 'segment');
        $outstanding = Rental::whereIn('status', ['disewa', 'selesai'])->whereColumn('paid', '<', 'total')->with('customer')->orderBy('pickup_at')->get();

        return view('reports.rental', ['title' => 'Laporan Rental'] + compact('from', 'to', 'summary', 'topUnits', 'byMethod', 'bySegment', 'outstanding'));
    }
}
