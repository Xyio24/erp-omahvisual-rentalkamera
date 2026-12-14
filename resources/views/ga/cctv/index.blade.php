@extends('layouts.app')
@section('actions')
    <a href="{{ route('cctv.check') }}" class="btn-primary">Cek CCTV sekarang</a>
    <a href="{{ route('cctv.create') }}" class="btn-secondary">+ Kamera</a>
@endsection
@section('content')
@php
    $last = $checks->first();
    $active = $cameras->where('status', '!=', 'nonaktif');
@endphp
@if ($active->isNotEmpty() && (! $last || $last->checked_at->lt(now()->subDays($reminderDays))))
    <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <b>CCTV belum dicek {{ $last ? 'sejak '.$last->checked_at->diffForHumans() : 'sama sekali' }}.</b> Disarankan cek minimal tiap {{ $reminderDays }} hari.
        <a href="{{ route('cctv.check') }}" class="underline font-medium">Cek sekarang →</a>
    </div>
@endif
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
    @foreach (\App\Models\CctvCamera::STATUSES as $k => $label)
        <div class="card card-body"><div class="text-xs text-slate-500">{{ $label }}</div><div class="text-2xl font-semibold tabular-nums">{{ $cameras->where('status', $k)->count() }}</div></div>
    @endforeach
</div>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Kode</th><th>Kamera / lokasi</th><th>Perangkat</th><th>Cek terakhir</th><th>Status</th><th></th></tr></thead>
        @forelse ($cameras as $c)
            <tr class="{{ $c->status === 'nonaktif' ? 'opacity-50' : '' }}">
                <td class="whitespace-nowrap font-medium"><a href="{{ route('cctv.show', $c) }}" class="text-brand-600">{{ $c->code }}</a></td>
                <td>{{ $c->name }}@if ($c->location)<div class="text-xs text-slate-500">{{ $c->location }}</div>@endif</td>
                <td class="text-xs">{{ trim($c->brand.' '.$c->model) ?: '-' }}@if ($c->recorder)<div class="text-slate-500">{{ $c->recorder }}{{ $c->channel ? ' · CH '.$c->channel : '' }}</div>@endif</td>
                <td class="text-xs">@if ($c->lastCheckItem){{ tgl($c->lastCheckItem->check->checked_at, 'd/m/Y H:i') }}<div class="{{ $c->lastCheckItem->result === 'ok' ? 'text-slate-500' : 'font-semibold' }}">{{ $c->lastCheckItem->result_label }}</div>@else - @endif</td>
                <td><span class="{{ ['aktif' => 'badge-green', 'bermasalah' => 'badge-red', 'perbaikan' => 'badge-amber'][$c->status] ?? 'badge-gray' }}">{{ $c->status_label }}</span>
                    @if ($c->open_requests_count)<div class="text-xs text-slate-500 mt-1">{{ $c->open_requests_count }} pengajuan aktif</div>@endif</td>
                <td class="whitespace-nowrap text-xs">
                    @if (in_array($c->status, ['bermasalah', 'aktif']) && ! $c->open_requests_count)
                        <a href="{{ route('ga-requests.create', ['category' => 'cctv', 'camera' => $c->id, 'title' => 'Perbaikan CCTV '.$c->code.' ('.$c->name.')']) }}" class="text-brand-600">Ajukan perbaikan</a>
                    @endif
                    <a href="{{ route('cctv.edit', $c) }}" class="text-brand-600 ml-2">Ubah</a>
                </td>
            </tr>
        @empty <tr><td colspan="6" class="text-center text-slate-500 py-6">Belum ada kamera. Klik "+ Kamera" untuk mendaftarkan CCTV.</td></tr> @endforelse
    </table>
</div>
<div class="card card-body">
    <div class="card-title">Riwayat cek</div>
    <table class="table">
        <thead><tr><th>Waktu</th><th>Petugas</th><th>NVR/DVR</th><th>Rekaman</th><th class="num">Kamera dicek</th><th class="num">Bermasalah</th><th>Catatan</th></tr></thead>
        @forelse ($checks as $ch)
            <tr>
                <td class="whitespace-nowrap">{{ tgl($ch->checked_at, 'd/m/Y H:i') }}</td>
                <td class="text-xs">{{ $ch->user?->name }}</td>
                <td><span class="{{ $ch->recorder_ok ? 'badge-green' : 'badge-red' }}">{{ $ch->recorder_ok ? 'Normal' : 'Bermasalah' }}</span></td>
                <td class="text-xs">{{ $ch->recording_days !== null ? $ch->recording_days.' hari' : '-' }}</td>
                <td class="num">{{ $ch->items->count() }}</td>
                <td class="num {{ $ch->problemCount() ? 'font-semibold' : '' }}">{{ $ch->problemCount() }}</td>
                <td class="text-xs">{{ $ch->notes }}</td>
            </tr>
        @empty <tr><td colspan="7" class="text-center text-slate-500 py-4">Belum pernah dicek.</td></tr> @endforelse
    </table>
</div>
@endsection
