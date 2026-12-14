<?php

if (! function_exists('rupiah')) {
    /** Format angka ke Rupiah: 1500000 -> "Rp 1.500.000"; negatif ditampilkan dalam kurung. */
    function rupiah(float|int|string|null $value, bool $prefix = true): string
    {
        $v = (float) $value;
        $s = number_format(abs($v), 0, ',', '.');
        $s = $prefix ? "Rp $s" : $s;

        return $v < 0 ? "($s)" : $s;
    }
}

if (! function_exists('num')) {
    /** Angka tanpa "Rp", kosong bila nol (untuk tabel akuntansi). */
    function num(float|int|string|null $value): string
    {
        return (float) $value == 0 ? '-' : rupiah($value, false);
    }
}

if (! function_exists('tgl')) {
    function tgl($date, string $format = 'd M Y'): string
    {
        return $date ? \Illuminate\Support\Carbon::parse($date)->translatedFormat($format) : '-';
    }
}

if (! function_exists('wa_link')) {
    /** Link WhatsApp: 0812xxx -> https://wa.me/62812xxx?text=... ({nama} diganti). */
    function wa_link(?string $phone, string $text = '', ?string $name = null): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }
        $text = str_replace('{nama}', (string) $name, $text);

        return 'https://wa.me/'.$digits.($text !== '' ? '?text='.rawurlencode($text) : '');
    }
}

if (! function_exists('wa_template')) {
    function wa_template(string $key): string
    {
        return (string) config('erp.marketing.wa_templates.'.$key, '');
    }
}
