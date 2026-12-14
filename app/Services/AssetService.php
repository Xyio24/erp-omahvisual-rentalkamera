<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetDepreciation;
use App\Models\Journal;
use App\Models\Period;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssetService
{
    public function __construct(private JournalService $journals) {}

    /** Simpan aset baru + jurnal pembelian (Dr Aset, Kr Kas/Bank). */
    public function purchase(array $data, bool $postJournal = true): Asset
    {
        return DB::transaction(function () use ($data, $postJournal) {
            $data['cost'] = (float) $data['quantity'] * (float) $data['unit_price'];
            $asset = Asset::create($data);

            if ($postJournal && $asset->payment_account_id && (float) $asset->cost > 0) {
                $journal = $this->journals->post($asset->purchase_date, "Pembelian aset: {$asset->name}", [
                    ['account' => $asset->category->asset_account_id, 'debit' => $asset->cost, 'memo' => $asset->name],
                    ['account' => (int) $asset->payment_account_id, 'credit' => $asset->cost, 'memo' => $asset->name],
                ], 'asset_purchase', $asset);
                $asset->update(['purchase_journal_id' => $journal->id]);
            }

            return $asset;
        });
    }

    /** Perbarui jurnal pembelian bila harga/akun berubah. */
    public function syncPurchaseJournal(Asset $asset): void
    {
        if (! $asset->purchase_journal_id && ! ((float) $asset->cost > 0 && $asset->payment_account_id && ! $asset->opening_date)) {
            return;
        }
        DB::transaction(function () use ($asset) {
            $this->journals->delete($asset->purchase_journal_id ? Journal::find($asset->purchase_journal_id) : null);
            if ((float) $asset->cost <= 0) {
                $asset->update(['purchase_journal_id' => null]);

                return;
            }
            $journal = $this->journals->post($asset->purchase_date, "Pembelian aset: {$asset->name}", [
                ['account' => $asset->category->asset_account_id, 'debit' => $asset->cost, 'memo' => $asset->name],
                ['account' => (int) $asset->payment_account_id, 'credit' => $asset->cost, 'memo' => $asset->name],
            ], 'asset_purchase', $asset);
            $asset->update(['purchase_journal_id' => $journal->id]);
        });
    }

    /** Hitung penyusutan per aset untuk satu periode (belum diposting). */
    public function preview(Period $period): array
    {
        $rows = [];
        $assets = Asset::with('category')
            ->where('is_depreciable', true)
            ->whereNotNull('useful_life_months')
            ->where('purchase_date', '<=', $period->end_date)
            ->where(fn ($q) => $q->where('status', 'aktif')->orWhere('disposal_date', '>', $period->end_date))
            ->get();

        foreach ($assets as $asset) {
            if ($asset->opening_date && $asset->opening_date->gte($period->end_date)) {
                continue; // periode sebelum/sama dengan saldo awal sudah termasuk akumulasi awal
            }
            $posted = (float) $asset->opening_accumulated + (float) $asset->depreciations()
                ->whereHas('period', fn ($q) => $q->where('start_date', '<', $period->start_date))->sum('amount');
            $amount = round($asset->scheduledAccumulated($period->year, $period->month) - $posted, 2);
            $amount = min($amount, $asset->depreciableAmount() - $posted);
            if ($amount > 0) {
                $rows[] = ['asset' => $asset, 'amount' => $amount];
            }
        }

        return $rows;
    }

    /** Posting penyusutan bulanan: Dr Beban Penyusutan, Kr Akumulasi Penyusutan (per kategori). */
    public function postDepreciation(Period $period): ?Journal
    {
        if ($period->isClosed()) {
            throw ValidationException::withMessages(['period' => 'Periode sudah ditutup.']);
        }
        if (AssetDepreciation::where('period_id', $period->id)->exists()) {
            throw ValidationException::withMessages(['period' => 'Penyusutan periode '.$period->name.' sudah diposting.']);
        }
        $rows = $this->preview($period);
        if (! $rows) {
            return null;
        }

        return DB::transaction(function () use ($period, $rows) {
            $lines = [];
            foreach (collect($rows)->groupBy(fn ($r) => $r['asset']->asset_category_id) as $group) {
                $cat = $group->first()['asset']->category;
                $sum = $group->sum('amount');
                $lines[] = ['account' => (int) $cat->expense_account_id, 'debit' => $sum, 'memo' => 'Penyusutan '.$cat->name];
                $lines[] = ['account' => (int) $cat->accumulated_account_id, 'credit' => $sum, 'memo' => 'Penyusutan '.$cat->name];
            }
            $journal = $this->journals->post($period->end_date, 'Penyusutan aset periode '.$period->name, $lines, 'depreciation', $period);
            foreach ($rows as $r) {
                AssetDepreciation::create([
                    'asset_id' => $r['asset']->id, 'period_id' => $period->id, 'amount' => $r['amount'], 'journal_id' => $journal->id,
                ]);
            }

            return $journal;
        });
    }

    public function cancelDepreciation(Period $period): void
    {
        DB::transaction(function () use ($period) {
            $journalIds = AssetDepreciation::where('period_id', $period->id)->pluck('journal_id')->unique()->filter();
            foreach (Journal::whereIn('id', $journalIds)->get() as $j) {
                $this->journals->delete($j);
            }
            AssetDepreciation::where('period_id', $period->id)->delete();
        });
    }

    /**
     * Pelepasan aset (hilang / dijual / dihapus).
     * Dr Akumulasi, Dr Kas (hasil jual), Dr Beban Kehilangan (rugi) / Kr Pendapatan Lain (laba), Kr Aset.
     */
    public function dispose(Asset $asset, string $status, string $date, float $proceeds = 0, ?int $cashAccountId = null, ?string $note = null): Journal
    {
        if ($asset->status !== 'aktif') {
            throw ValidationException::withMessages(['status' => 'Aset sudah tidak aktif.']);
        }
        if ($proceeds > 0 && ! $cashAccountId) {
            throw ValidationException::withMessages(['cash_account_id' => 'Pilih akun penerimaan hasil penjualan / ganti rugi.']);
        }
        $date = Carbon::parse($date);
        $accumulated = $asset->accumulatedDepreciation();
        $book = (float) $asset->cost - $accumulated;
        $gainLoss = $proceeds - $book;
        $cat = $asset->category;
        $label = ['hilang' => 'Aset hilang', 'dijual' => 'Penjualan aset', 'dihapus' => 'Penghapusan aset'][$status] ?? 'Pelepasan aset';

        $lines = [];
        if ($accumulated > 0) {
            $lines[] = ['account' => (int) $cat->accumulated_account_id, 'debit' => $accumulated];
        }
        if ($proceeds > 0) {
            $lines[] = ['account' => (int) $cashAccountId, 'debit' => $proceeds];
        }
        if ($gainLoss < 0) {
            $lines[] = ['account' => 'loss_expense', 'debit' => -$gainLoss];
        } elseif ($gainLoss > 0) {
            $lines[] = ['account' => 'other_income', 'credit' => $gainLoss];
        }
        $lines[] = ['account' => (int) $cat->asset_account_id, 'credit' => (float) $asset->cost];

        return DB::transaction(function () use ($asset, $status, $date, $lines, $label, $note) {
            $journal = $this->journals->post($date, "$label: {$asset->name}".($note ? " ($note)" : ''), $lines, 'asset_disposal', $asset);
            $asset->update(['status' => $status, 'disposal_date' => $date->toDateString(), 'disposal_journal_id' => $journal->id]);
            $asset->rentalUnit?->update(['status' => $status === 'hilang' ? 'hilang' : $asset->rentalUnit->status, 'is_active' => false]);

            return $journal;
        });
    }
}
