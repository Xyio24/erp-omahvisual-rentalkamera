@extends('layouts.public', ['title' => 'Keranjang'])
@section('content')
<h1 class="text-2xl font-semibold tracking-tight">Keranjang sewa</h1>
@include('catalog._period')
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Alat</th><th class="num">Jumlah</th><th>Stok di jadwal ini</th><th class="num">Subtotal</th></tr></thead>
        @forelse ($lines as $line)
            <tr>
                <td><a class="text-brand-600" href="{{ route('catalog.show', $line['product']) }}">{{ $line['product']->name }}</a></td>
                <td class="num">
                    <form method="POST" action="{{ route('cart.update', $line['product']) }}" class="inline-flex gap-1 items-center">@csrf @method('PATCH')
                        <input type="number" name="qty" value="{{ $line['qty'] }}" min="0" max="20" class="input w-20" onchange="this.form.submit()">
                    </form>
                </td>
                <td class="{{ $line['available'] !== null && $line['available'] < $line['qty'] ? 'text-rose-600' : '' }}">
                    {{ $line['available'] === null ? 'Pilih jadwal' : ($line['available'] < $line['qty'] ? "Hanya tersisa {$line['available']}" : 'Tersedia') }}
                </td>
                <td class="num">{{ $line['subtotal'] !== null ? rupiah($line['subtotal']) : '-' }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="text-slate-500">Keranjang masih kosong. <a class="text-brand-600" href="{{ route('catalog.index') }}">Jelajahi katalog</a></td></tr>
        @endforelse
        @if ($lines->isNotEmpty())
            <tr class="font-semibold"><td colspan="3" class="text-right">Estimasi total</td><td class="num">{{ $total !== null ? rupiah($total) : '-' }}</td></tr>
        @endif
    </table>
</div>
@if ($lines->isNotEmpty())
    @if (! $policy->onlineEnabled())
        <div class="card card-body text-sm">Booking online sedang ditutup. Silakan hubungi admin via WhatsApp.</div>
    @elseif (! auth('customer')->check())
        <div class="card card-body text-sm flex flex-wrap items-center gap-3">
            <span>Masuk atau daftar akun untuk melanjutkan booking.</span>
            <a href="{{ route('member.login') }}" class="btn-primary btn-sm">Masuk</a>
            <a href="{{ route('member.register') }}" class="btn-secondary btn-sm">Daftar</a>
        </div>
    @else
        <form method="POST" action="{{ route('cart.checkout') }}" class="card card-body space-y-3">
            @csrf
            <div><label class="label">Catatan untuk admin (opsional)</label><textarea name="notes" rows="2" class="input" placeholder="Kebutuhan khusus atau informasi tambahan">{{ old('notes') }}</textarea></div>
            @if ($terms)
                <div class="text-sm"><div class="font-medium">Syarat & ketentuan</div><ol class="list-decimal pl-5 text-slate-600">@foreach ($terms as $t)<li>{{ $t }}</li>@endforeach</ol></div>
            @endif
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="agree" value="1" required> Saya menyetujui syarat & ketentuan sewa</label>
            <p class="text-xs text-slate-500">Jadwal langsung ditahan untuk Anda. Unggah bukti transfer minimal DP {{ $policy->onlineMinDpPercent() }}% dalam {{ $policy->onlinePaymentHours() }} jam, atau booking batal otomatis.</p>
            <div><button class="btn-primary" @disabled($total === null)>Buat booking & lanjut bayar</button></div>
        </form>
    @endif
@endif
@endsection
