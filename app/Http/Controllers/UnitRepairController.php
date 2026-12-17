<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\RentalUnit;
use App\Models\UnitRepair;
use App\Services\RentalOperationsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Servis alat: kirim ke teknisi, lalu tutup dengan hasil & biaya (biaya dijurnal ke Beban Maintenance). */
class UnitRepairController extends Controller
{
    public function __construct(private RentalOperationsService $operations) {}

    public function index(): View
    {
        return view('unit-repairs.index', [
            'title' => 'Servis Alat',
            'open' => UnitRepair::with('unit:id,code,name')->where('status', 'proses')->orderBy('sent_at')->get(),
            'closed' => UnitRepair::with('unit:id,code,name')->where('status', '!=', 'proses')->latest('finished_at')->limit(50)->get(),
            'units' => RentalUnit::where('is_active', true)->where('status', '!=', 'disewa')->orderBy('name')->get(['id', 'code', 'name']),
            'cashAccounts' => Account::cash()->get(),
            'monthCost' => (float) UnitRepair::where('finished_at', '>=', now()->startOfMonth())->sum('cost'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'rental_unit_id' => 'required|exists:rental_units,id', 'sent_at' => 'required|date',
            'workshop' => 'nullable|string|max:255', 'complaint' => 'required|string|max:1000',
            'estimated_done_at' => 'nullable|date|after_or_equal:sent_at',
        ], [], ['rental_unit_id' => 'unit', 'complaint' => 'keluhan']);
        $this->operations->startRepair($v);

        return back()->with('success', 'Servis dicatat. Status unit menjadi Maintenance.');
    }

    public function finish(Request $request, UnitRepair $repair): RedirectResponse
    {
        $v = $request->validate([
            'status' => 'required|in:selesai,gagal,batal', 'finished_at' => 'required|date',
            'cost' => 'nullable|numeric|min:0',
            'payment_account_id' => 'nullable|exists:accounts,id',
            'result_notes' => 'nullable|string|max:1000',
        ], [], ['payment_account_id' => 'dibayar dari']);
        $this->operations->finishRepair($repair, $v);

        return back()->with('success', 'Servis ditutup: '.UnitRepair::STATUSES[$v['status']].'.');
    }
}
