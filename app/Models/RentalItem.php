<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalItem extends Model
{
    protected $fillable = ['rental_id', 'rental_unit_id', 'rate_type', 'unit_price', 'quantity', 'subtotal', 'return_condition'];

    protected function casts(): array
    {
        return ['unit_price' => 'decimal:2', 'quantity' => 'decimal:2', 'subtotal' => 'decimal:2'];
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(RentalUnit::class, 'rental_unit_id');
    }
}
