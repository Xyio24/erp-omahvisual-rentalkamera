<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HamperProgram extends Model
{
    public const STATUSES = ['rencana' => 'Rencana', 'berjalan' => 'Berjalan', 'selesai' => 'Selesai'];

    protected $attributes = ['status' => 'rencana', 'budget_per_package' => 0];

    protected $fillable = [
        'name', 'occasion', 'send_date', 'min_rentals', 'min_spent', 'count_from', 'count_to', 'segments',
        'budget_per_package', 'package_contents', 'status', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'send_date' => 'date', 'count_from' => 'date', 'count_to' => 'date', 'segments' => 'array',
            'min_spent' => 'decimal:2', 'budget_per_package' => 'decimal:2',
        ];
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(HamperRecipient::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** Ringkasan kriteria untuk ditampilkan. */
    public function criteriaLabel(): string
    {
        $parts = [];
        if ($this->min_rentals) {
            $parts[] = "min. {$this->min_rentals}x sewa";
        }
        if ((float) $this->min_spent > 0) {
            $parts[] = 'min. belanja '.rupiah($this->min_spent);
        }
        if ($this->segments) {
            $labels = \App\Services\CustomerAnalytics::SEGMENTS;
            $parts[] = 'segmen '.collect($this->segments)->map(fn ($s) => $labels[$s]['label'] ?? $s)->implode('/');
        }
        $period = $this->count_from || $this->count_to
            ? ' (transaksi '.($this->count_from?->format('d/m/Y') ?? 'awal').' – '.($this->count_to?->format('d/m/Y') ?? 'sekarang').')' : '';

        return ($parts ? implode(', ', $parts) : 'semua customer yang pernah sewa').$period;
    }
}
