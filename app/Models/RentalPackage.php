<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RentalPackage extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'uji' => 'Uji', 'aktif' => 'Aktif', 'stop' => 'Stop'];

    protected $attributes = ['status' => 'uji', 'price_24h' => 0, 'consumable_cost' => 0, 'payment_fee_percent' => 0];

    protected $fillable = ['name', 'purpose', 'description', 'price_24h', 'consumable_cost', 'payment_fee_percent',
        'status', 'test_start', 'test_end', 'notes'];

    protected function casts(): array
    {
        return ['price_24h' => 'decimal:2', 'consumable_cost' => 'decimal:2', 'payment_fee_percent' => 'decimal:2',
            'test_start' => 'date', 'test_end' => 'date'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(RentalPackageItem::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(RentalPackageLog::class)->orderByDesc('date')->orderByDesc('id');
    }

    /**
     * Hitungan margin kontribusi per sewa 24 jam.
     * Harga paket dialokasikan ke tiap komponen sebanding harga normalnya; bagian unit milik investor
     * dikenai persentase bagi hasil investor.
     */
    public function economics(): array
    {
        $this->loadMissing('items.unit.investor', 'logs');
        $price = (float) $this->price_24h;
        $normal = 0.0;
        $rows = [];
        foreach ($this->items as $item) {
            $unitValue = $item->unit ? (float) $item->unit->price_24h : (float) $item->item_value;
            $value = $unitValue * $item->quantity;
            $normal += $value;
            $rows[] = ['value' => $value, 'share' => $item->unit && $item->unit->owner_type === 'investor' ? $item->unit->investorShare() : 0];
        }
        $investor = 0.0;
        foreach ($rows as $r) {
            $allocated = $normal > 0 ? $price * $r['value'] / $normal : 0;
            $investor += $allocated * $r['share'] / 100;
        }
        $fee = $price * (float) $this->payment_fee_percent / 100;
        $variable = $investor + $fee + (float) $this->consumable_cost;
        $margin = $price - $variable;
        $offered = (int) $this->logs->sum('offered');
        $taken = (int) $this->logs->sum('taken');

        return [
            'normal' => round($normal), 'price' => $price,
            'discount_percent' => $normal > 0 ? round((1 - $price / $normal) * 100, 1) : null,
            'investor' => round($investor), 'fee' => round($fee), 'consumable' => (float) $this->consumable_cost,
            'variable' => round($variable), 'margin' => round($margin),
            'margin_percent' => $price > 0 ? round($margin / $price * 100, 1) : null,
            'offered' => $offered, 'taken' => $taken,
            'take_rate' => $offered > 0 ? round($taken / $offered * 100, 1) : null,
        ];
    }
}
