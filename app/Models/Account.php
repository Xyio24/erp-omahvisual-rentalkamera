<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    public const TYPES = [
        'aset' => 'Aset',
        'kewajiban' => 'Kewajiban',
        'ekuitas' => 'Ekuitas',
        'pendapatan' => 'Pendapatan',
        'beban' => 'Beban',
    ];

    public const GROUPS = [
        'ASET LANCAR', 'ASET TETAP', 'KEWAJIBAN', 'EKUITAS',
        'PENDAPATAN', 'BEBAN LANGSUNG', 'BEBAN TIDAK LANGSUNG',
    ];

    protected $fillable = ['code', 'name', 'type', 'group', 'normal_balance', 'is_cash', 'is_active', 'description'];

    protected function casts(): array
    {
        return ['is_cash' => 'boolean', 'is_active' => 'boolean'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function isIncomeStatement(): bool
    {
        return in_array($this->type, ['pendapatan', 'beban']);
    }

    public function scopeCash(Builder $q): Builder
    {
        return $q->where('is_cash', true)->where('is_active', true)->orderBy('code');
    }

    public static function byCode(string $code): self
    {
        return static::where('code', $code)->firstOrFail();
    }

    public function getLabelAttribute(): string
    {
        return "{$this->code} - {$this->name}";
    }
}
