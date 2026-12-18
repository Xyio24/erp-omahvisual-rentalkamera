<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Template checklist harian, misalnya "Buka toko" atau "Tutup toko". */
class ChecklistTemplate extends Model
{
    protected $attributes = ['is_active' => true];

    protected $fillable = ['name', 'shift_id', 'items', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(ChecklistRun::class);
    }

    /** @return list<string> */
    public function itemLabels(): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", (string) $this->items))));
    }
}
