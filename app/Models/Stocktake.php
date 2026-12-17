<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sesi stock opname: semua unit aktif dicocokkan dengan kondisi fisik. */
class Stocktake extends Model
{
    protected $attributes = ['status' => 'berjalan'];

    protected $fillable = ['date', 'status', 'notes', 'user_id', 'finished_at'];

    protected function casts(): array
    {
        return ['date' => 'date', 'finished_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(StocktakeItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
