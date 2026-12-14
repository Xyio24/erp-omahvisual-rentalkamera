<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AssetDepreciation;
use App\Models\Journal;
use App\Models\Period;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Tutup buku bulanan; di bulan Desember sekaligus menutup akun laba rugi ke Laba Ditahan. */
class PeriodService
{
    public function __construct(private JournalService $journals, private LedgerService $ledger, private AssetService $assets) {}

    /** Daftar pengecekan sebelum tutup buku. */
    public function checklist(Period $period): array
    {
        $from = $period->start_date->toDateString();
        $to = $period->end_date->toDateString();
        $totals = $this->ledger->totals($from, $to);

        return [
            'depreciation_posted' => AssetDepreciation::where('period_id', $period->id)->exists() || ! $this->assets->preview($period),
            'balanced' => round($totals->sum('debit'), 2) === round($totals->sum('credit'), 2),
            'open_rentals' => \App\Models\Rental::where('status', 'disewa')->where('due_at', '<', $period->end_date->copy()->endOfDay())->count(),
            'journal_count' => Journal::whereBetween('date', [$from, $to.' 23:59:59'])->count(),
        ];
    }

    public function close(Period $period): void
    {
        if ($period->isClosed()) {
            throw ValidationException::withMessages(['period' => 'Periode sudah ditutup.']);
        }
        $prevOpen = Period::where('status', 'open')->where('start_date', '<', $period->start_date)
            ->whereExists(fn ($q) => $q->from('journals')->whereColumn('journals.date', '>=', 'periods.start_date')->whereColumn('journals.date', '<=', 'periods.end_date'))
            ->first();
        if ($prevOpen) {
            throw ValidationException::withMessages(['period' => "Tutup dulu periode sebelumnya ({$prevOpen->name})."]);
        }

        DB::transaction(function () use ($period) {
            if ($period->month === 12) {
                $this->postYearEndClosing($period);
            }
            $period->update(['status' => 'closed', 'closed_at' => now(), 'closed_by' => auth()->id()]);
        });
    }

    public function reopen(Period $period): void
    {
        $later = Period::where('status', 'closed')->where('start_date', '>', $period->start_date)->first();
        if ($later) {
            throw ValidationException::withMessages(['period' => "Buka dulu periode setelahnya ({$later->name})."]);
        }
        DB::transaction(function () use ($period) {
            Journal::where('source', 'closing')->whereBetween('date', [$period->start_date->toDateString(), $period->end_date->toDateString().' 23:59:59'])->delete();
            $period->update(['status' => 'open', 'closed_at' => null, 'closed_by' => null]);
        });
    }

    private function postYearEndClosing(Period $period): void
    {
        $from = "{$period->year}-01-01";
        $to = $period->end_date->toDateString();
        $totals = $this->ledger->totals($from, $to, ['closing']);
        $lines = [];
        $net = 0;
        foreach (Account::whereIn('type', ['pendapatan', 'beban'])->get() as $acc) {
            $t = $totals->get($acc->id);
            if (! $t) {
                continue;
            }
            $diff = (float) $t->debit - (float) $t->credit; // saldo debet
            if (round($diff, 2) == 0) {
                continue;
            }
            $lines[] = ['account' => $acc, 'debit' => $diff < 0 ? -$diff : 0, 'credit' => $diff > 0 ? $diff : 0];
            $net -= $diff;
        }
        if (! $lines) {
            return;
        }
        $lines[] = ['account' => 'retained_earnings', 'debit' => $net < 0 ? -$net : 0, 'credit' => $net > 0 ? $net : 0];
        $this->journals->post($period->end_date, "Jurnal penutup tahun {$period->year}", $lines, 'closing', $period, true);
    }
}
