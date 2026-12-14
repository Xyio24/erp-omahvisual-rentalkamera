@extends('layouts.app')
@section('actions')
    <a href="{{ route('ga-requests.create', ['category' => 'cctv', 'camera' => $camera->id, 'title' => 'Perbaikan CCTV '.$camera->code.' ('.$camera->name.')']) }}" class="btn-primary">Ajukan perbaikan</a>
    <a href="{{ route('cctv.edit', $camera) }}" class="btn-secondary">Ubah</a>
@endsection
@section('content')
<div class="card card-body grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
    <div><div class="label">Nama</div>{{ $camera->name }}</div>
    <div><div class="label">Lokasi</div>{{ $camera->location ?: '-' }}</div>
    <div><div class="label">Status</div>{{ $camera->status_label }}</div>
    <div><div class="label">Perangkat</div>{{ trim($camera->brand.' '.$camera->model) ?: '-' }}</div>
    <div><div class="label">NVR/DVR</div>{{ $camera->recorder ?: '-' }}{{ $camera->channel ? ' · CH '.$camera->channel : '' }}</div>
    <div><div class="label">IP</div>{{ $camera->ip_address ?: '-' }}</div>
    <div><div class="label">Rekaman tersimpan</div>{{ $camera->retention_days ? $camera->retention_days.' hari' : '-' }}</div>
    <div><div class="label">Dipasang</div>{{ tgl($camera->install_date) }}</div>
    @if ($camera->asset)<div><div class="label">Aset</div>{{ $camera->asset->name }}</div>@endif
    @if ($camera->notes)<div class="col-span-full"><div class="label">Catatan</div>{{ $camera->notes }}</div>@endif
</div>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <div class="card card-body">
        <div class="card-title">Riwayat cek</div>
        <table class="table">
            @forelse ($history as $h)
                <tr><td class="whitespace-nowrap">{{ tgl($h->check->checked_at, 'd/m/Y H:i') }}</td><td><span class="{{ $h->result === 'ok' ? 'badge-green' : 'badge-red' }}">{{ $h->result_label }}</span></td><td class="text-xs">{{ $h->notes }}</td><td class="text-xs text-slate-500">{{ $h->check->user?->name }}</td></tr>
            @empty <tr><td class="text-slate-500">Belum pernah dicek.</td></tr> @endforelse
        </table>
    </div>
    <div class="card card-body">
        <div class="card-title">Pengajuan perbaikan</div>
        <table class="table">
            @forelse ($requests as $r)
                <tr><td class="whitespace-nowrap">{{ tgl($r->date, 'd/m/Y') }}</td><td><a href="{{ route('ga-requests.show', $r) }}" class="text-brand-600">{{ $r->title }}</a></td><td class="num">{{ num($r->actual_cost ?? $r->estimated_cost) }}</td><td><span class="{{ $r->status_badge }}">{{ $r->status_label }}</span></td></tr>
            @empty <tr><td class="text-slate-500">Belum ada.</td></tr> @endforelse
        </table>
    </div>
</div>
@endsection
