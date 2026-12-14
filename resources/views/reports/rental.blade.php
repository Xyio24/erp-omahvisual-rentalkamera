@extends('layouts.app')
@section('content')
@include('partials.period-filter')
@include('reports.header', ['period' => tgl($from).' s/d '.tgl($to)])
<div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
    <div class="card card-body"><div class="text-xs text-slate-500">Jumlah transaksi</div><div class="text-xl font-semibold">{{ number_format($summary->trx ?? 0) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Omzet kotor</div><div class="text-xl font-semibold">{{ rupiah($summary->gross) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Total diskon</div><div class="text-xl font-semibold">{{ rupiah($summary->discount) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Denda</div><div class="text-xl font-semibold">{{ rupiah($summary->fees) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Belum dibayar (periode ini)</div><div class="text-xl font-semibold">{{ rupiah(($summary->total ?? 0) - ($summary->paid ?? 0)) }}</div></div>
</div>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="card lg:col-span-2 overflow-x-auto"><div class="card-body pb-2 card-title">Unit terlaris</div>
        <table class="table"><thead><tr><th>Unit</th><th class="num">Disewa</th><th class="num">Pendapatan</th></tr></thead>
            @foreach ($topUnits as $u)<tr><td><a class="text-brand-600" href="{{ route('units.show', $u->id) }}">{{ $u->name }}</a></td><td class="num">{{ $u->times }}x</td><td class="num">{{ rupiah($u->revenue, false) }}</td></tr>@endforeach
        </table></div>
    <div class="space-y-4">
        <div class="card card-body"><div class="card-title">Uang masuk per metode</div>
            <table class="table">@foreach ($byMethod as $m)<tr><td>{{ $m->name }}</td><td class="num">{{ rupiah($m->total, false) }}</td></tr>@endforeach</table></div>
        <div class="card card-body"><div class="card-title">Transaksi per segmen customer</div>
            <table class="table">@foreach ($bySegment as $seg => $n)<tr><td>{{ \App\Models\Customer::SEGMENTS[$seg] ?? 'Belum diisi' }}</td><td class="num">{{ $n }}</td></tr>@endforeach</table></div>
    </div>
</div>
<div class="card overflow-x-auto"><div class="card-body pb-2 card-title">Invoice belum lunas (semua periode)</div>
    <table class="table"><thead><tr><th>Invoice</th><th>Customer</th><th>Ambil</th><th class="num">Total</th><th class="num">Sisa</th></tr></thead>
        @forelse ($outstanding as $r)<tr><td><a class="text-brand-600" href="{{ route('rentals.show', $r) }}">{{ $r->number }}</a></td><td>{{ $r->customer->name }}</td><td>{{ $r->pickup_at->format('d/m/Y') }}</td><td class="num">{{ rupiah($r->total, false) }}</td><td class="num text-rose-600">{{ rupiah($r->balance(), false) }}</td></tr>
        @empty <tr><td colspan="5" class="text-slate-500">Tidak ada.</td></tr> @endforelse
    </table></div>
@endsection
