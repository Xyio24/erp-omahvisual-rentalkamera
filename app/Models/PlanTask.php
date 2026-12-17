<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanTask extends Model
{
    public const STATUSES = ['belum' => 'Belum', 'jalan' => 'Berjalan', 'selesai' => 'Selesai', 'terhambat' => 'Terhambat'];

    protected $attributes = ['status' => 'belum'];

    protected $fillable = ['week_no', 'focus', 'title', 'detail', 'output', 'pic', 'due_date', 'status', 'notes'];

    protected function casts(): array
    {
        return ['due_date' => 'date'];
    }

    public function getStatusBadgeAttribute(): string
    {
        return ['belum' => 'badge-gray', 'jalan' => 'badge-blue', 'selesai' => 'badge-green', 'terhambat' => 'badge-red'][$this->status] ?? 'badge-gray';
    }
}
