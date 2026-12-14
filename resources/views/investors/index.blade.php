@extends('layouts.app')
@section('actions')<a href="{{ route('investors.create') }}" class="btn-primary">+ Investor</a>@endsection
@section('content')
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Nama</th><th>Telepon</th><th class="num">% Bagi Hasil</th><th class="num">Unit</th><th class="num">Total Bagi Hasil</th><th class="num">Belum Dibayar</th></tr></thead>
    @foreach ($investors as $i)
        <tr>
            <td><a class="text-brand-600 font-medium" href="{{ route('investors.show', $i) }}">{{ $i->name }}</a></td><td>{{ $i->phone }}</td>
            <td class="num">{{ (float) $i->share_percent }}%</td><td class="num">{{ $i->units_count }}</td>
            <td class="num">{{ rupiah($i->settlements->sum('amount'), false) }}</td>
            <td class="num text-rose-600">{{ num($i->settlements->whereNull('paid_at')->sum('amount')) }}</td>
        </tr>
    @endforeach
</table>
</div>
@endsection
