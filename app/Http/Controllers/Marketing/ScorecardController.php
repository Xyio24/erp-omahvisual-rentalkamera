<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\KpiEntry;
use App\Models\KpiMetric;
use App\Models\Setting;
use App\Services\MarketingPlanService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ScorecardController extends Controller
{
    public function __construct(private MarketingPlanService $plan) {}

    public function index(Request $request)
    {
        $week = max(1, min($this->plan->weeks(), (int) ($request->week ?: $this->plan->currentWeek())));

        return view('marketing.scorecard.index', [
            'title' => 'Scorecard 90 Hari', 'week' => $week, 'weeks' => $this->plan->weeks(),
            'weekStart' => $this->plan->weekStart($week), 'start' => $this->plan->start(),
            'rows' => $this->plan->scorecard($week), 'history' => $this->plan->statusHistory(),
            'autoEnabled' => $this->plan->autoEnabled(), 'canDefine' => $request->user()->hasRole('marketing', 'akuntan'),
        ]);
    }

    public function save(Request $request, int $week)
    {
        abort_unless($week >= 1 && $week <= $this->plan->weeks(), 404);
        $data = $request->validate([
            'rows' => 'array', 'rows.*.actual' => 'nullable|numeric', 'rows.*.note' => 'nullable|string|max:1000',
            'rows.*.action' => 'nullable|string|max:1000', 'rows.*.action_due' => 'nullable|date',
        ]);
        $ws = $this->plan->weekStart($week)->toDateString();
        $ids = KpiMetric::pluck('id')->all();
        foreach ($data['rows'] ?? [] as $metricId => $row) {
            if (! in_array((int) $metricId, $ids, true)) {
                continue;
            }
            $values = array_map(fn ($v) => $v === '' ? null : $v, $row + ['actual' => null, 'note' => null, 'action' => null, 'action_due' => null]);
            $entry = KpiEntry::where('kpi_metric_id', $metricId)->whereDate('week_start', $ws)->first();
            if (! $entry && collect($values)->filter(fn ($v) => $v !== null)->isEmpty()) {
                continue;
            }
            $entry ??= new KpiEntry(['kpi_metric_id' => $metricId, 'week_start' => $ws]);
            $entry->fill($values + ['user_id' => $request->user()->id])->save();
        }

        return redirect()->route('marketing.scorecard', ['week' => $week])->with('success', "Scorecard minggu {$week} disimpan.");
    }

    public function settings(Request $request)
    {
        abort_unless($request->user()->hasRole('marketing', 'akuntan'), 403);
        $data = $request->validate(['plan90_start' => 'required|date', 'plan90_weeks' => 'required|integer|min:1|max:52']);
        $values = $data + ['kpi_auto_enabled' => $request->boolean('kpi_auto_enabled') ? '1' : '0'];
        if (! $request->user()->hasRole('akuntan')) {
            unset($values['kpi_auto_enabled']); // hanya akuntan/owner yang menyatakan konektor aktif
        }
        Setting::put($values);

        return back()->with('success', 'Pengaturan rencana disimpan.');
    }

    public function loadDefaults(Request $request)
    {
        abort_unless($request->user()->hasRole('marketing', 'akuntan'), 403);
        $n = $this->plan->loadDefaultMetrics();

        return back()->with('success', $n ? "{$n} metrik standar dimuat. Isi baseline setelah lolos uji cakupan." : 'Metrik sudah ada, tidak ada yang dimuat.');
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->hasRole('marketing', 'akuntan'), 403);

        return view('marketing.scorecard.metric', ['title' => 'Metrik Baru', 'metric' => new KpiMetric(['sort' => KpiMetric::max('sort') + 1])]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->hasRole('marketing', 'akuntan'), 403);
        KpiMetric::create($this->validated($request));

        return redirect()->route('marketing.scorecard')->with('success', 'Metrik ditambahkan.');
    }

    public function edit(Request $request, KpiMetric $metric)
    {
        abort_unless($request->user()->hasRole('marketing', 'akuntan'), 403);

        return view('marketing.scorecard.metric', ['title' => 'Ubah Metrik '.$metric->name, 'metric' => $metric]);
    }

    public function update(Request $request, KpiMetric $metric)
    {
        abort_unless($request->user()->hasRole('marketing', 'akuntan'), 403);
        $metric->update($this->validated($request, $metric));

        return redirect()->route('marketing.scorecard')->with('success', 'Metrik diperbarui.');
    }

    private function validated(Request $request, ?KpiMetric $metric = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:40', Rule::unique('kpi_metrics', 'code')->ignore($metric?->id)],
            'name' => 'required|string|max:255', 'formula' => 'nullable|string|max:1000', 'source' => 'nullable|string|max:255',
            'unit' => ['required', Rule::in(array_keys(KpiMetric::UNITS))],
            'direction' => ['required', Rule::in(array_keys(KpiMetric::DIRECTIONS))],
            'target_mode' => ['required', Rule::in(array_keys(KpiMetric::TARGET_MODES))],
            'target_value' => 'nullable|numeric', 'baseline' => 'nullable|numeric', 'baseline_note' => 'nullable|string|max:255',
            'pic' => 'nullable|string|max:60', 'auto_key' => ['nullable', Rule::in(array_keys(KpiMetric::AUTO_KEYS))],
            'sort' => 'nullable|integer|min:0',
        ]);
        $data['sort'] = (int) ($data['sort'] ?? 0);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
