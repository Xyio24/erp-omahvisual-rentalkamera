@extends('layouts.app')
@section('actions')<a href="{{ route('investors.edit', $investor) }}" class="btn-secondary">Ubah</a>@endsection
@section('content')
<form class="card card-body flex items-end gap-3">
    <div><label class="label">Periode</label><select name="period" class="input" onchange="this.form.submit()">@foreach ($periods as $p)<option value="{{ $p->id }}" @selected($p->id === $period->id)>{{ $p->name }}</option>@endforeach</select></div>
    <div class="text-sm text-slate-500">Bagi hasil default {{ (float) $investor->share_percent }}% · {{ $investor->units->count() }} unit</div>
</form>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="card lg:col-span-2 overflow-x-auto">
        <div class="card-body pb-2 flex justify-between items-center">
            <div class="card-title mb-0">Rincian {{ $period->name }}</div>
            <div class="text-sm">Pendapatan bersih {{ rupiah($calc['gross']) }} → bagi hasil <b>{{ rupiah($calc['amount']) }}</b></div>
        </div>
        <table class="table">
            <thead><tr><th>Invoice</th><th>Tanggal</th><th>Unit</th><th class="num">Pendapatan bersih</th><th class="num">%</th><th class="num">Bagi hasil</th></tr></thead>
            @forelse ($calc['details'] as $d)
                <tr><td>{{ $d['invoice'] }}</td><td>{{ $d['date'] }}</td><td>{{ $d['unit'] }}</td><td class="num">{{ rupiah($d['net'], false) }}</td><td class="num">{{ $d['percent'] }}</td><td class="num">{{ rupiah($d['amount'], false) }}</td></tr>
            @empty <tr><td colspan="6" class="text-slate-500">Tidak ada pendapatan unit investor di periode ini.</td></tr> @endforelse
        </table>
    </div>
    <div class="space-y-4">
        @if ($settled)
            <div class="card card-body space-y-2 text-sm">
                <div class="card-title mb-0">Sudah dihitung</div>
                <div>Nominal: <b>{{ rupiah($settled->amount) }}</b></div>
                @if ($settled->paid_at)
                    <div class="badge-green">Dibayar {{ $settled->paid_at->format('d/m/Y') }}</div>
                @else
                    <form method="POST" action="{{ route('settlements.pay', $settled) }}" class="space-y-2">@csrf
                        <select name="account_id" class="input">@foreach ($cashAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                        <input type="date" name="paid_at" value="{{ now()->toDateString() }}" class="input">
                        <button class="btn-success w-full">Bayar ke Investor</button></form>
                    <form method="POST" action="{{ route('settlements.destroy', $settled) }}" onsubmit="return confirm('Batalkan perhitungan?')">@csrf @method('DELETE')<button class="text-xs text-rose-600">Batalkan perhitungan</button></form>
                @endif
            </div>
        @elseif ($calc['amount'] > 0)
            <form method="POST" action="{{ route('investors.settle', $investor) }}" class="card card-body space-y-2">@csrf
                <input type="hidden" name="period_id" value="{{ $period->id }}">
                <div class="card-title mb-0">Hitung & jurnal bagi hasil</div>
                <p class="text-xs text-slate-500">Dr Beban Bagi Hasil Investor / Kr Hutang Bagi Hasil Investor sebesar {{ rupiah($calc['amount']) }}.</p>
                <button class="btn-primary w-full">Proses Bagi Hasil</button>
            </form>
        @endif
        <div class="card card-body"><div class="card-title">Unit milik investor</div>
            @foreach ($investor->units as $u)<a href="{{ route('units.show', $u) }}" class="block text-sm text-brand-600 py-0.5">{{ $u->label }}</a>@endforeach
        </div>
    </div>
</div>
<div class="card overflow-x-auto"><div class="card-body pb-2 card-title">Riwayat bagi hasil</div>
    <table class="table"><thead><tr><th>Periode</th><th class="num">Pendapatan</th><th class="num">Bagi hasil</th><th>Status</th></tr></thead>
        @foreach ($investor->settlements->sortByDesc('period.start_date') as $s)
            <tr><td>{{ $s->period->name }}</td><td class="num">{{ rupiah($s->gross_revenue, false) }}</td><td class="num">{{ rupiah($s->amount, false) }}</td><td>{!! $s->paid_at ? '<span class="badge-green">Dibayar</span>' : '<span class="badge-amber">Belum dibayar</span>' !!}</td></tr>
        @endforeach
    </table></div>
@endsection
