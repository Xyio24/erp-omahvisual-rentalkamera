@extends('layouts.app')
@section('actions')
    <button onclick="window.print()" class="btn-secondary">Cetak</button>
    @if ($journal->source === 'manual')
        <form method="POST" action="{{ route('journals.destroy', $journal) }}" onsubmit="return confirm('Hapus jurnal ini?')">@csrf @method('DELETE')<button class="btn-danger">Hapus</button></form>
    @endif
@endsection
@section('content')
<div class="card card-body grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
    <div><div class="label">No. Jurnal</div>{{ $journal->number }}</div>
    <div><div class="label">Tanggal</div>{{ tgl($journal->date) }}</div>
    <div><div class="label">Sumber</div>{{ $journal->source_label }}</div>
    <div><div class="label">Dibuat oleh</div>{{ $journal->creator?->name ?? 'Sistem' }}</div>
    <div class="col-span-4"><div class="label">Keterangan</div>{{ $journal->description }}</div>
</div>
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Kode</th><th>Akun</th><th>Memo</th><th class="num">Debet</th><th class="num">Kredit</th></tr></thead>
    @foreach ($journal->lines as $l)
        <tr><td>{{ $l->account->code }}</td><td class="{{ $l->credit > 0 ? 'pl-8' : '' }}">{{ $l->account->name }}</td><td>{{ $l->memo }}</td><td class="num">{{ num($l->debit) }}</td><td class="num">{{ num($l->credit) }}</td></tr>
    @endforeach
    <tr class="font-semibold"><td colspan="3" class="num">Total</td><td class="num">{{ rupiah($journal->lines->sum('debit'), false) }}</td><td class="num">{{ rupiah($journal->lines->sum('credit'), false) }}</td></tr>
</table>
</div>
@if ($journal->source !== 'manual')<p class="text-xs text-slate-500">Jurnal otomatis — ubah lewat transaksi asalnya (invoice, aset, penyusutan, dll).</p>@endif
@endsection
