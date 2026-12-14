<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvestorSettlement extends Model
{
    protected $fillable = [
        'investor_id', 'period_id', 'gross_revenue', 'amount', 'details', 'journal_id', 'paid_at', 'paid_account_id', 'paid_journal_id',
    ];

    protected function casts(): array
    {
        return ['gross_revenue' => 'decimal:2', 'amount' => 'decimal:2', 'details' => 'array', 'paid_at' => 'datetime'];
    }

    public function investor(): BelongsTo
    {
        return $this->belongsTo(Investor::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }
}
