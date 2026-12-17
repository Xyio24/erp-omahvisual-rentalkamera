@extends('layouts.app')
@section('content')
<form method="POST" action="{{ $metric->exists ? route('marketing.kpi.update', $metric) : route('marketing.kpi.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-3 gap-4 max-w-4xl">
    @csrf @if ($metric->exists) @method('PUT') @endif
    <div><label class="label">Kode</label><input name="code" value="{{ old('code', $metric->code) }}" class="input font-mono" required placeholder="omzet_bersih"></div>
    <div class="md:col-span-2"><label class="label">Nama metrik</label><input name="name" value="{{ old('name', $metric->name) }}" class="input" required></div>
    <div class="md:col-span-2"><label class="label">Rumus</label><input name="formula" value="{{ old('formula', $metric->formula) }}" class="input"></div>
    <div><label class="label">Sumber data</label><input name="source" value="{{ old('source', $metric->source) }}" class="input"></div>
    <div><label class="label">Satuan</label><select name="unit" class="input">@foreach (\App\Models\KpiMetric::UNITS as $k => $v)<option value="{{ $k }}" @selected(old('unit', $metric->unit) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Arah</label><select name="direction" class="input">@foreach (\App\Models\KpiMetric::DIRECTIONS as $k => $v)<option value="{{ $k }}" @selected(old('direction', $metric->direction) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">PIC (peran)</label><input name="pic" value="{{ old('pic', $metric->pic) }}" class="input" placeholder="Admin / CS"></div>
    <div><label class="label">Jenis target</label><select name="target_mode" class="input">@foreach (\App\Models\KpiMetric::TARGET_MODES as $k => $v)<option value="{{ $k }}" @selected(old('target_mode', $metric->target_mode) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Nilai target</label><input type="number" step="0.01" name="target_value" value="{{ old('target_value', $metric->target_value !== null ? (float) $metric->target_value : '') }}" class="input text-right" placeholder="15"></div>
    <div><label class="label">Urutan</label><input type="number" name="sort" min="0" value="{{ old('sort', $metric->sort) }}" class="input text-right"></div>
    <div><label class="label">Baseline per minggu</label><input type="number" step="0.01" name="baseline" value="{{ old('baseline', $metric->baseline !== null ? (float) $metric->baseline : '') }}" class="input text-right" placeholder="kosong = belum ada"></div>
    <div class="md:col-span-2"><label class="label">Catatan baseline (sumber, periode, hasil uji cakupan)</label><input name="baseline_note" value="{{ old('baseline_note', $metric->baseline_note) }}" class="input"></div>
    <div class="md:col-span-2"><label class="label">Hitung otomatis dari data rental ERP</label><select name="auto_key" class="input"><option value="">– manual saja –</option>@foreach (\App\Models\KpiMetric::AUTO_KEYS as $k => $v)<option value="{{ $k }}" @selected(old('auto_key', $metric->auto_key) === $k)>{{ $v }}</option>@endforeach</select></div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $metric->is_active ?? true))> Aktif</label>
    <div class="md:col-span-3 text-xs text-slate-500">Target % dan poin dihitung dari baseline; selama baseline kosong status tetap abu-abu. Hitung otomatis baru dipakai setelah Akuntan mengaktifkannya di pengaturan scorecard.</div>
    <div class="md:col-span-3 flex gap-2"><button class="btn-primary">Simpan</button><a href="{{ route('marketing.scorecard') }}" class="btn-secondary">Batal</a></div>
</form>
@endsection
