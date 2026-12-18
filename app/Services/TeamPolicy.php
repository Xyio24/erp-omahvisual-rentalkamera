<?php

namespace App\Services;

use App\Models\Setting;

/** Aturan absensi yang diatur Owner: toleransi telat dan usulan potongan gaji. */
class TeamPolicy
{
    /** @var array<string, array{label: string, help: string, default: int}> */
    public const FIELDS = [
        'team_late_grace_minutes' => ['label' => 'Toleransi telat (menit)', 'help' => 'Masuk lewat dari jam mulai shift lebih dari ini dicatat Telat.', 'default' => 10],
        'team_late_penalty' => ['label' => 'Usulan potongan per telat (Rp)', 'help' => 'Dikalikan jumlah telat dalam sebulan. 0 = tidak ada potongan.', 'default' => 0],
        'team_absent_penalty' => ['label' => 'Usulan potongan per hari tidak hadir (Rp)', 'help' => 'Untuk hari terjadwal tanpa absen masuk atau yang ditandai Tidak hadir. Izin & sakit tidak dipotong.', 'default' => 0],
    ];

    public function lateGraceMinutes(): int
    {
        return max(0, (int) $this->value('team_late_grace_minutes'));
    }

    public function latePenalty(): float
    {
        return max(0, (float) $this->value('team_late_penalty'));
    }

    public function absentPenalty(): float
    {
        return max(0, (float) $this->value('team_absent_penalty'));
    }

    /** @return array<string, int|float> */
    public function all(): array
    {
        return array_combine(array_keys(self::FIELDS), array_map(fn (string $key) => (float) $this->value($key), array_keys(self::FIELDS)));
    }

    /** @param array<string, mixed> $values */
    public function save(array $values): void
    {
        Setting::put(array_intersect_key($values, self::FIELDS));
    }

    private function value(string $key): mixed
    {
        return Setting::get($key, self::FIELDS[$key]['default']);
    }
}
