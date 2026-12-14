@extends('layouts.app')
@section('actions')<a href="{{ route('marketing.costs.create') }}" class="btn-primary">+ Catat Biaya</a>@endsection
@section('content')
<form class="no-print card card-body flex flex-wrap items-end gap-3">
    <div><label class="label">Dari</label><input type="date" name="from" value="{{ $from }}" class="input"></div>
    <div><label class="label">Sampai</label><input type="date" name="to" value="{{ $to }}" class="input"></div>
    <div><label class="label">Jenis</label><select name="type" class="input"><option value="">Semua</option>@foreach (\App\Models\Expense::MARKETING_TYPES as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach</select></div>
    <button class="btn-secondary">Tampilkan</button>
</form>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="card lg:col-span-2 overflow-x-auto">
        <table class="table">
            <thead><tr><th>Tanggal</th><th>Keterangan</th><th>Jenis</th><th>Untuk</th><th class="num">Nominal</th><th></th></tr></thead>
            @forelse ($costs as $e)
                <tr>
                    <td class="whitespace-nowrap">{{ tgl($e->date, 'd/m/Y') }}<div class="text-xs text-slate-500">{{ $e->number }}</div></td>
                    <td>{{ $e->description }}<div class="text-xs text-slate-500">{{ $e->vendor ? $e->vendor.' · ' : '' }}dari {{ $e->paymentAccount->name }}</div>
                        @if ($e->receipt_path)<a href="{{ asset('storage/'.$e->receipt_path) }}" target="_blank" class="text-xs text-brand-600">Lihat nota</a>@endif</td>
                    <td class="text-xs">{{ \App\Models\Expense::MARKETING_TYPES[$e->marketing_type] ?? '' }}<div class="text-slate-500">{{ $e->expenseAccount->code }}</div></td>
                    <td class="text-xs">
                        @if ($e->campaign)<a href="{{ route('marketing.campaigns.show', $e->campaign) }}" class="text-brand-600">{{ $e->campaign->name }}</a>@endif
                        @if ($e->hamperProgram)<a href="{{ route('marketing.hampers.show', $e->hamperProgram) }}" class="text-brand-600">{{ $e->hamperProgram->name }}</a>@endif
                    </td>
                    <td class="num">{{ rupiah($e->amount, false) }}</td>
                    <td class="whitespace-nowrap text-xs"><a href="{{ route('marketing.costs.edit', $e) }}" class="text-brand-600">Ubah</a>
                        <form method="POST" action="{{ route('marketing.costs.destroy', $e) }}" class="inline" onsubmit="return confirm('Hapus biaya ini beserta jurnalnya?')">@csrf @method('DELETE')<button class="ml-2 underline">Hapus</button></form></td>
                </tr>
            @empty <tr><td colspan="6" class="text-slate-500">Belum ada biaya pada periode ini.</td></tr> @endforelse
            @if ($costs->isNotEmpty())<tr><td colspan="4" class="font-semibold">Total</td><td class="num font-semibold">{{ rupiah($costs->sum('amount'), false) }}</td><td></td></tr>@endif
        </table>
    </div>
    <div class="card card-body self-start">
        <div class="card-title">Per jenis</div>
        @forelse ($byType as $type => $sum)
            <div class="flex justify-between text-sm py-1 border-b border-slate-100"><span>{{ \App\Models\Expense::MARKETING_TYPES[$type] ?? $type }}</span><span class="tabular-nums">{{ rupiah($sum, false) }}</span></div>
        @empty <div class="text-sm text-slate-500">-</div> @endforelse
    </div>
</div>
@endsection
