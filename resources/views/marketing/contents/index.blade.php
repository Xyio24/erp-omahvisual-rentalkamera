@extends('layouts.app')
@php
    $P = \App\Models\Content::PLATFORMS; $B = \App\Models\Content::BADGES;
    $start = $month->copy()->startOfMonth(); $offset = ($start->dayOfWeekIso - 1); $days = $month->daysInMonth;
@endphp
@section('actions')
    <a href="{{ route('marketing.contents.performance') }}" class="btn-secondary">Performa Konten</a>
    <a href="{{ route('marketing.contents.create') }}" class="btn-primary">+ Rencana Konten</a>
@endsection
@section('content')
<form class="card card-body flex flex-wrap items-end gap-3">
    <a href="{{ request()->fullUrlWithQuery(['month' => $month->copy()->subMonth()->format('Y-m')]) }}" class="btn-secondary">‹</a>
    <div><label class="label">Bulan</label><input type="month" name="month" value="{{ $month->format('Y-m') }}" class="input" onchange="this.form.submit()"></div>
    <a href="{{ request()->fullUrlWithQuery(['month' => $month->copy()->addMonth()->format('Y-m')]) }}" class="btn-secondary">›</a>
    <div><label class="label">Platform</label><select name="platform" class="input" onchange="this.form.submit()"><option value="">Semua</option>@foreach ($P as $k => $v)<option value="{{ $k }}" @selected(request('platform') === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="flex-1 text-right text-sm text-slate-600">
        {{ $contents->count() }} konten · {{ $contents->where('status', 'terbit')->count() }} terbit ·
        {{ $contents->whereIn('status', ['ide', 'produksi', 'terjadwal'])->count() }} dalam proses
    </div>
</form>

<div class="card overflow-hidden">
    <div class="grid grid-cols-7 bg-slate-50 border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">
        @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $d)<div class="px-2 py-2">{{ $d }}</div>@endforeach
    </div>
    <div class="grid grid-cols-7">
        @for ($i = 0; $i < $offset; $i++)<div class="min-h-28 border-b border-r border-slate-100 bg-slate-50/50"></div>@endfor
        @for ($d = 1; $d <= $days; $d++)
            @php $date = $start->copy()->day($d); @endphp
            <div class="min-h-28 border-b border-r border-slate-100 p-1.5 {{ $date->isToday() ? 'bg-slate-100' : '' }}">
                <div class="flex justify-between items-center">
                    <span class="text-xs {{ $date->isToday() ? 'font-bold' : 'text-slate-500' }}">{{ $d }}</span>
                    <a href="{{ route('marketing.contents.create', ['date' => $date->toDateString()]) }}" class="text-xs text-slate-400 hover:text-brand-600" title="Tambah konten">+</a>
                </div>
                @foreach ($byDay[$d] ?? [] as $c)
                    <a href="{{ route('marketing.contents.edit', $c) }}" class="block mt-1 rounded border border-slate-200 px-1.5 py-1 text-[11px] leading-tight hover:border-brand-500 {{ $c->status === 'terbit' ? 'bg-brand-600 text-white border-brand-600' : 'bg-white' }} {{ $c->status === 'batal' ? 'line-through opacity-50' : '' }}">
                        <div class="font-medium truncate">{{ $c->title }}</div>
                        <div class="{{ $c->status === 'terbit' ? 'text-white/75' : 'text-slate-500' }}">{{ $P[$c->platform] }} · {{ \App\Models\Content::STATUSES[$c->status] }}</div>
                    </a>
                @endforeach
            </div>
        @endfor
    </div>
</div>

<div class="card overflow-x-auto">
    <div class="card-body pb-0"><div class="card-title">Daftar konten bulan ini</div></div>
    <table class="table">
        <thead><tr><th>Tanggal</th><th>Judul</th><th>Platform / format</th><th>Pilar</th><th>PIC</th><th>Status</th><th class="num">Reach</th><th class="num">ER</th><th class="num">Lead</th><th></th></tr></thead>
        @forelse ($contents as $c)
            <tr>
                <td class="whitespace-nowrap">{{ tgl($c->planned_at, 'd/m') }}</td>
                <td>{{ $c->title }}@if ($c->link) <a href="{{ $c->link }}" target="_blank" class="text-xs text-brand-600">link</a>@endif</td>
                <td class="text-xs">{{ $P[$c->platform] }} · {{ \App\Models\Content::FORMATS[$c->format] }}</td>
                <td class="text-xs">{{ \App\Models\Content::PILLARS[$c->pillar] ?? '-' }}</td>
                <td class="text-xs">{{ $c->pic?->name ?? '-' }}</td>
                <td><span class="{{ $B[$c->status] }}">{{ \App\Models\Content::STATUSES[$c->status] }}</span></td>
                <td class="num">{{ $c->reach ? number_format($c->reach, 0, ',', '.') : '-' }}</td>
                <td class="num">{{ $c->engagementRate() !== null ? number_format($c->engagementRate(), 1, ',', '.').'%' : '-' }}</td>
                <td class="num">{{ $c->leads ?: '-' }}</td>
                <td><a href="{{ route('marketing.contents.edit', $c) }}" class="text-xs text-brand-600">Ubah</a></td>
            </tr>
        @empty <tr><td colspan="10" class="text-slate-500">Belum ada rencana konten bulan ini.</td></tr> @endforelse
    </table>
</div>
@endsection
