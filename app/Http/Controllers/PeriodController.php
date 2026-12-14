<?php

namespace App\Http\Controllers;

use App\Models\Period;
use App\Services\PeriodService;
use Illuminate\Http\Request;

class PeriodController extends Controller
{
    public function __construct(private PeriodService $service) {}

    public function index()
    {
        Period::forDate(now());
        $periods = Period::orderByDesc('year')->orderByDesc('month')->get();

        return view('periods.index', [
            'title' => 'Periode & Tutup Buku', 'periods' => $periods,
            'checks' => $periods->where('status', 'open')->mapWithKeys(fn ($p) => [$p->id => $this->service->checklist($p)]),
        ]);
    }

    public function store(Request $request)
    {
        $v = $request->validate(['month' => 'required|date_format:Y-m']);
        Period::forDate($v['month'].'-01');

        return back()->with('success', 'Periode ditambahkan.');
    }

    public function close(Period $period)
    {
        $this->service->close($period);

        return back()->with('success', "Periode {$period->name} ditutup.".($period->month === 12 ? ' Jurnal penutup tahun dibuat.' : ''));
    }

    public function reopen(Period $period)
    {
        $this->service->reopen($period);

        return back()->with('success', "Periode {$period->name} dibuka kembali.");
    }
}
