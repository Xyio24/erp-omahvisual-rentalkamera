<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Customer masuk tier bila jumlah sewa >= min_rentals ATAU total belanja >= min_spent (yang diisi > 0). */
class LoyaltyTier extends Model
{
    protected $attributes = ['min_rentals' => 0, 'min_spent' => 0, 'discount_percent' => 0];

    protected $fillable = ['name', 'min_rentals', 'min_spent', 'discount_percent', 'benefit'];

    protected function casts(): array
    {
        return ['min_spent' => 'decimal:2', 'discount_percent' => 'decimal:2'];
    }

    public function qualifies(int $rentals, float $spent): bool
    {
        $byCount = $this->min_rentals > 0 && $rentals >= $this->min_rentals;
        $bySpent = (float) $this->min_spent > 0 && $spent >= (float) $this->min_spent;

        return $byCount || $bySpent;
    }

    /** Semua tier, dari yang tertinggi. */
    public static function ordered()
    {
        return static::orderByDesc('min_spent')->orderByDesc('min_rentals')->get();
    }
}
