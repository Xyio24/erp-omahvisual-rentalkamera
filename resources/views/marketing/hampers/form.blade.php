@extends('layouts.app')
@section('content')
@php $sel = old('segments', $program->segments ?? []); @endphp
<form method="POST" action="{{ $program->exists ? route('marketing.hampers.update', $program) : route('marketing.hampers.store') }}" class="space-y-4 max-w-4xl">
    @csrf @if ($program->exists) @method('PUT') @endif
    <div class="card card-body grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="md:col-span-2"><label class="label">Nama program</label><input name="name" value="{{ old('name', $program->name) }}" class="input" required placeholder="Hampers Akhir Tahun 2026"></div>
        <div><label class="label">Momen</label><input name="occasion" value="{{ old('occasion', $program->occasion) }}" class="input" placeholder="Natal & Tahun Baru / Lebaran / Milestone"></div>
        <div><label class="label">Rencana kirim</label><input type="date" name="send_date" value="{{ old('send_date', $program->send_date?->toDateString()) }}" class="input"></div>
        <div><label class="label">Budget per paket (Rp)</label><input type="number" name="budget_per_package" min="0" value="{{ old('budget_per_package', (float) $program->budget_per_package ?: '') }}" class="input text-right"></div>
        <div><label class="label">Status</label><select name="status" class="input">@foreach (\App\Models\HamperProgram::STATUSES as $k => $v)<option value="{{ $k }}" @selected(old('status', $program->status) === $k)>{{ $v }}</option>@endforeach</select></div>
        <div class="md:col-span-3"><label class="label">Isi paket</label><textarea name="package_contents" rows="2" class="input" placeholder="mis. tumbler logo, stiker, voucher sewa 50rb, snack">{{ old('package_contents', $program->package_contents) }}</textarea></div>
    </div>
    <div class="card card-body space-y-4">
        <div><div class="card-title mb-1">Kriteria calon penerima otomatis</div>
        <p class="text-xs text-slate-500">Semua kriteria yang diisi harus terpenuhi. Customer blacklist tidak pernah dimasukkan. Penerima bisa ditambah/dihapus manual setelahnya.</p></div>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div><label class="label">Min. jumlah sewa</label><input type="number" name="min_rentals" min="0" value="{{ old('min_rentals', $program->min_rentals) }}" class="input text-right"></div>
            <div><label class="label">Min. total belanja (Rp)</label><input type="number" name="min_spent" min="0" value="{{ old('min_spent', $program->min_spent !== null ? (float) $program->min_spent : '') }}" class="input text-right"></div>
            <div><label class="label">Transaksi dihitung dari</label><input type="date" name="count_from" value="{{ old('count_from', $program->count_from?->toDateString()) }}" class="input"></div>
            <div><label class="label">sampai</label><input type="date" name="count_to" value="{{ old('count_to', $program->count_to?->toDateString()) }}" class="input"></div>
        </div>
        <div><label class="label">Hanya segmen tertentu (kosongkan = semua)</label>
            <div class="flex flex-wrap gap-3">
                @foreach (\App\Services\CustomerAnalytics::SEGMENTS as $k => $s)
                    @continue($k === 'prospect')
                    <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="segments[]" value="{{ $k }}" @checked(in_array($k, $sel))> {{ $s['label'] }}</label>
                @endforeach
            </div></div>
        <div><label class="label">Catatan</label><textarea name="notes" rows="2" class="input">{{ old('notes', $program->notes) }}</textarea></div>
    </div>
    <div class="flex gap-2"><button class="btn-primary">Simpan</button><a href="{{ $program->exists ? route('marketing.hampers.show', $program) : route('marketing.hampers.index') }}" class="btn-secondary">Batal</a></div>
</form>
@endsection
