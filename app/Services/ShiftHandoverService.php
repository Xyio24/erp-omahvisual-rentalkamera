<?php

namespace App\Services;

use App\Models\Account;
use App\Models\JournalLine;
use App\Models\Rental;
use App\Models\ShiftHandover;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Serah terima shift. Kas yang seharusnya ada di laci =
 * kas awal (hasil hitung serah terima sebelumnya) + kas masuk - kas keluar akun Kas Tunai selama shift.
 */
class ShiftHandoverService
{
    public function last(): ?ShiftHandover
    {
        return ShiftHandover::latest('period_end')->latest('id')->first();
    }

    /** @return array{period_start: Carbon, opening_cash: ?float, cash_in: float, cash_out: float} */
    public function draft(?CarbonInterface $until = null): array
    {
        $until = Carbon::instance($until ?? now());
        $last = $this->last();
        $start = $last ? $last->period_end->copy() : $until->copy()->startOfDay();
        [$in, $out] = $this->cashMovement($start, $until);

        return ['period_start' => $start, 'opening_cash' => $last ? (float) $last->counted_cash : null, 'cash_in' => $in, 'cash_out' => $out];
    }

    /** @return array{0: float, 1: float} [masuk, keluar] akun Kas Tunai dari jurnal yang dibuat dalam rentang waktu. */
    public function cashMovement(CarbonInterface $from, CarbonInterface $to): array
    {
        $cashId = Account::byCode(config('erp.accounts.cash'))->id;
        $sums = JournalLine::where('account_id', $cashId)
            ->whereHas('journal', fn ($q) => $q->where('created_at', '>', $from)->where('created_at', '<=', $to))
            ->selectRaw('COALESCE(SUM(debit), 0) as debit, COALESCE(SUM(credit), 0) as credit')->first();

        return [(float) $sums->debit, (float) $sums->credit];
    }

    /**
     * @param  array{shift_id?: ?int, counted_cash: float|string, opening_cash?: float|string|null, notes?: ?string}  $data
     */
    public function submit(User $user, array $data): ShiftHandover
    {
        return DB::transaction(function () use ($user, $data) {
            $now = now();
            $draft = $this->draft($now);
            if ($draft['opening_cash'] === null && ! isset($data['opening_cash'])) {
                throw ValidationException::withMessages(['opening_cash' => 'Isi kas awal laci untuk serah terima pertama.']);
            }

            return ShiftHandover::create([
                'user_id' => $user->id, 'shift_id' => $data['shift_id'] ?? null,
                'period_start' => $draft['period_start'], 'period_end' => $now,
                'opening_cash' => $draft['opening_cash'] ?? (float) $data['opening_cash'],
                'cash_in' => $draft['cash_in'], 'cash_out' => $draft['cash_out'],
                'counted_cash' => (float) $data['counted_cash'], 'notes' => $data['notes'] ?? null,
            ]);
        });
    }

    public function receive(ShiftHandover $handover, User $receiver, ?string $notes = null): void
    {
        if ($handover->isReceived()) {
            throw ValidationException::withMessages(['handover' => 'Serah terima ini sudah dikonfirmasi.']);
        }
        if ($handover->user_id === $receiver->id) {
            throw ValidationException::withMessages(['handover' => 'Penerima shift harus orang lain.']);
        }
        $handover->update(['received_by' => $receiver->id, 'received_at' => now(), 'receiver_notes' => $notes]);
    }

    /**
     * Alat yang akan diambil / harus kembali dalam rentang setelah serah terima, termasuk yang sudah lewat jatuh tempo.
     *
     * @return array{pickups: Collection<int, Rental>, returns: Collection<int, Rental>}
     */
    public function upcoming(CarbonInterface $from, int $hours = 24): array
    {
        $until = Carbon::instance($from)->addHours($hours);

        return [
            'pickups' => Rental::with('customer:id,name')->where('status', 'booking')->where('pickup_at', '<=', $until)->orderBy('pickup_at')->get(),
            'returns' => Rental::with('customer:id,name')->where('status', 'disewa')->where('due_at', '<=', $until)->orderBy('due_at')->get(),
        ];
    }
}
