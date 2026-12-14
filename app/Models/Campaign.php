<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Campaign extends Model
{
    public const CHANNELS = [
        'instagram_ads' => 'Instagram Ads', 'tiktok_ads' => 'TikTok Ads', 'endorse' => 'Endorse / KOL',
        'event' => 'Event / Sponsorship', 'whatsapp' => 'WhatsApp Blast', 'offline' => 'Offline (brosur, banner)', 'lainnya' => 'Lainnya',
    ];

    public const STATUSES = ['rencana' => 'Rencana', 'berjalan' => 'Berjalan', 'selesai' => 'Selesai'];

    protected $attributes = ['status' => 'rencana', 'budget' => 0];

    protected $fillable = ['name', 'channel', 'objective', 'start_date', 'end_date', 'budget', 'status', 'notes'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'budget' => 'decimal:2'];
    }

    public function promos(): HasMany
    {
        return $this->hasMany(Promo::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function contents(): HasMany
    {
        return $this->hasMany(Content::class);
    }
}
