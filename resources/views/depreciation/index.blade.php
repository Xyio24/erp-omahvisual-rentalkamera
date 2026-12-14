@extends('layouts.app')
@section('content')
<form class="card card-body flex items-end gap-3">
    <div><label class="label">Periode</label>
        <select name="period" class="input" onchange="this.form.submit()">
            @foreach ($periods as $p)<option value="{{ $p->id }}" @selected($p->id === $period->id)>{{ $p->name }} {{ $p->isClosed() ? '(ditutup)' : '' }}</option>@endforeach
        </select></div>
</form>
@php
    $rows = $posted->isNotEmpty()
        ? $posted->map(fn ($d) => ['asset' => $d->asset, 'amount' => $d->amount])
        : collect($preview);
    $byCat = $rows->groupBy(fn ($r) => $r['asset']->category->name);
@endphp
<div class="card card-body flex flex-wrap items-center justify-between gap-3">
    <div>
        <div class="text-sm text-slate-500">Penyusutan {{ $period->name }} — {{ $rows->count() }} aset</div>
        <div class="text-2xl font-semibold">{{ rupiah($rows->sum('amount')) }}</div>
        <div class="text-xs text-slate-500 mt-1">@foreach ($byCat as $cat => $g){{ $cat }}: {{ rupiah($g->sum('amount')) }}@if (! $loop->last) · @endif @endforeach</div>
    </div>
    @if ($posted->isNotEmpty())
        <div class="flex items-center gap-2"><span class="badge-green">Sudah diposting</span>
            @unless ($period->isClosed())
            <form method="POST" action="{{ route('depreciation.cancel', $period) }}" onsubmit="return confirm('Batalkan posting penyusutan periode ini?')">@csrf @method('DELETE')<button class="btn-secondary">Batalkan Posting</button></form>
            @endunless
        </div>
    @elseif ($rows->isNotEmpty() && ! $period->isClosed())
        <form method="POST" action="{{ route('depreciation.post', $period) }}">@csrf<button class="btn-primary">Posting Jurnal Penyusutan</button></form>
    @endif
</div>
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Aset</th><th>Kategori</th><th>Tgl beli</th><th class="num">Perolehan</th><th class="num">Penyusutan bulan ini</th></tr></thead>
    @foreach ($rows->sortBy(fn ($r) => $r['asset']->name) as $r)
        <tr><td><a class="text-brand-600" href="{{ route('assets.show', $r['asset']) }}">{{ $r['asset']->name }}</a></td><td>{{ $r['asset']->category->name }}</td>
            <td>{{ tgl($r['asset']->purchase_date, 'd/m/Y') }}</td><td class="num">{{ rupiah($r['asset']->cost, false) }}</td><td class="num">{{ rupiah($r['amount'], false) }}</td></tr>
    @endforeach
</table>
</div>
@endsection
