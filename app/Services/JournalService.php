<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Journal;
use App\Models\Period;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya pintu untuk membuat jurnal. Semua modul (aset, rental, investor, dll)
 * memanggil service ini sehingga setiap transaksi pasti balance dan periodenya terbuka.
 */
class JournalService
{
    private const PREFIX = [
        'manual' => 'JU', 'opening' => 'SA', 'asset_purchase' => 'AST', 'depreciation' => 'PNY',
        'asset_disposal' => 'AST', 'rental' => 'SWA', 'rental_payment' => 'KAS', 'investor' => 'INV',
        'unit_maintenance' => 'MTC', 'closing' => 'TB', 'expense' => 'BY', 'payroll' => 'GJ',
        'ga_request' => 'GA', 'vehicle' => 'KND',
    ];

    /**
     * @param  array<int, array{account: string|int|Account, debit?: float, credit?: float, memo?: string}>  $lines
     *         account boleh berupa kode akun, key config erp.accounts, id, atau model Account.
     */
    public function post(string|\DateTimeInterface $date, string $description, array $lines, string $source = 'manual', ?Model $sourceable = null, bool $allowClosed = false): Journal
    {
        $date = Carbon::parse($date)->startOfDay();

        if (! $allowClosed && Period::isDateClosed($date)) {
            throw ValidationException::withMessages(['date' => "Periode {$date->translatedFormat('F Y')} sudah ditutup. Buka kembali periode untuk mencatat transaksi."]);
        }

        $resolved = [];
        foreach ($lines as $line) {
            $debit = round((float) ($line['debit'] ?? 0), 2);
            $credit = round((float) ($line['credit'] ?? 0), 2);
            if ($debit == 0 && $credit == 0) {
                continue;
            }
            // Nilai negatif dipindah ke sisi sebaliknya
            if ($debit < 0) {
                [$debit, $credit] = [0, $credit - $debit];
            }
            if ($credit < 0) {
                [$debit, $credit] = [$debit - $credit, 0];
            }
            $resolved[] = [
                'account_id' => $this->resolveAccount($line['account'])->id,
                'debit' => $debit, 'credit' => $credit, 'memo' => $line['memo'] ?? null,
            ];
        }

        $totalDebit = round(array_sum(array_column($resolved, 'debit')), 2);
        $totalCredit = round(array_sum(array_column($resolved, 'credit')), 2);

        if (count($resolved) < 2) {
            throw ValidationException::withMessages(['lines' => 'Jurnal minimal terdiri dari 2 baris (debet dan kredit).']);
        }
        if ($totalDebit !== $totalCredit) {
            throw ValidationException::withMessages(['lines' => 'Jurnal tidak balance: debet '.number_format($totalDebit, 0, ',', '.').' ≠ kredit '.number_format($totalCredit, 0, ',', '.')]);
        }

        return DB::transaction(function () use ($date, $description, $resolved, $source, $sourceable) {
            Period::forDate($date);
            $journal = Journal::create([
                'number' => $this->nextNumber($source, $date),
                'date' => $date->toDateString(),
                'description' => $description,
                'source' => $source,
                'sourceable_type' => $sourceable?->getMorphClass(),
                'sourceable_id' => $sourceable?->getKey(),
                'created_by' => auth()->id(),
            ]);
            $journal->lines()->createMany($resolved);

            return $journal->load('lines.account');
        });
    }

    /** Hapus jurnal otomatis (mis. saat transaksi dibatalkan) dengan cek periode. */
    public function delete(?Journal $journal): void
    {
        if (! $journal) {
            return;
        }
        if (Period::isDateClosed($journal->date)) {
            throw ValidationException::withMessages(['date' => 'Jurnal '.$journal->number.' berada di periode yang sudah ditutup.']);
        }
        $journal->delete();
    }

    public function resolveAccount(string|int|Account $account): Account
    {
        if ($account instanceof Account) {
            return $account;
        }
        if (is_int($account)) {
            return Account::findOrFail($account);
        }
        $code = config("erp.accounts.$account", $account);

        return Account::where('code', $code)->firstOr(fn () => throw ValidationException::withMessages(['account' => "Akun $code tidak ditemukan."]));
    }

    private function nextNumber(string $source, Carbon $date): string
    {
        $prefix = (self::PREFIX[$source] ?? 'JU').'/'.$date->format('Ym').'/';
        $last = Journal::where('number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('number')->value('number');
        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
