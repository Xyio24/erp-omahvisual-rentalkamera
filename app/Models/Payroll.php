<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payroll extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'posted' => 'Diposting (belum dibayar)', 'paid' => 'Dibayar'];

    protected $attributes = ['status' => 'draft'];

    protected $fillable = ['period_id', 'status', 'posted_date', 'journal_id', 'paid_at', 'paid_account_id', 'paid_journal_id', 'notes'];

    protected function casts(): array
    {
        return ['posted_date' => 'date', 'paid_at' => 'datetime'];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function paidAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'paid_account_id');
    }

    public function totals(): array
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();

        return [
            'gross' => $items->sum(fn ($i) => $i->gross()),
            'advance' => (float) $items->sum('advance_deduction'),
            'other' => (float) $items->sum('other_deduction'),
            'net' => $items->sum(fn ($i) => $i->net()),
        ];
    }
}
