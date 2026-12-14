@extends('layouts.app')
@section('content')
<form method="GET" class="no-print card card-body flex items-end gap-3">
    <div><label class="label">Per tanggal</label><input type="date" name="to" value="{{ $to }}" class="input"></div>
    <button class="btn-primary">Tampilkan</button><button type="button" onclick="window.print()" class="btn-secondary">Cetak</button>
</form>
@include('reports.header', ['period' => 'Per '.tgl($to)])
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <div class="card card-body">
        <table class="table">
            <tr><td colspan="2" class="font-bold bg-slate-50">ASET</td></tr>
            @foreach ($sections['ASET'] as $group => $accs)
                <tr><td colspan="2" class="font-semibold">{{ $group }}</td></tr>
                @foreach ($accs as $a)
                    @continue($a->amount == 0)
                    <tr><td class="pl-6">{{ $a->code }} {{ $a->name }}</td><td class="num">{{ rupiah($a->normal_balance === 'D' ? $a->amount : -$a->amount, false) }}</td></tr>
                @endforeach
            @endforeach
            <tr class="font-bold"><td>TOTAL ASET</td><td class="num">{{ rupiah($assetTotal, false) }}</td></tr>
        </table>
    </div>
    <div class="card card-body">
        <table class="table">
            <tr><td colspan="2" class="font-bold bg-slate-50">KEWAJIBAN</td></tr>
            @foreach ($sections['KEWAJIBAN']->flatten() as $a)
                @continue($a->amount == 0)
                <tr><td class="pl-6">{{ $a->code }} {{ $a->name }}</td><td class="num">{{ rupiah($a->amount, false) }}</td></tr>
            @endforeach
            <tr class="font-semibold"><td>Jumlah Kewajiban</td><td class="num">{{ rupiah($liabTotal, false) }}</td></tr>
            <tr><td colspan="2" class="font-bold bg-slate-50">EKUITAS</td></tr>
            @foreach ($sections['EKUITAS']->flatten() as $a)
                @continue($a->amount == 0)
                <tr><td class="pl-6">{{ $a->code }} {{ $a->name }}</td><td class="num">{{ rupiah($a->normal_balance === 'K' ? $a->amount : -$a->amount, false) }}</td></tr>
            @endforeach
            <tr class="font-semibold"><td>Jumlah Ekuitas</td><td class="num">{{ rupiah($equityTotal, false) }}</td></tr>
            <tr class="font-bold"><td>TOTAL KEWAJIBAN & EKUITAS</td><td class="num">{{ rupiah($liabTotal + $equityTotal, false) }}</td></tr>
        </table>
    </div>
</div>
@php $diff = round($assetTotal - $liabTotal - $equityTotal, 2); @endphp
<div class="{{ $diff == 0 ? 'badge-green' : 'badge-red' }} text-sm">{{ $diff == 0 ? '✓ Neraca balance' : '✗ Selisih '.rupiah($diff) }}</div>
@endsection
