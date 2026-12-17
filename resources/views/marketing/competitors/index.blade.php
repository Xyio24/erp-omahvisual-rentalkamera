@extends('layouts.app')
@section('actions')<a href="{{ route('marketing.competitors.create') }}" class="btn-primary">+ Pesaing</a>@endsection
@section('content')
<div class="card card-body text-xs text-slate-500">Hanya dari sumber publik (web, Google Maps, Instagram); jangan menghubungi pesaing. Catat tanggal cek dan tanggal sumber, karena tarif lama bisa menyesatkan. Pola ulasan ditulis sebagai tema saja, tanpa nama pengulas.</div>
@if ($competitors->isEmpty())
    <div class="card card-body text-sm">Belum ada data pesaing.
        <form method="POST" action="{{ route('marketing.competitors.defaults') }}" class="inline">@csrf<button class="btn-primary ml-3">Muat benchmark awal (cek 14 Des 2026, 6 rental)</button></form>
    </div>
@else
<div class="grid grid-cols-2 lg:grid-cols-3 gap-4">
    <div class="card card-body"><div class="text-xs text-slate-500">Pesaing tercatat</div><div class="text-xl font-semibold">{{ $competitors->count() }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Rentang tarif 24 jam (Malang)</div><div class="text-xl font-semibold">{{ $range ? rupiah($range[0]).' – '.rupiah($range[1]) : '–' }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Cek paling lama</div><div class="text-xl font-semibold">{{ $oldest ? tgl($oldest) : '–' }}</div>@if ($oldest && \Illuminate\Support\Carbon::parse($oldest)->lt(now()->subDays(60)))<div class="text-xs text-rose-600">lebih dari 60 hari, perlu cek ulang</div>@endif</div>
</div>
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Rental</th><th>Alat setara</th><th class="num">Tarif</th><th>Isi paket</th><th>Syarat / jaminan</th><th>Ambil / antar</th><th>Booking</th><th>Ulasan</th><th>Sumber · cek</th><th></th></tr></thead>
    @foreach ($competitors as $c)
        <tr class="align-top">
            <td class="font-medium">{{ $c->name }}@if ($c->is_outside_city) <span class="badge-gray">luar kota</span>@endif<div class="text-xs text-slate-500">{{ $c->area }}</div></td>
            <td class="text-xs">{{ $c->equipment }}</td>
            <td class="num text-xs">{{ $c->price_label }}</td>
            <td class="text-xs max-w-xs">{{ $c->package_contents ?: '–' }}</td>
            <td class="text-xs">{{ $c->requirements ?: '–' }}</td>
            <td class="text-xs">{{ $c->delivery ?: '–' }}</td>
            <td class="text-xs">{{ $c->booking_method ?: '–' }}</td>
            <td class="text-xs">@if ($c->rating){{ $c->rating }} ★@if ($c->review_count) ({{ num($c->review_count) }})@endif @else – @endif<div class="text-slate-500">{{ $c->review_themes }}</div></td>
            <td class="text-xs">@if ($c->source_url)<a href="{{ $c->source_url }}" target="_blank" rel="noopener" class="text-brand-600">sumber</a>@endif {{ $c->source_date }}<div class="text-slate-500">cek {{ $c->checked_at ? tgl($c->checked_at, 'd/m/y') : '–' }}</div></td>
            <td class="text-xs whitespace-nowrap"><a href="{{ route('marketing.competitors.edit', $c) }}" class="text-brand-600">Ubah</a>
                <form method="POST" action="{{ route('marketing.competitors.destroy', $c) }}" class="inline" onsubmit="return confirm('Hapus {{ $c->name }}?')">@csrf @method('DELETE')<button class="ml-2 underline">Hapus</button></form></td>
        </tr>
    @endforeach
</table>
</div>
@endif
@endsection
