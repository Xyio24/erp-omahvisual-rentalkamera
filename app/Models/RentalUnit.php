<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RentalUnit extends Model
{
    public const STATUSES = [
        'tersedia' => 'Tersedia', 'disewa' => 'Disewa', 'maintenance' => 'Maintenance',
        'rusak' => 'Rusak', 'hilang' => 'Hilang',
    ];

    public const RATE_TYPES = ['24h' => '24 Jam', '12h' => '12 Jam', '6h' => '6 Jam', 'member' => 'Member'];

    protected $attributes = ['status' => 'tersedia', 'owner_type' => 'omah_visual', 'is_active' => true];

    protected $fillable = [
        'code', 'name', 'global_name', 'group_name', 'equipment_type_id', 'brand_id', 'asset_id', 'completeness',
        'position', 'status', 'price_24h', 'price_12h', 'price_6h', 'price_member', 'owner_type', 'investor_id',
        'investor_share_percent', 'notes', 'is_active', 'catalog_product_id',
    ];

    protected function casts(): array
    {
        return [
            'price_24h' => 'decimal:2', 'price_12h' => 'decimal:2', 'price_6h' => 'decimal:2',
            'price_member' => 'decimal:2', 'investor_share_percent' => 'decimal:2', 'is_active' => 'boolean',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function equipmentType(): BelongsTo
    {
        return $this->belongsTo(EquipmentType::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function investor(): BelongsTo
    {
        return $this->belongsTo(Investor::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(UnitLog::class);
    }

    public function catalogProduct(): BelongsTo
    {
        return $this->belongsTo(CatalogProduct::class);
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(UnitBlock::class);
    }

    public function repairs(): HasMany
    {
        return $this->hasMany(UnitRepair::class);
    }

    public function rentalItems(): HasMany
    {
        return $this->hasMany(RentalItem::class);
    }

    public function priceFor(string $rateType): float
    {
        return (float) match ($rateType) {
            '12h' => $this->price_12h ?: $this->price_24h,
            '6h' => $this->price_6h ?: $this->price_12h ?: $this->price_24h,
            'member' => $this->price_member ?: $this->price_24h,
            default => $this->price_24h,
        };
    }

    public function investorShare(): float
    {
        return (float) ($this->investor_share_percent ?? $this->investor?->share_percent ?? 0);
    }

    public function getLabelAttribute(): string
    {
        return trim(($this->code ? "[{$this->code}] " : '').$this->name);
    }
}
