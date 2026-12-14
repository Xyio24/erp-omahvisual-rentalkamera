@extends('layouts.app')
@section('actions')<a href="{{ route('journals.create') }}" class="btn-primary">+ Jurnal Umum</a>@endsection
@section('content')
<form class="no-print card card-body flex flex-wrap items-end gap-3">
    <div><label class="label">Dari</label><input type="date" name="from" value="{{ $from }}" class="input"></div>
    <div><label class="label">Sampai</label><input type="date" name="to" value="{{ $to }}" class="input"></div>
    <div><label class="label">Sumber</label><select name="source" class="input"><option value="">Semua</option>@foreach (\App\Models\Journal::SOURCES as $k => $v)<option value="{{ $k }}" @selected(request('source') === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="flex-1 min-w-40"><label class="label">Cari</label><input name="q" value="{{ request('q') }}" class="input"></div>
    <button class="btn-secondary">Tampilkan</button>
</form>
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Tanggal</th><th>No. Jurnal</th><th>Keterangan / Akun</th><th>Kode</th><th class="num">Debet</th><th class="num">Kredit</th></tr></thead>
    @php $td = 0; $tc = 0; @endphp
    @forelse ($journals as $j)
        <tr class="bg-slate-50/50">
            <td class="whitespace-nowrap">{{ tgl($j->date, 'd/m/Y') }}</td>
            <td><a href="{{ route('journals.show', $j) }}" class="text-brand-600 font-medium whitespace-nowrap">{{ $j->number }}</a></td>
            <td colspan="4" class="font-medium">{{ $j->description }} <span class="badge-gray">{{ $j->source_label }}</span></td>
        </tr>
        @foreach ($j->lines as $l)
            @php $td += $l->debit; $tc += $l->credit; @endphp
            <tr><td></td><td></td><td class="{{ $l->credit > 0 ? 'pl-10' : 'pl-5' }}">{{ $l->account->name }}@if ($l->memo)<span class="text-xs text-slate-500"> — {{ $l->memo }}</span>@endif</td>
                <td class="text-xs">{{ $l->account->code }}</td><td class="num">{{ num($l->debit) }}</td><td class="num">{{ num($l->credit) }}</td></tr>
        @endforeach
    @empty <tr><td colspan="6" class="text-center text-slate-500 py-6">Tidak ada jurnal pada rentang ini.</td></tr> @endforelse
    <tr class="font-semibold"><td colspan="4" class="num">Total halaman ini</td><td class="num">{{ rupiah($td, false) }}</td><td class="num">{{ rupiah($tc, false) }}</td></tr>
</table>
</div>
{{ $journals->links() }}
@endsection
