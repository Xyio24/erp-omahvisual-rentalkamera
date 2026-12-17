<?php

namespace App\Http\Controllers;

use App\Models\Stocktake;
use App\Models\StocktakeItem;
use App\Services\RentalOperationsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Stock opname: cocokkan semua unit aktif dengan kondisi fisik di gudang. */
class StocktakeController extends Controller
{
    public function __construct(private RentalOperationsService $operations) {}

    public function index(): View
    {
        return view('stocktakes.index', [
            'title' => 'Stock Opname',
            'stocktakes' => Stocktake::with('user:id,name')->withCount([
                'items', 'items as checked_count' => fn ($q) => $q->whereNotNull('result'),
                'items as discrepancy_count' => fn ($q) => $q->where('expected_status', '!=', 'disewa')->whereIn('result', ['kurang_lengkap', 'rusak', 'tidak_ada']),
            ])->latest('date')->latest('id')->paginate(20),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate(['date' => 'required|date', 'notes' => 'nullable|string|max:255']);
        $stocktake = $this->operations->startStocktake($v['date'], $v['notes'] ?? null);

        return redirect()->route('stocktakes.show', $stocktake)->with('success', 'Stock opname dimulai.');
    }

    public function show(Stocktake $stocktake): View
    {
        $stocktake->load(['items.unit:id,code,name,position,completeness', 'user:id,name']);

        return view('stocktakes.show', [
            'title' => 'Stock Opname '.$stocktake->date->format('d/m/Y'),
            'stocktake' => $stocktake,
            'items' => $stocktake->items->sortBy(fn (StocktakeItem $i) => [$i->expected_position ?? 'zzz', $i->unit->name])->values(),
        ]);
    }

    public function update(Request $request, Stocktake $stocktake): RedirectResponse
    {
        $v = $request->validate([
            'rows' => 'array', 'rows.*.result' => 'nullable|in:'.implode(',', array_keys(StocktakeItem::RESULTS)),
            'rows.*.position' => 'nullable|string|max:40', 'rows.*.notes' => 'nullable|string|max:255',
        ]);
        $this->operations->saveStocktake($stocktake, $v['rows'] ?? []);
        if ($request->boolean('finish')) {
            $moved = $this->operations->finishStocktake($stocktake);

            return redirect()->route('stocktakes.show', $stocktake)->with('success', "Stock opname selesai. {$moved} posisi unit diperbarui.");
        }

        return back()->with('success', 'Hasil cek disimpan.');
    }
}
