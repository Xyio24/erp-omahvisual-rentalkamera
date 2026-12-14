<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoyaltyPoint extends Model
{
    public const TYPES = ['earn' => 'Dapat poin', 'redeem' => 'Tukar poin', 'adjust' => 'Penyesuaian'];

    protected $fillable = ['customer_id', 'rental_id', 'type', 'points', 'note', 'user_id'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
