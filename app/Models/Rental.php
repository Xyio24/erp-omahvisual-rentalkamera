<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rental extends Model
{
    public const STATUSES = ['booking' => 'Booking', 'disewa' => 'Di Sewa', 'selesai' => 'Selesai', 'batal' => 'Batal'];

    protected $attributes = ['status' => 'booking', 'discount' => 0, 'promo_discount' => 0, 'points_redeemed' => 0, 'points_discount' => 0, 'late_fee' => 0, 'damage_fee' => 0, 'paid' => 0];

    protected $fillable = [
        'number', 'customer_id', 'pickup_at', 'due_at', 'picked_up_at', 'returned_at', 'status', 'has_issue',
        'subtotal', 'discount', 'promo_id', 'promo_discount', 'points_redeemed', 'points_discount', 'late_fee', 'damage_fee', 'total', 'paid', 'guarantee', 'guarantee_returned_at', 'notes', 'user_id', 'confirmed_by', 'confirmed_at', 'source', 'payment_due_at',
        'revenue_journal_id',
    ];

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime', 'payment_due_at' => 'datetime', 'guarantee_returned_at' => 'datetime', 'pickup_at' => 'datetime', 'due_at' => 'datetime', 'picked_up_at' => 'datetime', 'returned_at' => 'datetime',
            'has_issue' => 'boolean', 'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'late_fee' => 'decimal:2',
            'damage_fee' => 'decimal:2', 'total' => 'decimal:2', 'paid' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RentalItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(RentalPayment::class);
    }

    public function paymentProofs(): HasMany
    {
        return $this->hasMany(PaymentProof::class);
    }

    /** Riwayat komunikasi / follow-up untuk invoice ini. */
    public function interactions(): HasMany
    {
        return $this->hasMany(CustomerInteraction::class);
    }

    /** Jaminan sudah diserahkan customer (alat sudah diambil) dan belum dikembalikan toko. */
    public function isGuaranteeHeld(): bool
    {
        return filled($this->guarantee) && $this->guarantee_returned_at === null && in_array($this->status, ['disewa', 'selesai'], true);
    }

    public function isOnline(): bool
    {
        return $this->source === 'online';
    }

    public function handovers(): HasMany
    {
        return $this->hasMany(RentalHandover::class);
    }

    /** Pelaksana konfirmasi booking (dasar atribusi KPI CS), bukan pembuat invoice. */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function balance(): float
    {
        return (float) $this->total - (float) $this->paid;
    }

    /** Label status seperti di kasir lama: AMAN LNS / AMAN BLM LNS / BOOKING DP, dst. */
    public function getStatusLabelAttribute(): string
    {
        $paidUp = $this->balance() <= 0;

        return match ($this->status) {
            'booking' => (float) $this->paid > 0 ? 'Booking DP' : 'Booking',
            'disewa' => $paidUp ? 'Di Sewa (Lunas)' : 'Di Sewa (Belum Lunas)',
            'selesai' => $paidUp ? 'Aman Lunas' : 'Aman Belum Lunas',
            default => self::STATUSES[$this->status] ?? $this->status,
        };
    }

    public function isOverdue(): bool
    {
        return $this->status === 'disewa' && $this->due_at->isPast();
    }

    public function promo(): BelongsTo
    {
        return $this->belongsTo(Promo::class);
    }
}
