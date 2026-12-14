@extends('layouts.app')
@section('content')
<form method="POST" action="{{ $camera->exists ? route('cctv.update', $camera) : route('cctv.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-3 gap-4 max-w-4xl">
    @csrf @if ($camera->exists) @method('PUT') @endif
    <div><label class="label">Kode</label><input name="code" value="{{ old('code', $camera->code) }}" class="input" required></div>
    <div class="md:col-span-2"><label class="label">Nama kamera</label><input name="name" value="{{ old('name', $camera->name) }}" class="input" required placeholder="mis. Gudang alat - pojok kiri"></div>
    <div class="md:col-span-2"><label class="label">Lokasi</label><input name="location" value="{{ old('location', $camera->location) }}" class="input" placeholder="mis. Lantai 1, menghadap rak kamera"></div>
    <div><label class="label">Status</label><select name="status" class="input">@foreach (\App\Models\CctvCamera::STATUSES as $k => $v)<option value="{{ $k }}" @selected(old('status', $camera->status) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Merk</label><input name="brand" value="{{ old('brand', $camera->brand) }}" class="input" placeholder="Hikvision, Dahua, Ezviz…"></div>
    <div><label class="label">Tipe / model</label><input name="model" value="{{ old('model', $camera->model) }}" class="input"></div>
    <div><label class="label">Tanggal pasang</label><input type="date" name="install_date" value="{{ old('install_date', $camera->install_date?->toDateString()) }}" class="input"></div>
    <div><label class="label">NVR / DVR</label><input name="recorder" value="{{ old('recorder', $camera->recorder) }}" class="input" placeholder="mis. NVR Kantor 8CH"></div>
    <div><label class="label">Channel</label><input type="number" name="channel" min="1" value="{{ old('channel', $camera->channel) }}" class="input"></div>
    <div><label class="label">IP address (opsional)</label><input name="ip_address" value="{{ old('ip_address', $camera->ip_address) }}" class="input"></div>
    <div><label class="label">Lama rekaman tersimpan (hari)</label><input type="number" name="retention_days" min="0" value="{{ old('retention_days', $camera->retention_days) }}" class="input"></div>
    <div class="md:col-span-2"><label class="label">Terhubung ke Daftar Aset (opsional)</label>
        <select name="asset_id" class="input"><option value="">— tidak —</option>@foreach ($assets as $a)<option value="{{ $a->id }}" @selected(old('asset_id', $camera->asset_id) == $a->id)>{{ $a->code ? $a->code.' · ' : '' }}{{ $a->name }}</option>@endforeach</select></div>
    <div class="md:col-span-3"><label class="label">Catatan</label><textarea name="notes" rows="2" class="input">{{ old('notes', $camera->notes) }}</textarea></div>
    <div class="md:col-span-3 flex gap-2"><button class="btn-primary">Simpan</button><a href="{{ route('cctv.index') }}" class="btn-secondary">Batal</a></div>
    <p class="md:col-span-3 text-xs text-slate-500">Password NVR/kamera jangan disimpan di sini.</p>
</form>
@endsection
