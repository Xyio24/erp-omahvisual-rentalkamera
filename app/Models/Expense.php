<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    protected $fillable = ['number', 'date', 'expense_account_id', 'payment_account_id', 'amount', 'description', 'vendor', 'receipt_path', 'journal_id', 'user_id', 'marketing_type', 'campaign_id', 'hamper_program_id'];

    public const MARKETING_TYPES = [
        'iklan' => 'Iklan berbayar (Ads)', 'endorse' => 'Endorse / KOL', 'hampers' => 'Hampers & reward', 'konten' => 'Produksi konten',
        'event' => 'Event / sponsorship', 'cetak' => 'Cetak (brosur, banner, stiker)', 'lainnya' => 'Lainnya',
    ];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'decimal:2'];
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function hamperProgram(): BelongsTo
    {
        return $this->belongsTo(HamperProgram::class);
    }
}
