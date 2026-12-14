<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Customer;
use App\Models\RentalUnit;
use App\Services\ImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ImportController extends Controller
{
    public function index()
    {
        return view('import.index', [
            'title' => 'Impor Data',
            'counts' => ['aset' => Asset::count(), 'unit' => RentalUnit::count(), 'customer' => Customer::count()],
        ]);
    }

    public function workbook(Request $request, ImportService $import)
    {
        $v = $request->validate(['file' => 'required|file|mimes:xlsx|max:51200', 'cutover' => 'required|date']);
        if (Asset::exists() || RentalUnit::exists()) {
            return back()->withErrors(['file' => 'Data aset/unit sudah ada. Impor hanya untuk pengisian awal agar tidak dobel.']);
        }
        @set_time_limit(300);
        $log = $import->importWorkbook($request->file('file')->getRealPath(), Carbon::parse($v['cutover']));

        return back()->with('info', $this->formatLog($log));
    }

    public function customers(Request $request, ImportService $import)
    {
        $request->validate(['file' => 'required|file|mimes:csv,txt|max:51200']);
        @set_time_limit(300);
        $log = $import->importCustomers($request->file('file')->getRealPath());

        return back()->with('info', $this->formatLog($log));
    }

    private function formatLog(array $log): string
    {
        $summary = array_values(array_filter($log, fn ($l) => ! str_contains($l, 'dilewati (')));
        $skipped = array_values(array_filter($log, fn ($l) => str_contains($l, 'dilewati (')));
        $html = '<b>Hasil impor:</b><ul class="list-disc pl-5">'.implode('', array_map(fn ($l) => '<li>'.e($l).'</li>', $summary)).'</ul>';
        if ($skipped) {
            $html .= '<details class="mt-2"><summary class="cursor-pointer">'.count($skipped).' baris dilewati (lihat)</summary><ul class="list-disc pl-5 text-xs">'
                .implode('', array_map(fn ($l) => '<li>'.e($l).'</li>', $skipped)).'</ul></details>';
        }

        return $html;
    }
}
