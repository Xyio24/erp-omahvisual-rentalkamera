<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StocktakeItem extends Model
{
    public const RESULTS = ['ada' => 'Ada & lengkap', 'kurang_lengkap' => 'Ada, kurang lengkap', 'rusak' => 'Ada, rusak', 'tidak_ada' => 'Tidak ditemukan'];

    protected $fillable = ['stocktake_id', 'rental_unit_id', 'expected_status', 'expected_position', 'result', 'position', 'notes'];

    public function stocktake(): BelongsTo
    {
        return $this->belongsTo(Stocktake::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(RentalUnit::class, 'rental_unit_id');
    }

    /** Unit sedang disewa saat opname dimulai: wajar tidak ada di rak. */
    public function isOutOnRent(): bool
    {
        return $this->expected_status === 'disewa';
    }

    /** Selisih yang perlu ditindaklanjuti. */
    public function isDiscrepancy(): bool
    {
        return ! $this->isOutOnRent() && in_array($this->result, ['kurang_lengkap', 'rusak', 'tidak_ada'], true);
    }
}
