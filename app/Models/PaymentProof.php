<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bukti transfer yang diunggah member; CS/Kasir menerima (dicatat & dijurnal) atau menolak. */
class PaymentProof extends Model
{
    public const STATUSES = ['menunggu' => 'Menunggu verifikasi', 'diterima' => 'Diterima', 'ditolak' => 'Ditolak'];

    protected $attributes = ['status' => 'menunggu'];

    protected $fillable = [
        'rental_id', 'customer_id', 'amount', 'sender_name', 'file_path', 'status', 'account_id',
        'rental_payment_id', 'reviewed_by', 'reviewed_at', 'reject_reason',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'reviewed_at' => 'datetime'];
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
