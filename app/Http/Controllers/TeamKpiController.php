<?php

namespace App\Http\Controllers;

use App\Models\KpiTarget;
use App\Models\RentalHandover;
use App\Models\RentalHandoverItem;
use App\Models\Setting;
use App\Models\User;
use App\Services\TeamKpiService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Monitoring Tim — khusus Owner / Super Admin (route middleware role:super_admin). */
class TeamKpiController extends Controller
{
    public function __construct(private TeamKpiService $kpi) {}

    public function index(Request $request)
    {
        $v = $request->validate([
            'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'user_id' => 'nullable|integer|exists:users,id',
        ]);
        $from = Carbon::parse($v['from'] ?? now()->startOfMonth());
        $to = Carbon::parse($v['to'] ?? now());
        if ($from->diffInDays($to) > 366) {
            return back()->withErrors(['to' => 'Rentang maksimal 1 tahun.']);
        }
        $userId = isset($v['user_id']) ? (int) $v['user_id'] : null;

        return view('team-kpi.index', [
            'title' => 'Monitoring Tim — KPI CS & Gudang',
            'r' => $this->kpi->report($from, $to, $userId),
            'trend' => $this->kpi->trend($from, $to, $userId),
            'from' => $from->toDateString(), 'to' => $to->toDateString(), 'userId' => $userId,
            'staff' => User::whereIn('role', array_merge(...array_values(TeamKpiService::TEAM_ROLES)))
                ->orWhereIn('id', fn ($q) => $q->select('performed_by')->from('rental_handovers')->whereNotNull('performed_by'))
                ->orWhereIn('id', fn ($q) => $q->select('confirmed_by')->from('rentals')->whereNotNull('confirmed_by'))
                ->orWhereIn('id', fn ($q) => $q->select('handled_by')->from('cs_leads')->whereNotNull('handled_by'))
                ->orderBy('name')->get(['id', 'name', 'role']),
            'canOpenRental' => $request->user()->can('view-rental-detail'),
            'pendingVerify' => $this->lateQuery()->count() + RentalHandoverItem::whereNotNull('issue_type')->where('issue_verification', 'belum')->count(),
        ]);
    }

    /** Serah-terima terlambat (lewat toleransi) yang belum diverifikasi penyebabnya. */
    private function lateQuery()
    {
        $tol = $this->kpi->settings()['ontime_tolerance'];

        return RentalHandover::query()->where('status', 'selesai')->whereNull('delay_reason')->whereNotNull('scheduled_at')
            ->where('performed_at', '>=', now()->subDays(120))->get()
            ->filter(fn ($h) => $h->performed_at->gt($h->scheduled_at->copy()->addMinutes($tol)));
    }

    public function verify(Request $request)
    {
        return view('team-kpi.verify', [
            'title' => 'Verifikasi Keterlambatan, Selisih & Kerusakan',
            'late' => $this->lateQuery()->load(['rental:id,number', 'performer:id,name'])->sortByDesc('performed_at')->values(),
            'issues' => RentalHandoverItem::with(['handover.rental:id,number', 'handover.performer:id,name', 'unit:id,code,name'])
                ->whereNotNull('issue_type')->latest('id')->limit(100)->get(),
            'canOpenRental' => $request->user()->can('view-rental-detail'),
        ]);
    }

    public function verifyDelay(Request $request, RentalHandover $handover)
    {
        $v = $request->validate(['delay_reason' => 'required|in:'.implode(',', array_keys(RentalHandover::DELAY_REASONS))]);
        $handover->update($v);

        return back()->with('success', 'Penyebab keterlambatan disimpan.');
    }

    public function verifyIssue(Request $request, RentalHandoverItem $item)
    {
        $v = $request->validate(['issue_verification' => 'required|in:'.implode(',', array_keys(RentalHandoverItem::VERIFICATIONS))]);
        $item->update($v);

        return back()->with('success', 'Status verifikasi disimpan.');
    }

    public function settings()
    {
        return view('team-kpi.settings', [
            'title' => 'Pengaturan Monitoring Tim',
            's' => $this->kpi->settings(),
            'targets' => KpiTarget::whereNull('user_id')->get()->mapWithKeys(fn ($t) => [$t->team.'.'.$t->metric => $t->value]),
        ]);
    }

    public function saveSettings(Request $request)
    {
        $rules = [
            'sla_minutes' => 'required|integer|min:1|max:1440', 'min_sample' => 'required|integer|min:1|max:1000',
            'ontime_tolerance' => 'required|integer|min:0|max:1440',
            'work_start' => 'required|date_format:H:i', 'work_end' => 'required|date_format:H:i|after:work_start',
            'work_days' => 'required|array|min:1', 'work_days.*' => 'integer|between:1,7',
        ];
        foreach (TeamKpiService::DEFAULT_WEIGHTS as $team => $ws) {
            foreach ($ws as $c => $d) {
                $rules["weights.$team.$c"] = 'required|numeric|min:0|max:100';
            }
            foreach (TeamKpiService::METRICS[$team] as $m => [, $kind]) {
                $rules["targets.$team.$m"] = 'nullable|numeric|min:0'.($kind === 'rate' ? '|max:100' : '');
            }
        }
        $v = $request->validate($rules);
        foreach (TeamKpiService::TEAMS as $team => $label) {
            if (abs(array_sum($v['weights'][$team]) - 100) > 0.01) {
                return back()->withInput()->withErrors(["weights.$team" => "Bobot $label harus berjumlah 100%."]);
            }
        }

        DB::transaction(function () use ($v) {
            $put = [
                'kpi.sla_minutes' => $v['sla_minutes'], 'kpi.min_sample' => $v['min_sample'], 'kpi.ontime_tolerance' => $v['ontime_tolerance'],
                'kpi.work_start' => $v['work_start'], 'kpi.work_end' => $v['work_end'], 'kpi.work_days' => implode(',', $v['work_days']),
            ];
            foreach ($v['weights'] as $team => $ws) {
                foreach ($ws as $c => $w) {
                    $put["kpi.weight.$team.$c"] = $w;
                }
            }
            Setting::put($put);
            foreach ($v['targets'] ?? [] as $team => $ms) {
                foreach ($ms as $m => $val) {
                    if ($val === null || $val === '') {
                        KpiTarget::where(['team' => $team, 'metric' => $m])->whereNull('user_id')->delete();
                    } else {
                        KpiTarget::updateOrCreate(['team' => $team, 'metric' => $m, 'user_id' => null], ['value' => $val]);
                    }
                }
            }
        });

        return redirect()->route('team-kpi.settings')->with('success', 'Pengaturan Monitoring Tim disimpan.');
    }
}
