@extends('layouts.app')
@section('content')
@include('partials.period-filter')
@include('reports.header', ['period' => tgl($from).' s/d '.tgl($to)])
@php
    $sum = fn ($f) => $rows->sum($f);
    $dr = fn ($v) => $v > 0 ? $v : 0;
    $cr = fn ($v) => $v < 0 ? -$v : 0;
    $is = $rows->filter(fn ($r) => $r->account->isIncomeStatement());
    $bs = $rows->reject(fn ($r) => $r->account->isIncomeStatement());
    $isD = $is->sum(fn ($r) => $dr($r->end)); $isC = $is->sum(fn ($r) => $cr($r->end));
    $bsD = $bs->sum(fn ($r) => $dr($r->end)); $bsC = $bs->sum(fn ($r) => $cr($r->end));
    $profit = $isC - $isD;
@endphp
<div class="card overflow-x-auto">
<table class="table text-xs">
    <thead>
        <tr><th rowspan="2">Kode</th><th rowspan="2">Nama Akun</th><th colspan="2" class="text-center">Saldo Awal</th><th colspan="2" class="text-center">Mutasi</th><th colspan="2" class="text-center">Saldo Akhir</th><th colspan="2" class="text-center">Laba Rugi</th><th colspan="2" class="text-center">Neraca</th></tr>
        <tr>@for ($i = 0; $i < 5; $i++)<th class="num">Debet</th><th class="num">Kredit</th>@endfor</tr>
    </thead>
    @foreach ($rows as $r)
        @php $isPl = $r->account->isIncomeStatement(); @endphp
        <tr>
            <td>{{ $r->account->code }}</td><td><a class="text-brand-600" href="{{ route('reports.ledger', ['account' => $r->account->id, 'from' => $from, 'to' => $to]) }}">{{ $r->account->name }}</a></td>
            <td class="num">{{ num($dr($r->open)) }}</td><td class="num">{{ num($cr($r->open)) }}</td>
            <td class="num">{{ num($r->debit) }}</td><td class="num">{{ num($r->credit) }}</td>
            <td class="num">{{ num($dr($r->end)) }}</td><td class="num">{{ num($cr($r->end)) }}</td>
            <td class="num">{{ $isPl ? num($dr($r->end)) : '' }}</td><td class="num">{{ $isPl ? num($cr($r->end)) : '' }}</td>
            <td class="num">{{ $isPl ? '' : num($dr($r->end)) }}</td><td class="num">{{ $isPl ? '' : num($cr($r->end)) }}</td>
        </tr>
    @endforeach
    <tr class="font-semibold">
        <td colspan="2">Jumlah</td>
        <td class="num">{{ num($rows->sum(fn ($r) => $dr($r->open))) }}</td><td class="num">{{ num($rows->sum(fn ($r) => $cr($r->open))) }}</td>
        <td class="num">{{ num($sum('debit')) }}</td><td class="num">{{ num($sum('credit')) }}</td>
        <td class="num">{{ num($rows->sum(fn ($r) => $dr($r->end))) }}</td><td class="num">{{ num($rows->sum(fn ($r) => $cr($r->end))) }}</td>
        <td class="num">{{ num($isD) }}</td><td class="num">{{ num($isC) }}</td><td class="num">{{ num($bsD) }}</td><td class="num">{{ num($bsC) }}</td>
    </tr>
    <tr class="font-semibold">
        <td colspan="8">{{ $profit >= 0 ? 'Laba' : 'Rugi' }} tahun berjalan</td>
        <td class="num">{{ $profit > 0 ? num($profit) : '' }}</td><td class="num">{{ $profit < 0 ? num(-$profit) : '' }}</td>
        <td class="num">{{ $profit < 0 ? num(-$profit) : '' }}</td><td class="num">{{ $profit > 0 ? num($profit) : '' }}</td>
    </tr>
    <tr class="font-semibold">
        <td colspan="8">Total</td>
        <td class="num">{{ num($isD + max($profit, 0)) }}</td><td class="num">{{ num($isC + max(-$profit, 0)) }}</td>
        <td class="num">{{ num($bsD + max(-$profit, 0)) }}</td><td class="num">{{ num($bsC + max($profit, 0)) }}</td>
    </tr>
</table>
</div>
@php $ok = round($sum('debit'), 2) === round($sum('credit'), 2) && round($bsD + max(-$profit, 0), 2) === round($bsC + max($profit, 0), 2); @endphp
<div class="{{ $ok ? 'badge-green' : 'badge-red' }} text-sm">{{ $ok ? '✓ Balance' : '✗ Tidak balance — periksa jurnal' }}</div>
<p class="text-xs text-slate-500">Saldo awal akun laba rugi dihitung sejak 1 Januari tahun berjalan.</p>
@endsection
