<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    public const STATUSES = ['hadir' => 'Hadir', 'telat' => 'Telat', 'izin' => 'Izin', 'sakit' => 'Sakit', 'alpa' => 'Tidak hadir', 'libur' => 'Libur'];

    protected $attributes = ['status' => 'hadir', 'late_minutes' => 0];

    protected $fillable = ['employee_id', 'date', 'clock_in', 'clock_out', 'late_minutes', 'status', 'notes', 'corrected_by'];

    protected function casts(): array
    {
        return ['date' => 'date', 'clock_in' => 'datetime', 'clock_out' => 'datetime', 'late_minutes' => 'integer'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function getStatusBadgeAttribute(): string
    {
        return ['hadir' => 'badge-green', 'telat' => 'badge-amber', 'alpa' => 'badge-red', 'izin' => 'badge-blue', 'sakit' => 'badge-blue'][$this->status] ?? 'badge-gray';
    }
}
