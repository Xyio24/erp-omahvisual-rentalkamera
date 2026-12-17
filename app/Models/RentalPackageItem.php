<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalPackageItem extends Model
{
    protected $fillable = ['rental_package_id', 'rental_unit_id', 'item_name', 'item_value', 'quantity'];

    protected function casts(): array
    {
        return ['item_value' => 'decimal:2'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(RentalUnit::class, 'rental_unit_id');
    }

    public function getLabelAttribute(): string
    {
        return $this->unit?->label ?? (string) $this->item_name;
    }
}
