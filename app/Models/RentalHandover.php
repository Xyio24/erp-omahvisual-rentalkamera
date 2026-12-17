<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Serah-terima fisik alat (keluar/masuk). Atribusi ke performed_by (pelaksana), bukan created_by. */
class RentalHandover extends Model
{
    public const DIRECTIONS = ['keluar' => 'Keluar', 'masuk' => 'Masuk'];

    public const DELAY_REASONS = ['pelanggan' => 'Pelanggan (bukan petugas)', 'internal' => 'Internal (terverifikasi)'];

    /** Butir checklist standar per arah. Disimpan: jumlah total, jumlah dicentang, dan butir yang dicentang. */
    public const CHECKLIST = [
        'keluar' => [
            'fisik' => 'Kondisi fisik body/lensa dicek & sesuai', 'fungsi' => 'Tes fungsi (nyala, jepret/rekam)', 'baterai' => 'Baterai & charger lengkap',
            'memori' => 'Kartu memori sesuai pesanan', 'aksesoris' => 'Tas, strap & aksesoris lengkap', 'foto' => 'Foto kondisi sebelum keluar diambil',
            'tanda_terima' => 'Tanda terima disetujui pelanggan',
        ],
        'masuk' => [
            'fisik' => 'Kondisi fisik body/lensa dicek', 'fungsi' => 'Tes fungsi (nyala, jepret/rekam)', 'baterai' => 'Baterai & charger kembali',
            'memori' => 'Kartu memori kembali & dikosongkan', 'aksesoris' => 'Tas, strap & aksesoris kembali', 'foto' => 'Foto kondisi saat kembali diambil',
            'bersih' => 'Unit dibersihkan & siap disewakan',
        ],
    ];

    protected $attributes = ['status' => 'selesai', 'source' => 'manual'];

    protected $fillable = [
        'rental_id', 'direction', 'performed_by', 'handoff_from', 'scheduled_at', 'performed_at', 'delay_reason',
        'checklist_total', 'checklist_done', 'checklist', 'status', 'source', 'created_by', 'notes',
    ];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'performed_at' => 'datetime', 'checklist' => 'array'];
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RentalHandoverItem::class);
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
