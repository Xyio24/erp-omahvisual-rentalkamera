<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CctvCamera extends Model
{
    public const STATUSES = ['aktif' => 'Aktif', 'bermasalah' => 'Bermasalah', 'perbaikan' => 'Dalam Perbaikan', 'nonaktif' => 'Nonaktif'];

    protected $attributes = ['status' => 'aktif'];

    protected $fillable = ['code', 'name', 'location', 'brand', 'model', 'recorder', 'channel', 'ip_address', 'retention_days', 'install_date', 'status', 'asset_id', 'notes'];

    protected function casts(): array
    {
        return ['install_date' => 'date'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function checkItems(): HasMany
    {
        return $this->hasMany(CctvCheckItem::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(GaRequest::class);
    }

    public function lastCheckItem()
    {
        return $this->hasOne(CctvCheckItem::class)->latestOfMany();
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
