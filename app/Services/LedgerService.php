<?php

namespace App\Services;

use App\Models\Account;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Perhitungan saldo akun untuk buku besar, neraca saldo, laba rugi, dan neraca. */
class LedgerService
{
    /**
     * Total debet & kredit per akun dalam rentang tanggal (inklusif).
     *
     * @return Collection<int, object{account_id:int, debit:float, credit:float}>
     */
    public function totals(?string $from, ?string $to, array $excludeSources = []): Collection
    {
        return DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->when($from, fn ($q) => $q->where('journals.date', '>=', $from))
            ->when($to, fn ($q) => $q->where('journals.date', '<=', substr($to, 0, 10).' 23:59:59'))
            ->when($excludeSources, fn ($q) => $q->whereNotIn('journals.source', $excludeSources))
            ->groupBy('journal_lines.account_id')
            ->select('journal_lines.account_id', DB::raw('SUM(debit) as debit'), DB::raw('SUM(credit) as credit'))
            ->get()
            ->keyBy('account_id');
    }

    /** Saldo sesuai saldo normal akun (positif = sesuai saldo normal). */
    public static function signed(Account $account, float $debit, float $credit): float
    {
        return $account->normal_balance === 'D' ? $debit - $credit : $credit - $debit;
    }

    public function balance(Account $account, ?string $from, ?string $to): float
    {
        $t = $this->totals($from, $to)->get($account->id);

        return $t ? self::signed($account, (float) $t->debit, (float) $t->credit) : 0.0;
    }

    /** Laba rugi bersih untuk rentang tanggal. */
    public function netIncome(?string $from, ?string $to): float
    {
        $totals = $this->totals($from, $to, ['closing']);
        $sum = 0;
        foreach (Account::whereIn('type', ['pendapatan', 'beban'])->get() as $acc) {
            $t = $totals->get($acc->id);
            if ($t) {
                // pendapatan (+), beban (-)
                $sum += (float) $t->credit - (float) $t->debit;
            }
        }

        return $sum;
    }
}
