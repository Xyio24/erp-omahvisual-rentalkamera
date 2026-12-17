<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Briefing extends Model
{
    protected $fillable = ['meeting_date', 'leader', 'incidents', 'problems', 'decisions', 'notes', 'user_id'];

    protected function casts(): array
    {
        return ['meeting_date' => 'date'];
    }

    public function actions(): HasMany
    {
        return $this->hasMany(BriefingAction::class);
    }
}
