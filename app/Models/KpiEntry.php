<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KpiEntry extends Model
{
    protected $fillable = ['kpi_metric_id', 'week_start', 'actual', 'note', 'action', 'action_due', 'user_id'];

    protected function casts(): array
    {
        return ['week_start' => 'date', 'action_due' => 'date', 'actual' => 'decimal:2'];
    }

    public function metric(): BelongsTo
    {
        return $this->belongsTo(KpiMetric::class, 'kpi_metric_id');
    }
}
