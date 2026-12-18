<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerInteraction extends Model
{
    public const CHANNELS = ['whatsapp' => 'WhatsApp', 'telepon' => 'Telepon', 'instagram' => 'Instagram DM', 'langsung' => 'Tatap muka', 'lainnya' => 'Lainnya'];

    public const PURPOSES = [
        'follow_up' => 'Follow-up', 'promo' => 'Tawarkan promo', 'ulang_tahun' => 'Ucapan ulang tahun', 'winback' => 'Ajak sewa lagi',
        'review' => 'Minta review', 'konfirmasi' => 'Konfirmasi booking', 'tagihan' => 'Tagihan', 'hampers' => 'Hampers',
        'keluhan' => 'Keluhan', 'lainnya' => 'Lainnya',
    ];

    protected $fillable = ['customer_id', 'rental_id', 'user_id', 'channel', 'purpose', 'note', 'promised_at', 'interacted_at'];

    protected function casts(): array
    {
        return ['interacted_at' => 'datetime', 'promised_at' => 'date'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
