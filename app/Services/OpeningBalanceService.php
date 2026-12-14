<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Journal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Saldo awal ERP: saldo riil kas/bank/piutang/hutang diinput manual,
 * nilai aset & akumulasi penyusutan diambil dari data aset hasil impor,
 * selisihnya otomatis masuk Modal Disetor sehingga neraca pasti balance.
 */
class OpeningBalanceService
{
    /** Akun yang saldonya dihitung otomatis dari data aset */
    public const AUTO_CODES = ['12100', '12110', '12200', '12210'];

    public function __construct(private JournalService $journals) {}

    public function current(): ?Journal
    {
        return Journal::with('lines.account')->where('source', 'opening')->first();
    }

    /** Ringkasan nilai aset saldo awal per akun. */
    public function assetTotals(): array
    {
        $totals = [];
        foreach (Asset::with('category')->whereNotNull('opening_date')->get() as $a) {
            $c = $a->category;
            $totals[$c->asset_account_id] = ($totals[$c->asset_account_id] ?? 0) + (float) $a->cost;
            if ($c->accumulated_account_id && (float) $a->opening_accumulated > 0) {
                $totals[$c->accumulated_account_id] = ($totals[$c->accumulated_account_id] ?? 0) + (float) $a->opening_accumulated;
            }
        }

        return $totals;
    }

    /** @param array<int, float> $balances account_id => saldo (sesuai saldo normal) */
    public function save(Carbon $date, array $balances): Journal
    {
        return DB::transaction(function () use ($date, $balances) {
            $this->journals->delete($this->current());

            $lines = [];
            $accounts = Account::whereIn('id', array_keys($balances))->get()->keyBy('id');
            foreach ($balances as $id => $amount) {
                $amount = (float) $amount;
                $acc = $accounts[$id] ?? null;
                if (! $acc || $amount == 0 || in_array($acc->code, self::AUTO_CODES) || $acc->code === config('erp.accounts.opening_equity')) {
                    continue;
                }
                $lines[] = $acc->normal_balance === 'D'
                    ? ['account' => $acc, 'debit' => $amount]
                    : ['account' => $acc, 'credit' => $amount];
            }
            foreach ($this->assetTotals() as $accountId => $amount) {
                $acc = Account::find($accountId);
                $lines[] = $acc->normal_balance === 'D'
                    ? ['account' => $acc, 'debit' => $amount, 'memo' => 'Dari data aset']
                    : ['account' => $acc, 'credit' => $amount, 'memo' => 'Dari data aset'];
            }
            $diff = array_sum(array_column($lines, 'debit')) - array_sum(array_column($lines, 'credit'));
            $lines[] = ['account' => 'opening_equity', 'credit' => $diff, 'memo' => 'Penyeimbang saldo awal'];

            return $this->journals->post($date, 'Saldo awal ERP per '.$date->translatedFormat('d F Y'), $lines, 'opening');
        });
    }
}
