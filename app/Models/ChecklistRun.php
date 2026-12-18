<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pengisian checklist untuk satu tanggal. items = [{label, done, note}] disalin dari template. */
class ChecklistRun extends Model
{
    protected $fillable = ['checklist_template_id', 'date', 'items', 'user_id', 'completed_at'];

    protected function casts(): array
    {
        return ['date' => 'date', 'items' => 'array', 'completed_at' => 'datetime'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(ChecklistTemplate::class, 'checklist_template_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function doneCount(): int
    {
        return count(array_filter($this->items ?? [], fn (array $item) => ! empty($item['done'])));
    }
}
