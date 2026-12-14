<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\LoyaltyPoint;
use App\Models\Rental;
use App\Models\Setting;
use Illuminate\Validation\ValidationException;

/**
 * Poin loyalitas:
 *  - Dapat poin saat sewa selesai: floor((subtotal - diskon) / earn_per). Denda tidak dihitung.
 *  - Tukar poin di invoice: poin x value menjadi diskon (masuk akun Diskon Sewa saat alat diambil).
 *  - Booking dibatalkan: poin yang ditukar dikembalikan.
 */
class LoyaltyPointService
{
    public static function settings(): array
    {
        return [
            'enabled' => (bool) Setting::get('points.enabled', 1),
            'earn_per' => max(1, (int) Setting::get('points.earn_per', 10000)),
            'value' => max(0, (float) Setting::get('points.value', 100)),
            'min_redeem' => max(0, (int) Setting::get('points.min_redeem', 50)),
            'max_percent' => min(100, max(0, (float) Setting::get('points.max_percent', 50))),
        ];
    }

    public function balance(Customer|int $customer, ?int $exceptRentalId = null): int
    {
        $id = $customer instanceof Customer ? $customer->id : $customer;

        return (int) LoyaltyPoint::where('customer_id', $id)
            ->when($exceptRentalId, fn ($q) => $q->where(fn ($w) => $w->whereNull('rental_id')->orWhere('rental_id', '!=', $exceptRentalId)->orWhere('type', '!=', 'redeem')))
            ->sum('points');
    }

    /** Validasi & hitung diskon dari penukaran poin untuk invoice. */
    public function redeemDiscount(Rental $rental, int $points, float $subtotal, float $otherDiscount): float
    {
        if ($points <= 0) {
            return 0;
        }
        $s = static::settings();
        if (! $s['enabled']) {
            throw ValidationException::withMessages(['points_redeemed' => 'Program poin sedang tidak aktif.']);
        }
        if ($points < $s['min_redeem']) {
            throw ValidationException::withMessages(['points_redeemed' => "Minimal penukaran {$s['min_redeem']} poin."]);
        }
        $balance = $this->balance($rental->customer_id, $rental->id);
        if ($points > $balance) {
            throw ValidationException::withMessages(['points_redeemed' => "Poin customer hanya {$balance}."]);
        }
        $discount = $points * $s['value'];
        $max = min($subtotal * $s['max_percent'] / 100, $subtotal - $otherDiscount);
        if ($discount > $max + 0.01) {
            $maxPoints = (int) floor(max(0, $max) / max(1, $s['value']));
            throw ValidationException::withMessages(['points_redeemed' => "Poin maksimal untuk invoice ini {$maxPoints} poin (maks. {$s['max_percent']}% subtotal)."]);
        }

        return round($discount);
    }

    /** Catat ulang mutasi penukaran poin untuk invoice (dipanggil saat invoice disimpan). */
    public function syncRedemption(Rental $rental): void
    {
        LoyaltyPoint::where('rental_id', $rental->id)->where('type', 'redeem')->delete();
        if ($rental->points_redeemed > 0) {
            LoyaltyPoint::create([
                'customer_id' => $rental->customer_id, 'rental_id' => $rental->id, 'type' => 'redeem',
                'points' => -$rental->points_redeemed, 'note' => "Tukar poin di {$rental->number}", 'user_id' => auth()->id(),
            ]);
        }
    }

    /** Kembalikan poin yang ditukar (booking batal). */
    public function refundRedemption(Rental $rental): void
    {
        LoyaltyPoint::where('rental_id', $rental->id)->where('type', 'redeem')->delete();
    }

    /** Berikan poin saat sewa selesai. */
    public function earn(Rental $rental): int
    {
        $s = static::settings();
        if (! $s['enabled'] || $rental->customer->is_blacklisted) {
            return 0;
        }
        $base = max(0, (float) $rental->subtotal - (float) $rental->discount);
        $points = (int) floor($base / $s['earn_per']);
        if ($points > 0 && ! LoyaltyPoint::where('rental_id', $rental->id)->where('type', 'earn')->exists()) {
            LoyaltyPoint::create([
                'customer_id' => $rental->customer_id, 'rental_id' => $rental->id, 'type' => 'earn',
                'points' => $points, 'note' => "Sewa {$rental->number}", 'user_id' => auth()->id(),
            ]);
        }

        return $points;
    }

    public function adjust(Customer $customer, int $points, string $note): LoyaltyPoint
    {
        if ($points === 0) {
            throw ValidationException::withMessages(['points' => 'Jumlah poin tidak boleh 0.']);
        }
        if ($points < 0 && $this->balance($customer) + $points < 0) {
            throw ValidationException::withMessages(['points' => 'Saldo poin tidak boleh minus.']);
        }

        return LoyaltyPoint::create(['customer_id' => $customer->id, 'type' => 'adjust', 'points' => $points, 'note' => $note, 'user_id' => auth()->id()]);
    }
}
