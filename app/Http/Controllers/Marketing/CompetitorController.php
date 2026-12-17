<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Competitor;
use App\Services\MarketingPlanService;
use Illuminate\Http\Request;

class CompetitorController extends Controller
{
    public function index()
    {
        $competitors = Competitor::orderBy('is_outside_city')->orderBy('name')->get();
        $local24 = $competitors->where('is_outside_city', false)->where('price_basis', '24 jam');

        return view('marketing.competitors.index', [
            'title' => 'Benchmark Pesaing', 'competitors' => $competitors,
            'range' => $local24->isEmpty() ? null : [$local24->min('price_min'), $local24->max(fn ($c) => $c->price_max ?? $c->price_min)],
            'oldest' => $competitors->min('checked_at'),
        ]);
    }

    public function create()
    {
        return view('marketing.competitors.form', ['title' => 'Pesaing Baru', 'competitor' => new Competitor(['checked_at' => now()])]);
    }

    public function store(Request $request)
    {
        Competitor::create($this->validated($request));

        return redirect()->route('marketing.competitors.index')->with('success', 'Data pesaing ditambahkan.');
    }

    public function edit(Competitor $competitor)
    {
        return view('marketing.competitors.form', ['title' => 'Ubah '.$competitor->name, 'competitor' => $competitor]);
    }

    public function update(Request $request, Competitor $competitor)
    {
        $competitor->update($this->validated($request));

        return redirect()->route('marketing.competitors.index')->with('success', 'Data pesaing diperbarui.');
    }

    public function destroy(Competitor $competitor)
    {
        $competitor->delete();

        return back()->with('success', 'Data pesaing dihapus.');
    }

    public function loadDefaults(MarketingPlanService $plan)
    {
        $n = $plan->loadDefaultCompetitors();

        return back()->with('success', $n ? "{$n} data benchmark (cek 14 Des 2026) dimuat." : 'Data pesaing sudah ada, tidak ada yang dimuat.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'area' => 'nullable|string|max:255', 'equipment' => 'nullable|string|max:255',
            'price_min' => 'nullable|numeric|min:0', 'price_max' => 'nullable|numeric|min:0|gte:price_min',
            'price_basis' => 'required|in:24 jam,12 jam,per hari', 'package_contents' => 'nullable|string',
            'requirements' => 'nullable|string|max:255', 'delivery' => 'nullable|string|max:255', 'booking_method' => 'nullable|string|max:255',
            'rating' => 'nullable|numeric|min:0|max:5', 'review_count' => 'nullable|integer|min:0', 'review_themes' => 'nullable|string',
            'source_url' => 'nullable|url|max:500', 'source_date' => 'nullable|string|max:255', 'checked_at' => 'required|date',
            'notes' => 'nullable|string',
        ]);
        $data['is_outside_city'] = $request->boolean('is_outside_city');

        return $data;
    }
}
