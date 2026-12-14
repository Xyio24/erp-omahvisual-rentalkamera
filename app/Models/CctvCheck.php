<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CctvCheck extends Model
{
    protected $fillable = ['checked_at', 'recorder_ok', 'recording_days', 'notes', 'user_id'];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime', 'recorder_ok' => 'boolean'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(CctvCheckItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function problemCount(): int
    {
        return $this->items->where('result', '!=', 'ok')->count();
    }
}
