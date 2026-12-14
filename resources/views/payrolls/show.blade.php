@extends('layouts.app')
@section('actions')
    <a href="{{ route('payrolls.slip', $payroll) }}" target="_blank" class="btn-secondary">Cetak Slip Gaji</a>
    @if ($payroll->status === 'draft')
        <form method="POST" action="{{ route('payrolls.destroy', $payroll) }}" onsubmit="return confirm('Hapus draft gaji ini?')">@csrf @method('DELETE')<button class="btn-secondary">Hapus Draft</button></form>
    @endif
@endsection
@section('content')
@php $t = $payroll->totals(); $draft = $payroll->status === 'draft'; @endphp
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="card card-body"><div class="text-xs text-slate-500">Status</div><div class="text-lg font-semibold">{{ \App\Models\Payroll::STATUSES[$payroll->status] }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Total bruto</div><div class="text-lg font-semibold">{{ rupiah($t['gross']) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Potongan (kasbon + lain)</div><div class="text-lg font-semibold">{{ rupiah($t['advance'] + $t['other']) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Gaji bersih dibayar</div><div class="text-lg font-semibold">{{ rupiah($t['net']) }}</div></div>
</div>
<form method="POST" action="{{ route('payrolls.update', $payroll) }}" class="card overflow-x-auto">
    @csrf @method('PUT')
    <table class="table">
        <thead><tr><th>Karyawan</th><th class="num">Gaji pokok</th><th class="num">Tunjangan</th><th class="num">Bonus / lembur / THR</th><th class="num">Potong kasbon</th><th class="num">Potongan lain</th><th class="num">Diterima</th><th>Catatan</th></tr></thead>
        @foreach ($payroll->items as $i)
            <tr>
                <td class="font-medium">{{ $i->employee->name }}<div class="text-xs text-slate-500">{{ $i->employee->position }}</div></td>
                @foreach (['base_salary', 'allowance', 'bonus', 'advance_deduction', 'other_deduction'] as $f)
                    <td class="num">@if ($draft)<input type="number" min="0" name="items[{{ $i->id }}][{{ $f }}]" value="{{ (float) $i->$f }}" class="input text-right w-32 ml-auto">@else{{ num($i->$f) }}@endif</td>
                @endforeach
                <td class="num font-semibold">{{ rupiah($i->net(), false) }}</td>
                <td>@if ($draft)<input name="items[{{ $i->id }}][notes]" value="{{ $i->notes }}" class="input w-40">@else{{ $i->notes }}@endif</td>
            </tr>
        @endforeach
    </table>
    @if ($draft)<div class="card-body"><button class="btn-secondary">Simpan Perubahan</button></div>@endif
</form>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    @if ($draft)
        <form method="POST" action="{{ route('payrolls.post', $payroll) }}" class="card card-body space-y-3" onsubmit="return confirm('Posting gaji? Simpan perubahan dulu bila ada.')">
            @csrf
            <div class="card-title mb-0">1. Posting gaji (akui beban)</div>
            <div><label class="label">Tanggal jurnal</label><input type="date" name="date" value="{{ $payroll->period->end_date->toDateString() }}" class="input"></div>
            <p class="text-xs text-slate-500">Dr Beban Gaji {{ rupiah($t['gross'] - $t['other']) }} · Kr Piutang Karyawan {{ rupiah($t['advance']) }} · Kr Hutang Gaji {{ rupiah($t['net']) }}</p>
            <button class="btn-primary">Posting Gaji</button>
        </form>
    @elseif ($payroll->status === 'posted')
        <form method="POST" action="{{ route('payrolls.pay', $payroll) }}" class="card card-body space-y-3">
            @csrf
            <div class="card-title mb-0">2. Bayar gaji {{ rupiah($t['net']) }}</div>
            <div><label class="label">Dibayar dari</label><select name="account_id" class="input">@foreach ($cashAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
            <div><label class="label">Tanggal bayar</label><input type="date" name="paid_at" value="{{ now()->toDateString() }}" class="input"></div>
            <button class="btn-success">Bayar Gaji</button>
        </form>
        <form method="POST" action="{{ route('payrolls.unpost', $payroll) }}" class="card card-body" onsubmit="return confirm('Batalkan posting gaji?')">@csrf
            <div class="text-sm text-slate-600 mb-2">Diposting {{ tgl($payroll->posted_date) }}. Batalkan posting untuk mengubah rincian.</div>
            <button class="btn-secondary self-start">Batalkan Posting</button></form>
    @else
        <form method="POST" action="{{ route('payrolls.unpay', $payroll) }}" class="card card-body" onsubmit="return confirm('Batalkan pembayaran gaji?')">@csrf
            <div class="text-sm mb-2"><span class="badge-green">Dibayar</span> {{ $payroll->paid_at->format('d/m/Y') }} dari {{ $payroll->paidAccount?->name }}</div>
            <button class="btn-secondary self-start">Batalkan Pembayaran</button></form>
    @endif
</div>
@endsection
