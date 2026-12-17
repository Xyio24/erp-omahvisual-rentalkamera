@extends('layouts.public', ['title' => 'Akun saya'])
@section('content')
<div class="flex flex-wrap items-center justify-between gap-2">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight">Halo, {{ $customer->name }}</h1>
        <p class="text-sm text-slate-500">{{ $customer->phone }}</p>
    </div>
    <form method="POST" action="{{ route('member.logout') }}">@csrf<button class="btn-secondary btn-sm">Keluar</button></form>
</div>
<div class="card overflow-x-auto">
    <div class="card-body pb-2"><div class="card-title mb-0">Booking saya</div></div>
    <table class="table">
        <thead><tr><th>Nomor</th><th>Ambil</th><th>Kembali</th><th class="num">Alat</th><th>Status</th><th class="num">Total</th><th class="num">Sisa</th></tr></thead>
        @forelse ($rentals as $r)
            <tr>
                <td><a class="text-brand-600" href="{{ route('member.bookings.show', $r) }}">{{ $r->number }}</a></td>
                <td class="whitespace-nowrap">{{ $r->pickup_at->format('d/m/Y H:i') }}</td>
                <td class="whitespace-nowrap">{{ $r->due_at->format('d/m/Y H:i') }}</td>
                <td class="num">{{ $r->items_count }}</td>
                <td>{{ $r->status_label }}</td>
                <td class="num">{{ rupiah($r->total) }}</td>
                <td class="num">{{ $r->status === 'batal' ? '-' : rupiah($r->balance()) }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-slate-500">Belum ada booking. <a class="text-brand-600" href="{{ route('catalog.index') }}">Lihat katalog</a></td></tr>
        @endforelse
    </table>
    <div class="card-body">{{ $rentals->links() }}</div>
</div>
@endsection
