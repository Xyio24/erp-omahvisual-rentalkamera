<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Promo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PromoController extends Controller
{
    public function index()
    {
        $promos = Promo::with('campaign')
            ->withCount(['rentals' => fn ($q) => $q->where('status', '!=', 'batal')])
            ->withSum(['rentals as discount_given' => fn ($q) => $q->where('status', '!=', 'batal')], 'promo_discount')
            ->withSum(['rentals as revenue' => fn ($q) => $q->whereIn('status', ['disewa', 'selesai'])], 'total')
            ->orderByDesc('is_active')->orderByDesc('created_at')->get();

        return view('marketing.promos.index', ['title' => 'Kode Promo', 'promos' => $promos]);
    }

    public function create(Request $request)
    {
        return view('marketing.promos.form', [
            'title' => 'Kode Promo Baru', 'campaigns' => Campaign::orderByDesc('start_date')->get(),
            'promo' => new Promo(['campaign_id' => $request->campaign, 'start_date' => now()]),
        ]);
    }

    public function store(Request $request)
    {
        Promo::create($this->validated($request));

        return redirect()->route('marketing.promos.index')->with('success', 'Kode promo dibuat.');
    }

    public function edit(Promo $promo)
    {
        return view('marketing.promos.form', ['title' => 'Ubah Promo '.$promo->code, 'promo' => $promo, 'campaigns' => Campaign::orderByDesc('start_date')->get()]);
    }

    public function update(Request $request, Promo $promo)
    {
        $promo->update($this->validated($request, $promo));

        return redirect()->route('marketing.promos.index')->with('success', 'Kode promo diperbarui.');
    }

    public function destroy(Promo $promo)
    {
        if ($promo->rentals()->exists()) {
            $promo->update(['is_active' => false]);

            return back()->with('success', 'Promo sudah pernah dipakai, jadi dinonaktifkan (bukan dihapus).');
        }
        $promo->delete();

        return back()->with('success', 'Kode promo dihapus.');
    }

    private function validated(Request $request, ?Promo $promo = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->code))]);
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:30', Rule::unique('promos', 'code')->ignore($promo?->id)],
            'name' => 'required|string|max:255', 'campaign_id' => 'nullable|exists:campaigns,id',
            'type' => 'required|in:percent,nominal', 'value' => 'required|numeric|min:0',
            'min_total' => 'nullable|numeric|min:0', 'max_discount' => 'nullable|numeric|min:0',
            'start_date' => 'nullable|date', 'end_date' => 'nullable|date|after_or_equal:start_date',
            'quota' => 'nullable|integer|min:1',
        ], ['code.alpha_dash' => 'Kode promo hanya huruf, angka, - dan _.']);
        if ($data['type'] === 'percent' && $data['value'] > 100) {
            throw \Illuminate\Validation\ValidationException::withMessages(['value' => 'Persen diskon maksimal 100.']);
        }
        $data['min_total'] = (float) ($data['min_total'] ?? 0);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
