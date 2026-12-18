<?php

namespace App\Services;

use App\Models\Account;
use App\Models\JournalLine;
use App\Models\Rental;
use App\Models\RentalPayment;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Piutang sewa: daftar tagihan terbuka dengan umur piutang, dan saldo piutang per akhir bulan dari jurnal. */
class ReceivableService
{
    public const BUCKETS = ['berjalan' => 'Masih disewa', '0-7' => '0–7 hari', '8-30' => '8–30 hari', '30+' => '> 30 hari'];

    /** @return Collection<int, Rental> invoice dengan sisa tagihan, diberi atribut age_days & bucket */
    public function outstanding(): Collection
    {
        return Rental::with(['customer:id,name,phone', 'interactions' => fn ($q) => $q->with('user:id,name')->latest('interacted_at')])
            ->whereIn('status', ['disewa', 'selesai'])->whereColumn('paid', '<', 'total')->get()
            ->each(function (Rental $rental) {
                $dueDate = ($rental->returned_at ?? $rental->due_at)->copy()->startOfDay();
                $rental->age_days = (int) $dueDate->diffInDays(today(), false);
                $rental->bucket = $this->bucket($rental);
            })
            ->sortByDesc('age_days')->values();
    }

    public function bucket(Rental $rental): string
    {
        if ($rental->status === 'disewa' && $rental->due_at->isFuture()) {
            return 'berjalan';
        }

        return match (true) {
            $rental->age_days <= 7 => '0-7',
            $rental->age_days <= 30 => '8-30',
            default => '30+',
        };
    }

    /**
     * Saldo akun Piutang Usaha per tanggal, dirinci per invoice dari sumber jurnalnya.
     *
     * @return array{rows: Collection<int, array{rental: Rental, balance: float}>, other: float, ledger: float}
     */
    public function balanceAsOf(CarbonInterface $date): array
    {
        $accountId = Account::byCode(config('erp.accounts.receivable'))->id;
        $lines = JournalLine::query()->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journal_lines.account_id', $accountId)->whereDate('journals.date', '<=', Carbon::instance($date)->toDateString())
            ->groupBy('journals.sourceable_type', 'journals.sourceable_id')
            ->selectRaw('journals.sourceable_type as type, journals.sourceable_id as id, SUM(journal_lines.debit - journal_lines.credit) as balance')
            ->get();

        $paymentRental = RentalPayment::whereIn('id', $lines->where('type', RentalPayment::class)->pluck('id'))->pluck('rental_id', 'id');
        $perRental = [];
        $other = 0.0;
        foreach ($lines as $line) {
            $rentalId = match ($line->type) {
                Rental::class => $line->id,
                RentalPayment::class => $paymentRental[$line->id] ?? null,
                default => null,
            };
            if ($rentalId) {
                $perRental[$rentalId] = ($perRental[$rentalId] ?? 0) + (float) $line->balance;
            } else {
                $other += (float) $line->balance;
            }
        }
        $perRental = array_filter($perRental, fn (float $balance) => abs($balance) >= 0.01);
        $rentals = Rental::with('customer:id,name')->whereIn('id', array_keys($perRental))->get()->keyBy('id');

        return [
            'rows' => collect($perRental)->map(fn (float $balance, int $id) => ['rental' => $rentals[$id], 'balance' => $balance])
                ->sortByDesc('balance')->values(),
            'other' => round($other, 2),
            'ledger' => round(array_sum($perRental) + $other, 2),
        ];
    }
}
