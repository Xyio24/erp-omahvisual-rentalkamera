<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tugas harian untuk satu staf, dengan tenggat. */
class StaffTask extends Model
{
    public const STATUSES = ['belum' => 'Belum', 'selesai' => 'Selesai', 'batal' => 'Batal'];

    protected $attributes = ['status' => 'belum'];

    protected $fillable = ['title', 'detail', 'assigned_to', 'created_by', 'due_at', 'status', 'completed_at', 'completion_notes'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isOverdue(): bool
    {
        return $this->status === 'belum' && $this->due_at !== null && $this->due_at->isPast();
    }
}
