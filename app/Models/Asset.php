<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Asset extends Model
{
    public const STATUSES = ['aktif' => 'Aktif', 'hilang' => 'Hilang', 'dijual' => 'Dijual', 'dihapus' => 'Dihapus'];

    public const CONDITIONS = ['baik' => 'Baik', 'maintenance' => 'Maintenance', 'rusak' => 'Rusak'];

    protected $attributes = ['status' => 'aktif', 'condition' => 'baik', 'owner_type' => 'omah_visual', 'quantity' => 1, 'residual_value' => 0, 'opening_accumulated' => 0];

    protected $fillable = [
        'code', 'name', 'purchase_date', 'asset_category_id', 'brand_id', 'equipment_type_id', 'serial_number',
        'completeness', 'acquisition_note', 'is_depreciable', 'quantity', 'unit_price', 'cost', 'residual_value',
        'useful_life_months', 'opening_accumulated', 'opening_date', 'payment_account_id', 'condition', 'status',
        'owner_type', 'investor_id', 'purchase_journal_id', 'disposal_date', 'disposal_journal_id', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date', 'opening_date' => 'date', 'disposal_date' => 'date',
            'is_depreciable' => 'boolean', 'unit_price' => 'decimal:2', 'cost' => 'decimal:2',
            'residual_value' => 'decimal:2', 'opening_accumulated' => 'decimal:2',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function equipmentType(): BelongsTo
    {
        return $this->belongsTo(EquipmentType::class);
    }

    public function investor(): BelongsTo
    {
        return $this->belongsTo(Investor::class);
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payment_account_id');
    }

    public function depreciations(): HasMany
    {
        return $this->hasMany(AssetDepreciation::class);
    }

    public function rentalUnit(): HasOne
    {
        return $this->hasOne(RentalUnit::class);
    }

    public function depreciableAmount(): float
    {
        return max(0, (float) $this->cost - (float) $this->residual_value);
    }

    /** Penyusutan per bulan: garis lurus, dibulatkan ke Rp10.000 (sesuai pembukuan lama). */
    public function monthlyDepreciation(): float
    {
        if (! $this->is_depreciable || ! $this->useful_life_months) {
            return 0;
        }

        return round($this->depreciableAmount() / $this->useful_life_months, -4);
    }

    /** Bulan ke-berapa penyusutan pada (tahun, bulan). Mulai bulan SETELAH bulan pembelian. */
    public function depreciationMonthIndex(int $year, int $month): int
    {
        $p = $this->purchase_date;

        return ($year - $p->year) * 12 + ($month - $p->month);
    }

    /** Akumulasi penyusutan menurut jadwal sampai akhir (tahun, bulan). */
    public function scheduledAccumulated(int $year, int $month): float
    {
        if (! $this->is_depreciable || ! $this->useful_life_months) {
            return 0;
        }
        $n = min(max($this->depreciationMonthIndex($year, $month), 0), $this->useful_life_months);
        if ($n >= $this->useful_life_months) {
            return $this->depreciableAmount();
        }

        return min($n * $this->monthlyDepreciation(), $this->depreciableAmount());
    }

    /** Besar penyusutan yang seharusnya dibukukan pada (tahun, bulan). */
    public function depreciationFor(int $year, int $month): float
    {
        $prev = Carbon::create($year, $month, 1)->subMonth();

        return $this->scheduledAccumulated($year, $month) - $this->scheduledAccumulated($prev->year, $prev->month);
    }

    public function accumulatedDepreciation(): float
    {
        $posted = array_key_exists('depreciations_sum_amount', $this->attributes)
            ? (float) $this->attributes['depreciations_sum_amount']
            : (float) $this->depreciations()->sum('amount');

        return (float) $this->opening_accumulated + $posted;
    }

    public function bookValue(): float
    {
        return (float) $this->cost - $this->accumulatedDepreciation();
    }

    public function expiryDate(): ?Carbon
    {
        if (! $this->is_depreciable || ! $this->useful_life_months) {
            return null;
        }

        return $this->purchase_date->copy()->startOfMonth()->addMonths($this->useful_life_months + 1)->subDay();
    }
}
