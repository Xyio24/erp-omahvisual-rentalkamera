<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleLog extends Model
{
    public const TYPES = [
        'bbm' => 'BBM', 'tol_parkir' => 'Tol / Parkir', 'servis' => 'Servis', 'pajak' => 'Pajak / STNK / KIR',
        'cuci' => 'Cuci', 'km' => 'Catat KM saja', 'lainnya' => 'Lainnya',
    ];

    protected $fillable = ['vehicle_id', 'date', 'type', 'km', 'amount', 'expense_account_id', 'payment_account_id', 'journal_id', 'ga_request_id', 'receipt_path', 'notes', 'user_id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'decimal:2'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payment_account_id');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    public function gaRequest(): BelongsTo
    {
        return $this->belongsTo(GaRequest::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
