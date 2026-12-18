<?php

namespace App\Http\Controllers;

use App\Models\ChecklistRun;
use App\Models\ChecklistTemplate;
use App\Models\Shift;
use App\Models\StaffTask;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Tugas harian staf & checklist buka/tutup toko. Super Admin membuat tugas dan template checklist. */
class StaffTaskController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $date = Carbon::parse($request->query('tanggal', today()->toDateString()))->startOfDay();
        $templates = ChecklistTemplate::with('shift')->where('is_active', true)->orderBy('name')->get();
        $runs = ChecklistRun::with('user:id,name')->whereDate('date', $date)->get()->keyBy('checklist_template_id');
        $manager = $user->hasRole('super_admin');

        return view('staff-tasks.index', [
            'title' => 'Tugas & Checklist',
            'date' => $date,
            'manager' => $manager,
            'checklists' => $templates->map(fn (ChecklistTemplate $t) => ['template' => $t, 'run' => $runs->get($t->id)]),
            'myTasks' => StaffTask::with('creator:id,name')->where('assigned_to', $user->id)->where('status', 'belum')->orderByRaw('due_at IS NULL')->orderBy('due_at')->get(),
            'teamTasks' => $manager ? StaffTask::with(['assignee:id,name', 'creator:id,name'])->where('status', 'belum')->orderByRaw('due_at IS NULL')->orderBy('due_at')->get() : collect(),
            'doneTasks' => StaffTask::with('assignee:id,name')->where('status', '!=', 'belum')
                ->when(! $manager, fn ($q) => $q->where('assigned_to', $user->id))->latest('updated_at')->limit(20)->get(),
            'allTemplates' => $manager ? ChecklistTemplate::with('shift')->orderByDesc('is_active')->orderBy('name')->get() : collect(),
            'users' => $manager ? User::where('is_active', true)->orderBy('name')->get(['id', 'name', 'role']) : collect(),
            'shifts' => Shift::where('is_active', true)->orderBy('start_time')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'title' => 'required|string|max:255', 'detail' => 'nullable|string|max:2000',
            'assigned_to' => 'required|exists:users,id', 'due_at' => 'nullable|date',
        ], [], ['assigned_to' => 'untuk']);
        StaffTask::create($v + ['created_by' => $request->user()->id]);

        return back()->with('success', 'Tugas dibuat.');
    }

    public function complete(Request $request, StaffTask $task): RedirectResponse
    {
        abort_unless($task->assigned_to === $request->user()->id || $request->user()->hasRole('super_admin'), 403);
        $v = $request->validate(['completion_notes' => 'nullable|string|max:255']);
        abort_if($task->status !== 'belum', 422, 'Tugas sudah ditutup.');
        $task->update(['status' => 'selesai', 'completed_at' => now(), 'completion_notes' => $v['completion_notes'] ?? null]);

        return back()->with('success', 'Tugas selesai.');
    }

    public function cancel(StaffTask $task): RedirectResponse
    {
        $task->update(['status' => 'batal']);

        return back()->with('success', 'Tugas dibatalkan.');
    }

    /** Simpan centang checklist hari itu. Item disalin dari template saat pertama diisi. */
    public function saveChecklist(Request $request, ChecklistTemplate $template): RedirectResponse
    {
        $v = $request->validate([
            'date' => 'required|date|before_or_equal:today', 'done' => 'array', 'done.*' => 'boolean',
            'note' => 'array', 'note.*' => 'nullable|string|max:255',
        ]);
        $date = Carbon::parse($v['date'])->toDateString();
        $run = ChecklistRun::where('checklist_template_id', $template->id)->whereDate('date', $date)->first()
            ?? new ChecklistRun(['checklist_template_id' => $template->id, 'date' => $date]);
        $labels = $run->exists ? array_column($run->items, 'label') : $template->itemLabels();
        $items = array_map(fn (string $label, int $i) => [
            'label' => $label, 'done' => (bool) ($v['done'][$i] ?? false), 'note' => $v['note'][$i] ?? null,
        ], $labels, array_keys($labels));
        $complete = $items !== [] && count(array_filter(array_column($items, 'done'))) === count($items);
        $run->fill([
            'items' => $items, 'user_id' => $request->user()->id,
            'completed_at' => $complete ? ($run->completed_at ?? now()) : null,
        ])->save();

        return back()->with('success', "Checklist {$template->name} disimpan".($complete ? ' — lengkap.' : '.'));
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        ChecklistTemplate::create($this->validatedTemplate($request));

        return back()->with('success', 'Template checklist ditambahkan.');
    }

    public function updateTemplate(Request $request, ChecklistTemplate $template): RedirectResponse
    {
        $template->update($this->validatedTemplate($request) + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Template checklist diperbarui. Checklist yang sudah diisi tidak berubah.');
    }

    /** @return array{name: string, shift_id: ?int, items: string} */
    private function validatedTemplate(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:100', 'shift_id' => 'nullable|exists:shifts,id', 'items' => 'required|string|max:5000',
        ], [], ['items' => 'daftar poin']);
    }
}
