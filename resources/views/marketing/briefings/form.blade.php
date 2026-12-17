@extends('layouts.app')
@php $SL = \App\Services\MarketingPlanService::STATUS_LABELS; $SB = \App\Services\MarketingPlanService::STATUS_BADGES; @endphp
@section('content')
<div class="grid lg:grid-cols-2 gap-5">
    <div class="card overflow-x-auto">
        <div class="card-body pb-0"><div class="card-title">Scorecard minggu {{ $week }} yang perlu dibahas</div></div>
        <table class="table">
            @forelse ($attention as $r)
                <tr><td class="text-sm">{{ $r->metric->name }}</td><td class="num text-xs">{{ $r->metric->format($r->actual) }}</td><td><span class="{{ $SB[$r->status] }}">{{ $SL[$r->status] }}</span></td><td class="text-xs">{{ $r->metric->pic }}</td></tr>
            @empty <tr><td class="text-slate-500 text-sm">Semua metrik hijau.</td></tr> @endforelse
        </table>
    </div>
    <div class="card overflow-x-auto">
        <div class="card-body pb-0"><div class="card-title">Aksi minggu lalu yang belum selesai</div></div>
        <table class="table">
            @forelse ($carried as $a)
                <tr><td class="text-sm">{{ $a->action }}</td><td class="text-xs">{{ $a->owner }}</td><td class="text-xs">{{ $a->due_date ? tgl($a->due_date, 'd/m/y') : '–' }}</td></tr>
            @empty <tr><td class="text-slate-500 text-sm">Tidak ada.</td></tr> @endforelse
        </table>
    </div>
</div>
<form method="POST" action="{{ route('marketing.briefings.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-2 gap-4">
    @csrf
    <div><label class="label">Tanggal briefing</label><input type="date" name="meeting_date" value="{{ old('meeting_date', $briefing->meeting_date?->toDateString()) }}" class="input" required></div>
    <div><label class="label">Pemimpin briefing</label><input name="leader" value="{{ old('leader') }}" class="input" placeholder="Admin keuangan / Admin CS"></div>
    <div><label class="label">Menit 0–3 · Kejadian penting</label><textarea name="incidents" rows="3" class="input">{{ old('incidents') }}</textarea></div>
    <div><label class="label">Menit 8–13 · Masalah & penyebab</label><textarea name="problems" rows="3" class="input">{{ old('problems') }}</textarea></div>
    <div><label class="label">Menit 15–18 · Keputusan Owner</label><textarea name="decisions" rows="3" class="input">{{ old('decisions') }}</textarea></div>
    <div><label class="label">Catatan lain / rencana minggu ini</label><textarea name="notes" rows="3" class="input">{{ old('notes') }}</textarea></div>
    <div class="md:col-span-2">
        <div class="label">Menit 18–20 · Daftar aksi (maks. 3 baru)</div>
        @for ($i = 0; $i < 3; $i++)
            <div class="grid grid-cols-1 md:grid-cols-6 gap-2 mb-2">
                <input name="actions[{{ $i }}][action]" value="{{ old("actions.$i.action") }}" class="input md:col-span-3" placeholder="Aksi">
                <input name="actions[{{ $i }}][owner]" value="{{ old("actions.$i.owner") }}" class="input md:col-span-2" placeholder="Pemilik (peran)">
                <input type="date" name="actions[{{ $i }}][due_date]" value="{{ old("actions.$i.due_date") }}" class="input">
            </div>
        @endfor
    </div>
    <div class="md:col-span-2 flex gap-2"><button class="btn-primary">Simpan briefing</button><a href="{{ route('marketing.briefings.index') }}" class="btn-secondary">Batal</a></div>
</form>
@endsection
