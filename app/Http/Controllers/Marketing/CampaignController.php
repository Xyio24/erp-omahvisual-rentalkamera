<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Services\MarketingService;
use Illuminate\Http\Request;

class CampaignController extends Controller
{
    public function __construct(private MarketingService $service) {}

    public function index()
    {
        $campaigns = Campaign::withCount('promos')->orderByDesc('start_date')->get()
            ->map(fn ($c) => $c->setAttribute('stats', $this->service->campaignStats($c)));

        return view('marketing.campaigns.index', ['title' => 'Kampanye & ROI', 'campaigns' => $campaigns]);
    }

    public function create()
    {
        return view('marketing.campaigns.form', ['title' => 'Kampanye Baru', 'campaign' => new Campaign(['start_date' => now()])]);
    }

    public function store(Request $request)
    {
        $campaign = Campaign::create($this->validated($request));

        return redirect()->route('marketing.campaigns.show', $campaign)->with('success', 'Kampanye dibuat.');
    }

    public function show(Campaign $campaign)
    {
        $campaign->load(['promos' => fn ($q) => $q->withCount(['rentals' => fn ($r) => $r->where('status', '!=', 'batal')])]);

        return view('marketing.campaigns.show', [
            'title' => $campaign->name, 'campaign' => $campaign, 'stats' => $this->service->campaignStats($campaign),
            'costs' => $campaign->expenses()->with('paymentAccount')->orderByDesc('date')->get(),
            'customers' => $campaign->customers()->withCount('rentals')->orderByDesc('created_at')->limit(50)->get(),
            'contents' => $campaign->contents()->orderByDesc('planned_at')->get(),
        ]);
    }

    public function edit(Campaign $campaign)
    {
        return view('marketing.campaigns.form', ['title' => 'Ubah Kampanye', 'campaign' => $campaign]);
    }

    public function update(Request $request, Campaign $campaign)
    {
        $campaign->update($this->validated($request));

        return redirect()->route('marketing.campaigns.show', $campaign)->with('success', 'Kampanye diperbarui.');
    }

    public function destroy(Campaign $campaign)
    {
        if ($campaign->expenses()->exists()) {
            return back()->withErrors(['campaign' => 'Kampanye sudah punya biaya tercatat. Ubah status ke Selesai saja.']);
        }
        $campaign->delete();

        return redirect()->route('marketing.campaigns.index')->with('success', 'Kampanye dihapus.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'channel' => 'required|in:'.implode(',', array_keys(Campaign::CHANNELS)),
            'objective' => 'nullable|string|max:255', 'start_date' => 'required|date', 'end_date' => 'nullable|date|after_or_equal:start_date',
            'budget' => 'nullable|numeric|min:0', 'status' => 'required|in:'.implode(',', array_keys(Campaign::STATUSES)),
            'notes' => 'nullable|string',
        ]);
        $data['budget'] = (float) ($data['budget'] ?? 0);

        return $data;
    }
}
