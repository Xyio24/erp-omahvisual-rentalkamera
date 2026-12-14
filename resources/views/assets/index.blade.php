@extends('layouts.app')
@section('actions')@if (auth()->user()->hasRole('akuntan'))<a href="{{ route('assets.create') }}" class="btn-primary">+ Aset</a>@endif @endsection
@section('content')
<form class="card card-body flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-48"><label class="label">Cari nama / no. inventaris / serial</label><input name="q" value="{{ request('q') }}" class="input"></div>
    <div><label class="label">Kategori</label><select name="category" class="input"><option value="">Semua</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('category') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div><label class="label">Status</label><select name="status" class="input">@foreach (['aktif' => 'Aktif', 'hilang' => 'Hilang', 'dijual' => 'Dijual', 'dihapus' => 'Dihapus', 'semua' => 'Semua'] as $k => $v)<option value="{{ $k }}" @selected(request('status', 'aktif') === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Kondisi</label><select name="condition" class="input"><option value="">Semua</option>@foreach (\App\Models\Asset::CONDITIONS as $k => $v)<option value="{{ $k }}" @selected(request('condition') === $k)>{{ $v }}</option>@endforeach</select></div>
    <button class="btn-secondary">Filter</button>
</form>
<div class="grid grid-cols-3 gap-4">
    <div class="card card-body"><div class="text-xs text-slate-500">Jumlah aset</div><div class="text-xl font-semibold">{{ $count }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Harga perolehan</div><div class="text-xl font-semibold">{{ rupiah($totalCost) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Nilai buku</div><div class="text-xl font-semibold">{{ rupiah($totalBook) }}</div></div>
</div>
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Tgl Beli</th><th>Nama Aset</th><th>Kategori</th><th>Kondisi</th><th class="num">Perolehan</th><th class="num">Penyusutan/bln</th><th class="num">Akumulasi</th><th class="num">Nilai Buku</th><th>Habis</th></tr></thead>
    @foreach ($assets as $a)
        <tr>
            <td class="whitespace-nowrap">{{ tgl($a->purchase_date, 'd/m/Y') }}</td>
            <td><a href="{{ route('assets.show', $a) }}" class="text-brand-600 font-medium">{{ $a->name }}</a>
                <div class="text-xs text-slate-500">{{ $a->brand?->name }} {{ $a->equipmentType?->name }} {{ $a->code }}</div></td>
            <td class="text-xs">{{ $a->category->name }}@unless ($a->is_depreciable)<div class="badge-gray">Tidak disusutkan</div>@endunless</td>
            <td>{{ \App\Models\Asset::CONDITIONS[$a->condition] ?? $a->condition }}@if ($a->status !== 'aktif') <span class="badge-red">{{ ucfirst($a->status) }}</span>@endif</td>
            <td class="num">{{ rupiah($a->cost, false) }}</td>
            <td class="num">{{ num($a->monthlyDepreciation()) }}</td>
            <td class="num">{{ num($a->accumulatedDepreciation()) }}</td>
            <td class="num">{{ rupiah($a->bookValue(), false) }}</td>
            <td class="text-xs whitespace-nowrap">{{ $a->expiryDate() ? tgl($a->expiryDate(), 'M Y') : '-' }}</td>
        </tr>
    @endforeach
</table>
</div>
{{ $assets->links() }}
@endsection
