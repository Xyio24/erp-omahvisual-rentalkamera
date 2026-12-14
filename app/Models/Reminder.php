<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reminder extends Model
{
    protected $attributes = ['is_done' => false];

    protected $fillable = ['customer_id', 'title', 'note', 'due_date', 'is_done', 'done_at', 'assigned_to', 'created_by'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'is_done' => 'boolean', 'done_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
