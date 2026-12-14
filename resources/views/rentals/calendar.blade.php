@extends('layouts.app')
@php
    $shift = $cal['day_count'] >= 30 ? 30 : 7;
    $link = fn (array $extra = []) => route('rental-calendar', array_merge($query, $extra));
    $hari = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    $cellW = match ($cal['day_count']) { 7 => 120, 30 => 46, default => 72 };
    $todayIdx = collect($cal['days'])->search(fn ($d) => $d->isToday());
@endphp
@section('actions')
    <a href="{{ $link(['start' => $cal['start']->copy()->subDays($shift)->toDateString()]) }}" class="btn-secondary" title="Mundur {{ $shift }} hari">&larr; {{ $shift }} hari</a>
    <a href="{{ $link() }}" class="btn-secondary">Hari ini</a>
    <a href="{{ $link(['start' => $cal['start']->copy()->addDays($shift)->toDateString()]) }}" class="btn-secondary" title="Maju {{ $shift }} hari">{{ $shift }} hari &rarr;</a>
    <a href="{{ route('rentals.create') }}" class="btn-primary">+ Invoice Baru</a>
@endsection
@section('content')
<div class="grid grid-cols-2 md:grid-cols-5 gap-3">
    @foreach ([
        ['Ambil hari ini', $cal['summary']['pickup_today'], 'booking dijadwalkan diambil', '#1e40af'],
        ['Kembali hari ini', $cal['summary']['return_today'], 'unit disewa yang jatuh tempo', '#92400e'],
        ['Telat kembali', $cal['summary']['overdue'], 'lewat jadwal & belum kembali', '#b91c1c'],
        ['Lewat jadwal ambil', $cal['summary']['late_pickup'], 'booking belum diambil', '#b45309'],
        ['Bentrok', $cal['summary']['clashes'], 'di periode yang tampil', '#b91c1c'],
    ] as [$label, $value, $hint, $color])
        <div class="card card-body">
            <div class="text-xs text-slate-500">{{ $label }}</div>
            <div class="text-2xl font-semibold" style="color:{{ $value ? $color : '#334155' }}">{{ $value }}</div>
            <div class="text-[11px] text-slate-500">{{ $hint }}</div>
        </div>
    @endforeach
</div>

<form method="GET" action="{{ route('rental-calendar') }}" class="card card-body flex flex-wrap gap-3 items-end">
    <div><label class="label" for="cal-start">Mulai tanggal</label><input id="cal-start" type="date" name="start" value="{{ $cal['start']->toDateString() }}" class="input"></div>
    <div><label class="label" for="cal-days">Rentang</label>
        <select id="cal-days" name="days" class="input">
            @foreach (\App\Services\RentalCalendarService::SPANS as $s)<option value="{{ $s }}" @selected($days === $s)>{{ $s }} hari</option>@endforeach
        </select></div>
    <div><label class="label" for="cal-jenis">Jenis alat</label>
        <select id="cal-jenis" name="jenis" class="input">
            <option value="">Semua jenis</option>
            @foreach ($cal['groups'] as $g)<option value="{{ $g }}" @selected($filters['jenis'] === $g)>{{ $g }}</option>@endforeach
        </select></div>
    <div class="flex-1"><label class="label" for="cal-q">Cari unit (kode / nama)</label><input id="cal-q" name="q" value="{{ $filters['q'] }}" class="input" placeholder="mis. CAM-01"></div>
    <label class="flex items-center gap-2 text-sm pb-2"><input type="checkbox" name="semua" value="1" @checked($filters['semua'])> Tampilkan unit kosong</label>
    <button class="btn-secondary">Tampilkan</button>
</form>

<div class="card card-body text-xs text-slate-600 flex flex-wrap gap-3 items-center">
    <span><span style="background:#dbeafe;color:#1e3a8a;border:1px solid #93c5fd;padding:1px 8px;border-radius:6px">Booking</span></span>
    <span><span style="background:#fef3c7;color:#78350f;border:1px solid #fcd34d;padding:1px 8px;border-radius:6px">Di Sewa</span></span>
    <span><span style="background:#e2e8f0;color:#334155;border:1px solid #cbd5e1;padding:1px 8px;border-radius:6px">Selesai</span></span>
    <span><span style="background:#fee2e2;color:#7f1d1d;border:2px solid #dc2626;padding:1px 8px;border-radius:6px">Bentrok (jam tumpang tindih)</span></span>
    <span><span style="background:#dbeafe;color:#1e3a8a;border:1px dashed #1e40af;padding:1px 8px;border-radius:6px">Lewat jadwal ambil</span></span>
    <span>◀ ▶ = berlanjut di luar periode · ↑ diambil ↓ kembali per hari · {{ tgl($cal['start']) }} – {{ tgl($cal['end']->copy()->subDay()) }}</span>
</div>

<div class="card overflow-x-auto">
<table class="table" style="table-layout:fixed;min-width:{{ 230 + $cal['day_count'] * $cellW }}px">
    <colgroup><col style="width:230px">@foreach ($cal['days'] as $d)<col style="width:{{ $cellW }}px">@endforeach</colgroup>
    <thead><tr>
        <th scope="col" style="position:sticky;left:0;z-index:2;background:#f8fafc">Unit ({{ $cal['summary']['units'] }})</th>
        @foreach ($cal['days'] as $i => $d)
            @php $st = $cal['day_stats'][$i]; @endphp
            <th scope="col" class="text-center" style="padding:4px 2px;{{ $d->isToday() ? 'background:#e0e7ff;' : '' }}{{ $d->isWeekend() ? 'color:#b91c1c;' : '' }}"
                title="{{ $d->format('d/m/Y') }}: {{ $st['pickups'] }} diambil, {{ $st['returns'] }} kembali">
                {{ $hari[$d->dayOfWeek] }}<br>{{ $d->format('d/m') }}
                <div style="font-size:10px;font-weight:400;letter-spacing:0;color:#475569">↑{{ $st['pickups'] }} ↓{{ $st['returns'] }}</div>
            </th>
        @endforeach
    </tr></thead>
    <tbody>
    @forelse ($cal['rows'] as $row)
        @foreach ($row['lanes'] as $li => $lane)
            <tr>
                @if ($li === 0)
                    <td rowspan="{{ count($row['lanes']) }}" style="position:sticky;left:0;z-index:1;background:#fff;vertical-align:top;padding:6px 8px;border-right:1px solid #e2e8f0">
                        <a href="{{ route('units.show', $row['unit']) }}" class="text-brand-600 font-medium">{{ $row['unit']->label }}</a>
                        <div class="text-[11px] text-slate-500">{{ $row['unit']->group_name ?: '-' }} · {{ \App\Models\RentalUnit::STATUSES[$row['unit']->status] ?? $row['unit']->status }}</div>
                        @if ($row['clash'])<span class="badge-red">Bentrok</span>@endif
                    </td>
                @endif
                @php $i = 0; @endphp
                @while ($i < $cal['day_count'])
                    @if (isset($lane[$i]))
                        @php
                            $e = $lane[$i];
                            $r = $e['rental'];
                            $clash = (bool) $e['clash_with'];
                            [$bg, $fg, $bd] = match ($r->status) {
                                'booking' => ['#dbeafe', '#1e3a8a', '#93c5fd'],
                                'disewa' => ['#fef3c7', '#78350f', '#fcd34d'],
                                default => ['#e2e8f0', '#334155', '#cbd5e1'],
                            };
                            if ($clash) { $bg = '#fee2e2'; $fg = '#7f1d1d'; }
                            $border = $clash ? '2px solid #dc2626' : ($e['late_pickup'] ? '1px dashed #1e40af' : '1px solid '.$bd);
                            $tip = $r->number.' · '.$r->customer->name.' · '.$r->status_label
                                .' · ambil '.$r->pickup_at->format('d/m H:i').($r->picked_up_at ? ' (diambil '.$r->picked_up_at->format('d/m H:i').')' : '')
                                .' · kembali '.$r->due_at->format('d/m H:i').($r->returned_at ? ' (dikembalikan '.$r->returned_at->format('d/m H:i').')' : '')
                                .($e['overdue'] ? ' · TELAT, belum kembali' : '').($e['late_pickup'] ? ' · lewat jadwal ambil' : '')
                                .($clash ? ' · BENTROK dengan '.implode(', ', $e['clash_with']) : '');
                        @endphp
                        <td colspan="{{ $e['span'] }}" style="padding:2px">
                            <a href="{{ route('rentals.show', $r) }}" title="{{ $tip }}" aria-label="{{ $tip }}"
                               style="display:block;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;border-radius:6px;padding:2px 6px;font-size:11px;line-height:1.35;background:{{ $bg }};color:{{ $fg }};border:{{ $border }}">
                                <b>{{ $e['clip_start'] ? '◀ ' : '' }}{{ $r->number }}</b> · {{ $r->customer->name }}{{ $e['clip_end'] ? ' ▶' : '' }}
                                <span style="display:block;font-size:10px;opacity:.85">{{ $e['from']->format('d/m H:i') }} – {{ $e['overdue'] ? 'belum kembali' : $e['to']->format('d/m H:i') }}@if ($e['overdue']) · <b style="color:#b91c1c">TELAT</b>@endif @if ($e['late_pickup']) · belum diambil @endif @if ($clash) · <b style="color:#b91c1c">BENTROK</b>@endif</span>
                            </a>
                        </td>
                        @php $i += $e['span']; @endphp
                    @else
                        <td style="padding:0;border-left:1px solid #f1f5f9;{{ $i === $todayIdx ? 'background:#eef2ff' : '' }}"></td>
                        @php $i++; @endphp
                    @endif
                @endwhile
            </tr>
        @endforeach
    @empty
        <tr><td colspan="{{ $cal['day_count'] + 1 }}" class="text-center text-slate-500 py-6">
            Tidak ada booking/sewa pada periode ini{{ $filters['jenis'] || $filters['q'] ? ' untuk filter yang dipilih' : '' }}.
            @unless ($filters['semua']) Centang “Tampilkan unit kosong” untuk melihat unit yang tersedia. @endunless
        </td></tr>
    @endforelse
    </tbody>
</table>
</div>

@if ($cal['clashes'])
<div class="card overflow-x-auto">
    <div class="card-body pb-2 card-title" style="color:#b91c1c">Bentrok jadwal ({{ count($cal['clashes']) }})</div>
    <table class="table">
        <thead><tr><th>Unit</th><th>Invoice</th><th>Invoice</th><th>Tumpang tindih</th></tr></thead>
        @foreach ($cal['clashes'] as $c)
            <tr>
                <td>{{ $c['unit']->label }}</td>
                <td><a href="{{ route('rentals.show', $c['a']) }}" class="text-brand-600 font-medium">{{ $c['a']->number }}</a> <span class="text-xs text-slate-500">{{ $c['a']->customer->name }} · {{ $c['a']->status_label }}</span></td>
                <td><a href="{{ route('rentals.show', $c['b']) }}" class="text-brand-600 font-medium">{{ $c['b']->number }}</a> <span class="text-xs text-slate-500">{{ $c['b']->customer->name }} · {{ $c['b']->status_label }}</span></td>
                <td>{{ $c['from']->format('d/m/Y H:i') }} – {{ $c['to']->format('d/m/Y H:i') }}</td>
            </tr>
        @endforeach
    </table>
</div>
@endif
@endsection
