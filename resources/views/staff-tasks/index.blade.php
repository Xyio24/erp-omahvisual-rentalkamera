@extends('layouts.app')
@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 space-y-4">
        <div class="card card-body space-y-3">
            <div class="flex justify-between items-center">
                <div class="card-title mb-0">Checklist {{ tgl($date, 'l, d M Y') }}</div>
                <form method="GET" class="flex gap-2"><input type="date" name="tanggal" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" class="input" onchange="this.form.submit()"></form>
            </div>
            @forelse ($checklists as $c)
                @php($t = $c['template'])
                @php($items = $c['run']?->items ?? array_map(fn ($label) => ['label' => $label, 'done' => false, 'note' => null], $t->itemLabels()))
                <details class="border border-slate-200 rounded-lg" @if (! $c['run']?->completed_at) open @endif>
                    <summary class="px-3 py-2 cursor-pointer flex justify-between">
                        <span class="font-medium">{{ $t->name }}{{ $t->shift ? ' · '.$t->shift->name : '' }}</span>
                        <span class="text-sm">
                            @if ($c['run']?->completed_at)<span class="badge-green">Lengkap · {{ $c['run']->user?->name }} {{ $c['run']->completed_at->format('H:i') }}</span>
                            @elseif ($c['run'])<span class="badge-amber">{{ $c['run']->doneCount() }}/{{ count($items) }}</span>
                            @else<span class="badge-gray">Belum diisi</span>@endif
                        </span>
                    </summary>
                    <form method="POST" action="{{ route('checklists.save', $t) }}" class="px-3 pb-3 space-y-1">
                        @csrf
                        <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                        @foreach ($items as $i => $item)
                            <div class="flex items-center gap-2 text-sm">
                                <input type="hidden" name="done[{{ $i }}]" value="0">
                                <label class="flex items-center gap-2 flex-1"><input type="checkbox" name="done[{{ $i }}]" value="1" @checked($item['done'])> {{ $item['label'] }}</label>
                                <input name="note[{{ $i }}]" value="{{ $item['note'] }}" class="input w-48 py-1" placeholder="Catatan">
                            </div>
                        @endforeach
                        <button class="btn-primary btn-sm mt-2">Simpan checklist</button>
                    </form>
                </details>
            @empty
                <p class="text-sm text-slate-500">Belum ada template checklist.{{ $manager ? ' Buat di panel kanan.' : '' }}</p>
            @endforelse
        </div>
        <div class="card overflow-x-auto">
            <div class="card-body pb-2"><div class="card-title mb-0">Tugas saya ({{ $myTasks->count() }})</div></div>
            <table class="table">
                @forelse ($myTasks as $task)
                    <tr>
                        <td><div class="font-medium">{{ $task->title }}</div>@if ($task->detail)<div class="text-xs text-slate-500 whitespace-pre-line">{{ $task->detail }}</div>@endif<div class="text-xs text-slate-400">dari {{ $task->creator?->name ?? '-' }}</div></td>
                        <td class="whitespace-nowrap {{ $task->isOverdue() ? 'text-rose-600 font-medium' : '' }}">{{ $task->due_at ? tgl($task->due_at, 'd M H:i') : 'Tanpa tenggat' }}</td>
                        <td class="text-right">
                            <form method="POST" action="{{ route('staff-tasks.complete', $task) }}" class="flex gap-1 justify-end">@csrf<input name="completion_notes" class="input w-40 py-1" placeholder="Catatan hasil"><button class="btn-primary btn-sm">Selesai</button></form>
                        </td>
                    </tr>
                @empty
                    <tr><td class="text-slate-500">Tidak ada tugas terbuka untuk Anda.</td></tr>
                @endforelse
            </table>
        </div>
        @if ($manager)
            <div class="card overflow-x-auto">
                <div class="card-body pb-2"><div class="card-title mb-0">Semua tugas terbuka ({{ $teamTasks->count() }})</div></div>
                <table class="table">
                    <thead><tr><th>Tugas</th><th>Untuk</th><th>Tenggat</th><th></th></tr></thead>
                    @forelse ($teamTasks as $task)
                        <tr>
                            <td>{{ $task->title }}</td><td>{{ $task->assignee->name }}</td>
                            <td class="whitespace-nowrap {{ $task->isOverdue() ? 'text-rose-600 font-medium' : '' }}">{{ $task->due_at ? tgl($task->due_at, 'd M H:i') : '-' }}</td>
                            <td class="text-right"><form method="POST" action="{{ route('staff-tasks.cancel', $task) }}" onsubmit="return confirm('Batalkan tugas ini?')">@csrf<button class="btn-secondary btn-sm">Batalkan</button></form></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-slate-500">Tidak ada.</td></tr>
                    @endforelse
                </table>
            </div>
        @endif
        <div class="card overflow-x-auto">
            <div class="card-body pb-2"><div class="card-title mb-0">Baru ditutup</div></div>
            <table class="table">
                @forelse ($doneTasks as $task)
                    <tr><td>{{ $task->title }}</td><td>{{ $task->assignee->name }}</td><td><span class="{{ $task->status === 'selesai' ? 'badge-green' : 'badge-gray' }}">{{ \App\Models\StaffTask::STATUSES[$task->status] }}</span></td>
                        <td class="text-xs">{{ $task->completion_notes }}</td><td class="text-xs text-slate-500 whitespace-nowrap">{{ tgl($task->completed_at ?? $task->updated_at, 'd M H:i') }}</td></tr>
                @empty
                    <tr><td class="text-slate-500">Belum ada.</td></tr>
                @endforelse
            </table>
        </div>
    </div>
    @if ($manager)
        <div class="space-y-4">
            <form method="POST" action="{{ route('staff-tasks.store') }}" class="card card-body space-y-3">
                @csrf
                <div class="card-title mb-0">Beri tugas</div>
                <div><label class="label">Tugas</label><input name="title" value="{{ old('title') }}" class="input" required></div>
                <div><label class="label">Detail</label><textarea name="detail" rows="2" class="input">{{ old('detail') }}</textarea></div>
                <div><label class="label">Untuk</label><select name="assigned_to" class="input" required><option value="">Pilih staf</option>@foreach ($users as $user)<option value="{{ $user->id }}" @selected(old('assigned_to') == $user->id)>{{ $user->name }} · {{ $user->role_label }}</option>@endforeach</select></div>
                <div><label class="label">Tenggat</label><input type="datetime-local" name="due_at" value="{{ old('due_at') }}" class="input"></div>
                <button class="btn-primary w-full">Simpan</button>
            </form>
            <div class="card card-body space-y-3">
                <div class="card-title mb-0">Template checklist</div>
                @foreach ($allTemplates as $t)
                    <details class="border border-slate-200 rounded-lg">
                        <summary class="px-3 py-2 cursor-pointer text-sm">{{ $t->name }} @unless ($t->is_active)<span class="badge-gray">nonaktif</span>@endunless</summary>
                        <form method="POST" action="{{ route('checklist-templates.update', $t) }}" class="px-3 pb-3 space-y-2">
                            @csrf @method('PUT')
                            <input name="name" value="{{ $t->name }}" class="input" required>
                            <select name="shift_id" class="input"><option value="">Semua shift</option>@foreach ($shifts as $shift)<option value="{{ $shift->id }}" @selected($t->shift_id === $shift->id)>{{ $shift->label }}</option>@endforeach</select>
                            <textarea name="items" rows="6" class="input" required>{{ $t->items }}</textarea>
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($t->is_active)> Aktif</label>
                            <button class="btn-secondary btn-sm">Simpan</button>
                        </form>
                    </details>
                @endforeach
                <form method="POST" action="{{ route('checklist-templates.store') }}" class="space-y-2 border-t border-slate-100 pt-3">
                    @csrf
                    <input name="name" placeholder="Nama, misal: Buka toko" class="input" required>
                    <select name="shift_id" class="input"><option value="">Semua shift</option>@foreach ($shifts as $shift)<option value="{{ $shift->id }}">{{ $shift->label }}</option>@endforeach</select>
                    <textarea name="items" rows="5" class="input" placeholder="Satu baris = satu poin&#10;Nyalakan lampu & AC&#10;Cek CCTV menyala&#10;Hitung kas awal laci" required></textarea>
                    <button class="btn-primary btn-sm">Tambah template</button>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection
