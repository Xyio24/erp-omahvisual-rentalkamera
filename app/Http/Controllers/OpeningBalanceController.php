<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Services\OpeningBalanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class OpeningBalanceController extends Controller
{
    public function __construct(private OpeningBalanceService $service) {}

    public function edit()
    {
        $journal = $this->service->current();
        $existing = $journal ? $journal->lines->mapWithKeys(fn ($l) => [$l->account_id => $l->account->normal_balance === 'D' ? $l->debit - $l->credit : $l->credit - $l->debit]) : collect();

        return view('opening.edit', [
            'title' => 'Saldo Awal',
            'journal' => $journal,
            'date' => $journal?->date->toDateString() ?? '2026-12-01',
            'accounts' => Account::whereIn('type', ['aset', 'kewajiban', 'ekuitas'])->where('is_active', true)->orderBy('code')->get(),
            'existing' => $existing,
            'auto' => $this->service->assetTotals(),
            'autoCodes' => OpeningBalanceService::AUTO_CODES,
        ]);
    }

    public function update(Request $request)
    {
        $v = $request->validate(['date' => 'required|date', 'balances' => 'array', 'balances.*' => 'nullable|numeric']);
        $journal = $this->service->save(Carbon::parse($v['date']), array_map('floatval', array_filter($v['balances'] ?? [], fn ($x) => $x !== null && $x !== '')));

        return redirect()->route('opening.edit')->with('success', "Saldo awal disimpan ({$journal->number}). Selisih otomatis masuk Modal Disetor.");
    }
}
