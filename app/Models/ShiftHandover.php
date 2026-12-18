<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Serah terima shift: hitung kas laci vs pergerakan Kas Tunai di sistem, catatan, konfirmasi penerima. */
class ShiftHandover extends Model
{
    protected $fillable = [
        'user_id', 'shift_id', 'period_start', 'period_end', 'opening_cash', 'cash_in', 'cash_out', 'counted_cash',
        'notes', 'received_by', 'received_at', 'receiver_notes',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'datetime', 'period_end' => 'datetime', 'received_at' => 'datetime',
            'opening_cash' => 'decimal:2', 'cash_in' => 'decimal:2', 'cash_out' => 'decimal:2', 'counted_cash' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function expectedCash(): float
    {
        return (float) $this->opening_cash + (float) $this->cash_in - (float) $this->cash_out;
    }

    /** Selisih kas: positif = lebih, negatif = kurang. */
    public function difference(): float
    {
        return round((float) $this->counted_cash - $this->expectedCash(), 2);
    }

    public function isReceived(): bool
    {
        return $this->received_at !== null;
    }
}
