<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HamperRecipient extends Model
{
    public const STATUSES = ['calon' => 'Calon', 'disetujui' => 'Disetujui', 'dikirim' => 'Dikirim', 'diterima' => 'Diterima', 'batal' => 'Batal'];

    public const BADGES = ['calon' => 'badge-gray', 'disetujui' => 'badge-amber', 'dikirim' => 'badge-blue', 'diterima' => 'badge-green', 'batal' => 'badge-red'];

    protected $attributes = ['status' => 'calon'];

    protected $fillable = ['hamper_program_id', 'customer_id', 'status', 'sent_at', 'note'];

    protected function casts(): array
    {
        return ['sent_at' => 'date'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(HamperProgram::class, 'hamper_program_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
