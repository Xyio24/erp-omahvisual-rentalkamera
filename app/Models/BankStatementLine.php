<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris mutasi bank. amount positif = uang masuk (kredit di rekening koran). */
class BankStatementLine extends Model
{
    public const STATUSES = ['belum' => 'Belum cocok', 'cocok' => 'Cocok', 'abaikan' => 'Diabaikan'];

    protected $attributes = ['status' => 'belum'];

    protected $fillable = [
        'bank_statement_id', 'account_id', 'date', 'description', 'amount', 'balance', 'fingerprint',
        'status', 'journal_line_id', 'notes', 'matched_by', 'matched_at',
    ];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'decimal:2', 'balance' => 'decimal:2', 'matched_at' => 'datetime'];
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function journalLine(): BelongsTo
    {
        return $this->belongsTo(JournalLine::class);
    }

    public function isIncoming(): bool
    {
        return (float) $this->amount > 0;
    }
}
