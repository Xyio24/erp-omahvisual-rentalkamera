<?php

namespace App\Console\Commands;

use App\Services\KasirImportService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('erp:import-kasir {file : Path file .xlsx spreadsheet kasir lama} {--cutover=2026-12-01 : Tanggal mulai ERP} {--replace : Ganti hasil impor kasir sebelumnya (preview)}')]
#[Description('Impor customer & riwayat invoice dari spreadsheet kasir lama (hanya untuk database tanpa customer/invoice)')]
class ImportKasir extends Command
{
    public function handle(KasirImportService $import): int
    {
        foreach ($import->import($this->argument('file'), Carbon::parse($this->option('cutover')), (bool) $this->option('replace')) as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}
