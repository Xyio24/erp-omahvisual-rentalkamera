<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Rental;
use App\Models\Setting;

/**
 * Template pesan WhatsApp operasional yang bisa diubah Owner.
 * Placeholder: {nama} {nomor} {ambil} {kembali} {total} {sisa} {denda} {jaminan} {rekening}.
 */
class MessageTemplates
{
    /** @var array<string, array{label: string, purpose: string, default: string}> */
    public const TEMPLATES = [
        'konfirmasi_booking' => ['label' => 'Konfirmasi booking', 'purpose' => 'konfirmasi', 'default' => "Halo kak {nama}, booking {nomor} di Omah Visual sudah kami catat.\nAmbil: {ambil}\nKembali: {kembali}\nTotal: {total}, sisa bayar {sisa}.\nTerima kasih kak 🙏"],
        'pengingat_ambil' => ['label' => 'Pengingat ambil alat', 'purpose' => 'konfirmasi', 'default' => 'Halo kak {nama}, mengingatkan jadwal ambil alat untuk {nomor} pada {ambil}. Jangan lupa bawa jaminan ya kak.'],
        'pengingat_kembali' => ['label' => 'Pengingat kembali alat', 'purpose' => 'follow_up', 'default' => 'Halo kak {nama}, mengingatkan alat sewaan {nomor} dijadwalkan kembali {kembali}. Bila perlu perpanjang, kabari kami ya kak.'],
        'tagihan' => ['label' => 'Tagihan sisa pembayaran', 'purpose' => 'tagihan', 'default' => "Halo kak {nama}, mengingatkan masih ada sisa pembayaran {sisa} untuk invoice {nomor} di Omah Visual.\nTransfer ke:\n{rekening}\nTerima kasih kak 🙏"],
        'tanggungan' => ['label' => 'Tanggungan kerusakan / denda', 'purpose' => 'tagihan', 'default' => "Halo kak {nama}, untuk invoice {nomor} masih ada tanggungan {sisa} (denda/kerusakan {denda}). Jaminan {jaminan} masih kami simpan sampai tanggungan selesai ya kak.\nTransfer ke:\n{rekening}"],
        'terima_kasih' => ['label' => 'Terima kasih', 'purpose' => 'review', 'default' => 'Halo kak {nama}, terima kasih sudah sewa di Omah Visual ({nomor}). Ditunggu sewa berikutnya ya kak 🙏'],
    ];

    public function __construct(private RentalPolicy $policy) {}

    public function text(string $key): string
    {
        return (string) Setting::get('msg_'.$key, self::TEMPLATES[$key]['default']);
    }

    /** @return array<string, string> */
    public function all(): array
    {
        return array_combine(array_keys(self::TEMPLATES), array_map(fn (string $key) => $this->text($key), array_keys(self::TEMPLATES)));
    }

    /** @param array<string, string> $values */
    public function save(array $values): void
    {
        $settings = [];
        foreach (array_intersect_key($values, self::TEMPLATES) as $key => $text) {
            $settings['msg_'.$key] = $text;
        }
        Setting::put($settings);
    }

    public function render(string $key, Customer $customer, ?Rental $rental = null): string
    {
        $values = ['{nama}' => $customer->name, '{rekening}' => $this->policy->bankInfo() ?: '-'];
        if ($rental) {
            $values += [
                '{nomor}' => $rental->number,
                '{ambil}' => tgl($rental->pickup_at, 'l, d M Y H:i'),
                '{kembali}' => tgl($rental->due_at, 'l, d M Y H:i'),
                '{total}' => rupiah($rental->total),
                '{sisa}' => rupiah(max(0, $rental->balance())),
                '{denda}' => rupiah((float) $rental->late_fee + (float) $rental->damage_fee),
                '{jaminan}' => $rental->guarantee ?: '-',
            ];
        }

        return strtr($this->text($key), $values);
    }
}
