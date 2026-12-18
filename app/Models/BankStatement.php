<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu file mutasi rekening yang diunggah. */
class BankStatement extends Model
{
    public const BANKS = ['bca' => 'BCA', 'bri' => 'BRI'];

    protected $fillable = ['account_id', 'bank', 'original_name', 'date_from', 'date_to', 'line_count', 'skipped_count', 'user_id'];

    protected function casts(): array
    {
        return ['date_from' => 'date', 'date_to' => 'date'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class);
    }
}
