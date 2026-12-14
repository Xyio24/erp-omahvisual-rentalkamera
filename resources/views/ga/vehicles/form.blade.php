@extends('layouts.app')
@section('content')
<form method="POST" action="{{ $vehicle->exists ? route('vehicles.update', $vehicle) : route('vehicles.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-4 gap-4 max-w-5xl">
    @csrf @if ($vehicle->exists) @method('PUT') @endif
    <div class="md:col-span-4 card-title mb-0">Identitas</div>
    <div><label class="label">Nomor polisi</label><input name="plate_number" value="{{ old('plate_number', $vehicle->plate_number) }}" class="input uppercase" required placeholder="N 1234 AB"></div>
    <div><label class="label">Nama</label><input name="name" value="{{ old('name', $vehicle->name) }}" class="input" required placeholder="mis. Grand Max Box"></div>
    <div><label class="label">Jenis</label><select name="type" class="input">@foreach (\App\Models\Vehicle::TYPES as $k => $v)<option value="{{ $k }}" @selected(old('type', $vehicle->type) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Status</label><select name="status" class="input">@foreach (\App\Models\Vehicle::STATUSES as $k => $v)<option value="{{ $k }}" @selected(old('status', $vehicle->status) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Merk</label><input name="brand" value="{{ old('brand', $vehicle->brand) }}" class="input"></div>
    <div><label class="label">Tahun</label><input type="number" name="year" value="{{ old('year', $vehicle->year) }}" class="input"></div>
    <div><label class="label">Warna</label><input name="color" value="{{ old('color', $vehicle->color) }}" class="input"></div>
    <div><label class="label">Pemegang / driver</label><input name="holder" value="{{ old('holder', $vehicle->holder) }}" class="input"></div>
    <div><label class="label">No. rangka</label><input name="chassis_number" value="{{ old('chassis_number', $vehicle->chassis_number) }}" class="input"></div>
    <div><label class="label">No. mesin</label><input name="engine_number" value="{{ old('engine_number', $vehicle->engine_number) }}" class="input"></div>
    <div class="md:col-span-2"><label class="label">Terhubung ke Daftar Aset (opsional)</label>
        <select name="asset_id" class="input"><option value="">— tidak —</option>@foreach ($assets as $a)<option value="{{ $a->id }}" @selected(old('asset_id', $vehicle->asset_id) == $a->id)>{{ $a->code ? $a->code.' · ' : '' }}{{ $a->name }}</option>@endforeach</select></div>

    <div class="md:col-span-4 card-title mb-0 mt-2">Jatuh tempo dokumen</div>
    @foreach (\App\Models\Vehicle::DUE_FIELDS as $f => $label)
        <div><label class="label">{{ $label }}</label><input type="date" name="{{ $f }}" value="{{ old($f, $vehicle->{$f}?->toDateString()) }}" class="input"></div>
    @endforeach

    <div class="md:col-span-4 card-title mb-0 mt-2">Servis berkala</div>
    <div><label class="label">KM saat ini</label><input type="number" name="current_km" min="0" value="{{ old('current_km', $vehicle->current_km) }}" class="input"></div>
    <div><label class="label">Servis terakhir (tanggal)</label><input type="date" name="last_service_date" value="{{ old('last_service_date', $vehicle->last_service_date?->toDateString()) }}" class="input"></div>
    <div><label class="label">Servis terakhir (KM)</label><input type="number" name="last_service_km" min="0" value="{{ old('last_service_km', $vehicle->last_service_km) }}" class="input"></div>
    <div></div>
    <div><label class="label">Interval servis (KM)</label><input type="number" name="service_interval_km" min="0" value="{{ old('service_interval_km', $vehicle->service_interval_km) }}" class="input"></div>
    <div><label class="label">Interval servis (bulan)</label><input type="number" name="service_interval_months" min="0" value="{{ old('service_interval_months', $vehicle->service_interval_months) }}" class="input"></div>
    <div class="md:col-span-4"><label class="label">Catatan</label><textarea name="notes" rows="2" class="input">{{ old('notes', $vehicle->notes) }}</textarea></div>
    <div class="md:col-span-4 flex gap-2"><button class="btn-primary">Simpan</button><a href="{{ $vehicle->exists ? route('vehicles.show', $vehicle) : route('vehicles.index') }}" class="btn-secondary">Batal</a></div>
    <p class="md:col-span-4 text-xs text-slate-500">Pengingat muncul di dashboard {{ \App\Models\Vehicle::REMIND_DAYS }} hari sebelum jatuh tempo, dan saat KM mendekati jadwal servis.</p>
</form>
@endsection
