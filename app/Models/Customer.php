<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;

/** Pelanggan. Bisa punya akun member (login katalog) bila password terisi. */
class Customer extends Authenticatable
{
    public const SEGMENTS = ['mahasiswa' => 'Mahasiswa', 'pelajar' => 'Pelajar', 'pekerja' => 'Pekerja', 'umum' => 'Umum'];

    protected $fillable = ['name', 'phone', 'id_number', 'instagram', 'address', 'segment', 'is_member', 'is_blacklisted', 'notes', 'birth_date', 'source', 'campaign_id', 'tags', 'email', 'password', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    public const SOURCES = [
        'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'google' => 'Google / Maps', 'teman' => 'Rekomendasi teman',
        'walk_in' => 'Datang langsung', 'whatsapp' => 'WhatsApp', 'event' => 'Event / kampus', 'lainnya' => 'Lainnya',
    ];

    protected function casts(): array
    {
        return ['is_member' => 'boolean', 'is_blacklisted' => 'boolean', 'birth_date' => 'date', 'password' => 'hashed', 'last_login_at' => 'datetime'];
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

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function hasAccount(): bool
    {
        return $this->password !== null;
    }

    public function paymentProofs(): HasMany
    {
        return $this->hasMany(PaymentProof::class);
    }

    /**
     * Variasi penulisan nomor yang sama (0812…, 62812…, +62812…, 812…), untuk pencarian.
     *
     * @return list<string>
     */
    public static function phoneVariants(string $phone): array
    {
        $digits = preg_replace('/\D/', '', $phone);
        $local = match (true) {
            str_starts_with($digits, '62') => substr($digits, 2),
            str_starts_with($digits, '0') => substr($digits, 1),
            default => $digits,
        };

        return $local === '' ? [] : ['0'.$local, '62'.$local, '+62'.$local, $local];
    }

    /**
     * Nomor yang sama walau ditulis dengan spasi, tanda hubung, titik, kurung atau awalan +62/62/0.
     */
    public function scopeWherePhone(Builder $query, string $phone): void
    {
        $variants = array_values(array_unique(array_map(fn ($v) => ltrim($v, '+'), self::phoneVariants($phone))));
        $digits = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '.', ''), '+', ''), '(', ''), ')', '')";
        $variants ? $query->whereIn(DB::raw($digits), $variants) : $query->whereRaw('1 = 0');
    }

    public static function normalizePhone(string $phone): string
    {
        return self::phoneVariants($phone)[0] ?? '';
    }

    public function waLink(string $template = 'umum'): ?string
    {
        return wa_link($this->phone, wa_template($template), $this->name);
    }
}
