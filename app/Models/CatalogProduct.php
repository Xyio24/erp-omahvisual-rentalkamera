<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/** Produk katalog online: kumpulan unit sejenis. Harga diambil dari unit-unitnya. */
class CatalogProduct extends Model
{
    protected $attributes = ['is_published' => false, 'sort' => 0];

    protected $fillable = ['slug', 'name', 'category', 'description', 'includes', 'photo_path', 'is_published', 'sort'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function units(): HasMany
    {
        return $this->hasMany(RentalUnit::class);
    }

    /** Unit yang boleh disewakan online (aktif, tidak rusak/hilang). */
    public function rentableUnits(): HasMany
    {
        return $this->units()->where('is_active', true)->whereNotIn('status', ['rusak', 'hilang']);
    }

    /** Harga termurah untuk tarif ini di antara unit yang bisa disewa. */
    public function priceFrom(string $rateType = '24h'): float
    {
        $units = $this->relationLoaded('rentableUnits') ? $this->rentableUnits : $this->rentableUnits()->get();

        return (float) ($units->map(fn (RentalUnit $u) => $u->priceFor($rateType))->filter()->min() ?? 0);
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }
}
