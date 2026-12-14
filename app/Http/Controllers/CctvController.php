<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\CctvCamera;
use App\Models\CctvCheck;
use App\Models\CctvCheckItem;
use App\Services\GaService;
use Illuminate\Http\Request;

class CctvController extends Controller
{
    public function index()
    {
        $cameras = CctvCamera::with(['lastCheckItem.check', 'asset'])->withCount(['requests as open_requests_count' => fn ($q) => $q->whereIn('status', ['diajukan', 'disetujui'])])
            ->orderByRaw("status = 'nonaktif'")->orderBy('code')->get();

        return view('ga.cctv.index', [
            'title' => 'CCTV', 'cameras' => $cameras,
            'checks' => CctvCheck::with(['user', 'items'])->latest('checked_at')->limit(10)->get(),
            'reminderDays' => config('erp.ga.cctv_check_reminder_days', 7),
        ]);
    }

    public function create()
    {
        return view('ga.cctv.form', ['title' => 'Tambah Kamera CCTV', 'camera' => new CctvCamera(['code' => $this->nextCode()]), 'assets' => $this->assets()]);
    }

    public function store(Request $request)
    {
        CctvCamera::create($this->validated($request));

        return redirect()->route('cctv.index')->with('success', 'Kamera ditambahkan.');
    }

    public function show(CctvCamera $cctv)
    {
        return view('ga.cctv.show', [
            'title' => "CCTV {$cctv->code}", 'camera' => $cctv->load('asset'),
            'history' => $cctv->checkItems()->with('check.user')->latest('id')->limit(30)->get(),
            'requests' => $cctv->requests()->with('requester')->latest('date')->get(),
        ]);
    }

    public function edit(CctvCamera $cctv)
    {
        return view('ga.cctv.form', ['title' => "Ubah CCTV {$cctv->code}", 'camera' => $cctv, 'assets' => $this->assets()]);
    }

    public function update(Request $request, CctvCamera $cctv)
    {
        $cctv->update($this->validated($request, $cctv));

        return redirect()->route('cctv.show', $cctv)->with('success', 'Data kamera diperbarui.');
    }

    public function checkForm()
    {
        return view('ga.cctv.check', [
            'title' => 'Cek CCTV', 'cameras' => CctvCamera::where('status', '!=', 'nonaktif')->orderBy('code')->get(),
        ]);
    }

    public function storeCheck(Request $request, GaService $service)
    {
        $v = $request->validate([
            'checked_at' => 'required|date', 'recorder_ok' => 'required|boolean', 'recording_days' => 'nullable|integer|min:0|max:3650',
            'notes' => 'nullable|string|max:2000',
            'items' => 'required|array|min:1', 'items.*.result' => 'required|in:'.implode(',', array_keys(CctvCheckItem::RESULTS)),
            'items.*.notes' => 'nullable|string|max:255',
        ]);
        $items = $v['items'];
        unset($v['items']);
        $check = $service->saveCheck($v, $items);
        $problems = $check->items()->where('result', '!=', 'ok')->count();

        return redirect()->route('cctv.index')->with('success', $problems
            ? "Cek CCTV disimpan. $problems kamera bermasalah — klik \"Ajukan perbaikan\" pada kamera tersebut."
            : 'Cek CCTV disimpan. Semua kamera OK.');
    }

    private function assets()
    {
        return Asset::where('status', 'aktif')->orderBy('name')->get(['id', 'code', 'name']);
    }

    private function nextCode(): string
    {
        $n = CctvCamera::count() + 1;
        do {
            $code = 'CAM-'.str_pad((string) $n++, 2, '0', STR_PAD_LEFT);
        } while (CctvCamera::where('code', $code)->exists());

        return $code;
    }

    private function validated(Request $request, ?CctvCamera $camera = null): array
    {
        return $request->validate([
            'code' => 'required|string|max:30|unique:cctv_cameras,code'.($camera ? ','.$camera->id : ''),
            'name' => 'required|string|max:255', 'location' => 'nullable|string|max:255',
            'brand' => 'nullable|string|max:255', 'model' => 'nullable|string|max:255',
            'recorder' => 'nullable|string|max:255', 'channel' => 'nullable|integer|min:1|max:999',
            'ip_address' => 'nullable|string|max:64', 'retention_days' => 'nullable|integer|min:0|max:3650',
            'install_date' => 'nullable|date', 'status' => 'required|in:'.implode(',', array_keys(CctvCamera::STATUSES)),
            'asset_id' => 'nullable|exists:assets,id', 'notes' => 'nullable|string|max:2000',
        ], [], ['code' => 'kode', 'name' => 'nama']);
    }
}
