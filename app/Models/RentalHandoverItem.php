<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalHandoverItem extends Model
{
    public const ISSUES = ['rusak' => 'Kerusakan', 'hilang' => 'Hilang', 'selisih' => 'Selisih kelengkapan'];

    public const VERIFICATIONS = [
        'belum' => 'Belum diverifikasi', 'terkonfirmasi' => 'Terkonfirmasi', 'bukan_petugas' => 'Bukan kesalahan petugas',
        'tidak_terbukti' => 'Tidak terbukti',
    ];

    protected $fillable = ['rental_handover_id', 'rental_item_id', 'rental_unit_id', 'issue_type', 'issue_verification', 'issue_note'];

    public function handover(): BelongsTo
    {
        return $this->belongsTo(RentalHandover::class, 'rental_handover_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(RentalUnit::class, 'rental_unit_id');
    }
}
