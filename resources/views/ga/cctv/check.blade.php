@extends('layouts.app')
@section('content')
@if ($cameras->isEmpty())
    <div class="card card-body text-sm">Belum ada kamera aktif. <a href="{{ route('cctv.create') }}" class="text-brand-600">Daftarkan kamera dulu →</a></div>
@else
<form method="POST" action="{{ route('cctv.check.store') }}" class="space-y-4">@csrf
    <div class="card card-body grid grid-cols-1 md:grid-cols-4 gap-4">
        <div><label class="label">Waktu cek</label><input type="datetime-local" name="checked_at" value="{{ old('checked_at', now()->format('Y-m-d\TH:i')) }}" class="input" required></div>
        <div><label class="label">NVR / DVR</label><select name="recorder_ok" class="input"><option value="1">Menyala & merekam</option><option value="0" @selected(old('recorder_ok') === '0')>Bermasalah</option></select></div>
        <div><label class="label">Rekaman tersedia (hari ke belakang)</label><input type="number" name="recording_days" min="0" value="{{ old('recording_days') }}" class="input" placeholder="mis. 14"></div>
        <div><label class="label">Catatan umum</label><input name="notes" value="{{ old('notes') }}" class="input" placeholder="mis. HDD hampir penuh"></div>
    </div>
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Kamera</th><th>Hasil</th><th>Keterangan</th></tr></thead>
            @foreach ($cameras as $c)
                <tr>
                    <td><b>{{ $c->code }}</b> · {{ $c->name }}@if ($c->location)<div class="text-xs text-slate-500">{{ $c->location }}</div>@endif</td>
                    <td><select name="items[{{ $c->id }}][result]" class="input">@foreach (\App\Models\CctvCheckItem::RESULTS as $k => $v)<option value="{{ $k }}" @selected(old("items.{$c->id}.result", 'ok') === $k)>{{ $v }}</option>@endforeach</select></td>
                    <td><input name="items[{{ $c->id }}][notes]" value="{{ old("items.{$c->id}.notes") }}" class="input"></td>
                </tr>
            @endforeach
        </table>
    </div>
    <div class="flex gap-2"><button class="btn-primary">Simpan hasil cek</button><a href="{{ route('cctv.index') }}" class="btn-secondary">Batal</a></div>
    <p class="text-xs text-slate-500">Kamera dengan hasil selain OK otomatis berstatus "Bermasalah"; dari daftar CCTV bisa langsung "Ajukan perbaikan".</p>
</form>
@endif
@endsection
