<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KpiTarget extends Model
{
    protected $fillable = ['team', 'metric', 'user_id', 'value'];

    protected function casts(): array
    {
        return ['value' => 'float'];
    }
}
