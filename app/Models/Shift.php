<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Daftar shift kerja, misalnya Pagi 08:00–16:00. Jam selesai < jam mulai = lewat tengah malam. */
class Shift extends Model
{
    protected $attributes = ['is_active' => true];

    protected $fillable = ['name', 'start_time', 'end_time', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ShiftSchedule::class);
    }

    public function startsOn(CarbonInterface|string $date): Carbon
    {
        return Carbon::parse(Carbon::parse($date)->toDateString().' '.$this->start_time);
    }

    public function endsOn(CarbonInterface|string $date): Carbon
    {
        $end = Carbon::parse(Carbon::parse($date)->toDateString().' '.$this->end_time);

        return $end->lte($this->startsOn($date)) ? $end->addDay() : $end;
    }

    public function getLabelAttribute(): string
    {
        return $this->name.' ('.substr($this->start_time, 0, 5).'–'.substr($this->end_time, 0, 5).')';
    }
}
