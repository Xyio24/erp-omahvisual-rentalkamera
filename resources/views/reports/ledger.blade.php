@extends('layouts.app')
@section('content')
<form method="GET" class="no-print card card-body flex flex-wrap items-end gap-3">
    <div class="min-w-72"><label class="label">Akun</label><select name="account" class="input">@foreach ($accounts as $a)<option value="{{ $a->id }}" @selected($a->id === $account->id)>{{ $a->code }} - {{ $a->name }}</option>@endforeach</select></div>
    <div><label class="label">Dari</label><input type="date" name="from" value="{{ $from }}" class="input"></div>
    <div><label class="label">Sampai</label><input type="date" name="to" value="{{ $to }}" class="input"></div>
    <button class="btn-primary">Tampilkan</button><button type="button" onclick="window.print()" class="btn-secondary">Cetak</button>
</form>
@include('reports.header', ['period' => $account->code.' '.$account->name.' · '.tgl($from).' s/d '.tgl($to)])
<div class="card overflow-x-auto">
<div class="card-body pb-2 text-sm"><b>{{ $account->code }} — {{ $account->name }}</b> · saldo normal {{ $account->normal_balance === 'D' ? 'Debet' : 'Kredit' }}</div>
<table class="table">
    <thead><tr><th>Tanggal</th><th>No. Jurnal</th><th>Keterangan</th><th class="num">Debet</th><th class="num">Kredit</th><th class="num">Saldo</th></tr></thead>
    <tr class="font-medium"><td colspan="5">Saldo awal</td><td class="num">{{ rupiah($opening, false) }}</td></tr>
    @php $bal = $opening; $td = 0; $tc = 0; @endphp
    @foreach ($lines as $l)
        @php $bal += $account->normal_balance === 'D' ? $l->debit - $l->credit : $l->credit - $l->debit; $td += $l->debit; $tc += $l->credit; @endphp
        <tr>
            <td class="whitespace-nowrap">{{ tgl($l->journal->date, 'd/m/Y') }}</td>
            <td><a href="{{ route('journals.show', $l->journal_id) }}" class="text-brand-600 whitespace-nowrap">{{ $l->journal->number }}</a></td>
            <td>{{ $l->journal->description }}@if ($l->memo)<span class="text-xs text-slate-500"> — {{ $l->memo }}</span>@endif</td>
            <td class="num">{{ num($l->debit) }}</td><td class="num">{{ num($l->credit) }}</td><td class="num">{{ rupiah($bal, false) }}</td>
        </tr>
    @endforeach
    <tr class="font-semibold"><td colspan="3">Total mutasi & saldo akhir</td><td class="num">{{ rupiah($td, false) }}</td><td class="num">{{ rupiah($tc, false) }}</td><td class="num">{{ rupiah($bal, false) }}</td></tr>
</table>
</div>
@endsection
