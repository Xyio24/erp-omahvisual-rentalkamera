<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GaRequest extends Model
{
    public const CATEGORIES = [
        'maintenance' => 'Maintenance Gedung / Fasilitas', 'cctv' => 'CCTV', 'kendaraan' => 'Kendaraan',
        'pengadaan' => 'Pengadaan Barang', 'lainnya' => 'Lainnya',
    ];

    public const PRIORITIES = ['rendah' => 'Rendah', 'normal' => 'Normal', 'tinggi' => 'Tinggi', 'darurat' => 'Darurat'];

    public const STATUSES = [
        'diajukan' => 'Menunggu Approval', 'disetujui' => 'Disetujui · Menunggu Realisasi', 'ditolak' => 'Ditolak',
        'selesai' => 'Selesai', 'dibatalkan' => 'Dibatalkan',
    ];

    protected $attributes = ['status' => 'diajukan', 'priority' => 'normal', 'estimated_cost' => 0];

    protected $fillable = [
        'number', 'date', 'category', 'title', 'description', 'priority', 'estimated_cost', 'photo_path',
        'cctv_camera_id', 'vehicle_id', 'asset_id', 'status', 'requested_by', 'approved_by', 'approved_at',
        'approved_amount', 'approval_note', 'realized_date', 'realized_by', 'actual_cost', 'vendor',
        'realization_type', 'expense_account_id', 'payment_account_id', 'asset_category_id', 'result_asset_id',
        'journal_id', 'vehicle_km', 'receipt_path', 'realization_note',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date', 'approved_at' => 'datetime', 'realized_date' => 'date',
            'estimated_cost' => 'decimal:2', 'approved_amount' => 'decimal:2', 'actual_cost' => 'decimal:2',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function realizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'realized_by');
    }

    public function camera(): BelongsTo
    {
        return $this->belongsTo(CctvCamera::class, 'cctv_camera_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function resultAsset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'result_asset_id');
    }

    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'payment_account_id');
    }

    public function assetCategory(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class);
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function getStatusBadgeAttribute(): string
    {
        return ['diajukan' => 'badge-amber', 'disetujui' => 'badge-blue', 'ditolak' => 'badge-red', 'selesai' => 'badge-green'][$this->status] ?? 'badge-gray';
    }

    /** Boleh diubah/dibatalkan pemohon selama belum diproses Owner. */
    public function isEditableBy(User $user): bool
    {
        return $this->status === 'diajukan' && ($user->id === $this->requested_by || $user->hasRole('ga'));
    }

    public function subjectLabel(): ?string
    {
        return $this->camera ? "CCTV {$this->camera->code} · {$this->camera->name}"
            : ($this->vehicle ? "Kendaraan {$this->vehicle->plate_number} · {$this->vehicle->name}"
            : ($this->asset ? "Aset {$this->asset->code} · {$this->asset->name}" : null));
    }
}
