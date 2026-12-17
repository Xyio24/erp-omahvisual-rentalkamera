<?php

namespace App\Services;

use App\Models\Setting;

/**
 * Kebijakan transaksi rental yang bisa diubah Owner dari layar (tabel settings).
 * Bila belum pernah diatur, nilai bawaan diambil dari config/erp.php.
 */
class RentalPolicy
{
    /** @var array<string, array{label: string, type: string, help: string}> */
    public const FIELDS = [
        'policy_late_grace_minutes' => ['label' => 'Toleransi terlambat (menit)', 'type' => 'number', 'help' => 'Keterlambatan sampai batas ini tidak didenda.'],
        'policy_late_round_to' => ['label' => 'Pembulatan denda (Rp)', 'type' => 'number', 'help' => 'Denda dibulatkan ke atas ke kelipatan ini. Denda per jam = harga 24 jam ÷ 24 per unit.'],
        'policy_default_guarantee' => ['label' => 'Jaminan bawaan', 'type' => 'text', 'help' => 'Terisi otomatis di invoice baru, misalnya "KTP asli + SIM".'],
        'policy_terms' => ['label' => 'Syarat & ketentuan sewa', 'type' => 'textarea', 'help' => 'Dicetak di bagian bawah nota. Satu baris = satu poin.'],
    ];

    public function lateGraceMinutes(): int
    {
        return (int) Setting::get('policy_late_grace_minutes', config('erp.late_fee.grace_minutes', 0));
    }

    public function lateRoundTo(): int
    {
        return max(1, (int) Setting::get('policy_late_round_to', config('erp.late_fee.round_to', 1000)));
    }

    public function defaultGuarantee(): ?string
    {
        return Setting::get('policy_default_guarantee') ?: null;
    }

    /** @return list<string> */
    public function terms(): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", (string) Setting::get('policy_terms', '')))));
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return [
            'policy_late_grace_minutes' => $this->lateGraceMinutes(),
            'policy_late_round_to' => $this->lateRoundTo(),
            'policy_default_guarantee' => $this->defaultGuarantee(),
            'policy_terms' => (string) Setting::get('policy_terms', ''),
        ];
    }

    /** @param array<string, mixed> $values */
    public function save(array $values): void
    {
        Setting::put(array_intersect_key($values, self::FIELDS));
    }
}
