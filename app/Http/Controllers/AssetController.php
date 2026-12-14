<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Brand;
use App\Models\EquipmentType;
use App\Models\Investor;
use App\Services\AssetService;
use Illuminate\Http\Request;

class AssetController extends Controller
{
    public function __construct(private AssetService $service) {}

    public function index(Request $request)
    {
        $query = Asset::with(['category', 'brand', 'equipmentType'])->withSum('depreciations', 'amount')
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('code', 'like', "%$s%")->orWhere('serial_number', 'like', "%$s%")))
            ->when($request->category, fn ($q, $c) => $q->where('asset_category_id', $c))
            ->when($request->input('status', 'aktif'), fn ($q, $s) => $s === 'semua' ? $q : $q->where('status', $s))
            ->when($request->condition, fn ($q, $c) => $q->where('condition', $c));

        $summary = (clone $query)->get();

        return view('assets.index', [
            'title' => 'Daftar Aset',
            'assets' => $query->orderByDesc('purchase_date')->paginate(50)->withQueryString(),
            'categories' => AssetCategory::orderBy('name')->get(),
            'totalCost' => $summary->sum('cost'),
            'totalBook' => $summary->sum(fn ($a) => $a->bookValue()),
            'count' => $summary->count(),
        ]);
    }

    public function show(Asset $asset)
    {
        $asset->load(['category', 'brand', 'equipmentType', 'paymentAccount', 'depreciations.period', 'rentalUnit', 'investor']);

        // Jadwal penyusutan lengkap (proyeksi)
        $schedule = [];
        if ($asset->is_depreciable && $asset->useful_life_months) {
            $d = $asset->purchase_date->copy()->startOfMonth();
            for ($i = 1; $i <= $asset->useful_life_months; $i++) {
                $m = $d->copy()->addMonths($i);
                $schedule[] = [
                    'month' => $m, 'amount' => $asset->depreciationFor($m->year, $m->month),
                    'accumulated' => $asset->scheduledAccumulated($m->year, $m->month),
                    'posted' => $asset->depreciations->first(fn ($x) => $x->period->year === $m->year && $x->period->month === $m->month),
                ];
            }
        }

        return view('assets.show', [
            'title' => $asset->name, 'asset' => $asset, 'schedule' => $schedule,
            'cashAccounts' => Account::cash()->get(),
        ]);
    }

    public function create()
    {
        return view('assets.form', $this->formData(new Asset([
            'purchase_date' => now(), 'quantity' => 1, 'is_depreciable' => true, 'condition' => 'baik', 'owner_type' => 'omah_visual',
        ]), 'Aset Baru'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $post = $request->boolean('post_journal', true);
        $asset = $this->service->purchase($data, $post);

        return redirect()->route('assets.show', $asset)->with('success', 'Aset disimpan'.($asset->purchase_journal_id ? ' dan jurnal pembelian dibuat.' : '.'));
    }

    public function edit(Asset $asset)
    {
        return view('assets.form', $this->formData($asset, 'Ubah Aset'));
    }

    public function update(Request $request, Asset $asset)
    {
        $data = $this->validated($request, $asset);
        $data['cost'] = (float) $data['quantity'] * (float) $data['unit_price'];
        $financialChange = $asset->cost != $data['cost'] || $asset->payment_account_id != $data['payment_account_id']
            || $asset->asset_category_id != $data['asset_category_id'] || $asset->purchase_date->toDateString() !== $data['purchase_date'];
        if ($asset->depreciations()->exists() && ($asset->cost != $data['cost'] || $asset->residual_value != $data['residual_value'] || $asset->useful_life_months != $data['useful_life_months'])) {
            return back()->withErrors(['cost' => 'Aset sudah pernah disusutkan. Batalkan penyusutan periode terkait dulu sebelum mengubah harga, nilai sisa, atau umur.'])->withInput();
        }
        $asset->fill($data);
        $openingChanged = false;
        if ($asset->opening_date) {
            // aset saldo awal: hitung ulang akumulasi penyusutan s/d tanggal saldo awal
            $acc = $asset->scheduledAccumulated($asset->opening_date->year, $asset->opening_date->month);
            $openingChanged = $asset->isDirty(['cost', 'asset_category_id']) || (float) $asset->opening_accumulated !== $acc;
            $asset->opening_accumulated = $acc;
        }
        $asset->save();
        if ($financialChange && ! $asset->opening_date) {
            $this->service->syncPurchaseJournal($asset->fresh('category'));
        }

        $redirect = redirect()->route('assets.show', $asset)->with('success', 'Aset diperbarui.');

        return $openingChanged
            ? $redirect->with('info', 'Aset ini bagian dari saldo awal. Buka menu <a class="underline" href="'.route('opening.edit').'">Saldo Awal</a> lalu klik Simpan agar neraca ikut diperbarui.')
            : $redirect;
    }

    public function dispose(Request $request, Asset $asset)
    {
        $v = $request->validate([
            'status' => 'required|in:hilang,dijual,dihapus', 'date' => 'required|date',
            'proceeds' => 'nullable|numeric|min:0', 'cash_account_id' => 'nullable|exists:accounts,id',
            'note' => 'nullable|string|max:255',
        ]);
        $this->service->dispose($asset, $v['status'], $v['date'], (float) ($v['proceeds'] ?? 0), $v['cash_account_id'] ?? null, $v['note'] ?? null);

        return back()->with('success', 'Pelepasan aset dicatat dan dijurnal.');
    }

    private function formData(Asset $asset, string $title): array
    {
        return [
            'title' => $title, 'asset' => $asset,
            'categories' => AssetCategory::orderBy('name')->get(), 'brands' => Brand::orderBy('name')->get(),
            'types' => EquipmentType::orderBy('name')->get(), 'investors' => Investor::orderBy('name')->get(),
            'cashAccounts' => Account::where('is_active', true)->whereIn('group', ['ASET LANCAR', 'KEWAJIBAN'])->orderBy('code')->get(),
        ];
    }

    private function validated(Request $request, ?Asset $asset = null): array
    {
        $data = $request->validate([
            'code' => 'nullable|string|max:40|unique:assets,code'.($asset ? ','.$asset->id : ''),
            'name' => 'required|string|max:255', 'purchase_date' => 'required|date',
            'asset_category_id' => 'required|exists:asset_categories,id', 'brand_id' => 'nullable|exists:brands,id',
            'equipment_type_id' => 'nullable|exists:equipment_types,id', 'serial_number' => 'nullable|string|max:255',
            'completeness' => 'nullable|string', 'acquisition_note' => 'nullable|in:baru,bekas',
            'quantity' => 'required|integer|min:1', 'unit_price' => 'required|numeric|min:0',
            'residual_value' => 'nullable|numeric|min:0', 'useful_life_months' => 'required_if:is_depreciable,1|nullable|integer|min:1',
            'payment_account_id' => 'required|exists:accounts,id', 'condition' => 'required|in:baik,maintenance,rusak',
            'owner_type' => 'required|in:omah_visual,investor', 'investor_id' => 'nullable|exists:investors,id', 'notes' => 'nullable|string',
        ], [], ['payment_account_id' => 'dibayar dari', 'useful_life_months' => 'umur ekonomis']);
        $data['is_depreciable'] = $request->boolean('is_depreciable');
        $data['residual_value'] = (float) ($data['residual_value'] ?? 0);

        return $data;
    }
}
