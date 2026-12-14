<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Period extends Model
{
    public const MONTHS = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    protected $fillable = ['year', 'month', 'start_date', 'end_date', 'status', 'closed_at', 'closed_by'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'closed_at' => 'datetime'];
    }

    public static function forDate($date): self
    {
        $d = Carbon::parse($date);

        return static::firstOrCreate(
            ['year' => $d->year, 'month' => $d->month],
            ['start_date' => $d->copy()->startOfMonth()->toDateString(), 'end_date' => $d->copy()->endOfMonth()->toDateString(), 'status' => 'open'],
        );
    }

    public static function isDateClosed($date): bool
    {
        $d = Carbon::parse($date);

        return static::where('year', $d->year)->where('month', $d->month)->where('status', 'closed')->exists();
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    public function getNameAttribute(): string
    {
        return self::MONTHS[$this->month].' '.$this->year;
    }
}
