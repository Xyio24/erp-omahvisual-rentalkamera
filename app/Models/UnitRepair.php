<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Servis alat ke teknisi / tempat servis. */
class UnitRepair extends Model
{
    public const STATUSES = ['proses' => 'Dalam servis', 'selesai' => 'Selesai (bisa dipakai)', 'gagal' => 'Tidak bisa diperbaiki', 'batal' => 'Batal'];

    protected $attributes = ['status' => 'proses', 'cost' => 0];

    protected $fillable = [
        'rental_unit_id', 'sent_at', 'workshop', 'complaint', 'estimated_done_at', 'status', 'finished_at',
        'cost', 'unit_log_id', 'result_notes', 'user_id',
    ];

    protected function casts(): array
    {
        return ['sent_at' => 'date', 'estimated_done_at' => 'date', 'finished_at' => 'date', 'cost' => 'decimal:2'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(RentalUnit::class, 'rental_unit_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOverdue(): bool
    {
        return $this->status === 'proses' && $this->estimated_done_at?->isPast() && ! $this->estimated_done_at->isToday();
    }
}
