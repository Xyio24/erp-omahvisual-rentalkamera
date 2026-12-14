<?php

namespace App\Http\Controllers;

use App\Models\AssetDepreciation;
use App\Models\Period;
use App\Services\AssetService;
use Illuminate\Http\Request;

class DepreciationController extends Controller
{
    public function __construct(private AssetService $service) {}

    public function index(Request $request)
    {
        $period = $request->period ? Period::findOrFail($request->period) : Period::forDate(now());
        $posted = AssetDepreciation::with('asset.category')->where('period_id', $period->id)->get();

        return view('depreciation.index', [
            'title' => 'Penyusutan Aset', 'period' => $period,
            'periods' => Period::orderByDesc('year')->orderByDesc('month')->get(),
            'posted' => $posted,
            'preview' => $posted->isEmpty() ? $this->service->preview($period) : [],
        ]);
    }

    public function post(Period $period)
    {
        $journal = $this->service->postDepreciation($period);

        return redirect()->route('depreciation.index', ['period' => $period->id])
            ->with('success', $journal ? "Penyusutan {$period->name} diposting ({$journal->number})." : 'Tidak ada aset yang perlu disusutkan.');
    }

    public function cancel(Period $period)
    {
        $this->service->cancelDepreciation($period);

        return redirect()->route('depreciation.index', ['period' => $period->id])->with('success', 'Posting penyusutan dibatalkan.');
    }
}
