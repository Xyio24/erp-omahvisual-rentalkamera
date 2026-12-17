<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BriefingAction extends Model
{
    protected $attributes = ['is_done' => false];

    protected $fillable = ['briefing_id', 'action', 'owner', 'due_date', 'is_done'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'is_done' => 'boolean'];
    }

    public function briefing(): BelongsTo
    {
        return $this->belongsTo(Briefing::class);
    }
}
