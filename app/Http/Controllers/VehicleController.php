<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Vehicle;
use App\Models\VehicleLog;
use App\Services\ExpenseService;
use App\Services\GaService;
use Illuminate\Http\Request;

class VehicleController extends Controller
{
    public function index()
    {
        $vehicles = Vehicle::orderByRaw("status = 'nonaktif'")->orderBy('plate_number')->get();
        $monthCost = VehicleLog::whereBetween('date', [now()->startOfMonth(), now()->endOfMonth()])
            ->selectRaw('vehicle_id, sum(amount) as total')->groupBy('vehicle_id')->pluck('total', 'vehicle_id');

        return view('ga.vehicles.index', ['title' => 'Kendaraan', 'vehicles' => $vehicles, 'monthCost' => $monthCost]);
    }

    public function create()
    {
        return view('ga.vehicles.form', ['title' => 'Tambah Kendaraan', 'vehicle' => new Vehicle(['service_interval_km' => 5000, 'service_interval_months' => 6]), 'assets' => $this->assets()]);
    }

    public function store(Request $request)
    {
        $vehicle = Vehicle::create($this->validated($request));

        return redirect()->route('vehicles.show', $vehicle)->with('success', 'Kendaraan ditambahkan.');
    }

    public function show(Vehicle $vehicle)
    {
        $logs = $vehicle->logs()->with(['expenseAccount', 'paymentAccount', 'user', 'gaRequest'])->orderByDesc('date')->orderByDesc('id')->paginate(30);

        return view('ga.vehicles.show', [
            'title' => "{$vehicle->plate_number} · {$vehicle->name}", 'vehicle' => $vehicle->load('asset'), 'logs' => $logs,
            'reminders' => $vehicle->reminders(),
            'expenseAccounts' => ExpenseService::expenseAccounts(), 'cashAccounts' => Account::cash()->get(),
            'defaultExpense' => Account::where('code', config('erp.ga.vehicle_expense'))->value('id'),
            'yearCost' => (float) $vehicle->logs()->whereYear('date', now()->year)->sum('amount'),
            'requests' => $vehicle->requests()->latest('date')->limit(10)->get(),
        ]);
    }

    public function edit(Vehicle $vehicle)
    {
        return view('ga.vehicles.form', ['title' => "Ubah {$vehicle->plate_number}", 'vehicle' => $vehicle, 'assets' => $this->assets()]);
    }

    public function update(Request $request, Vehicle $vehicle)
    {
        $vehicle->update($this->validated($request, $vehicle));

        return redirect()->route('vehicles.show', $vehicle)->with('success', 'Data kendaraan diperbarui.');
    }

    public function storeLog(Request $request, Vehicle $vehicle, GaService $service)
    {
        $v = $request->validate([
            'date' => 'required|date', 'type' => 'required|in:'.implode(',', array_keys(VehicleLog::TYPES)),
            'km' => 'nullable|integer|min:0', 'amount' => 'nullable|numeric|min:0',
            'expense_account_id' => 'nullable|exists:accounts,id', 'payment_account_id' => 'nullable|exists:accounts,id',
            'notes' => 'nullable|string|max:255', 'receipt' => 'nullable|image|max:5120',
        ], [], ['payment_account_id' => 'dibayar dari']);
        $service->saveVehicleLog($vehicle, $v, $request->file('receipt'));

        return back()->with('success', 'Catatan kendaraan disimpan'.((float) ($v['amount'] ?? 0) > 0 ? ' & dijurnal.' : '.'));
    }

    public function destroyLog(VehicleLog $log, GaService $service)
    {
        $service->deleteVehicleLog($log);

        return back()->with('success', 'Catatan dihapus beserta jurnalnya.');
    }

    private function assets()
    {
        return Asset::where('status', 'aktif')->orderBy('name')->get(['id', 'code', 'name']);
    }

    private function validated(Request $request, ?Vehicle $vehicle = null): array
    {
        return $request->validate([
            'plate_number' => 'required|string|max:20|unique:vehicles,plate_number'.($vehicle ? ','.$vehicle->id : ''),
            'name' => 'required|string|max:255', 'type' => 'required|in:'.implode(',', array_keys(Vehicle::TYPES)),
            'brand' => 'nullable|string|max:255', 'year' => 'nullable|integer|min:1950|max:2100', 'color' => 'nullable|string|max:40',
            'chassis_number' => 'nullable|string|max:255', 'engine_number' => 'nullable|string|max:255', 'holder' => 'nullable|string|max:255',
            'tax_due_date' => 'nullable|date', 'stnk_due_date' => 'nullable|date', 'kir_due_date' => 'nullable|date', 'insurance_due_date' => 'nullable|date',
            'current_km' => 'nullable|integer|min:0', 'last_service_date' => 'nullable|date', 'last_service_km' => 'nullable|integer|min:0',
            'service_interval_km' => 'nullable|integer|min:0', 'service_interval_months' => 'nullable|integer|min:0|max:120',
            'status' => 'required|in:'.implode(',', array_keys(Vehicle::STATUSES)), 'asset_id' => 'nullable|exists:assets,id',
            'notes' => 'nullable|string|max:2000',
        ], [], ['plate_number' => 'nomor polisi', 'name' => 'nama kendaraan']) + ['current_km' => (int) $request->input('current_km', 0)];
    }
}
