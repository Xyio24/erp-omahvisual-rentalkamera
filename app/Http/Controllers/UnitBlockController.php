<?php

namespace App\Http\Controllers;

use App\Models\RentalUnit;
use App\Models\UnitBlock;
use App\Services\RentalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Blokir jadwal: unit tidak bisa dibooking pada rentang waktu tertentu. */
class UnitBlockController extends Controller
{
    public function index(Request $request): View
    {
        $blocks = UnitBlock::with(['unit:id,code,name', 'user:id,name'])
            ->when(! $request->boolean('all'), fn ($q) => $q->where('ends_at', '>=', now()))
            ->orderBy('starts_at')->paginate(50)->withQueryString();

        return view('unit-blocks.index', [
            'title' => 'Blokir Jadwal', 'blocks' => $blocks,
            'units' => RentalUnit::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    public function store(Request $request, RentalService $rentals): RedirectResponse
    {
        $v = $request->validate([
            'rental_unit_ids' => 'required|array|min:1', 'rental_unit_ids.*' => 'exists:rental_units,id',
            'starts_at' => 'required|date', 'ends_at' => 'required|date|after:starts_at',
            'reason' => 'required|string|max:255',
        ], [], ['rental_unit_ids' => 'unit', 'ends_at' => 'selesai']);

        foreach (array_unique($v['rental_unit_ids']) as $unitId) {
            UnitBlock::create(['rental_unit_id' => $unitId, 'starts_at' => $v['starts_at'], 'ends_at' => $v['ends_at'], 'reason' => $v['reason'], 'user_id' => $request->user()->id]);
        }
        $clash = $rentals->conflicts($v['rental_unit_ids'], $v['starts_at'], $v['ends_at']);
        $msg = 'Blokir jadwal disimpan.';
        if ($clash->isNotEmpty()) {
            $msg .= ' Perhatian: sudah ada booking di rentang ini — '.$clash->map(fn ($c) => $c->rental->number.' ('.$c->unit->name.')')->unique()->implode(', ').'. Booking itu tidak otomatis dibatalkan.';
        }

        return redirect()->route('unit-blocks.index')->with('success', $msg);
    }

    public function destroy(UnitBlock $block): RedirectResponse
    {
        $block->delete();

        return back()->with('success', 'Blokir jadwal dihapus.');
    }
}
