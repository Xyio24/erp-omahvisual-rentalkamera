@extends('layouts.app')
@section('content')
@php $ch = \App\Http\Controllers\LeadController::CHANNELS; @endphp
<div class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700">
    Catat hanya <b>kanal dan jam</b> pesan masuk & balasan pertama — jangan salin isi chat, nama, atau nomor HP pelanggan di sini.
</div>
<form method="POST" action="{{ route('leads.store') }}" class="card card-body flex flex-wrap items-end gap-3">
    @csrf
    <div><label class="label">Kanal</label><select name="channel" class="input">@foreach ($ch as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
    <div><label class="label">Pesan masuk</label><input type="datetime-local" name="inbound_at" value="{{ now()->format('Y-m-d\TH:i') }}" class="input"></div>
    <div><label class="label flex items-center gap-1"><input type="checkbox" name="responded" value="1"> Sudah saya balas pada</label><input type="datetime-local" name="first_response_at" value="{{ now()->format('Y-m-d\TH:i') }}" class="input"></div>
    <button class="btn-primary">+ Catat prospek</button>
</form>
<form method="GET" class="card card-body flex flex-wrap items-end gap-3">
    <div><label class="label">Dari</label><input type="date" name="from" value="{{ $from }}" class="input"></div>
    <div><label class="label">Sampai</label><input type="date" name="to" value="{{ $to }}" class="input"></div>
    <div><label class="label">Status</label><select name="status" class="input"><option value="">Semua</option>@foreach (\App\Models\CsLead::STATUSES as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach</select></div>
    <button class="btn-secondary">Tampilkan</button>
</form>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Masuk</th><th>Kanal</th><th>Respons pertama</th><th>PIC</th><th>Status</th><th>Tindakan</th></tr></thead>
        @forelse ($leads as $l)
            <tr>
                <td class="whitespace-nowrap">{{ $l->inbound_at?->format('d/m H:i') }}</td>
                <td>{{ $ch[$l->channel] ?? $l->channel }}</td>
                <td class="whitespace-nowrap">
                    @if ($l->first_response_at)
                        {{ $l->first_response_at->format('d/m H:i') }} <span class="text-xs text-slate-500">· {{ $names[$l->first_response_by] ?? '–' }}</span>
                    @else
                        <form method="POST" action="{{ route('leads.respond', $l) }}" class="flex gap-1">@csrf
                            <input type="datetime-local" name="first_response_at" value="{{ now()->format('Y-m-d\TH:i') }}" class="input py-1"><button class="btn-secondary btn-sm">Saya balas</button></form>
                    @endif
                </td>
                <td>{{ $names[$l->handled_by] ?? '–' }}@if ($l->handoff_from)<div class="text-xs text-slate-500">dioper dari {{ $names[$l->handoff_from] ?? '–' }}</div>@endif</td>
                <td>{{ \App\Models\CsLead::STATUSES[$l->status] }}@if ($l->rental)<div class="text-xs text-slate-500">{{ $l->rental->number }}</div>@endif</td>
                <td class="space-y-1">
                    @if ($l->status === 'terbuka')
                        <form method="POST" action="{{ route('leads.handoff', $l) }}" class="flex gap-1">@csrf
                            <select name="to" class="input py-1">@foreach ($colleagues as $c)<option value="{{ $c->id }}" @selected($c->id === $l->handled_by)>{{ $c->name }}</option>@endforeach</select><button class="btn-secondary btn-sm">Oper</button></form>
                    @endif
                    <form method="POST" action="{{ route('leads.status', $l) }}" class="flex gap-1">@csrf
                        <select name="status" class="input py-1">@foreach (\App\Models\CsLead::STATUSES as $k => $lbl)<option value="{{ $k }}" @selected($l->status === $k)>{{ $lbl }}</option>@endforeach</select>
                        <input name="rental_number" value="{{ $l->rental?->number }}" placeholder="No. invoice (jika konversi)" class="input py-1"><button class="btn-secondary btn-sm">Simpan</button></form>
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-slate-500">Belum ada prospek pada rentang ini.</td></tr>
        @endforelse
    </table>
</div>
@endsection
