<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Vehicle extends Model
{
    public const TYPES = ['mobil' => 'Mobil', 'motor' => 'Motor'];

    public const STATUSES = ['aktif' => 'Aktif', 'servis' => 'Sedang Servis', 'nonaktif' => 'Nonaktif'];

    /** Dokumen dengan jatuh tempo => label */
    public const DUE_FIELDS = [
        'tax_due_date' => 'Pajak tahunan', 'stnk_due_date' => 'STNK 5 tahunan',
        'kir_due_date' => 'KIR', 'insurance_due_date' => 'Asuransi',
    ];

    /** Pengingat muncul bila jatuh tempo <= N hari lagi */
    public const REMIND_DAYS = 30;

    public const REMIND_KM = 500;

    protected $attributes = ['type' => 'mobil', 'status' => 'aktif', 'current_km' => 0];

    protected $fillable = [
        'plate_number', 'name', 'type', 'brand', 'year', 'color', 'chassis_number', 'engine_number', 'holder',
        'tax_due_date', 'stnk_due_date', 'kir_due_date', 'insurance_due_date', 'current_km', 'last_service_date',
        'last_service_km', 'service_interval_km', 'service_interval_months', 'status', 'asset_id', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'tax_due_date' => 'date', 'stnk_due_date' => 'date', 'kir_due_date' => 'date',
            'insurance_due_date' => 'date', 'last_service_date' => 'date',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(VehicleLog::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(GaRequest::class);
    }

    public function nextServiceKm(): ?int
    {
        return $this->service_interval_km ? (int) ($this->last_service_km ?? 0) + (int) $this->service_interval_km : null;
    }

    public function nextServiceDate(): ?Carbon
    {
        return $this->service_interval_months && $this->last_service_date
            ? $this->last_service_date->copy()->addMonths($this->service_interval_months) : null;
    }

    /**
     * Daftar pengingat: [['label' => .., 'date' => Carbon|null, 'overdue' => bool, 'text' => ..], ...]
     */
    public function reminders(?Carbon $today = null): array
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $out = [];
        foreach (self::DUE_FIELDS as $field => $label) {
            $d = $this->{$field};
            if ($d && $d->lte($today->copy()->addDays(self::REMIND_DAYS))) {
                $days = (int) $today->diffInDays($d, false);
                $out[] = ['label' => $label, 'overdue' => $days < 0,
                    'text' => $days < 0 ? 'lewat '.abs($days).' hari ('.$d->format('d/m/Y').')' : ($days === 0 ? 'hari ini' : "$days hari lagi (".$d->format('d/m/Y').')')];
            }
        }
        $nextKm = $this->nextServiceKm();
        $nextDate = $this->nextServiceDate();
        if ($nextKm && $this->current_km >= $nextKm - self::REMIND_KM) {
            $left = $nextKm - (int) $this->current_km;
            $out[] = ['label' => 'Servis berkala', 'overdue' => $left < 0,
                'text' => $left < 0 ? 'lewat '.number_format(-$left, 0, ',', '.').' km' : 'sisa '.number_format($left, 0, ',', '.').' km (servis di '.number_format($nextKm, 0, ',', '.').' km)'];
        } elseif ($nextDate && $nextDate->lte($today->copy()->addDays(14))) {
            $days = (int) $today->diffInDays($nextDate, false);
            $out[] = ['label' => 'Servis berkala', 'overdue' => $days < 0,
                'text' => $days < 0 ? 'lewat '.abs($days).' hari' : "$days hari lagi (".$nextDate->format('d/m/Y').')'];
        }

        return $out;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
