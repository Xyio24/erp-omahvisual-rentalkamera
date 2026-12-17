<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Competitor extends Model
{
    protected $attributes = ['price_basis' => '24 jam', 'is_outside_city' => false];

    protected $fillable = ['name', 'area', 'is_outside_city', 'equipment', 'price_min', 'price_max', 'price_basis',
        'package_contents', 'requirements', 'delivery', 'booking_method', 'rating', 'review_count', 'review_themes',
        'source_url', 'source_date', 'checked_at', 'notes'];

    protected function casts(): array
    {
        return ['is_outside_city' => 'boolean', 'price_min' => 'decimal:2', 'price_max' => 'decimal:2',
            'rating' => 'decimal:1', 'checked_at' => 'date'];
    }

    public function getPriceLabelAttribute(): string
    {
        if ($this->price_min === null && $this->price_max === null) {
            return '–';
        }
        $min = $this->price_min !== null ? rupiah($this->price_min) : null;
        $max = $this->price_max !== null && (float) $this->price_max !== (float) $this->price_min ? rupiah($this->price_max) : null;

        return trim(($min ?? '').($min && $max ? ' – ' : '').($max ?? '')).' / '.$this->price_basis;
    }
}
