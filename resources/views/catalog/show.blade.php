@extends('layouts.public', ['title' => $product->name])
@section('content')
<a href="{{ route('catalog.index') }}" class="text-sm text-brand-600">← Kembali ke katalog</a>
<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
    <div class="card overflow-hidden aspect-[4/3] bg-slate-100 flex items-center justify-center">
        @if ($product->photoUrl())<img src="{{ $product->photoUrl() }}" alt="{{ $product->name }}" class="w-full h-full object-cover">@else<span class="text-sm text-slate-400">Belum ada foto</span>@endif
    </div>
    <div class="space-y-4">
        <div>
            <div class="text-sm text-slate-500">{{ $product->category }}</div>
            <h1 class="text-2xl font-semibold tracking-tight">{{ $product->name }}</h1>
        </div>
        <table class="table text-sm">
            @foreach (['6h' => '6 jam', '12h' => '12 jam', '24h' => '24 jam'] as $rate => $label)
                <tr><td>{{ $label }}</td><td class="num">{{ rupiah($product->priceFrom($rate)) }}</td></tr>
            @endforeach
        </table>
        @if ($product->description)<p class="text-sm whitespace-pre-line">{{ $product->description }}</p>@endif
        @if ($product->includes)<div><div class="label">Kelengkapan</div><p class="text-sm whitespace-pre-line">{{ $product->includes }}</p></div>@endif
        @include('catalog._period')
        @if ($available !== null)
            <p class="text-sm {{ $available ? 'text-emerald-700' : 'text-rose-600' }}">{{ $available ? "Tersedia {$available} unit untuk jadwal ini." : 'Tidak tersedia untuk jadwal ini. Coba jadwal lain.' }}</p>
        @endif
        <form method="POST" action="{{ route('cart.add', $product) }}" class="flex gap-2 items-end">@csrf
            <div><label class="label">Jumlah</label><input type="number" name="qty" value="1" min="1" max="{{ $available ?: 20 }}" class="input w-24"></div>
            <button class="btn-primary" @disabled($available === 0)>Tambah ke keranjang</button>
        </form>
    </div>
</div>
@endsection
