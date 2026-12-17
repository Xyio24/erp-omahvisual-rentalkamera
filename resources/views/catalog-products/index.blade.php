@extends('layouts.app')
@section('actions')
    <a href="{{ route('catalog.index') }}" target="_blank" class="btn-secondary">Lihat katalog publik</a>
    <a href="{{ route('catalog-products.create') }}" class="btn-primary">+ Produk</a>
@endsection
@section('content')
@if ($unassigned)
    <form method="POST" action="{{ route('catalog-products.generate') }}" class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 flex flex-wrap items-center gap-3">
        @csrf
        <span>{{ $unassigned }} unit aktif belum masuk produk katalog.</span>
        <button class="btn-secondary btn-sm">Buat produk otomatis dari Nama Global unit</button>
    </form>
@endif
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th></th><th>Produk</th><th>Kategori</th><th class="num">Unit (bisa disewa)</th><th class="num">Harga/hari</th><th>Status</th><th></th></tr></thead>
        @forelse ($products as $p)
            <tr>
                <td class="w-14">@if ($p->photoUrl())<img src="{{ $p->photoUrl() }}" alt="" class="size-10 rounded object-cover">@endif</td>
                <td>{{ $p->name }}</td>
                <td>{{ $p->category ?: '-' }}</td>
                <td class="num">{{ $p->units_count }} ({{ $p->rentable_units_count }})</td>
                <td class="num">{{ num($p->priceFrom('24h')) }}</td>
                <td>@if ($p->is_published)<span class="badge-green">Tayang</span>@else<span class="badge-gray">Draf</span>@endif</td>
                <td class="text-right whitespace-nowrap">
                    @if ($p->is_published)<a href="{{ route('catalog.show', $p) }}" target="_blank" class="text-sm text-brand-600 mr-3">Lihat</a>@endif
                    <a href="{{ route('catalog-products.edit', $p) }}" class="text-sm text-brand-600">Ubah</a>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-slate-500">Belum ada produk katalog.</td></tr>
        @endforelse
    </table>
</div>
@endsection
