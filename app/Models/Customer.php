<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    public const SEGMENTS = ['mahasiswa' => 'Mahasiswa', 'pelajar' => 'Pelajar', 'pekerja' => 'Pekerja', 'umum' => 'Umum'];

    protected $fillable = ['name', 'phone', 'id_number', 'instagram', 'address', 'segment', 'is_member', 'is_blacklisted', 'notes', 'birth_date', 'source', 'campaign_id', 'tags'];

    public const SOURCES = [
        'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'google' => 'Google / Maps', 'teman' => 'Rekomendasi teman',
        'walk_in' => 'Datang langsung', 'whatsapp' => 'WhatsApp', 'event' => 'Event / kampus', 'lainnya' => 'Lainnya',
    ];

    protected function casts(): array
    {
        return ['is_member' => 'boolean', 'is_blacklisted' => 'boolean', 'birth_date' => 'date'];
    }

    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class);
    }

    public function loyaltyPoints(): HasMany
    {
        return $this->hasMany(LoyaltyPoint::class);
    }

    public function interactions(): HasMany
    {
        return $this->hasMany(CustomerInteraction::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    public function hamperRecipients(): HasMany
    {
        return $this->hasMany(HamperRecipient::class);
    }

    public function campaign(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function waLink(string $template = 'umum'): ?string
    {
        return wa_link($this->phone, wa_template($template), $this->name);
    }
}
