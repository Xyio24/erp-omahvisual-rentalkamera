<?php

namespace App\Services;

use App\Models\Investor;
use App\Models\InvestorSettlement;
use App\Models\Journal;
use App\Models\Period;
use App\Models\RentalItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bagi hasil investor: pendapatan sewa bersih (setelah diskon proporsional) dari unit milik investor
 * yang diambil dalam periode x persentase bagi hasil.
 *   Hitung : Dr Beban Bagi Hasil Investor   Kr Hutang Bagi Hasil Investor
 *   Bayar  : Dr Hutang Bagi Hasil Investor  Kr Kas/Bank
 */
class InvestorService
{
    public function __construct(private JournalService $journals) {}

    public function calculate(Investor $investor, Period $period): array
    {
        $items = RentalItem::with(['rental', 'unit'])
            ->whereHas('unit', fn ($q) => $q->where('investor_id', $investor->id))
            ->whereHas('rental', fn ($q) => $q->whereIn('status', ['disewa', 'selesai'])
                ->whereBetween('picked_up_at', [$period->start_date->startOfDay(), $period->end_date->copy()->endOfDay()]))
            ->get();

        $details = [];
        $gross = 0;
        $share = 0;
        foreach ($items as $item) {
            $r = $item->rental;
            $ratio = (float) $r->subtotal > 0 ? 1 - ((float) $r->discount / (float) $r->subtotal) : 1;
            $net = round((float) $item->subtotal * $ratio, 2);
            $pct = $item->unit->investorShare();
            $amount = round($net * $pct / 100, 2);
            $gross += $net;
            $share += $amount;
            $details[] = [
                'invoice' => $r->number, 'date' => $r->picked_up_at->format('Y-m-d'), 'unit' => $item->unit->name,
                'net' => $net, 'percent' => $pct, 'amount' => $amount,
            ];
        }

        return ['gross' => $gross, 'amount' => round($share, 2), 'details' => $details];
    }

    public function settle(Investor $investor, Period $period): InvestorSettlement
    {
        if (InvestorSettlement::where('investor_id', $investor->id)->where('period_id', $period->id)->exists()) {
            throw ValidationException::withMessages(['period' => 'Bagi hasil periode ini sudah dihitung.']);
        }
        $calc = $this->calculate($investor, $period);
        if ($calc['amount'] <= 0) {
            throw ValidationException::withMessages(['period' => 'Tidak ada pendapatan unit investor pada periode ini.']);
        }

        return DB::transaction(function () use ($investor, $period, $calc) {
            $settlement = InvestorSettlement::create([
                'investor_id' => $investor->id, 'period_id' => $period->id,
                'gross_revenue' => $calc['gross'], 'amount' => $calc['amount'], 'details' => $calc['details'],
            ]);
            $journal = $this->journals->post($period->end_date, "Bagi hasil investor {$investor->name} periode {$period->name}", [
                ['account' => 'investor_expense', 'debit' => $calc['amount']],
                ['account' => 'investor_payable', 'credit' => $calc['amount']],
            ], 'investor', $settlement);
            $settlement->update(['journal_id' => $journal->id]);

            return $settlement;
        });
    }

    public function pay(InvestorSettlement $settlement, int $accountId, string $paidAt): void
    {
        if ($settlement->paid_at) {
            throw ValidationException::withMessages(['paid_at' => 'Sudah dibayar.']);
        }
        DB::transaction(function () use ($settlement, $accountId, $paidAt) {
            $journal = $this->journals->post($paidAt, "Pembayaran bagi hasil {$settlement->investor->name} periode {$settlement->period->name}", [
                ['account' => 'investor_payable', 'debit' => (float) $settlement->amount],
                ['account' => $accountId, 'credit' => (float) $settlement->amount],
            ], 'investor', $settlement);
            $settlement->update(['paid_at' => $paidAt, 'paid_account_id' => $accountId, 'paid_journal_id' => $journal->id]);
        });
    }

    public function cancel(InvestorSettlement $settlement): void
    {
        if ($settlement->paid_at) {
            throw ValidationException::withMessages(['paid_at' => 'Bagi hasil yang sudah dibayar tidak bisa dibatalkan.']);
        }
        DB::transaction(function () use ($settlement) {
            $this->journals->delete(Journal::find($settlement->journal_id));
            $settlement->delete();
        });
    }
}
