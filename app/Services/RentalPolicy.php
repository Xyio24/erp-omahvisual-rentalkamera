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
        'policy_terms' => ['label' => 'Syarat & ketentuan sewa', 'type' => 'textarea', 'help' => 'Dicetak di bagian bawah nota dan ditampilkan di katalog. Satu baris = satu poin.'],
        'policy_online_enabled' => ['label' => 'Booking online aktif', 'type' => 'checkbox', 'help' => 'Matikan untuk menutup sementara booking dari katalog (katalog tetap bisa dilihat).'],
        'policy_online_payment_hours' => ['label' => 'Batas waktu bayar booking online (jam)', 'type' => 'number', 'help' => 'Booking online tanpa bukti transfer dalam batas ini batal otomatis dan jadwalnya dilepas.'],
        'policy_online_min_dp_percent' => ['label' => 'Minimal DP booking online (%)', 'type' => 'number', 'help' => 'Ditampilkan ke member sebagai nominal minimal transfer pertama. 100 = wajib lunas.'],
        'policy_online_min_lead_hours' => ['label' => 'Jarak minimal sebelum ambil alat (jam)', 'type' => 'number', 'help' => 'Booking online harus dibuat paling lambat sekian jam sebelum jam ambil.'],
        'policy_bank_info' => ['label' => 'Rekening tujuan transfer', 'type' => 'textarea', 'help' => 'Ditampilkan ke member di halaman pembayaran, misalnya "BCA 1234567890 a.n. Omah Visual".'],
        'policy_whatsapp' => ['label' => 'Nomor WhatsApp admin', 'type' => 'text', 'help' => 'Tombol "Hubungi admin" di katalog.'],
    ];

    /** @var array<string, int|string> Nilai bawaan bila Owner belum mengatur. */
    private const DEFAULTS = [
        'policy_online_enabled' => 1, 'policy_online_payment_hours' => 3, 'policy_online_min_dp_percent' => 50,
        'policy_online_min_lead_hours' => 3, 'policy_bank_info' => '', 'policy_whatsapp' => '',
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

    public function onlineEnabled(): bool
    {
        return (bool) $this->value('policy_online_enabled');
    }

    public function onlinePaymentHours(): int
    {
        return max(1, (int) $this->value('policy_online_payment_hours'));
    }

    public function onlineMinDpPercent(): int
    {
        return min(100, max(0, (int) $this->value('policy_online_min_dp_percent')));
    }

    public function onlineMinLeadHours(): int
    {
        return max(0, (int) $this->value('policy_online_min_lead_hours'));
    }

    public function bankInfo(): string
    {
        return (string) $this->value('policy_bank_info');
    }

    public function whatsapp(): string
    {
        return (string) $this->value('policy_whatsapp');
    }

    private function value(string $key): mixed
    {
        return Setting::get($key, self::DEFAULTS[$key] ?? null);
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return [
            'policy_late_grace_minutes' => $this->lateGraceMinutes(),
            'policy_late_round_to' => $this->lateRoundTo(),
            'policy_default_guarantee' => $this->defaultGuarantee(),
            'policy_terms' => (string) Setting::get('policy_terms', ''),
        ] + array_combine(array_keys(self::DEFAULTS), array_map(fn ($k) => $this->value($k), array_keys(self::DEFAULTS)));
    }

    /** @param array<string, mixed> $values */
    public function save(array $values): void
    {
        Setting::put(array_intersect_key($values, self::FIELDS));
    }
}
