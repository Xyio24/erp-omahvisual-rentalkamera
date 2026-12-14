<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\CctvCamera;
use App\Models\CctvCheck;
use App\Models\GaRequest;
use App\Models\Journal;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Area GA. Alur pengajuan: diajukan (siapa saja) → disetujui/ditolak (Owner)
 * → selesai (Akuntan merealisasi: Dr Beban atau masuk Daftar Aset, Kr Kas/Bank).
 */
class GaService
{
    public function __construct(private JournalService $journals, private AssetService $assets) {}

    // ===================== Pengajuan =====================

    public function saveRequest(array $data, ?UploadedFile $photo = null, ?GaRequest $req = null): GaRequest
    {
        if ($req && $req->status !== 'diajukan') {
            throw ValidationException::withMessages(['status' => 'Pengajuan yang sudah diproses tidak bisa diubah.']);
        }
        // hanya satu objek terkait yang relevan sesuai kategori
        $data['cctv_camera_id'] = $data['category'] === 'cctv' ? ($data['cctv_camera_id'] ?? null) : null;
        $data['vehicle_id'] = $data['category'] === 'kendaraan' ? ($data['vehicle_id'] ?? null) : null;
        $data['asset_id'] = in_array($data['category'], ['maintenance', 'lainnya'], true) ? ($data['asset_id'] ?? null) : null;
        $data['estimated_cost'] = (float) ($data['estimated_cost'] ?? 0);

        return DB::transaction(function () use ($data, $photo, $req) {
            $req ??= new GaRequest(['number' => $this->nextNumber(Carbon::parse($data['date'])), 'requested_by' => auth()->id()]);
            $req->fill($data);
            if ($photo) {
                if ($req->photo_path) {
                    Storage::disk('public')->delete($req->photo_path);
                }
                $req->photo_path = $photo->store('ga/'.Carbon::parse($data['date'])->format('Y-m'), 'public');
            }
            $req->save();
            if ($req->camera && $req->camera->status === 'aktif') {
                $req->camera->update(['status' => 'bermasalah']);
            }

            return $req;
        });
    }

    public function approve(GaRequest $req, ?float $amount, ?string $note): void
    {
        $this->requireStatus($req, 'diajukan');
        $req->update([
            'status' => 'disetujui', 'approved_by' => auth()->id(), 'approved_at' => now(),
            'approved_amount' => $amount ?? (float) $req->estimated_cost, 'approval_note' => $note,
        ]);
        $req->camera?->update(['status' => 'perbaikan']);
    }

    public function reject(GaRequest $req, string $note): void
    {
        $this->requireStatus($req, 'diajukan');
        $req->update(['status' => 'ditolak', 'approved_by' => auth()->id(), 'approved_at' => now(), 'approval_note' => $note]);
    }

    public function cancel(GaRequest $req): void
    {
        if (! in_array($req->status, ['diajukan', 'disetujui'], true)) {
            throw ValidationException::withMessages(['status' => 'Pengajuan ini tidak bisa dibatalkan.']);
        }
        $req->update(['status' => 'dibatalkan']);
    }

    /**
     * Realisasi oleh akuntan.
     * beban: Dr akun beban — Kr kas/bank. aset: dibuat aset baru di Daftar Aset (jurnal pembelian aset).
     */
    public function realize(GaRequest $req, array $data, ?UploadedFile $receipt = null): GaRequest
    {
        $this->requireStatus($req, 'disetujui');
        $cost = (float) $data['actual_cost'];
        $date = $data['realized_date'];

        return DB::transaction(function () use ($req, $data, $receipt, $cost, $date) {
            $label = "{$req->number} {$req->title}".(! empty($data['vendor']) ? " ({$data['vendor']})" : '');
            $journalId = null;
            $assetId = null;

            if ($data['realization_type'] === 'aset') {
                $cat = AssetCategory::findOrFail($data['asset_category_id']);
                $asset = $this->assets->purchase([
                    'name' => ($data['asset_name'] ?? null) ?: $req->title,
                    'purchase_date' => $date, 'asset_category_id' => $cat->id,
                    'quantity' => 1, 'unit_price' => $cost, 'residual_value' => 0,
                    'useful_life_months' => $data['useful_life_months'] ?? $cat->default_life_months,
                    'is_depreciable' => (bool) ($cat->accumulated_account_id && $cat->expense_account_id),
                    'payment_account_id' => (int) $data['payment_account_id'],
                    'acquisition_note' => 'baru', 'notes' => "Dari pengajuan GA {$req->number}",
                ]);
                $assetId = $asset->id;
                $journalId = $asset->purchase_journal_id;
                $data['expense_account_id'] = null;
                if ($req->category === 'cctv' && $req->camera && ! $req->camera->asset_id) {
                    $req->camera->update(['asset_id' => $asset->id]);
                }
            } else {
                $account = Account::findOrFail($data['expense_account_id']);
                if ($account->type !== 'beban') {
                    throw ValidationException::withMessages(['expense_account_id' => 'Pilih akun beban.']);
                }
                $journalId = $this->journals->post($date, $label, [
                    ['account' => $account, 'debit' => $cost],
                    ['account' => (int) $data['payment_account_id'], 'credit' => $cost],
                ], 'ga_request', $req)->id;
                $data['asset_category_id'] = null;
            }

            if ($receipt) {
                $req->receipt_path = $receipt->store('ga/'.Carbon::parse($date)->format('Y-m'), 'public');
            }
            $req->fill([
                'status' => 'selesai', 'realized_date' => $date, 'realized_by' => auth()->id(), 'actual_cost' => $cost,
                'vendor' => $data['vendor'] ?? null, 'realization_type' => $data['realization_type'],
                'expense_account_id' => $data['expense_account_id'] ?? null, 'payment_account_id' => $data['payment_account_id'],
                'asset_category_id' => $data['asset_category_id'] ?? null, 'result_asset_id' => $assetId,
                'journal_id' => $journalId, 'vehicle_km' => $data['vehicle_km'] ?? null,
                'realization_note' => $data['realization_note'] ?? null,
            ])->save();

            $req->camera?->update(['status' => 'aktif']);
            if ($req->vehicle) {
                VehicleLog::create([
                    'vehicle_id' => $req->vehicle_id, 'date' => $date, 'type' => 'servis', 'km' => $data['vehicle_km'] ?? null,
                    'amount' => $cost, 'ga_request_id' => $req->id, 'journal_id' => $journalId,
                    'notes' => "Pengajuan {$req->number}: {$req->title}", 'user_id' => auth()->id(),
                ]);
                $this->syncVehicle($req->vehicle);
            }

            return $req;
        });
    }

    /** Batalkan realisasi (salah input): jurnal/aset dihapus, status kembali "disetujui". */
    public function unrealize(GaRequest $req): void
    {
        $this->requireStatus($req, 'selesai');
        DB::transaction(function () use ($req) {
            if ($req->result_asset_id && ($asset = Asset::find($req->result_asset_id))) {
                if ($asset->depreciations()->exists() || $asset->status !== 'aktif') {
                    throw ValidationException::withMessages(['status' => 'Aset hasil pengajuan ini sudah disusutkan/dilepas. Batalkan penyusutannya dulu.']);
                }
                CctvCamera::where('asset_id', $asset->id)->update(['asset_id' => null]);
                $this->journals->delete($asset->purchase_journal_id ? Journal::find($asset->purchase_journal_id) : null);
                $asset->delete();
            } else {
                $this->journals->delete($req->journal);
            }
            VehicleLog::where('ga_request_id', $req->id)->delete();
            if ($req->vehicle) {
                $this->syncVehicle($req->vehicle);
            }
            if ($req->receipt_path) {
                Storage::disk('public')->delete($req->receipt_path);
            }
            $req->update([
                'status' => 'disetujui', 'realized_date' => null, 'realized_by' => null, 'actual_cost' => null,
                'realization_type' => null, 'result_asset_id' => null, 'journal_id' => null, 'receipt_path' => null,
            ]);
            $req->camera?->update(['status' => 'perbaikan']);
        });
    }

    // ===================== Kendaraan =====================

    /** Catat BBM / tol / servis kecil. Bila ada nominal: Dr Beban (default Transportasi) — Kr Kas/Bank. */
    public function saveVehicleLog(Vehicle $vehicle, array $data, ?UploadedFile $receipt = null): VehicleLog
    {
        $amount = (float) ($data['amount'] ?? 0);
        if ($amount > 0 && empty($data['payment_account_id'])) {
            throw ValidationException::withMessages(['payment_account_id' => 'Pilih akun pembayaran.']);
        }

        return DB::transaction(function () use ($vehicle, $data, $receipt, $amount) {
            $log = $vehicle->logs()->create([
                'date' => $data['date'], 'type' => $data['type'], 'km' => $data['km'] ?? null, 'amount' => $amount,
                'notes' => $data['notes'] ?? null, 'user_id' => auth()->id(),
                'expense_account_id' => $amount > 0 ? ($data['expense_account_id'] ?? Account::byCode(config('erp.ga.vehicle_expense'))->id) : null,
                'payment_account_id' => $amount > 0 ? $data['payment_account_id'] : null,
                'receipt_path' => $receipt?->store('ga/'.Carbon::parse($data['date'])->format('Y-m'), 'public'),
            ]);
            if ($amount > 0) {
                $j = $this->journals->post($data['date'], "{$log->type_label} {$vehicle->plate_number}".(! empty($data['notes']) ? " - {$data['notes']}" : ''), [
                    ['account' => (int) $log->expense_account_id, 'debit' => $amount],
                    ['account' => (int) $log->payment_account_id, 'credit' => $amount],
                ], 'vehicle', $log);
                $log->update(['journal_id' => $j->id]);
            }
            $this->syncVehicle($vehicle);

            return $log;
        });
    }

    public function deleteVehicleLog(VehicleLog $log): void
    {
        if ($log->ga_request_id) {
            throw ValidationException::withMessages(['log' => 'Log ini berasal dari pengajuan GA — batalkan realisasinya di menu Pengajuan GA.']);
        }
        DB::transaction(function () use ($log) {
            $this->journals->delete($log->journal);
            if ($log->receipt_path) {
                Storage::disk('public')->delete($log->receipt_path);
            }
            $vehicle = $log->vehicle;
            $log->delete();
            $this->syncVehicle($vehicle);
        });
    }

    /** KM terakhir & servis terakhir mengikuti log. */
    public function syncVehicle(Vehicle $vehicle): void
    {
        $maxKm = (int) $vehicle->logs()->max('km');
        $service = $vehicle->logs()->where('type', 'servis')->orderByDesc('date')->orderByDesc('id')->first();
        $vehicle->current_km = max((int) $vehicle->current_km, $maxKm);
        if ($service) {
            $vehicle->last_service_date = $service->date;
            $vehicle->last_service_km = $service->km ?? $vehicle->last_service_km;
        }
        $vehicle->save();
    }

    // ===================== CCTV =====================

    /** @param array<int, array{result: string, notes?: string}> $items keyed by camera id */
    public function saveCheck(array $data, array $items): CctvCheck
    {
        return DB::transaction(function () use ($data, $items) {
            $check = CctvCheck::create($data + ['user_id' => auth()->id()]);
            foreach (CctvCamera::whereIn('id', array_keys($items))->get() as $cam) {
                $r = $items[$cam->id];
                $check->items()->create(['cctv_camera_id' => $cam->id, 'result' => $r['result'], 'notes' => $r['notes'] ?? null]);
                if ($r['result'] !== 'ok' && $cam->status === 'aktif') {
                    $cam->update(['status' => 'bermasalah']);
                } elseif ($r['result'] === 'ok' && $cam->status === 'bermasalah') {
                    $cam->update(['status' => 'aktif']);
                }
            }

            return $check;
        });
    }

    // ===================== Pengingat (dashboard) =====================

    public function reminders(User $user): array
    {
        $out = ['vehicles' => collect(), 'cameras' => collect(), 'lastCheck' => null, 'checkOverdue' => false, 'pendingApproval' => 0, 'awaitingRealization' => 0];
        if ($user->hasRole('ga')) {
            $out['vehicles'] = Vehicle::where('status', '!=', 'nonaktif')->orderBy('plate_number')->get()
                ->map(fn ($v) => ['vehicle' => $v, 'items' => $v->reminders()])->filter(fn ($r) => $r['items'])->values();
            $out['cameras'] = CctvCamera::whereIn('status', ['bermasalah', 'perbaikan'])->orderBy('code')->get();
            $out['lastCheck'] = CctvCheck::latest('checked_at')->first();
            $out['checkOverdue'] = CctvCamera::where('status', '!=', 'nonaktif')->exists()
                && (! $out['lastCheck'] || $out['lastCheck']->checked_at->lt(now()->subDays(config('erp.ga.cctv_check_reminder_days', 7))));
        }
        if ($user->role === 'owner') {
            $out['pendingApproval'] = GaRequest::where('status', 'diajukan')->count();
        }
        if ($user->hasRole('akuntan')) {
            $out['awaitingRealization'] = GaRequest::where('status', 'disetujui')->count();
        }

        return $out;
    }

    public static function defaultExpenseAccountId(string $category): ?int
    {
        $code = config("erp.ga.request_expense.$category");

        return $code ? Account::where('code', $code)->value('id') : null;
    }

    private function requireStatus(GaRequest $req, string $status): void
    {
        if ($req->status !== $status) {
            throw ValidationException::withMessages(['status' => "Pengajuan berstatus \"{$req->status_label}\", aksi ini tidak bisa dilakukan."]);
        }
    }

    private function nextNumber(Carbon $date): string
    {
        $prefix = 'GA'.$date->format('ym').'-';
        $last = GaRequest::where('number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('number')->value('number');

        return $prefix.str_pad((string) ($last ? ((int) substr($last, strlen($prefix))) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}
