@extends('layouts.app')
@section('content')
<div class="card card-body text-sm text-slate-600 space-y-1">
    <p>Isi saldo <b>riil</b> per tanggal mulai ERP: saldo rekening sesuai mutasi bank, uang tunai sesuai hitungan fisik, piutang & hutang yang masih berjalan.</p>
    <p>Nilai <b>aset dan akumulasi penyusutan</b> diambil otomatis dari data aset hasil impor. <b>Modal Disetor</b> dihitung otomatis sebagai penyeimbang sehingga neraca pasti balance.</p>
</div>
<form method="POST" action="{{ route('opening.update') }}" class="space-y-4">
    @csrf
    <div class="card card-body flex items-end gap-3">
        <div><label class="label">Tanggal mulai ERP</label><input type="date" name="date" value="{{ $date }}" class="input"></div>
        @if ($journal)<a href="{{ route('journals.show', $journal) }}" class="text-sm text-brand-600">Lihat jurnal saldo awal ({{ $journal->number }})</a>@endif
    </div>
    <div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Kode</th><th>Akun</th><th class="num">Saldo</th></tr></thead>
        @foreach ($accounts->groupBy('group') as $g => $accs)
            <tr><td colspan="3" class="font-semibold bg-slate-50">{{ $g }}</td></tr>
            @foreach ($accs as $a)
                <tr>
                    <td>{{ $a->code }}</td><td>{{ $a->name }}</td>
                    <td class="num">
                        @if (in_array($a->code, $autoCodes))
                            <span class="text-slate-500">{{ rupiah($auto[$a->id] ?? 0, false) }} <span class="badge-gray">dari data aset</span></span>
                        @elseif ($a->code === config('erp.accounts.opening_equity'))
                            <span class="text-slate-500">{{ rupiah($existing[$a->id] ?? 0, false) }} <span class="badge-gray">otomatis</span></span>
                        @elseif ($a->code === config('erp.accounts.current_earnings'))
                            <span class="text-slate-400">dihitung dari laba rugi</span>
                        @else
                            <input type="number" step="0.01" name="balances[{{ $a->id }}]" value="{{ isset($existing[$a->id]) ? (float) $existing[$a->id] : '' }}" class="input text-right w-48 ml-auto">
                        @endif
                    </td>
                </tr>
            @endforeach
        @endforeach
    </table>
    </div>
    <button class="btn-primary">Simpan Saldo Awal</button>
</form>
@endsection
