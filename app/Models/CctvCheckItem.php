<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CctvCheckItem extends Model
{
    public const RESULTS = ['ok' => 'OK', 'offline' => 'Offline / mati', 'tidak_rekam' => 'Tidak merekam', 'buram' => 'Gambar buram / gelap', 'sudut_bergeser' => 'Sudut bergeser'];

    protected $fillable = ['cctv_check_id', 'cctv_camera_id', 'result', 'notes'];

    public function check(): BelongsTo
    {
        return $this->belongsTo(CctvCheck::class, 'cctv_check_id');
    }

    public function camera(): BelongsTo
    {
        return $this->belongsTo(CctvCamera::class, 'cctv_camera_id');
    }

    public function getResultLabelAttribute(): string
    {
        return self::RESULTS[$this->result] ?? $this->result;
    }
}
