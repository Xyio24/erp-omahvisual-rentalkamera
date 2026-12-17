<?php

namespace App\Services;

use App\Models\RentalUnit;
use App\Models\Stocktake;
use App\Models\UnitBlock;
use App\Models\UnitLog;
use App\Models\UnitRepair;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Operasional rental: log unit (dengan jurnal biaya), blokir jadwal, servis alat, stock opname.
 */
class RentalOperationsService
{
    public function __construct(private JournalService $journals) {}

    /**
     * Catat log unit; biaya > 0 dijurnal ke Beban Maintenance dan status unit ikut berubah.
     *
     * @param  array{date: string, type: string, cost?: float|string|null, payment_account_id?: int|string|null, notes?: string|null}  $data
     */
    public function recordUnitLog(RentalUnit $unit, array $data, ?int $userId = null): UnitLog
    {
        return DB::transaction(function () use ($unit, $data, $userId) {
            $cost = (float) ($data['cost'] ?? 0);
            $log = $unit->logs()->create(['cost' => $cost] + $data + ['user_id' => $userId ?? auth()->id()]);
            if ($cost > 0) {
                $notes = $data['notes'] ?? null;
                $journal = $this->journals->post($data['date'], "Biaya maintenance {$unit->name}".($notes ? " - {$notes}" : ''), [
                    ['account' => 'maintenance_expense', 'debit' => $cost],
                    ['account' => (int) $data['payment_account_id'], 'credit' => $cost],
                ], 'unit_maintenance', $log);
                $log->update(['journal_id' => $journal->id]);
            }
            $status = ['maintenance' => 'maintenance', 'rusak' => 'rusak', 'hilang' => 'hilang', 'perbaikan_selesai' => 'tersedia'][$data['type']] ?? null;
            if ($status && $unit->status !== 'disewa') {
                $unit->update(['status' => $status]);
            }

            return $log;
        });
    }

    /** Blokir jadwal yang beririsan dengan rentang waktu untuk unit-unit ini. */
    public function blocksFor(array $unitIds, mixed $from, mixed $to): Collection
    {
        return UnitBlock::with('unit')->whereIn('rental_unit_id', $unitIds)->overlapping($from, $to)->get();
    }

    /** @param array{rental_unit_id: int, sent_at: string, workshop?: string|null, complaint: string, estimated_done_at?: string|null} $data */
    public function startRepair(array $data): UnitRepair
    {
        $unit = RentalUnit::findOrFail($data['rental_unit_id']);
        if ($unit->status === 'disewa') {
            throw ValidationException::withMessages(['rental_unit_id' => "{$unit->name} sedang disewa. Catat servis setelah alat kembali."]);
        }
        if ($unit->repairs()->where('status', 'proses')->exists()) {
            throw ValidationException::withMessages(['rental_unit_id' => "{$unit->name} masih tercatat dalam servis."]);
        }

        return DB::transaction(function () use ($unit, $data) {
            $this->recordUnitLog($unit, ['date' => $data['sent_at'], 'type' => 'maintenance', 'notes' => 'Servis: '.$data['complaint']]);

            return UnitRepair::create($data + ['user_id' => auth()->id()]);
        });
    }

    /**
     * Tutup servis. selesai → unit tersedia; gagal → unit rusak; batal → unit tersedia tanpa biaya.
     *
     * @param  array{status: string, finished_at: string, cost?: float|string|null, payment_account_id?: int|string|null, result_notes?: string|null}  $data
     */
    public function finishRepair(UnitRepair $repair, array $data): UnitRepair
    {
        if ($repair->status !== 'proses') {
            throw ValidationException::withMessages(['status' => 'Servis ini sudah ditutup.']);
        }
        $cost = $data['status'] === 'batal' ? 0.0 : (float) ($data['cost'] ?? 0);
        if ($cost > 0 && empty($data['payment_account_id'])) {
            throw ValidationException::withMessages(['payment_account_id' => 'Pilih akun kas/bank untuk membayar biaya servis.']);
        }

        return DB::transaction(function () use ($repair, $data, $cost) {
            $log = $this->recordUnitLog($repair->unit, [
                'date' => $data['finished_at'],
                'type' => $data['status'] === 'gagal' ? 'rusak' : 'perbaikan_selesai',
                'cost' => $cost ?: null,
                'payment_account_id' => $cost > 0 ? $data['payment_account_id'] : null,
                'notes' => trim('Servis '.UnitRepair::STATUSES[$data['status']].($repair->workshop ? " di {$repair->workshop}" : '').'. '.($data['result_notes'] ?? '')),
            ]);
            $repair->update([
                'status' => $data['status'], 'finished_at' => $data['finished_at'], 'cost' => $cost,
                'unit_log_id' => $log->id, 'result_notes' => $data['result_notes'] ?? null,
            ]);

            return $repair;
        });
    }

    /** Mulai opname: potret status & posisi semua unit aktif. */
    public function startStocktake(string $date, ?string $notes = null): Stocktake
    {
        if (Stocktake::where('status', 'berjalan')->exists()) {
            throw ValidationException::withMessages(['date' => 'Masih ada stock opname yang berjalan. Selesaikan dulu.']);
        }

        return DB::transaction(function () use ($date, $notes) {
            $stocktake = Stocktake::create(['date' => $date, 'notes' => $notes, 'user_id' => auth()->id()]);
            RentalUnit::where('is_active', true)->orderBy('position')->orderBy('name')->get(['id', 'status', 'position'])
                ->each(fn (RentalUnit $u) => $stocktake->items()->create([
                    'rental_unit_id' => $u->id, 'expected_status' => $u->status, 'expected_position' => $u->position,
                ]));

            return $stocktake;
        });
    }

    /**
     * Simpan hasil cek per unit.
     *
     * @param  array<int, array{result?: string|null, position?: string|null, notes?: string|null}>  $rows  kunci = stocktake_item_id
     */
    public function saveStocktake(Stocktake $stocktake, array $rows): void
    {
        $this->ensureOpen($stocktake);
        $items = $stocktake->items()->whereIn('id', array_keys($rows))->get();
        foreach ($items as $item) {
            $row = $rows[$item->id];
            $item->update([
                'result' => ($row['result'] ?? null) ?: null,
                'position' => ($row['position'] ?? null) ?: null,
                'notes' => ($row['notes'] ?? null) ?: null,
            ]);
        }
    }

    /** Selesaikan opname: posisi aktual yang berbeda diterapkan ke data unit. Selisih lain hanya dilaporkan. */
    public function finishStocktake(Stocktake $stocktake): int
    {
        $this->ensureOpen($stocktake);
        $unchecked = $stocktake->items()->whereNull('result')->where('expected_status', '!=', 'disewa')->count();
        if ($unchecked > 0) {
            throw ValidationException::withMessages(['items' => "Masih ada {$unchecked} unit yang belum dicek."]);
        }

        return DB::transaction(function () use ($stocktake) {
            $moved = 0;
            foreach ($stocktake->items()->with('unit')->whereNotNull('position')->get() as $item) {
                if ($item->position !== $item->unit->position) {
                    $item->unit->update(['position' => $item->position]);
                    $moved++;
                }
            }
            $stocktake->update(['status' => 'selesai', 'finished_at' => now()]);

            return $moved;
        });
    }

    private function ensureOpen(Stocktake $stocktake): void
    {
        if ($stocktake->status !== 'berjalan') {
            throw ValidationException::withMessages(['status' => 'Stock opname ini sudah selesai.']);
        }
    }
}
