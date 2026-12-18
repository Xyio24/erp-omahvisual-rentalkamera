<?php

namespace App\Http\Controllers;

use App\Models\Shift;
use App\Models\ShiftHandover;
use App\Services\ShiftHandoverService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Serah terima shift: hitung kas laci, catatan, dan konfirmasi penerima shift berikutnya. */
class ShiftHandoverController extends Controller
{
    public function __construct(private ShiftHandoverService $handovers) {}

    public function index(): View
    {
        $draft = $this->handovers->draft();

        return view('shift-handovers.index', [
            'title' => 'Serah Terima Shift',
            'draft' => $draft,
            'upcoming' => $this->handovers->upcoming(now()),
            'pending' => ShiftHandover::with(['user:id,name', 'shift'])->whereNull('received_at')->latest('period_end')->get(),
            'history' => ShiftHandover::with(['user:id,name', 'receiver:id,name', 'shift'])->whereNotNull('received_at')->latest('period_end')->limit(30)->get(),
            'shifts' => Shift::where('is_active', true)->orderBy('start_time')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'shift_id' => 'nullable|exists:shifts,id', 'opening_cash' => 'nullable|numeric|min:0',
            'counted_cash' => 'required|numeric|min:0', 'notes' => 'nullable|string|max:2000',
        ], [], ['counted_cash' => 'hasil hitung kas', 'opening_cash' => 'kas awal']);
        $handover = $this->handovers->submit($request->user(), $v);
        $diff = $handover->difference();

        return redirect()->route('shift-handovers.show', $handover)->with('success', 'Serah terima dicatat. '
            .($diff == 0 ? 'Kas cocok.' : 'Selisih kas '.rupiah($diff).'.').' Minta penerima shift mengonfirmasi.');
    }

    public function show(ShiftHandover $handover): View
    {
        $handover->load(['user:id,name', 'receiver:id,name', 'shift']);

        return view('shift-handovers.show', [
            'title' => 'Serah Terima Shift',
            'handover' => $handover,
            'upcoming' => $this->handovers->upcoming($handover->period_end),
        ]);
    }

    public function receive(Request $request, ShiftHandover $handover): RedirectResponse
    {
        $v = $request->validate(['receiver_notes' => 'nullable|string|max:255']);
        $this->handovers->receive($handover, $request->user(), $v['receiver_notes'] ?? null);

        return back()->with('success', 'Serah terima shift dikonfirmasi.');
    }
}
