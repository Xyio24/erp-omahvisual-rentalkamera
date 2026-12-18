<?php

namespace App\Services;

use App\Models\Journal;
use App\Models\Promo;
use App\Models\Rental;
use App\Models\RentalItem;
use App\Models\RentalPayment;
use App\Models\RentalUnit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alur sewa & jurnal otomatisnya:
 *  - Bayar sebelum alat diambil (DP)  : Dr Kas/Bank        Kr Uang Muka Pelanggan
 *  - Alat diambil (pendapatan diakui) : Dr Uang Muka, Dr Piutang, Dr Diskon  Kr Pendapatan Sewa
 *  - Bayar setelah alat diambil        : Dr Kas/Bank        Kr Piutang Usaha
 *  - Denda saat kembali                : Dr Piutang Usaha   Kr Pendapatan Denda
 *  - Batal: DP dikembalikan            : Dr Uang Muka       Kr Kas/Bank
 *           DP hangus                  : Dr Uang Muka       Kr Pendapatan Lain-lain
 */
class RentalService
{
    public function __construct(
        private JournalService $journals,
        private LoyaltyPointService $points,
        private RentalPolicy $policy,
        private RentalOperationsService $operations,
    ) {}

    public function nextNumber(?Carbon $date = null): string
    {
        $date ??= now();
        $prefix = 'OV'.$date->format('ym').'-';
        $last = Rental::where('number', 'like', $prefix.'%')->orderByDesc('number')->value('number');
        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /** Tarif denda per jam untuk seluruh unit di invoice (harga 24 jam / 24). */
    public function hourlyLateRate(Rental $rental): float
    {
        return (float) $rental->items->sum(fn ($i) => $i->unit->priceFor('24h') / 24);
    }

    /** Usulan denda keterlambatan bila alat kembali pada $returnedAt. */
    public function lateFee(Rental $rental, $returnedAt): array
    {
        $minutes = (int) max(0, $rental->due_at->diffInMinutes(Carbon::parse($returnedAt), false));
        $grace = $this->policy->lateGraceMinutes();
        $hours = $minutes > $grace ? (int) ceil($minutes / 60) : 0;
        $round = $this->policy->lateRoundTo();
        $fee = $hours ? ceil($hours * $this->hourlyLateRate($rental) / $round) * $round : 0;

        return ['minutes' => $minutes, 'hours' => $hours, 'fee' => (float) $fee];
    }

    /** Unit yang bentrok jadwal dengan rentang waktu yang diminta. */
    public function conflicts(array $unitIds, $from, $to, ?int $exceptRentalId = null)
    {
        return RentalItem::with(['rental.customer', 'unit'])
            ->whereIn('rental_unit_id', $unitIds)
            ->whereHas('rental', fn ($q) => $q->whereIn('status', ['booking', 'disewa'])
                ->when($exceptRentalId, fn ($q) => $q->where('id', '!=', $exceptRentalId))
                ->where('pickup_at', '<', $to)->where('due_at', '>', $from))
            ->get();
    }

    /** Buat / ubah booking (hanya selama status masih booking). */
    public function save(array $data, array $items, ?Rental $rental = null): Rental
    {
        if ($rental && $rental->status !== 'booking') {
            throw ValidationException::withMessages(['status' => 'Item hanya bisa diubah selama status Booking.']);
        }
        if (! $items) {
            throw ValidationException::withMessages(['items' => 'Pilih minimal satu alat.']);
        }

        $conflicts = $this->conflicts(array_column($items, 'rental_unit_id'), $data['pickup_at'], $data['due_at'], $rental?->id);
        if ($conflicts->isNotEmpty() && empty($data['ignore_conflict'])) {
            $msg = $conflicts->map(fn ($c) => $c->unit->name.' (sudah dipesan '.$c->rental->number.' - '.$c->rental->customer->name.')')->implode(', ');
            throw ValidationException::withMessages(['items' => 'Jadwal bentrok: '.$msg]);
        }
        // Blokir jadwal tidak bisa dilewati dengan "abaikan bentrok": hapus blokirnya dulu bila memang boleh disewa.
        $blocks = $this->operations->blocksFor(array_column($items, 'rental_unit_id'), $data['pickup_at'], $data['due_at']);
        if ($blocks->isNotEmpty()) {
            $msg = $blocks->map(fn ($b) => $b->unit->name.' (diblokir '.$b->starts_at->format('d/m H:i').'–'.$b->ends_at->format('d/m H:i').': '.$b->reason.')')->implode(', ');
            throw ValidationException::withMessages(['items' => 'Unit sedang diblokir: '.$msg]);
        }

        return DB::transaction(function () use ($data, $items, $rental) {
            $promoCode = strtoupper(trim((string) ($data['promo_code'] ?? '')));
            $points = (int) ($data['points_redeemed'] ?? 0);
            unset($data['ignore_conflict'], $data['promo_code'], $data['points_redeemed']);
            $manualDiscount = (float) ($data['discount'] ?? 0);
            $rental ??= new Rental(['number' => $this->nextNumber(Carbon::parse($data['pickup_at'])), 'status' => 'booking', 'user_id' => auth()->id()]);
            $rental->fill($data);
            $rental->save();
            $rental->items()->delete();

            $subtotal = 0;
            foreach ($items as $item) {
                $unit = RentalUnit::findOrFail($item['rental_unit_id']);
                $price = isset($item['unit_price']) && $item['unit_price'] !== '' ? (float) $item['unit_price'] : $unit->priceFor($item['rate_type']);
                $qty = max(0.5, (float) ($item['quantity'] ?? 1));
                $line = $price * $qty;
                $subtotal += $line;
                $rental->items()->create([
                    'rental_unit_id' => $unit->id, 'rate_type' => $item['rate_type'], 'unit_price' => $price,
                    'quantity' => $qty, 'subtotal' => $line,
                ]);
            }

            // Kode promo: diskon promo ditambahkan ke diskon manual
            $promo = null;
            if ($promoCode !== '') {
                $promo = Promo::where('code', $promoCode)->first();
                if (! $promo) {
                    throw ValidationException::withMessages(['promo_code' => "Kode promo {$promoCode} tidak ditemukan."]);
                }
                if ($reason = $promo->invalidReason($subtotal, $rental->pickup_at, $rental->id)) {
                    throw ValidationException::withMessages(['promo_code' => $reason]);
                }
            }
            $promoDiscount = $promo ? $promo->discountFor($subtotal) : 0;
            $rental->promo_id = $promo?->id;
            $rental->promo_discount = $promoDiscount;
            // Tukar poin loyalitas
            $pointsDiscount = $this->points->redeemDiscount($rental, $points, $subtotal, $manualDiscount + $promoDiscount);
            $rental->points_redeemed = $pointsDiscount > 0 ? $points : 0;
            $rental->points_discount = $pointsDiscount;
            $rental->discount = $manualDiscount + $promoDiscount + $pointsDiscount;
            if ((float) $rental->discount > $subtotal) {
                throw ValidationException::withMessages(['discount' => 'Total diskon melebihi subtotal sewa.']);
            }
            $this->recalc($rental, $subtotal);
            $this->points->syncRedemption($rental);

            return $rental->fresh(['items.unit', 'customer', 'payments']);
        });
    }

    private function recalc(Rental $rental, ?float $subtotal = null): void
    {
        $subtotal ??= (float) $rental->items()->sum('subtotal');
        $rental->subtotal = $subtotal;
        $rental->total = $subtotal - (float) $rental->discount + (float) $rental->late_fee + (float) $rental->damage_fee;
        $rental->paid = (float) $rental->payments()->sum('amount');
        $rental->save();
    }

    public function addPayment(Rental $rental, float $amount, int $accountId, string $paidAt, ?string $notes = null): RentalPayment
    {
        if ($amount == 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal pembayaran tidak boleh 0.']);
        }
        if ($rental->status === 'batal') {
            throw ValidationException::withMessages(['status' => 'Invoice sudah dibatalkan.']);
        }

        return DB::transaction(function () use ($rental, $amount, $accountId, $paidAt, $notes) {
            $revenueRecognized = in_array($rental->status, ['disewa', 'selesai']);
            $type = $amount < 0 ? 'refund' : ($revenueRecognized ? 'pembayaran' : 'dp');
            $counter = $revenueRecognized ? 'receivable' : 'customer_deposit';

            $payment = $rental->payments()->create([
                'paid_at' => $paidAt, 'amount' => $amount, 'account_id' => $accountId, 'type' => $type,
                'user_id' => auth()->id(), 'notes' => $notes,
            ]);
            $label = $type === 'refund' ? 'Pengembalian dana' : ($type === 'dp' ? 'DP sewa' : 'Pembayaran sewa');
            $journal = $this->journals->post($paidAt, "$label {$rental->number} - {$rental->customer->name}", [
                ['account' => $accountId, 'debit' => $amount],
                ['account' => $counter, 'credit' => $amount],
            ], 'rental_payment', $payment);
            $payment->update(['journal_id' => $journal->id]);
            $this->recalc($rental);

            return $payment;
        });
    }

    public function deletePayment(RentalPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $rental = $payment->rental;
            $wasDp = $payment->type === 'dp';
            if ($wasDp && in_array($rental->status, ['disewa', 'selesai'])) {
                throw ValidationException::withMessages(['payment' => 'DP sudah dipakai saat pengakuan pendapatan. Catat pengembalian dana (refund) sebagai gantinya.']);
            }
            $this->journals->delete(Journal::find($payment->journal_id));
            $payment->delete();
            $this->recalc($rental);
        });
    }

    /** Alat diambil customer: pendapatan sewa diakui. */
    public function pickup(Rental $rental, string $at): Rental
    {
        if ($rental->status !== 'booking') {
            throw ValidationException::withMessages(['status' => 'Hanya booking yang bisa diproses ambil alat.']);
        }
        $busy = $rental->items()->whereHas('unit', fn ($q) => $q->where('status', '!=', 'tersedia'))->with('unit')->get();
        if ($busy->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => 'Unit belum tersedia: '.$busy->map(fn ($i) => $i->unit->name.' ('.$i->unit->status.')')->implode(', ')]);
        }

        return DB::transaction(function () use ($rental, $at) {
            $rental->update(['status' => 'disewa', 'picked_up_at' => $at]);
            RentalUnit::whereIn('id', $rental->items()->pluck('rental_unit_id'))->update(['status' => 'disewa']);

            $deposit = (float) $rental->payments()->sum('amount');
            $net = (float) $rental->subtotal - (float) $rental->discount;
            $journal = $this->journals->post($at, "Pendapatan sewa {$rental->number} - {$rental->customer->name}", [
                ['account' => 'customer_deposit', 'debit' => $deposit, 'memo' => 'DP dipakai'],
                ['account' => 'receivable', 'debit' => $net - $deposit],
                ['account' => 'rental_discount', 'debit' => (float) $rental->discount],
                ['account' => 'rental_revenue', 'credit' => (float) $rental->subtotal],
            ], 'rental', $rental);
            $rental->update(['revenue_journal_id' => $journal->id]);

            return $rental;
        });
    }

    /**
     * Alat dikembalikan. $conditions: [rental_item_id => normal|rusak|hilang]
     */
    public function returnItems(Rental $rental, string $at, float $lateFee, float $damageFee, array $conditions, bool $hasIssue = false): Rental
    {
        if ($rental->status !== 'disewa') {
            throw ValidationException::withMessages(['status' => 'Invoice ini tidak sedang disewa.']);
        }

        return DB::transaction(function () use ($rental, $at, $lateFee, $damageFee, $conditions, $hasIssue) {
            foreach ($rental->items as $item) {
                $cond = $conditions[$item->id] ?? 'normal';
                $item->update(['return_condition' => $cond]);
                $item->unit->update(['status' => match ($cond) {
                    'rusak' => 'rusak', 'hilang' => 'hilang', default => 'tersedia',
                }]);
            }
            $rental->update([
                'status' => 'selesai', 'returned_at' => $at, 'late_fee' => $lateFee, 'damage_fee' => $damageFee,
                'has_issue' => $hasIssue || collect($conditions)->contains(fn ($c) => $c !== 'normal'),
            ]);
            $fees = $lateFee + $damageFee;
            if ($fees > 0) {
                $this->journals->post($at, "Denda {$rental->number} - {$rental->customer->name}", [
                    ['account' => 'receivable', 'debit' => $fees],
                    ['account' => 'penalty_revenue', 'credit' => $fees],
                ], 'rental', $rental);
            }
            $this->recalc($rental);
            // Jaminan dikembalikan saat alat kembali bila sudah lunas; bila masih ada tanggungan, jaminan ditahan.
            if ($rental->balance() <= 0 && filled($rental->guarantee)) {
                $rental->update(['guarantee_returned_at' => $at]);
            }
            $this->points->earn($rental);

            return $rental;
        });
    }

    /** Batalkan booking. $dpAction: refund | forfeit */
    public function cancel(Rental $rental, string $dpAction, ?int $refundAccountId, string $at): Rental
    {
        if ($rental->status !== 'booking') {
            throw ValidationException::withMessages(['status' => 'Hanya booking yang bisa dibatalkan.']);
        }

        return DB::transaction(function () use ($rental, $dpAction, $refundAccountId, $at) {
            $paid = (float) $rental->payments()->sum('amount');
            if ($paid > 0) {
                if ($dpAction === 'refund') {
                    $this->addPayment($rental, -$paid, (int) $refundAccountId, $at, 'Refund pembatalan');
                } else {
                    $this->journals->post($at, "DP hangus {$rental->number} - {$rental->customer->name}", [
                        ['account' => 'customer_deposit', 'debit' => $paid],
                        ['account' => 'other_income', 'credit' => $paid],
                    ], 'rental', $rental);
                }
            }
            $rental->update(['status' => 'batal']);
            $this->points->refundRedemption($rental);

            return $rental;
        });
    }
}
