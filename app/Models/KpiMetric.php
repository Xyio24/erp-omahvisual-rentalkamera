<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KpiMetric extends Model
{
    public const UNITS = ['rupiah' => 'Rupiah', 'persen' => 'Persen (%)', 'jumlah' => 'Jumlah'];

    public const DIRECTIONS = ['higher' => 'Makin tinggi makin baik', 'lower' => 'Makin rendah makin baik'];

    public const TARGET_MODES = [
        'pct_change' => 'Naik/turun % dari baseline',
        'pts_change' => 'Naik/turun poin dari baseline',
        'absolute' => 'Angka tetap',
        'keep_baseline' => 'Tidak lebih buruk dari baseline',
    ];

    /** Kunci hitung otomatis dari data rental ERP (aktif hanya bila konektor sudah jalan). */
    public const AUTO_KEYS = [
        'omzet_bersih' => 'Omzet bersih (sewa selesai − diskon)',
        'booking_selesai' => 'Booking selesai',
        'rasio_batal' => 'Rasio batal',
        'repeat' => 'Pelanggan kembali 90 hari',
        'double_booking' => 'Double booking',
    ];

    protected $attributes = ['unit' => 'jumlah', 'direction' => 'higher', 'target_mode' => 'absolute', 'is_active' => true, 'sort' => 0];

    protected $fillable = ['code', 'name', 'formula', 'source', 'unit', 'direction', 'target_mode', 'target_value',
        'baseline', 'baseline_note', 'pic', 'auto_key', 'sort', 'is_active'];

    protected function casts(): array
    {
        return ['target_value' => 'decimal:2', 'baseline' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(KpiEntry::class);
    }

    public function needsBaseline(): bool
    {
        return in_array($this->target_mode, ['pct_change', 'pts_change', 'keep_baseline'], true);
    }

    /** Target akhir (hari 90); null bila butuh baseline yang belum ada. */
    public function finalTarget(): ?float
    {
        $b = $this->baseline !== null ? (float) $this->baseline : null;
        $v = (float) ($this->target_value ?? 0);

        return match ($this->target_mode) {
            'pct_change' => $b === null ? null : $b * (1 + ($this->direction === 'lower' ? -$v : $v) / 100),
            'pts_change' => $b === null ? null : $b + ($this->direction === 'lower' ? -$v : $v),
            'keep_baseline' => $b,
            default => $this->target_value !== null ? $v : null,
        };
    }

    public function getTargetLabelAttribute(): string
    {
        $v = $this->target_value !== null ? rtrim(rtrim(number_format((float) $this->target_value, 2, ',', '.'), '0'), ',') : '';
        $sign = $this->direction === 'lower' ? '−' : '+';

        return match ($this->target_mode) {
            'pct_change' => "{$sign}{$v}% vs baseline",
            'pts_change' => "{$sign}{$v} poin vs baseline",
            'keep_baseline' => $this->direction === 'lower' ? 'Tidak naik dari baseline' : 'Tidak turun dari baseline',
            default => ($this->direction === 'lower' ? '≤ ' : '≥ ').$this->format($this->target_value),
        };
    }

    public function format(float|string|null $value): string
    {
        if ($value === null) {
            return '–';
        }

        return match ($this->unit) {
            'rupiah' => rupiah($value),
            'persen' => rtrim(rtrim(number_format((float) $value, 1, ',', '.'), '0'), ',').'%',
            default => rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ','),
        };
    }
}
