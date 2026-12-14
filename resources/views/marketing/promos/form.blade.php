@extends('layouts.app')
@section('content')
<form method="POST" action="{{ $promo->exists ? route('marketing.promos.update', $promo) : route('marketing.promos.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-3 gap-4 max-w-4xl">
    @csrf @if ($promo->exists) @method('PUT') @endif
    <div><label class="label">Kode</label><input name="code" value="{{ old('code', $promo->code) }}" class="input uppercase font-mono" required placeholder="WISUDA10"></div>
    <div class="md:col-span-2"><label class="label">Nama promo</label><input name="name" value="{{ old('name', $promo->name) }}" class="input" required placeholder="Diskon wisuda 10%"></div>
    <div><label class="label">Jenis</label><select name="type" class="input"><option value="percent" @selected(old('type', $promo->type) === 'percent')>Persen (%)</option><option value="nominal" @selected(old('type', $promo->type) === 'nominal')>Nominal (Rp)</option></select></div>
    <div><label class="label">Nilai</label><input type="number" step="0.01" name="value" min="0" value="{{ old('value', $promo->value !== null ? (float) $promo->value : '') }}" class="input text-right" required></div>
    <div><label class="label">Maks. diskon (Rp, opsional)</label><input type="number" name="max_discount" min="0" value="{{ old('max_discount', $promo->max_discount !== null ? (float) $promo->max_discount : '') }}" class="input text-right"></div>
    <div><label class="label">Min. transaksi (Rp)</label><input type="number" name="min_total" min="0" value="{{ old('min_total', (float) $promo->min_total ?: '') }}" class="input text-right"></div>
    <div><label class="label">Berlaku mulai</label><input type="date" name="start_date" value="{{ old('start_date', $promo->start_date?->toDateString()) }}" class="input"></div>
    <div><label class="label">Berlaku sampai</label><input type="date" name="end_date" value="{{ old('end_date', $promo->end_date?->toDateString()) }}" class="input"></div>
    <div><label class="label">Kuota pemakaian (opsional)</label><input type="number" name="quota" min="1" value="{{ old('quota', $promo->quota) }}" class="input text-right"></div>
    <div class="md:col-span-2"><label class="label">Kampanye</label><select name="campaign_id" class="input"><option value="">-</option>@foreach ($campaigns as $c)<option value="{{ $c->id }}" @selected(old('campaign_id', $promo->campaign_id) == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $promo->is_active ?? true))> Aktif</label>
    <div class="md:col-span-3 flex gap-2"><button class="btn-primary">Simpan</button><a href="{{ route('marketing.promos.index') }}" class="btn-secondary">Batal</a></div>
</form>
@endsection
