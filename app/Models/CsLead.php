<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Log prospek: hanya stempel waktu & PIC, tanpa isi percakapan. */
class CsLead extends Model
{
    public const STATUSES = ['terbuka' => 'Terbuka', 'terkonversi' => 'Terkonversi', 'gugur' => 'Gugur', 'dibatalkan' => 'Dibatalkan (data tidak valid)'];

    protected $attributes = ['status' => 'terbuka', 'source' => 'manual'];

    protected $fillable = [
        'customer_id', 'channel', 'inbound_at', 'first_response_at', 'first_response_by', 'handled_by', 'handoff_from',
        'status', 'converted_rental_id', 'source',
    ];

    protected function casts(): array
    {
        return ['inbound_at' => 'datetime', 'first_response_at' => 'datetime'];
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class, 'converted_rental_id');
    }
}
