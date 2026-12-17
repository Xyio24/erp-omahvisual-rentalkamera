<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Briefing;
use App\Models\BriefingAction;
use App\Models\PlanTask;
use App\Services\MarketingPlanService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Rencana kerja mingguan + briefing 20 menit. */
class PlanController extends Controller
{
    public function __construct(private MarketingPlanService $plan) {}

    public function index()
    {
        $tasks = PlanTask::orderBy('week_no')->orderBy('id')->get();

        return view('marketing.plan.index', [
            'title' => 'Rencana Kerja 90 Hari', 'tasks' => $tasks->groupBy('week_no'), 'all' => $tasks,
            'currentWeek' => $this->plan->currentWeek(), 'plan' => $this->plan,
            'openActions' => BriefingAction::with('briefing')->where('is_done', false)->orderBy('due_date')->get(),
        ]);
    }

    public function storeTask(Request $request)
    {
        PlanTask::create($this->validatedTask($request));

        return back()->with('success', 'Tugas ditambahkan.');
    }

    public function updateTask(Request $request, PlanTask $task)
    {
        if ($request->has('status_only')) {
            $task->update($request->validate(['status' => ['required', Rule::in(array_keys(PlanTask::STATUSES))]]));
        } else {
            $task->update($this->validatedTask($request));
        }

        return back()->with('success', 'Tugas diperbarui.');
    }

    public function destroyTask(PlanTask $task)
    {
        $task->delete();

        return back()->with('success', 'Tugas dihapus.');
    }

    public function loadDefaults()
    {
        $n = $this->plan->loadDefaultTasks();

        return back()->with('success', $n ? "{$n} tugas rencana minggu 1–12 dimuat." : 'Tugas sudah ada, tidak ada yang dimuat.');
    }

    private function validatedTask(Request $request): array
    {
        return $request->validate([
            'week_no' => 'required|integer|min:1|max:52', 'focus' => 'nullable|string|max:255', 'title' => 'required|string|max:255',
            'detail' => 'nullable|string', 'output' => 'nullable|string|max:255', 'pic' => 'nullable|string|max:100',
            'due_date' => 'nullable|date', 'status' => ['required', Rule::in(array_keys(PlanTask::STATUSES))], 'notes' => 'nullable|string',
        ]);
    }

    // ===== Briefing =====

    public function briefings()
    {
        return view('marketing.briefings.index', [
            'title' => 'Briefing Mingguan',
            'briefings' => Briefing::withCount(['actions', 'actions as open_actions_count' => fn ($q) => $q->where('is_done', false)])->orderByDesc('meeting_date')->get(),
        ]);
    }

    public function createBriefing()
    {
        $week = $this->plan->currentWeek();
        $red = $this->plan->scorecard($week)->whereIn('status', ['merah', 'kuning', 'abu']);

        return view('marketing.briefings.form', [
            'title' => 'Briefing Baru', 'briefing' => new Briefing(['meeting_date' => now()]), 'week' => $week, 'attention' => $red,
            'carried' => BriefingAction::where('is_done', false)->orderBy('due_date')->get(),
        ]);
    }

    public function storeBriefing(Request $request)
    {
        $data = $request->validate([
            'meeting_date' => 'required|date', 'leader' => 'nullable|string|max:100', 'incidents' => 'nullable|string',
            'problems' => 'nullable|string', 'decisions' => 'nullable|string', 'notes' => 'nullable|string',
            'actions' => 'array|max:10', 'actions.*.action' => 'nullable|string|max:255', 'actions.*.owner' => 'nullable|string|max:100',
            'actions.*.due_date' => 'nullable|date',
        ]);
        $briefing = DB::transaction(function () use ($data, $request) {
            $b = Briefing::create(collect($data)->except('actions')->all() + ['user_id' => $request->user()->id]);
            foreach ($data['actions'] ?? [] as $a) {
                if (filled($a['action'] ?? null)) {
                    $b->actions()->create(['action' => $a['action'], 'owner' => $a['owner'] ?? null, 'due_date' => $a['due_date'] ?? null]);
                }
            }

            return $b;
        });

        return redirect()->route('marketing.briefings.show', $briefing)->with('success', 'Catatan briefing disimpan.');
    }

    public function showBriefing(Briefing $briefing)
    {
        return view('marketing.briefings.show', ['title' => 'Briefing '.tgl($briefing->meeting_date), 'briefing' => $briefing->load('actions')]);
    }

    public function destroyBriefing(Briefing $briefing)
    {
        $briefing->delete();

        return redirect()->route('marketing.briefings.index')->with('success', 'Catatan briefing dihapus.');
    }

    public function toggleAction(BriefingAction $action)
    {
        $action->update(['is_done' => ! $action->is_done]);

        return back()->with('success', $action->is_done ? 'Aksi ditandai selesai.' : 'Aksi dibuka lagi.');
    }
}
