@extends('layouts.public', ['title' => 'Katalog'])
@section('content')
<div>
    <h1 class="text-2xl font-semibold tracking-tight">Katalog sewa</h1>
    <p class="text-sm text-slate-500">Pilih jadwal dulu agar stok yang tampil sesuai tanggal & jam sewa Anda.</p>
</div>
@include('catalog._period')
<form method="GET" class="flex flex-wrap gap-2">
    <input name="q" value="{{ request('q') }}" class="input max-w-xs" placeholder="Cari produk">
    <select name="kategori" class="input max-w-xs" onchange="this.form.submit()">
        <option value="">Semua kategori</option>
        @foreach ($categories as $c)<option value="{{ $c }}" @selected(request('kategori') === $c)>{{ $c }}</option>@endforeach
    </select>
    <button class="btn-secondary">Cari</button>
</form>
<div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
    @forelse ($products as $p)
        @php $stock = $free ? $free[$p->id]->count() : null; @endphp
        <div class="card overflow-hidden flex flex-col">
            <a href="{{ route('catalog.show', $p) }}" class="aspect-[4/3] bg-slate-100 flex items-center justify-center">
                @if ($p->photoUrl())<img src="{{ $p->photoUrl() }}" alt="{{ $p->name }}" class="w-full h-full object-cover" loading="lazy">@else<span class="text-xs text-slate-400">Belum ada foto</span>@endif
            </a>
            <div class="p-3 flex-1 flex flex-col gap-1">
                <div class="text-xs text-slate-500">{{ $p->category }}</div>
                <a href="{{ route('catalog.show', $p) }}" class="font-medium leading-snug">{{ $p->name }}</a>
                <div class="text-sm">mulai {{ rupiah($p->priceFrom('24h')) }}<span class="text-slate-500">/hari</span></div>
                <div class="text-xs {{ $stock === 0 ? 'text-rose-600' : 'text-slate-500' }}">
                    {{ $stock === null ? $p->rentableUnits->count().' unit' : ($stock ? "Tersedia {$stock} unit" : 'Tidak tersedia di jadwal ini') }}
                </div>
                <form method="POST" action="{{ route('cart.add', $p) }}" class="mt-auto pt-2">@csrf
                    <button class="btn-secondary btn-sm w-full" @disabled($stock === 0)>+ Keranjang</button>
                </form>
            </div>
        </div>
    @empty
        <div class="col-span-full text-slate-500 text-sm">Belum ada produk.</div>
    @endforelse
</div>
@endsection
