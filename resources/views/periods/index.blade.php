@extends('layouts.app')
@section('content')
<form method="POST" action="{{ route('periods.store') }}" class="card card-body flex items-end gap-3">
    @csrf
    <div><label class="label">Tambah periode</label><input type="month" name="month" class="input" required></div>
    <button class="btn-secondary">Tambah</button>
</form>
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Periode</th><th>Status</th><th>Pengecekan</th><th></th></tr></thead>
    @foreach ($periods as $p)
        <tr>
            <td class="font-medium">{{ $p->name }}</td>
            <td>@if ($p->isClosed())<span class="badge-gray">Ditutup {{ $p->closed_at?->format('d/m/Y') }}</span>@else<span class="badge-green">Terbuka</span>@endif</td>
            <td class="text-xs">
                @if ($c = $checks[$p->id] ?? null)
                    <div>{{ $c['depreciation_posted'] ? '✓' : '✗' }} Penyusutan diposting @unless ($c['depreciation_posted'])<a class="text-brand-600" href="{{ route('depreciation.index', ['period' => $p->id]) }}">(posting)</a>@endunless</div>
                    <div>{{ $c['balanced'] ? '✓' : '✗' }} Jurnal balance ({{ $c['journal_count'] }} jurnal)</div>
                    @if ($c['open_rentals'])<div class="text-amber-700">! {{ $c['open_rentals'] }} sewa belum dikembalikan</div>@endif
                @endif
            </td>
            <td class="text-right">
                @if ($p->isClosed())
                    <form method="POST" action="{{ route('periods.reopen', $p) }}" onsubmit="return confirm('Buka kembali periode {{ $p->name }}?')">@csrf<button class="btn-secondary btn-sm">Buka Kembali</button></form>
                @else
                    <form method="POST" action="{{ route('periods.close', $p) }}" onsubmit="return confirm('Tutup buku periode {{ $p->name }}? Transaksi di periode ini tidak bisa diubah setelah ditutup.')">@csrf<button class="btn-primary btn-sm">Tutup Buku</button></form>
                @endif
            </td>
        </tr>
    @endforeach
</table>
</div>
<p class="text-xs text-slate-500">Tutup buku mengunci semua transaksi di periode tersebut. Saat menutup Desember, akun pendapatan & beban otomatis ditutup ke Laba Ditahan.</p>
@endsection
