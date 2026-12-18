<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Membaca file mutasi rekening BCA (KlikBCA/myBCA, CSV) dan BRI (BRImo/Qlola/IBBIZ, CSV/Excel).
 * Kolom dikenali dari baris judul (Tanggal, Keterangan/Uraian, Debet/Kredit atau Jumlah + CR/DB, Saldo),
 * sehingga variasi urutan kolom antar kanal internet banking tetap terbaca.
 */
class BankStatementParser
{
    /**
     * @return list<array{date: string, description: string, amount: float, balance: ?float}>
     */
    public function parse(string $path, string $extension, ?int $fallbackYear = null): array
    {
        $rows = in_array(strtolower($extension), ['csv', 'txt'], true) ? $this->readCsv($path) : $this->readSpreadsheet($path);
        $headerIndex = $this->findHeader($rows);
        if ($headerIndex === null) {
            throw ValidationException::withMessages(['file' => 'Format mutasi tidak dikenali: baris judul kolom (Tanggal, Keterangan/Uraian, Debet/Kredit atau Jumlah) tidak ditemukan.']);
        }
        $year = $this->periodYear(array_slice($rows, 0, $headerIndex)) ?? $fallbackYear ?? (int) now()->year;
        $columns = $this->mapColumns($rows[$headerIndex]);

        $lines = [];
        foreach (array_slice($rows, $headerIndex + 1) as $row) {
            $date = $this->parseDate($row[$columns['date']] ?? null, $year);
            if ($date === null) {
                continue;
            }
            $amount = $this->amount($row, $columns);
            if ($amount === null || $amount == 0.0) {
                continue;
            }
            $lines[] = [
                'date' => $date,
                'description' => trim(preg_replace('/\s+/', ' ', (string) ($row[$columns['description']] ?? ''))),
                'amount' => $amount,
                'balance' => isset($columns['balance']) ? $this->number($row[$columns['balance']] ?? null) : null,
            ];
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['file' => 'Tidak ada baris transaksi yang terbaca dari file ini.']);
        }

        return $lines;
    }

    /** @return list<list<mixed>> */
    private function readCsv(string $path): array
    {
        $content = (string) file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $sample = implode("\n", array_slice(preg_split('/\r\n|\r|\n/', $content), 0, 30));
        $delimiter = collect([',', ';', "\t", '|'])->sortByDesc(fn (string $d) => substr_count($sample, $d))->first();
        $rows = [];
        foreach (preg_split('/\r\n|\r|\n/', $content) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $rows[] = array_map(fn ($cell) => is_string($cell) ? trim($cell, " \t'\"") : $cell, str_getcsv($line, $delimiter, '"', ''));
        }

        return $rows;
    }

    /** @return list<list<mixed>> */
    private function readSpreadsheet(string $path): array
    {
        try {
            $sheet = IOFactory::load($path)->getActiveSheet();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => 'File Excel tidak bisa dibaca.']);
        }

        return array_map(fn (array $row) => array_map(fn ($cell) => is_string($cell) ? trim($cell, " \t'") : $cell, array_values($row)), $sheet->toArray(null, true, false, false));
    }

    /** @param list<list<mixed>> $rows */
    private function findHeader(array $rows): ?int
    {
        foreach (array_slice($rows, 0, 40, true) as $i => $row) {
            $cells = array_map(fn ($c) => strtolower(trim((string) $c)), $row);
            $hasDate = (bool) array_filter($cells, fn ($c) => preg_match('/^(tanggal|tgl|date|posting date|transaction date)/', $c));
            $hasDesc = (bool) array_filter($cells, fn ($c) => preg_match('/keterangan|uraian|deskripsi|description|remark|transaksi$/', $c));
            $hasAmount = (bool) array_filter($cells, fn ($c) => preg_match('/^(jumlah|mutasi|nominal|amount|debet|debit|kredit|credit)/', $c));
            if ($hasDate && $hasDesc && $hasAmount) {
                return $i;
            }
        }

        return null;
    }

    /** @param list<mixed> $header @return array<string, int> */
    private function mapColumns(array $header): array
    {
        $map = [];
        foreach ($header as $i => $cell) {
            $c = strtolower(trim((string) $cell));
            $key = match (true) {
                ! isset($map['date']) && (bool) preg_match('/^(tanggal|tgl|date|posting date|transaction date)/', $c) => 'date',
                ! isset($map['description']) && (bool) preg_match('/keterangan|uraian|deskripsi|description|remark/', $c) => 'description',
                (bool) preg_match('/^(debet|debit|db|mutasi debet|keluar)/', $c) => 'debit',
                (bool) preg_match('/^(kredit|credit|cr|mutasi kredit|masuk)/', $c) => 'credit',
                (bool) preg_match('/^(jumlah|mutasi|nominal|amount)/', $c) => 'amount',
                (bool) preg_match('/^(saldo|balance)/', $c) => 'balance',
                default => null,
            };
            if ($key && ! isset($map[$key])) {
                $map[$key] = $i;
            }
        }
        if (! isset($map['description'])) {
            foreach ($header as $i => $cell) {
                if ($i !== ($map['date'] ?? null) && preg_match('/transaksi/i', (string) $cell)) {
                    $map['description'] = $i;
                    break;
                }
            }
        }

        return $map;
    }

    /** @param list<mixed> $row @param array<string, int> $columns */
    private function amount(array $row, array $columns): ?float
    {
        if (isset($columns['debit']) || isset($columns['credit'])) {
            $credit = isset($columns['credit']) ? (float) $this->number($row[$columns['credit']] ?? null) : 0.0;
            $debit = isset($columns['debit']) ? (float) $this->number($row[$columns['debit']] ?? null) : 0.0;

            return round($credit - $debit, 2);
        }
        if (! isset($columns['amount'])) {
            return null;
        }
        $raw = (string) ($row[$columns['amount']] ?? '');
        $value = $this->number($raw);
        if ($value === null) {
            return null;
        }
        // Tanda arah: "1.500.000,00 CR" di sel yang sama, atau kolom CR/DB tepat di sebelahnya (KlikBCA).
        $marker = strtoupper(trim(preg_replace('/[^A-Za-z]/', '', $raw)));
        if ($marker === '') {
            $marker = strtoupper(trim((string) ($row[$columns['amount'] + 1] ?? '')));
        }
        $isDebit = in_array($marker, ['DB', 'D', 'DR', 'DEBIT', 'DEBET'], true) || str_starts_with(trim($raw), '-');

        return round($isDebit ? -abs($value) : abs($value), 2);
    }

    /** Angka gaya Indonesia (1.500.000,00) maupun Inggris (1,500,000.00). */
    public function number(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $s = preg_replace('/[^0-9.,]/', '', (string) $value);
        if ($s === '' || ! preg_match('/\d/', $s)) {
            return null;
        }
        $lastDot = strrpos($s, '.');
        $lastComma = strrpos($s, ',');
        if ($lastDot !== false && $lastComma !== false) {
            $decimal = $lastDot > $lastComma ? '.' : ',';
        } elseif ($lastDot !== false || $lastComma !== false) {
            $sep = $lastDot !== false ? '.' : ',';
            $decimals = strlen($s) - strrpos($s, $sep) - 1;
            $decimal = (substr_count($s, $sep) === 1 && $decimals !== 3) ? $sep : null;
        } else {
            $decimal = null;
        }
        $thousands = $decimal === '.' ? ',' : ($decimal === ',' ? '.' : null);
        if ($thousands) {
            $s = str_replace($thousands, '', $s);
        } elseif ($decimal === null) {
            $s = str_replace(['.', ','], '', $s);
        }

        return (float) str_replace(',', '.', $s);
    }

    private function parseDate(mixed $value, int $year): ?string
    {
        if (is_int($value) || is_float($value)) {
            return $value > 20000 && $value < 80000 ? Carbon::instance(ExcelDate::excelToDateTimeObject($value))->toDateString() : null;
        }
        $s = trim((string) $value, " '\t");
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m)) {
            return $this->date((int) $m[1], (int) $m[2], (int) $m[3]);
        }
        if (preg_match('#^(\d{1,2})[/\-.](\d{1,2})(?:[/\-.](\d{2,4}))?(?:\s|$)#', $s, $m)) {
            $y = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : $year;

            return $this->date($y < 100 ? 2000 + $y : $y, (int) $m[2], (int) $m[1]);
        }
        $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7, 'agu' => 8, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'des' => 12, 'dec' => 12];
        if (preg_match('/^(\d{1,2})[\s\-]([A-Za-z]{3})[A-Za-z]*[\s\-](\d{2,4})/', $s, $m) && isset($months[strtolower($m[2])])) {
            $y = (int) $m[3];

            return $this->date($y < 100 ? 2000 + $y : $y, $months[strtolower($m[2])], (int) $m[1]);
        }

        return null;
    }

    private function date(int $year, int $month, int $day): ?string
    {
        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    /** Tahun dari baris "Periode : 01/12/2026 - 31/12/2026" di kepala file KlikBCA. @param list<list<mixed>> $rows */
    private function periodYear(array $rows): ?int
    {
        foreach ($rows as $row) {
            if (preg_match('#\d{1,2}/\d{1,2}/(\d{4})#', implode(' ', array_map('strval', $row)), $m)) {
                return (int) $m[1];
            }
        }

        return null;
    }
}
