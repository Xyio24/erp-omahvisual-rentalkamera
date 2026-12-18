@extends('layouts.app')
@section('content')
<div class="space-y-4">
    <form method="GET" class="flex items-end gap-2">
        <div><label class="label">Bulan</label><input type="month" name="bulan" value="{{ $month->format('Y-m') }}" class="input"></div>
        <button class="btn-secondary">Tampilkan</button>
    </form>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
        <div class="card card-body"><div class="text-xs text-slate-500">Saldo Piutang Usaha per {{ tgl($month) }}</div><div class="text-lg font-semibold">{{ rupiah($ledger) }}</div></div>
        <div class="card card-body"><div class="text-xs text-slate-500">Dari invoice sewa ({{ $rows->count() }})</div><div class="text-lg font-semibold">{{ rupiah($rows->sum('balance')) }}</div></div>
        <div class="card card-body"><div class="text-xs text-slate-500">Jurnal lain (saldo awal, manual)</div><div class="text-lg font-semibold {{ abs($other) >= 0.01 ? 'text-amber-600' : '' }}">{{ rupiah($other) }}</div></div>
    </div>
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Invoice</th><th>Customer</th><th>Ambil</th><th>Status sekarang</th><th class="num">Saldo per {{ tgl($month, 'd M') }}</th></tr></thead>
            @forelse ($rows as $row)
                <tr>
                    <td><a class="text-brand-600" href="{{ route('rentals.show', $row['rental']) }}">{{ $row['rental']->number }}</a></td>
                    <td>{{ $row['rental']->customer->name }}</td>
                    <td>{{ tgl($row['rental']->pickup_at) }}</td>
                    <td>{{ \App\Models\Rental::STATUSES[$row['rental']->status] }}{{ $row['rental']->balance() <= 0 ? ' · lunas' : '' }}</td>
                    <td class="num {{ $row['balance'] < 0 ? 'text-rose-600' : '' }}">{{ num($row['balance']) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-slate-500">Tidak ada saldo piutang pada tanggal ini.</td></tr>
            @endforelse
        </table>
    </div>
    <p class="text-xs text-slate-500">Dihitung dari jurnal akun Piutang Usaha sampai tanggal akhir bulan, dirinci per invoice (pendapatan sewa, denda, pembayaran). Saldo minus berarti customer membayar lebih dari tagihan yang sudah diakui.</p>
</div>
@endsection
