<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\CctvCamera;
use App\Models\GaRequest;
use App\Models\Vehicle;
use App\Services\ExpenseService;
use App\Services\GaService;
use Illuminate\Http\Request;

class GaRequestController extends Controller
{
    public function __construct(private GaService $service) {}

    /** Pemohon biasa hanya melihat pengajuannya sendiri; GA, akuntan & owner melihat semua. */
    private function canSeeAll(): bool
    {
        return auth()->user()->hasRole('ga', 'akuntan');
    }

    private function authorizeView(GaRequest $req): void
    {
        abort_unless($this->canSeeAll() || $req->requested_by === auth()->id(), 403);
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $default = $user->role === 'owner' ? 'diajukan' : ($user->role === 'akuntan' ? 'disetujui' : '');
        $status = $request->input('status', $default);
        $query = GaRequest::with(['requester', 'camera', 'vehicle', 'asset'])
            ->when(! $this->canSeeAll(), fn ($q) => $q->where('requested_by', $user->id))
            ->when($status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->category, fn ($q, $c) => $q->where('category', $c))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', "%$s%")->orWhere('number', 'like', "%$s%")));

        $counts = GaRequest::when(! $this->canSeeAll(), fn ($q) => $q->where('requested_by', $user->id))
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('ga.requests.index', [
            'title' => 'Pengajuan GA', 'status' => $status, 'counts' => $counts,
            'requests' => $query->orderByRaw("CASE priority WHEN 'darurat' THEN 0 WHEN 'tinggi' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
                ->orderByDesc('date')->orderByDesc('id')->paginate(30)->withQueryString(),
            'spentMonth' => (float) GaRequest::where('status', 'selesai')->whereBetween('realized_date', [now()->startOfMonth(), now()->endOfMonth()])->sum('actual_cost'),
        ]);
    }

    public function create(Request $request)
    {
        $req = new GaRequest([
            'date' => now(), 'category' => $request->input('category', 'maintenance'),
            'cctv_camera_id' => $request->camera, 'vehicle_id' => $request->vehicle, 'asset_id' => $request->asset,
            'title' => $request->input('title'),
        ]);

        return view('ga.requests.form', $this->formData($req, 'Buat Pengajuan GA'));
    }

    public function store(Request $request)
    {
        $req = $this->service->saveRequest($this->validated($request), $request->file('photo'));

        return redirect()->route('ga-requests.show', $req)->with('success', "Pengajuan {$req->number} dikirim. Menunggu persetujuan Owner.");
    }

    public function show(GaRequest $gaRequest)
    {
        $this->authorizeView($gaRequest);
        $gaRequest->load(['requester', 'approver', 'realizer', 'camera', 'vehicle', 'asset', 'resultAsset', 'expenseAccount', 'paymentAccount', 'journal', 'assetCategory']);

        return view('ga.requests.show', [
            'title' => $gaRequest->number, 'req' => $gaRequest,
            'expenseAccounts' => ExpenseService::expenseAccounts(), 'cashAccounts' => Account::cash()->get(),
            'categories' => AssetCategory::orderBy('name')->get(),
            'defaultExpense' => GaService::defaultExpenseAccountId($gaRequest->category),
            'defaultCategory' => AssetCategory::where('name', ['kendaraan' => 'Kendaraan', 'cctv' => 'Peralatan Keamanan (CCTV)'][$gaRequest->category] ?? '')->value('id'),
        ]);
    }

    public function edit(GaRequest $gaRequest)
    {
        abort_unless($gaRequest->isEditableBy(auth()->user()), 403, 'Pengajuan ini tidak bisa diubah lagi.');

        return view('ga.requests.form', $this->formData($gaRequest, 'Ubah '.$gaRequest->number));
    }

    public function update(Request $request, GaRequest $gaRequest)
    {
        abort_unless($gaRequest->isEditableBy(auth()->user()), 403, 'Pengajuan ini tidak bisa diubah lagi.');
        $this->service->saveRequest($this->validated($request), $request->file('photo'), $gaRequest);

        return redirect()->route('ga-requests.show', $gaRequest)->with('success', 'Pengajuan diperbarui.');
    }

    public function cancel(GaRequest $gaRequest)
    {
        abort_unless($gaRequest->requested_by === auth()->id() || auth()->user()->hasRole('ga'), 403);
        $this->service->cancel($gaRequest);

        return back()->with('success', 'Pengajuan dibatalkan.');
    }

    public function approve(Request $request, GaRequest $gaRequest)
    {
        $v = $request->validate(['approved_amount' => 'nullable|numeric|min:0', 'approval_note' => 'nullable|string|max:255']);
        $this->service->approve($gaRequest, isset($v['approved_amount']) ? (float) $v['approved_amount'] : null, $v['approval_note'] ?? null);

        return back()->with('success', 'Pengajuan disetujui. Akuntan dapat mencairkan dana.');
    }

    public function reject(Request $request, GaRequest $gaRequest)
    {
        $v = $request->validate(['approval_note' => 'required|string|max:255'], [], ['approval_note' => 'alasan penolakan']);
        $this->service->reject($gaRequest, $v['approval_note']);

        return back()->with('success', 'Pengajuan ditolak.');
    }

    public function realize(Request $request, GaRequest $gaRequest)
    {
        $v = $request->validate([
            'realized_date' => 'required|date', 'actual_cost' => 'required|numeric|min:1',
            'realization_type' => 'required|in:beban,aset', 'payment_account_id' => 'required|exists:accounts,id',
            'expense_account_id' => 'required_if:realization_type,beban|nullable|exists:accounts,id',
            'asset_category_id' => 'required_if:realization_type,aset|nullable|exists:asset_categories,id',
            'asset_name' => 'nullable|string|max:255', 'useful_life_months' => 'nullable|integer|min:1|max:600',
            'vendor' => 'nullable|string|max:255', 'vehicle_km' => 'nullable|integer|min:0',
            'realization_note' => 'nullable|string|max:255', 'receipt' => 'nullable|image|max:5120',
        ], [], ['expense_account_id' => 'akun beban', 'asset_category_id' => 'kategori aset', 'payment_account_id' => 'dibayar dari']);
        $this->service->realize($gaRequest, $v, $request->file('receipt'));

        return back()->with('success', $v['realization_type'] === 'aset'
            ? 'Realisasi dicatat & barang masuk Daftar Aset (jurnal pembelian aset dibuat).'
            : 'Realisasi dicatat & dijurnal sebagai beban.');
    }

    public function unrealize(GaRequest $gaRequest)
    {
        $this->service->unrealize($gaRequest);

        return back()->with('success', 'Realisasi dibatalkan, jurnal dihapus. Status kembali "Disetujui".');
    }

    private function formData(GaRequest $req, string $title): array
    {
        return [
            'title' => $title, 'req' => $req,
            'cameras' => CctvCamera::where('status', '!=', 'nonaktif')->orderBy('code')->get(),
            'vehicles' => Vehicle::where('status', '!=', 'nonaktif')->orderBy('plate_number')->get(),
            'assets' => Asset::where('status', 'aktif')->orderBy('name')->get(['id', 'code', 'name']),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'date' => 'required|date', 'category' => 'required|in:'.implode(',', array_keys(GaRequest::CATEGORIES)),
            'title' => 'required|string|max:255', 'description' => 'nullable|string|max:5000',
            'priority' => 'required|in:'.implode(',', array_keys(GaRequest::PRIORITIES)),
            'estimated_cost' => 'nullable|numeric|min:0',
            'cctv_camera_id' => 'nullable|exists:cctv_cameras,id', 'vehicle_id' => 'nullable|exists:vehicles,id',
            'asset_id' => 'nullable|exists:assets,id', 'photo' => 'nullable|image|max:5120',
        ], [], ['title' => 'judul', 'estimated_cost' => 'estimasi biaya', 'photo' => 'foto']);
    }
}
