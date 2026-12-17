@extends('layouts.app')
@section('actions')
    <a href="{{ route('team-kpi.index') }}" class="btn-secondary">← Monitoring Tim</a>
@endsection
@section('content')
@php $days = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min']; @endphp
<form method="POST" action="{{ route('team-kpi.settings.save') }}" class="space-y-4">
    @csrf
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        @foreach (\App\Services\TeamKpiService::TEAMS as $team => $label)
            <div class="card card-body space-y-3">
                <div class="card-title mb-0">{{ $label }}</div>
                <div class="text-xs text-slate-500">Bobot usulan (harus berjumlah 100%).</div>
                <div class="grid grid-cols-3 gap-3">
                    @foreach (\App\Services\TeamKpiService::COMPONENTS[$team] as $c => $cl)
                        <div><label class="label">{{ $cl }} (%)</label><input type="number" step="0.1" min="0" max="100" name="weights[{{ $team }}][{{ $c }}]" value="{{ old("weights.$team.$c", $s['weights'][$team][$c]) }}" class="input"></div>
                    @endforeach
                </div>
                <div class="text-xs text-slate-500">Target (kosongkan bila belum disepakati — skor total tidak akan dihitung). Jumlah = per bulan per petugas; persentase = per rentang.</div>
                <div class="grid grid-cols-2 gap-3">
                    @foreach (\App\Services\TeamKpiService::METRICS[$team] as $m => [$ml, $kind])
                        <div><label class="label">{{ $ml }} {{ $kind === 'rate' ? '(%)' : '(per bulan)' }}</label>
                            <input type="number" step="0.1" min="0" name="targets[{{ $team }}][{{ $m }}]" value="{{ old("targets.$team.$m", $targets["$team.$m"] ?? '') }}" class="input"></div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
    <div class="card card-body grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div><label class="label">SLA respons pertama (menit jam kerja)</label><input type="number" name="sla_minutes" value="{{ old('sla_minutes', $s['sla_minutes']) }}" class="input"></div>
        <div><label class="label">Jam buka</label><input type="time" name="work_start" value="{{ old('work_start', $s['work_start']) }}" class="input"></div>
        <div><label class="label">Jam tutup</label><input type="time" name="work_end" value="{{ old('work_end', $s['work_end']) }}" class="input"></div>
        <div><label class="label">Toleransi ketepatan (menit)</label><input type="number" name="ontime_tolerance" value="{{ old('ontime_tolerance', $s['ontime_tolerance']) }}" class="input"></div>
        <div><label class="label">Sampel minimum untuk skor</label><input type="number" name="min_sample" value="{{ old('min_sample', $s['min_sample']) }}" class="input"></div>
        <div class="col-span-2 lg:col-span-5"><label class="label">Hari kerja</label>
            <div class="flex gap-3 text-sm">@foreach ($days as $d => $dl)<label class="flex items-center gap-1"><input type="checkbox" name="work_days[]" value="{{ $d }}" @checked(in_array($d, old('work_days', $s['work_days'])))> {{ $dl }}</label>@endforeach</div>
        </div>
    </div>
    <button class="btn-primary">Simpan</button>
</form>
@endsection
