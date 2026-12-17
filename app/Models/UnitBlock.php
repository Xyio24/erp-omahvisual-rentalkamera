<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Blokir jadwal: unit tidak bisa dibooking pada rentang starts_at–ends_at. */
class UnitBlock extends Model
{
    protected $fillable = ['rental_unit_id', 'starts_at', 'ends_at', 'reason', 'user_id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(RentalUnit::class, 'rental_unit_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Blokir yang beririsan dengan rentang waktu [$from, $to). */
    public function scopeOverlapping(Builder $query, mixed $from, mixed $to): void
    {
        $query->where('starts_at', '<', $to)->where('ends_at', '>', $from);
    }
}
