@extends('layouts.app')
@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 space-y-4">
        <div class="card card-body space-y-3">
            <div class="flex justify-between items-start">
                <div>
                    <div class="card-title mb-0">{{ tgl($handover->period_start, 'd M Y H:i') }} – {{ tgl($handover->period_end, 'd M H:i') }}</div>
                    <div class="text-sm text-slate-500">Diserahkan oleh {{ $handover->user->name }}{{ $handover->shift ? ' · '.$handover->shift->label : '' }}</div>
                </div>
                @if ($handover->isReceived())
                    <span class="badge-green">Diterima {{ $handover->receiver?->name }} {{ tgl($handover->received_at, 'd M H:i') }}</span>
                @else
                    <span class="badge-amber">Menunggu penerima</span>
                @endif
            </div>
            <table class="w-full text-sm max-w-md">
                <tr><td>Kas awal laci</td><td class="text-right">{{ num($handover->opening_cash) }}</td></tr>
                <tr><td>Kas tunai masuk</td><td class="text-right text-emerald-700">+{{ num($handover->cash_in) }}</td></tr>
                <tr><td>Kas tunai keluar</td><td class="text-right text-rose-600">-{{ num($handover->cash_out) }}</td></tr>
                <tr class="border-t border-slate-200"><td>Seharusnya</td><td class="text-right">{{ num($handover->expectedCash()) }}</td></tr>
                <tr><td>Hasil hitung</td><td class="text-right">{{ num($handover->counted_cash) }}</td></tr>
                <tr class="font-medium {{ $handover->difference() != 0 ? 'text-rose-600' : 'text-emerald-700' }}"><td>Selisih</td><td class="text-right">{{ $handover->difference() == 0 ? 'Cocok' : rupiah($handover->difference()) }}</td></tr>
            </table>
            @if ($handover->notes)<div><div class="label">Catatan</div><div class="text-sm whitespace-pre-line">{{ $handover->notes }}</div></div>@endif
            @if ($handover->receiver_notes)<div><div class="label">Catatan penerima</div><div class="text-sm">{{ $handover->receiver_notes }}</div></div>@endif
        </div>
        @include('shift-handovers._upcoming')
    </div>
    @if (! $handover->isReceived() && $handover->user_id !== auth()->id())
        <form method="POST" action="{{ route('shift-handovers.receive', $handover) }}" class="card card-body space-y-3 self-start">
            @csrf
            <div class="card-title mb-0">Terima shift</div>
            <p class="text-sm text-slate-600">Hitung ulang uang di laci sebelum mengonfirmasi. Bila berbeda, tulis di catatan.</p>
            <div><label class="label">Catatan penerima</label><input name="receiver_notes" class="input"></div>
            <button class="btn-primary w-full">Konfirmasi terima</button>
        </form>
    @endif
</div>
@endsection
