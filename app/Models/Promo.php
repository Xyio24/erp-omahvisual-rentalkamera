<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Promo extends Model
{
    protected $attributes = ['type' => 'percent', 'min_total' => 0, 'is_active' => true];

    protected $fillable = ['code', 'name', 'campaign_id', 'type', 'value', 'min_total', 'max_discount', 'start_date', 'end_date', 'quota', 'is_active'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date', 'end_date' => 'date', 'is_active' => 'boolean',
            'value' => 'decimal:2', 'min_total' => 'decimal:2', 'max_discount' => 'decimal:2',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class);
    }

    public function setCodeAttribute($value): void
    {
        $this->attributes['code'] = strtoupper(trim((string) $value));
    }

    public function getValueLabelAttribute(): string
    {
        return $this->type === 'percent' ? rtrim(rtrim(number_format((float) $this->value, 2, ',', '.'), '0'), ',').'%' : rupiah($this->value);
    }

    /** Jumlah pemakaian (invoice yang tidak batal), kecuali invoice tertentu. */
    public function usedCount(?int $exceptRentalId = null): int
    {
        return $this->rentals()->where('status', '!=', 'batal')
            ->when($exceptRentalId, fn ($q) => $q->where('id', '!=', $exceptRentalId))->count();
    }

    /** Pesan error bila promo tidak bisa dipakai, null bila valid. */
    public function invalidReason(float $subtotal, $date, ?int $exceptRentalId = null): ?string
    {
        $d = Carbon::parse($date)->startOfDay();
        if (! $this->is_active) {
            return "Kode promo {$this->code} sudah tidak aktif.";
        }
        if ($this->start_date && $d->lt($this->start_date)) {
            return "Kode promo {$this->code} baru berlaku mulai ".$this->start_date->format('d/m/Y').'.';
        }
        if ($this->end_date && $d->gt($this->end_date)) {
            return "Kode promo {$this->code} sudah berakhir ".$this->end_date->format('d/m/Y').'.';
        }
        if ($this->quota !== null && $this->usedCount($exceptRentalId) >= $this->quota) {
            return "Kuota kode promo {$this->code} sudah habis.";
        }
        if ($subtotal < (float) $this->min_total) {
            return "Kode promo {$this->code} butuh minimal transaksi ".rupiah($this->min_total).'.';
        }

        return null;
    }

    public function discountFor(float $subtotal): float
    {
        $d = $this->type === 'percent' ? $subtotal * (float) $this->value / 100 : (float) $this->value;
        if ($this->max_discount !== null) {
            $d = min($d, (float) $this->max_discount);
        }

        return round(min($d, $subtotal));
    }
}
