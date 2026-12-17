@extends('layouts.app')
@section('content')
<form method="POST" action="{{ $competitor->exists ? route('marketing.competitors.update', $competitor) : route('marketing.competitors.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-4 gap-4 max-w-5xl">
    @csrf @if ($competitor->exists) @method('PUT') @endif
    <div class="md:col-span-2"><label class="label">Nama rental</label><input name="name" value="{{ old('name', $competitor->name) }}" class="input" required></div>
    <div><label class="label">Area</label><input name="area" value="{{ old('area', $competitor->area) }}" class="input" placeholder="Lowokwaru"></div>
    <label class="flex items-center gap-2 text-sm mt-5"><input type="checkbox" name="is_outside_city" value="1" @checked(old('is_outside_city', $competitor->is_outside_city))> Pembanding luar kota</label>
    <div class="md:col-span-2"><label class="label">Alat setara yang dibandingkan</label><input name="equipment" value="{{ old('equipment', $competitor->equipment) }}" class="input" placeholder="Sony A6400 + lensa kit"></div>
    <div><label class="label">Tarif min (Rp)</label><input type="number" name="price_min" min="0" value="{{ old('price_min', $competitor->price_min !== null ? (float) $competitor->price_min : '') }}" class="input text-right"></div>
    <div><label class="label">Tarif maks (Rp)</label><input type="number" name="price_max" min="0" value="{{ old('price_max', $competitor->price_max !== null ? (float) $competitor->price_max : '') }}" class="input text-right"></div>
    <div><label class="label">Basis tarif</label><select name="price_basis" class="input">@foreach (['24 jam', '12 jam', 'per hari'] as $b)<option @selected(old('price_basis', $competitor->price_basis) === $b)>{{ $b }}</option>@endforeach</select></div>
    <div class="md:col-span-3"><label class="label">Isi paket</label><input name="package_contents" value="{{ old('package_contents', $competitor->package_contents) }}" class="input"></div>
    <div class="md:col-span-2"><label class="label">Syarat / jaminan / deposit</label><input name="requirements" value="{{ old('requirements', $competitor->requirements) }}" class="input"></div>
    <div><label class="label">Ambil / antar</label><input name="delivery" value="{{ old('delivery', $competitor->delivery) }}" class="input"></div>
    <div><label class="label">Cara booking</label><input name="booking_method" value="{{ old('booking_method', $competitor->booking_method) }}" class="input"></div>
    <div><label class="label">Rating Google</label><input type="number" step="0.1" min="0" max="5" name="rating" value="{{ old('rating', $competitor->rating) }}" class="input text-right"></div>
    <div><label class="label">Jumlah ulasan</label><input type="number" min="0" name="review_count" value="{{ old('review_count', $competitor->review_count) }}" class="input text-right"></div>
    <div class="md:col-span-2"><label class="label">Tema ulasan (tanpa nama)</label><input name="review_themes" value="{{ old('review_themes', $competitor->review_themes) }}" class="input" placeholder="cepat balas, alat bersih, telat antar"></div>
    <div class="md:col-span-2"><label class="label">Link sumber</label><input type="url" name="source_url" value="{{ old('source_url', $competitor->source_url) }}" class="input"></div>
    <div><label class="label">Tanggal sumber</label><input name="source_date" value="{{ old('source_date', $competitor->source_date) }}" class="input" placeholder="Feb 2025"></div>
    <div><label class="label">Tanggal cek</label><input type="date" name="checked_at" value="{{ old('checked_at', $competitor->checked_at?->toDateString()) }}" class="input" required></div>
    <div class="md:col-span-4"><label class="label">Catatan</label><textarea name="notes" rows="2" class="input">{{ old('notes', $competitor->notes) }}</textarea></div>
    <div class="md:col-span-4 flex gap-2"><button class="btn-primary">Simpan</button><a href="{{ route('marketing.competitors.index') }}" class="btn-secondary">Batal</a></div>
</form>
@endsection
