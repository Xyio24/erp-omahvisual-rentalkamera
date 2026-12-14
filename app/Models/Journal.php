<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Journal extends Model
{
    public const SOURCES = [
        'manual' => 'Jurnal Umum',
        'opening' => 'Saldo Awal',
        'asset_purchase' => 'Pembelian Aset',
        'depreciation' => 'Penyusutan',
        'asset_disposal' => 'Pelepasan Aset',
        'rental' => 'Pendapatan Sewa',
        'rental_payment' => 'Pembayaran Sewa',
        'investor' => 'Bagi Hasil Investor',
        'unit_maintenance' => 'Maintenance Unit',
        'closing' => 'Tutup Buku',
        'expense' => 'Pengeluaran',
        'payroll' => 'Gaji Karyawan',
        'ga_request' => 'Pengajuan GA',
        'vehicle' => 'Biaya Kendaraan',
    ];

    protected $fillable = ['number', 'date', 'description', 'source', 'sourceable_type', 'sourceable_id', 'created_by'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function sourceable(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getTotalAttribute(): float
    {
        return (float) $this->lines->sum('debit');
    }

    public function getSourceLabelAttribute(): string
    {
        return self::SOURCES[$this->source] ?? $this->source;
    }
}
