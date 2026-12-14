<?php

namespace App\Console\Commands;

use App\Services\ImportService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('erp:import {file : Path file .xlsx Omah Visual Pembukuan} {--cutover=2026-12-01 : Tanggal mulai ERP}')]
#[Description('Impor aset dan inventory rental dari file spreadsheet pembukuan lama')]
class ImportSpreadsheet extends Command
{
    public function handle(ImportService $import): int
    {
        foreach ($import->importWorkbook($this->argument('file'), Carbon::parse($this->option('cutover'))) as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}
