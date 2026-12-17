@extends('layouts.app')
@php $ST = \App\Models\PlanTask::STATUSES; @endphp
@section('content')
@if ($all->isEmpty())
    <div class="card card-body text-sm">Belum ada tugas rencana.
        <form method="POST" action="{{ route('marketing.plan.defaults') }}" class="inline">@csrf<button class="btn-primary ml-3">Muat rencana minggu 1–12</button></form>
    </div>
@else
<div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
    <div class="card card-body"><div class="text-xs text-slate-500">Minggu berjalan</div><div class="text-xl font-semibold">{{ $currentWeek }}</div></div>
    @foreach ($ST as $k => $v)
        <div class="card card-body"><div class="text-xs text-slate-500">{{ $v }}</div><div class="text-xl font-semibold">{{ $all->where('status', $k)->count() }}</div></div>
    @endforeach
</div>
@endif

@if ($openActions->isNotEmpty())
<div class="card overflow-x-auto">
    <div class="card-body pb-0"><div class="card-title">Aksi briefing yang belum selesai</div></div>
    <table class="table">
        <thead><tr><th>Aksi</th><th>Pemilik</th><th>Tenggat</th><th>Dari briefing</th><th></th></tr></thead>
        @foreach ($openActions as $a)
            <tr><td>{{ $a->action }}</td><td class="text-xs">{{ $a->owner }}</td>
                <td class="text-xs {{ $a->due_date && $a->due_date->lt(today()) ? 'text-rose-600 font-medium' : '' }}">{{ $a->due_date ? tgl($a->due_date, 'd/m/y') : '–' }}</td>
                <td class="text-xs"><a href="{{ route('marketing.briefings.show', $a->briefing) }}" class="text-brand-600">{{ tgl($a->briefing->meeting_date, 'd/m/y') }}</a></td>
                <td><form method="POST" action="{{ route('marketing.briefings.actions.toggle', $a) }}">@csrf<button class="btn-secondary btn-sm">Selesai</button></form></td></tr>
        @endforeach
    </table>
</div>
@endif

<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th class="w-16">Minggu</th><th>Fokus · pekerjaan</th><th>Hasil yang dicek</th><th>PIC</th><th>Tenggat</th><th class="w-40">Status</th><th></th></tr></thead>
    @foreach ($tasks as $week => $list)
        @foreach ($list as $t)
            <tr class="align-top {{ $week == $currentWeek ? 'bg-brand-50/50' : '' }}">
                <td class="font-medium">{{ $week }}@if ($week == $currentWeek)<div><span class="badge-blue">sekarang</span></div>@endif</td>
                <td><div class="text-xs text-slate-500">{{ $t->focus }}</div>{{ $t->title }}@if ($t->notes)<div class="text-xs text-slate-500 mt-1">{{ $t->notes }}</div>@endif</td>
                <td class="text-xs">{{ $t->output }}</td>
                <td class="text-xs">{{ $t->pic }}</td>
                <td class="text-xs whitespace-nowrap {{ $t->due_date && $t->due_date->lt(today()) && $t->status !== 'selesai' ? 'text-rose-600 font-medium' : '' }}">{{ $t->due_date ? tgl($t->due_date, 'd/m/y') : '–' }}</td>
                <td>
                    <form method="POST" action="{{ route('marketing.plan.tasks.update', $t) }}">@csrf @method('PUT')<input type="hidden" name="status_only" value="1">
                        <select name="status" class="input text-xs" onchange="this.form.submit()">@foreach ($ST as $k => $v)<option value="{{ $k }}" @selected($t->status === $k)>{{ $v }}</option>@endforeach</select>
                    </form>
                    <span class="{{ $t->status_badge }} mt-1 inline-block">{{ $ST[$t->status] }}</span>
                </td>
                <td><form method="POST" action="{{ route('marketing.plan.tasks.destroy', $t) }}" onsubmit="return confirm('Hapus tugas ini?')">@csrf @method('DELETE')<button class="text-xs underline">Hapus</button></form></td>
            </tr>
        @endforeach
    @endforeach
</table>
</div>

<form method="POST" action="{{ route('marketing.plan.tasks.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-6 gap-3 items-end">
    @csrf
    <div class="md:col-span-6 card-title mb-0">Tambah tugas</div>
    <div><label class="label">Minggu</label><input type="number" name="week_no" min="1" max="52" value="{{ old('week_no', $currentWeek) }}" class="input" required></div>
    <div><label class="label">Fokus</label><input name="focus" value="{{ old('focus') }}" class="input"></div>
    <div class="md:col-span-2"><label class="label">Pekerjaan</label><input name="title" value="{{ old('title') }}" class="input" required></div>
    <div><label class="label">PIC</label><input name="pic" value="{{ old('pic') }}" class="input"></div>
    <div><label class="label">Tenggat</label><input type="date" name="due_date" value="{{ old('due_date', $plan->weekStart($currentWeek)->addDays(6)->toDateString()) }}" class="input"></div>
    <div class="md:col-span-3"><label class="label">Hasil yang dicek</label><input name="output" value="{{ old('output') }}" class="input"></div>
    <div><label class="label">Status</label><select name="status" class="input">@foreach ($ST as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
    <div><button class="btn-primary">Tambah</button></div>
</form>
@endsection
