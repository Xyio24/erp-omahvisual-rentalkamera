<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Brand;
use App\Models\EquipmentType;
use App\Models\Investor;
use App\Models\RentalUnit;
use App\Models\UnitLog;
use App\Services\JournalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RentalUnitController extends Controller
{
    public function index(Request $request)
    {
        $units = RentalUnit::with(['brand', 'equipmentType', 'investor'])
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('code', 'like', "%$s%")->orWhere('position', 'like', "%$s%")))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->group, fn ($q, $g) => $q->where('group_name', $g))
            ->when($request->owner, fn ($q, $o) => $q->where('owner_type', $o))
            ->orderBy('group_name')->orderBy('name')->paginate(50)->withQueryString();

        return view('units.index', [
            'title' => 'Unit Rental', 'units' => $units,
            'groups' => RentalUnit::whereNotNull('group_name')->distinct()->orderBy('group_name')->pluck('group_name'),
        ]);
    }

    public function show(RentalUnit $unit)
    {
        $unit->load(['logs.user', 'asset', 'investor', 'brand', 'equipmentType']);
        $history = $unit->rentalItems()->with('rental.customer')->latest()->limit(30)->get();
        $revenue = (float) $unit->rentalItems()->whereHas('rental', fn ($q) => $q->whereIn('status', ['disewa', 'selesai']))->sum('subtotal');

        return view('units.show', [
            'title' => $unit->name, 'unit' => $unit, 'history' => $history, 'revenue' => $revenue,
            'cashAccounts' => Account::cash()->get(),
        ]);
    }

    public function create()
    {
        return view('units.form', $this->formData(new RentalUnit(['status' => 'tersedia', 'owner_type' => 'omah_visual']), 'Unit Baru'));
    }

    public function store(Request $request)
    {
        $unit = RentalUnit::create($this->validated($request));

        return redirect()->route('units.show', $unit)->with('success', 'Unit disimpan.');
    }

    public function edit(RentalUnit $unit)
    {
        return view('units.form', $this->formData($unit, 'Ubah Unit'));
    }

    public function update(Request $request, RentalUnit $unit)
    {
        $unit->update($this->validated($request, $unit));

        return redirect()->route('units.show', $unit)->with('success', 'Unit diperbarui.');
    }

    private function formData(RentalUnit $unit, string $title): array
    {
        return [
            'title' => $title, 'unit' => $unit,
            'brands' => Brand::orderBy('name')->get(), 'types' => EquipmentType::orderBy('name')->get(),
            'investors' => Investor::where('is_active', true)->orderBy('name')->get(),
            'assets' => Asset::whereHas('category', fn ($q) => $q->where('name', 'Alat Rental'))->where('status', 'aktif')->orderBy('name')->get(['id', 'name', 'code']),
            'groups' => RentalUnit::whereNotNull('group_name')->distinct()->orderBy('group_name')->pluck('group_name'),
        ];
    }

    private function validated(Request $request, ?RentalUnit $unit = null): array
    {
        $data = $request->validate([
            'code' => 'nullable|string|max:40|unique:rental_units,code'.($unit ? ','.$unit->id : ''),
            'name' => 'required|string|max:255', 'global_name' => 'nullable|string|max:255', 'group_name' => 'nullable|string|max:255',
            'equipment_type_id' => 'nullable|exists:equipment_types,id', 'brand_id' => 'nullable|exists:brands,id',
            'asset_id' => 'nullable|exists:assets,id', 'completeness' => 'nullable|string', 'position' => 'nullable|string|max:40',
            'status' => 'required|in:'.implode(',', array_keys(RentalUnit::STATUSES)),
            'price_24h' => 'required|numeric|min:0', 'price_12h' => 'nullable|numeric|min:0', 'price_6h' => 'nullable|numeric|min:0',
            'price_member' => 'nullable|numeric|min:0', 'owner_type' => 'required|in:omah_visual,investor',
            'investor_id' => 'required_if:owner_type,investor|nullable|exists:investors,id',
            'investor_share_percent' => 'nullable|numeric|between:0,100', 'notes' => 'nullable|string',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        if ($data['owner_type'] === 'omah_visual') {
            $data['investor_id'] = null;
        }

        return $data;
    }

    /** Log PIC: cek, maintenance (biaya dijurnal), rusak, hilang, perbaikan selesai. */
    public function addLog(Request $request, RentalUnit $unit, JournalService $journals)
    {
        $v = $request->validate([
            'date' => 'required|date', 'type' => 'required|in:'.implode(',', array_keys(UnitLog::TYPES)),
            'cost' => 'nullable|numeric|min:0', 'payment_account_id' => 'required_with:cost|nullable|exists:accounts,id',
            'notes' => 'nullable|string',
        ]);
        DB::transaction(function () use ($v, $unit, $journals) {
            $log = $unit->logs()->create($v + ['user_id' => auth()->id()]);
            if ((float) ($v['cost'] ?? 0) > 0) {
                $j = $journals->post($v['date'], "Biaya maintenance {$unit->name}".($v['notes'] ? " - {$v['notes']}" : ''), [
                    ['account' => 'maintenance_expense', 'debit' => (float) $v['cost']],
                    ['account' => (int) $v['payment_account_id'], 'credit' => (float) $v['cost']],
                ], 'unit_maintenance', $log);
                $log->update(['journal_id' => $j->id]);
            }
            $status = ['maintenance' => 'maintenance', 'rusak' => 'rusak', 'hilang' => 'hilang', 'perbaikan_selesai' => 'tersedia'][$v['type']] ?? null;
            if ($status && $unit->status !== 'disewa') {
                $unit->update(['status' => $status]);
            }
        });
        $msg = 'Log dicatat.';
        if ($v['type'] === 'hilang' && $unit->asset_id) {
            $msg .= ' Unit ini terhubung ke aset — minta akuntan mencatat pelepasan aset (status Hilang) di menu Daftar Aset.';
        }

        return back()->with('success', $msg);
    }
}
