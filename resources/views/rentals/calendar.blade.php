@extends('layouts.app')
@php
    $shift = $cal['day_count'] >= 30 ? 30 : 7;
    $link = fn (array $extra = []) => route('rental-calendar', array_merge($query, $extra));
    $hari = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    $cellW = match ($cal['day_count']) { 7 => 120, 30 => 46, default => 72 };
    $todayIdx = collect($cal['days'])->search(fn ($d) => $d->isToday());
    $hasFilter = $filters['jenis'] !== '' || $filters['q'] !== '';
    $jenisKey = mb_strtolower($filters['jenis']);
    $jenisKnown = $filters['jenis'] === '' || collect($cal['groups'])->contains(fn ($g) => mb_strtolower($g) === $jenisKey);
    // Semua warna dari tema aplikasi (resources/css/app.css): kelas badge-* dan variabel --color-*,
    // jadi kalender ikut berubah bila tema diganti. Status = warna badge yang sama dengan halaman lain.
    $chip = ['booking' => 'badge-blue', 'disewa' => 'badge-amber', 'selesai' => 'badge-gray', 'bentrok' => 'badge-red'];
    $edgeClash = 'border-color:var(--color-rose-600);';
    $edgeLate = 'border-style:dashed;border-color:var(--color-amber-700);';
    $pill = 'display:inline-block;border:2px solid transparent;border-radius:6px;padding:0 8px;';
    $tag = 'padding:0 4px;border-radius:999px;font-weight:600;background:var(--color-rose-600);color:white';
    // PIC Inventaris ikut melihat kalender untuk menyiapkan unit, tetapi detail & pembuatan invoice
    // hanya untuk kasir/akuntan (owner selalu boleh), sama dengan hak akses menu Invoice Sewa.
    $canOpenInvoice = (bool) auth()->user()?->hasRole('kasir', 'akuntan');
    $chipTag = $canOpenInvoice ? 'a' : 'div';
@endphp
@section('actions')
    <a href="{{ $link(['start' => $cal['start']->copy()->subDays($shift)->toDateString()]) }}" class="btn-secondary" title="Mundur {{ $shift }} hari">&larr; {{ $shift }} hari</a>
    <a href="{{ $link() }}" class="btn-secondary">Hari ini</a>
    <a href="{{ $link(['start' => $cal['start']->copy()->addDays($shift)->toDateString()]) }}" class="btn-secondary" title="Maju {{ $shift }} hari">{{ $shift }} hari &rarr;</a>
    @if ($canOpenInvoice)
        <a href="{{ route('rentals.create') }}" class="btn-primary">+ Invoice Baru</a>
    @endif
@endsection
@section('content')
<div class="grid grid-cols-2 md:grid-cols-5 gap-3">
    @foreach ([
        ['Ambil hari ini', $cal['summary']['pickup_today'], 'invoice booking dijadwalkan hari ini', false],
        ['Kembali hari ini', $cal['summary']['return_today'], 'invoice disewa jatuh tempo hari ini', false],
        ['Telat kembali', $cal['summary']['overdue'], 'invoice disewa lewat jatuh tempo', true],
        ['Lewat jadwal ambil', $cal['summary']['late_pickup'], 'invoice booking belum diambil', true],
        ['Bentrok', $cal['summary']['clashes'], 'pasangan invoice, periode & filter ini', true],
    ] as [$label, $value, $hint, $alert])
        <div class="card card-body">
            <div class="text-xs text-slate-500">{{ $label }}</div>
            <div class="text-2xl font-semibold" style="color:{{ $value ? ($alert ? 'var(--color-rose-600)' : 'var(--color-ink)') : 'var(--color-slate-400)' }}">{{ $value }}</div>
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
            @foreach ($cal['groups'] as $g)<option value="{{ $g }}" @selected($jenisKey !== '' && mb_strtolower($g) === $jenisKey)>{{ $g }}</option>@endforeach
            @unless ($jenisKnown)<option value="{{ $filters['jenis'] }}" selected>{{ $filters['jenis'] }} (tidak ada di daftar)</option>@endunless
        </select></div>
    <div class="flex-1 min-w-48"><label class="label" for="cal-q">Cari unit (kode / nama)</label><input id="cal-q" name="q" value="{{ $filters['q'] }}" class="input" placeholder="mis. CAM-01"></div>
    <label class="flex items-center gap-2 text-sm pb-2"><input type="checkbox" name="semua" value="1" @checked($filters['semua'])> Tampilkan unit kosong</label>
    <button class="btn-secondary">Tampilkan</button>
</form>

<div class="card card-body text-xs text-slate-600 flex flex-wrap gap-3 items-center">
    <span class="{{ $chip['booking'] }}" style="{{ $pill }}">Booking</span>
    <span class="{{ $chip['disewa'] }}" style="{{ $pill }}">Di Sewa</span>
    <span class="{{ $chip['selesai'] }}" style="{{ $pill }}">Selesai</span>
    <span class="{{ $chip['bentrok'] }}" style="{{ $pill }}{{ $edgeClash }}">Bentrok (jam tumpang tindih)</span>
    <span class="{{ $chip['booking'] }}" style="{{ $pill }}{{ $edgeLate }}">Lewat jadwal ambil</span>
    <span><span style="{{ $tag }}">TELAT</span> belum kembali</span>
    <span>◀ ▶ berlanjut di luar periode · ↑ ambil ↓ kembali per hari (sudah terjadi + jadwal mulai hari ini) · {{ tgl($cal['start']) }} – {{ tgl($cal['end']->copy()->subDay()) }} · {{ $cal['summary']['busy_units'] }} unit terpakai, {{ $cal['summary']['rentals'] }} invoice</span>
</div>

<div class="card overflow-x-auto">
<table class="table" style="table-layout:fixed;min-width:{{ 230 + $cal['day_count'] * $cellW }}px">
    <colgroup><col style="width:230px">@foreach ($cal['days'] as $d)<col style="width:{{ $cellW }}px">@endforeach</colgroup>
    <thead><tr>
        <th scope="col" style="position:sticky;left:0;z-index:2;background:white">Unit ({{ $cal['summary']['units'] }})</th>
        @foreach ($cal['days'] as $i => $d)
            @php $st = $cal['day_stats'][$i]; $isToday = $i === $todayIdx; @endphp
            <th scope="col" class="text-center" style="padding:4px 2px;{{ $isToday ? 'background:var(--color-brand-600);color:white;' : ($d->isWeekend() ? 'background:var(--color-slate-100);' : '') }}"
                title="{{ $d->format('d/m/Y') }}{{ $isToday ? ' (hari ini)' : '' }}: {{ $st['pickups'] }} ambil, {{ $st['returns'] }} kembali">
                {{ $hari[$d->dayOfWeek] }}<br>{{ $d->format('d/m') }}
                <div style="font-size:10px;font-weight:400;letter-spacing:0;color:{{ $isToday ? 'var(--color-brand-100)' : 'var(--color-slate-600)' }}">↑{{ $st['pickups'] }} ↓{{ $st['returns'] }}</div>
            </th>
        @endforeach
    </tr></thead>
    <tbody>
    @forelse ($cal['rows'] as $row)
        @foreach ($row['lanes'] as $li => $lane)
            <tr>
                @if ($li === 0)
                    <td rowspan="{{ count($row['lanes']) }}" style="position:sticky;left:0;z-index:1;background:white;vertical-align:top;padding:6px 8px;border-right:1px solid var(--color-slate-200)">
                        <a href="{{ route('units.show', $row['unit']) }}" class="text-brand-600 font-medium">{{ $row['unit']->label }}</a>
                        <div class="text-[11px] text-slate-500">{{ $row['unit']->group_name ?: '-' }} · {{ \App\Models\RentalUnit::STATUSES[$row['unit']->status] ?? $row['unit']->status }}@unless ($row['unit']->is_active) · nonaktif @endunless</div>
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
                            $span = max(1, min($e['span'], $cal['day_count'] - $i)); // pengaman: selalu maju & tidak melewati tabel
                            $class = $clash ? $chip['bentrok'] : ($chip[$r->status] ?? $chip['selesai']);
                            $edge = $clash ? $edgeClash : ($e['late_pickup'] ? $edgeLate : '');
                            $tip = $r->number.' · '.($r->customer?->name ?? '-').' · '.$r->status_label
                                .' · ambil '.$r->pickup_at->format('d/m H:i').($r->picked_up_at ? ' (diambil '.$r->picked_up_at->format('d/m H:i').')' : '')
                                .' · kembali '.$r->due_at->format('d/m H:i').($r->returned_at ? ' (dikembalikan '.$r->returned_at->format('d/m H:i').')' : '')
                                .($e['overdue'] ? ' · TELAT, belum kembali' : '').($e['late_pickup'] ? ' · lewat jadwal ambil' : '')
                                .($e['bad_times'] ? ' · cek jadwal: jam kembali tidak setelah jam ambil' : '')
                                .($clash ? ' · BENTROK dengan '.implode(', ', $e['clash_with']) : '');
                        @endphp
                        <td colspan="{{ $span }}" style="padding:2px">
                            <{{ $chipTag }} @if ($canOpenInvoice) href="{{ route('rentals.show', $r) }}" aria-label="{{ $tip }}" @endif title="{{ $tip }}" class="{{ $class }}"
                               style="display:block;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;border:2px solid transparent;border-radius:6px;padding:1px 6px;font-size:11px;line-height:1.35;{{ $edge }}">
                                <b>{{ $e['clip_start'] ? '◀ ' : '' }}{{ $r->number }}</b> · {{ $r->customer?->name ?? '-' }}{{ $e['clip_end'] ? ' ▶' : '' }}
                                <span style="display:block;font-size:10px">@if ($e['overdue'])<span style="{{ $tag }}">TELAT</span> @endif{{ $e['from']->format('d/m H:i') }} – {{ $e['overdue'] ? 'belum kembali' : ($e['bad_times'] ? '?' : $e['to']->format('d/m H:i')) }}@if ($e['late_pickup']) · belum diambil @endif @if ($e['bad_times']) · cek jadwal @endif @if ($clash) · <b>BENTROK</b>@endif</span>
                            </{{ $chipTag }}>
                        </td>
                        @php $i += $span; @endphp
                    @else
                        <td style="padding:0;border-left:1px solid var(--color-slate-100);{{ $i === $todayIdx ? 'background:var(--color-brand-50)' : ($cal['days'][$i]->isWeekend() ? 'background:var(--color-slate-50)' : '') }}"></td>
                        @php $i++; @endphp
                    @endif
                @endwhile
            </tr>
        @endforeach
    @empty
        <tr><td colspan="{{ $cal['day_count'] + 1 }}" class="text-center text-slate-500 py-6">
            @if ($cal['matching_units'] === 0)
                {{ $hasFilter ? 'Tidak ada unit aktif yang cocok dengan jenis/pencarian ini.' : 'Belum ada unit aktif.' }}
            @else
                Tidak ada booking/sewa pada periode ini{{ $hasFilter ? ' untuk filter yang dipilih' : '' }}.
                @unless ($filters['semua']) Centang “Tampilkan unit kosong” untuk melihat semua unit aktif. @endunless
            @endif
        </td></tr>
    @endforelse
    </tbody>
</table>
</div>

@if ($cal['clashes'])
<div class="card overflow-x-auto">
    <div class="card-body pb-2 card-title">Bentrok jadwal ({{ count($cal['clashes']) }})</div>
    <table class="table">
        <thead><tr><th>Unit</th><th>Invoice</th><th>Invoice</th><th>Tumpang tindih</th></tr></thead>
        <tbody>
        @foreach ($cal['clashes'] as $c)
            <tr>
                <td>{{ $c['unit']->label }}</td>
                @foreach ([$c['a'], $c['b']] as $inv)
                    <td>@if ($canOpenInvoice)<a href="{{ route('rentals.show', $inv) }}" class="text-brand-600 font-medium">{{ $inv->number }}</a>@else<span class="font-medium">{{ $inv->number }}</span>@endif <span class="text-xs text-slate-500">{{ $inv->customer?->name ?? '-' }} · {{ $inv->status_label }}</span></td>
                @endforeach
                <td>{{ $c['from']->format('d/m/Y H:i') }} – {{ $c['open_end'] ? 'masih berlangsung (unit belum kembali)' : $c['to']->format('d/m/Y H:i') }}@if ($c['bad_times']) <span class="text-xs text-slate-500">· cek jadwal</span>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endif
@endsection
