@extends('layouts.app')
@php $SL = \App\Services\MarketingPlanService::STATUS_LABELS; $SB = \App\Services\MarketingPlanService::STATUS_BADGES; @endphp
@section('actions')
    <form method="GET" class="flex items-center gap-2">
        <select name="week" class="input w-44" onchange="this.form.submit()">
            @for ($w = 1; $w <= $weeks; $w++)
                <option value="{{ $w }}" @selected($w === $week)>Minggu {{ $w }} · {{ tgl($start->copy()->addWeeks($w - 1), 'd/m') }}</option>
            @endfor
        </select>
    </form>
    @if ($canDefine)<a href="{{ route('marketing.kpi.create') }}" class="btn-secondary">+ Metrik</a>@endif
@endsection
@section('content')
<div class="card card-body text-sm flex flex-wrap gap-x-8 gap-y-2">
    <div><span class="label inline">Periode rencana</span> {{ tgl($start) }} – {{ tgl($start->copy()->addWeeks($weeks)->subDay()) }} ({{ $weeks }} minggu)</div>
    <div><span class="label inline">Minggu {{ $week }}</span> {{ tgl($weekStart) }} – {{ tgl($weekStart->copy()->addDays(6)) }}</div>
    <div>
        @if ($autoEnabled)
            <span class="badge-green">Hitung otomatis aktif</span> <span class="text-slate-500 text-xs">angka "Sistem" dari data rental ERP dipakai bila kolom aktual kosong</span>
        @else
            <span class="badge-gray">Hitung otomatis nonaktif</span> <span class="text-slate-500 text-xs">menunggu konektor web rental → ERP; isi angka manual per minggu</span>
        @endif
    </div>
</div>
<div class="card card-body text-xs text-slate-500">
    Status: <span class="badge-green">Hijau</span> sesuai jalur target · <span class="badge-amber">Kuning</span> 80–99% jalur · <span class="badge-red">Merah</span> di bawah 80% jalur atau ada double booking · <span class="badge-gray">Abu-abu</span> data/baseline belum ada.
    Jalur naik linear dari baseline ke target hari 90. Baseline diisi per minggu (rata-rata mingguan) setelah data lolos uji cakupan. Isi angka agregat saja, tanpa nama atau nomor pelanggan.
</div>

@if ($rows->isEmpty())
    <div class="card card-body text-sm">
        Belum ada metrik scorecard.
        @if ($canDefine)
            <form method="POST" action="{{ route('marketing.scorecard.defaults') }}" class="inline">@csrf<button class="btn-primary ml-3">Muat 9 metrik standar rencana 90 hari</button></form>
        @endif
    </div>
@else
<form method="POST" action="{{ route('marketing.scorecard.save', $week) }}" class="card overflow-x-auto">
    @csrf
    <table class="table">
        <thead><tr>
            <th>Metrik · rumus / sumber</th><th class="num">Baseline</th><th>Target h90</th><th class="num">Jalur mgg {{ $week }}</th>
            <th class="num w-36">Aktual</th><th class="num">Selisih</th><th>Status</th><th>PIC</th><th class="w-64">Aksi koreksi · tenggat</th>
        </tr></thead>
        @foreach ($rows as $r)
            @php $m = $r->metric; @endphp
            <tr class="align-top">
                <td class="max-w-xs">
                    <div class="font-medium">{{ $m->name }}
                        @if ($canDefine)<a href="{{ route('marketing.kpi.edit', $m) }}" class="text-xs text-brand-600 ml-1">ubah</a>@endif
                    </div>
                    <div class="text-xs text-slate-500">{{ $m->formula }}@if ($m->source) · <i>{{ $m->source }}</i>@endif</div>
                </td>
                <td class="num">@if ($m->baseline !== null){{ $m->format($m->baseline) }}@else<span class="text-xs text-slate-400">{{ $m->baseline_note ?: 'Belum ada' }}</span>@endif</td>
                <td class="text-xs">{{ $m->target_label }}@if ($r->final !== null)<div class="text-slate-500">= {{ $m->format($r->final) }}</div>@endif</td>
                <td class="num">{{ $m->format($r->target) }}</td>
                <td class="num">
                    <input type="number" step="0.01" name="rows[{{ $m->id }}][actual]" value="{{ old("rows.{$m->id}.actual", $r->manual !== null ? (float) $r->manual : '') }}" class="input text-right" placeholder="{{ $r->system !== null ? 'sistem' : '' }}">
                    @if ($r->system !== null)<div class="text-xs text-slate-500 mt-1">Sistem: {{ $m->format($r->system) }}</div>@endif
                </td>
                <td class="num text-xs">{{ $r->gap ?? '–' }}</td>
                <td><span class="{{ $SB[$r->status] }}">{{ $SL[$r->status] }}</span></td>
                <td class="text-xs">{{ $m->pic }}</td>
                <td>
                    <textarea name="rows[{{ $m->id }}][action]" rows="2" class="input text-xs" placeholder="Aksi bila kuning/merah">{{ old("rows.{$m->id}.action", $r->entry?->action) }}</textarea>
                    <div class="flex gap-2 mt-1">
                        <input type="date" name="rows[{{ $m->id }}][action_due]" value="{{ old("rows.{$m->id}.action_due", $r->entry?->action_due?->toDateString()) }}" class="input text-xs">
                        <input name="rows[{{ $m->id }}][note]" value="{{ old("rows.{$m->id}.note", $r->entry?->note) }}" class="input text-xs" placeholder="Catatan">
                    </div>
                </td>
            </tr>
        @endforeach
    </table>
    <div class="card-body pt-0"><button class="btn-primary">Simpan scorecard minggu {{ $week }}</button></div>
</form>

<div class="card overflow-x-auto">
    <div class="card-body pb-0"><div class="card-title">Tren status per minggu</div></div>
    <table class="table">
        <thead><tr><th>Metrik</th>@for ($w = 1; $w <= $weeks; $w++)<th class="text-center">{{ $w }}</th>@endfor</tr></thead>
        @foreach ($rows as $r)
            <tr><td class="text-xs">{{ $r->metric->name }}</td>
                @for ($w = 1; $w <= $weeks; $w++)
                    @php $s = $history[$r->metric->id][$w] ?? null; @endphp
                    <td class="text-center">@if ($s)<a href="{{ route('marketing.scorecard', ['week' => $w]) }}" class="{{ $SB[$s] }}" title="{{ $SL[$s] }}">{{ mb_substr($SL[$s], 0, 1) }}</a>@else<span class="text-slate-300">·</span>@endif</td>
                @endfor
            </tr>
        @endforeach
    </table>
</div>
@endif

@if ($canDefine)
<form method="POST" action="{{ route('marketing.scorecard.settings') }}" class="card card-body grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
    @csrf @method('PUT')
    <div><label class="label">Mulai rencana (Senin)</label><input type="date" name="plan90_start" value="{{ $start->toDateString() }}" class="input"></div>
    <div><label class="label">Jumlah minggu</label><input type="number" name="plan90_weeks" min="1" max="52" value="{{ $weeks }}" class="input"></div>
    @if (auth()->user()->hasRole('akuntan'))
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="kpi_auto_enabled" value="1" @checked($autoEnabled)> Konektor web rental aktif & data lolos uji cakupan (pakai hitung otomatis)</label>
    @else
        <div class="text-xs text-slate-500">Hitung otomatis hanya bisa diaktifkan Akuntan/Owner setelah konektor aktif.</div>
    @endif
    <div><button class="btn-secondary">Simpan pengaturan</button></div>
</form>
@endif
@endsection
