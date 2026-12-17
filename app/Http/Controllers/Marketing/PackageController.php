<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\RentalPackage;
use App\Models\RentalPackageLog;
use App\Models\RentalUnit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PackageController extends Controller
{
    public function index()
    {
        $packages = RentalPackage::with('items.unit.investor', 'logs')->orderByRaw("case status when 'aktif' then 0 when 'uji' then 1 when 'draft' then 2 else 3 end")->orderBy('name')->get();

        return view('marketing.packages.index', ['title' => 'Paket Unggulan', 'packages' => $packages]);
    }

    public function create()
    {
        return view('marketing.packages.form', ['title' => 'Paket Baru', 'package' => new RentalPackage, 'units' => $this->units()]);
    }

    public function store(Request $request)
    {
        $package = DB::transaction(function () use ($request) {
            $p = RentalPackage::create($this->validated($request));
            $this->syncItems($p, $request);

            return $p;
        });

        return redirect()->route('marketing.packages.show', $package)->with('success', 'Paket dibuat.');
    }

    public function show(RentalPackage $package)
    {
        $package->load('items.unit.investor', 'logs');

        return view('marketing.packages.show', ['title' => 'Paket '.$package->name, 'package' => $package, 'eco' => $package->economics()]);
    }

    public function edit(RentalPackage $package)
    {
        return view('marketing.packages.form', ['title' => 'Ubah Paket '.$package->name, 'package' => $package->load('items'), 'units' => $this->units()]);
    }

    public function update(Request $request, RentalPackage $package)
    {
        DB::transaction(function () use ($request, $package) {
            $package->update($this->validated($request));
            $this->syncItems($package, $request);
        });

        return redirect()->route('marketing.packages.show', $package)->with('success', 'Paket diperbarui.');
    }

    public function destroy(RentalPackage $package)
    {
        $package->delete();

        return redirect()->route('marketing.packages.index')->with('success', 'Paket dihapus.');
    }

    public function storeLog(Request $request, RentalPackage $package)
    {
        $data = $request->validate([
            'date' => 'required|date', 'offered' => 'required|integer|min:0', 'taken' => 'required|integer|min:0|lte:offered',
            'note' => 'nullable|string|max:255',
        ], ['taken.lte' => 'Jumlah diambil tidak boleh melebihi jumlah ditawarkan.']);
        $package->logs()->create($data + ['user_id' => $request->user()->id]);

        return back()->with('success', 'Catatan uji paket ditambahkan.');
    }

    public function destroyLog(RentalPackageLog $log)
    {
        $log->delete();

        return back()->with('success', 'Catatan dihapus.');
    }

    private function units()
    {
        return RentalUnit::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'price_24h']);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255', 'purpose' => 'nullable|string|max:255', 'description' => 'nullable|string',
            'price_24h' => 'required|numeric|min:0', 'consumable_cost' => 'nullable|numeric|min:0',
            'payment_fee_percent' => 'nullable|numeric|min:0|max:100',
            'status' => ['required', Rule::in(array_keys(RentalPackage::STATUSES))],
            'test_start' => 'nullable|date', 'test_end' => 'nullable|date|after_or_equal:test_start', 'notes' => 'nullable|string',
        ]) + ['consumable_cost' => 0, 'payment_fee_percent' => 0];
    }

    private function syncItems(RentalPackage $package, Request $request): void
    {
        $items = $request->validate([
            'items' => 'array', 'items.*.rental_unit_id' => 'nullable|exists:rental_units,id',
            'items.*.item_name' => 'nullable|string|max:255', 'items.*.item_value' => 'nullable|numeric|min:0',
            'items.*.quantity' => 'nullable|integer|min:1|max:99',
        ])['items'] ?? [];
        $package->items()->delete();
        foreach ($items as $row) {
            $unitId = $row['rental_unit_id'] ?? null;
            if (! $unitId && blank($row['item_name'] ?? null)) {
                continue;
            }
            $package->items()->create([
                'rental_unit_id' => $unitId ?: null,
                'item_name' => $unitId ? null : $row['item_name'],
                'item_value' => $unitId ? 0 : (float) ($row['item_value'] ?? 0),
                'quantity' => (int) ($row['quantity'] ?? 1) ?: 1,
            ]);
        }
    }
}
