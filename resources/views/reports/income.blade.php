@extends('layouts.app')
@section('content')
@include('partials.period-filter')
@include('reports.header', ['period' => tgl($from).' s/d '.tgl($to)])
<div class="card card-body max-w-3xl">
<table class="table">
    @foreach (['PENDAPATAN' => 'Pendapatan', 'BEBAN LANGSUNG' => 'Beban Langsung', 'BEBAN TIDAK LANGSUNG' => 'Beban Tidak Langsung / Overhead'] as $g => $label)
        <tr><td colspan="3" class="font-semibold bg-slate-50">{{ $label }}</td></tr>
        @foreach ($groups->get($g, collect()) as $a)
            @continue($a->amount == 0)
            <tr><td class="pl-6"><a class="hover:text-brand-600" href="{{ route('reports.ledger', ['account' => $a->id, 'from' => $from, 'to' => $to]) }}">{{ $a->code }} {{ $a->name }}</a></td><td class="num">{{ rupiah($a->amount, false) }}</td><td></td></tr>
        @endforeach
        @php $t = $groups->get($g, collect())->sum('amount'); @endphp
        <tr class="font-medium"><td>Jumlah {{ $label }}</td><td></td><td class="num">{{ rupiah($t, false) }}</td></tr>
        @if ($g === 'BEBAN LANGSUNG')
            <tr class="font-semibold"><td>Laba (Rugi) Kotor / Operasional</td><td></td><td class="num">{{ rupiah($revenue - $direct, false) }}</td></tr>
        @endif
    @endforeach
    @php $net = $revenue - $direct - $indirect; @endphp
    <tr class="font-bold text-base {{ $net < 0 ? 'text-rose-600' : '' }}"><td>Laba (Rugi) Bersih Sebelum Pajak</td><td></td><td class="num">{{ rupiah($net, false) }}</td></tr>
</table>
</div>
@endsection
