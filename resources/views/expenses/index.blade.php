@extends('layouts.app')
@section('actions')<a href="{{ route('expenses.create') }}" class="btn-primary">+ Catat Pengeluaran</a>@endsection
@section('content')
<form class="no-print card card-body flex flex-wrap items-end gap-3">
    <div><label class="label">Dari</label><input type="date" name="from" value="{{ $from }}" class="input"></div>
    <div><label class="label">Sampai</label><input type="date" name="to" value="{{ $to }}" class="input"></div>
    <div><label class="label">Jenis biaya</label><select name="account" class="input"><option value="">Semua</option>@foreach ($accounts as $a)<option value="{{ $a->id }}" @selected(request('account') == $a->id)>{{ $a->name }}</option>@endforeach</select></div>
    <div class="flex-1 min-w-40"><label class="label">Cari</label><input name="q" value="{{ request('q') }}" class="input" placeholder="keterangan / toko / nomor"></div>
    <button class="btn-secondary">Tampilkan</button>
</form>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="card lg:col-span-2 overflow-x-auto">
        <table class="table">
            <thead><tr><th>Tanggal</th><th>No.</th><th>Keterangan</th><th>Jenis biaya</th><th>Dari</th><th class="num">Nominal</th><th></th></tr></thead>
            @forelse ($expenses as $e)
                <tr>
                    <td class="whitespace-nowrap">{{ tgl($e->date, 'd/m/Y') }}</td>
                    <td class="text-xs whitespace-nowrap">{{ $e->number }}</td>
                    <td>{{ $e->description }}@if ($e->vendor)<div class="text-xs text-slate-500">{{ $e->vendor }}</div>@endif
                        @if ($e->receipt_path)<a href="{{ asset('storage/'.$e->receipt_path) }}" target="_blank" class="text-xs text-brand-600">Lihat nota</a>@endif</td>
                    <td class="text-xs">{{ $e->expenseAccount->name }}</td>
                    <td class="text-xs">{{ $e->paymentAccount->name }}</td>
                    <td class="num">{{ rupiah($e->amount, false) }}</td>
                    <td class="whitespace-nowrap text-xs">
                        <a href="{{ route('expenses.edit', $e) }}" class="text-brand-600">Ubah</a>
                        <form method="POST" action="{{ route('expenses.destroy', $e) }}" class="inline" onsubmit="return confirm('Hapus pengeluaran ini beserta jurnalnya?')">@csrf @method('DELETE')<button class="text-rose-600 ml-2">Hapus</button></form>
                    </td>
                </tr>
            @empty <tr><td colspan="7" class="text-center text-slate-500 py-6">Belum ada pengeluaran di rentang ini.</td></tr> @endforelse
        </table>
    </div>
    <div class="card card-body self-start">
        <div class="card-title">Rekap per jenis biaya</div>
        <table class="table">
            @foreach ($byAccount as $b)<tr><td>{{ $b->name }}</td><td class="num">{{ rupiah($b->total, false) }}</td></tr>@endforeach
            <tr class="font-semibold"><td>Total</td><td class="num">{{ rupiah($byAccount->sum('total')) }}</td></tr>
        </table>
    </div>
</div>
{{ $expenses->links() }}
@endsection
