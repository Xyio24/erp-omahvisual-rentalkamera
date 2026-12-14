<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UnitLog extends Model
{
    public const TYPES = [
        'cek' => 'Cek / Absensi', 'maintenance' => 'Masuk Maintenance', 'perbaikan_selesai' => 'Perbaikan Selesai',
        'rusak' => 'Rusak', 'hilang' => 'Hilang',
    ];

    protected $fillable = ['rental_unit_id', 'date', 'type', 'cost', 'payment_account_id', 'journal_id', 'notes', 'user_id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'cost' => 'decimal:2'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(RentalUnit::class, 'rental_unit_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
