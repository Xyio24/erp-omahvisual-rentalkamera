@extends('layouts.app')
@section('actions')
    @if (auth()->user()->hasRole('kasir', 'akuntan'))<a href="{{ route('rentals.create') }}" class="btn-primary">+ Invoice Sewa Baru</a>@endif
@endsection
@section('content')
@if (! empty($openingMissing))
    <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <b>Saldo awal belum diisi.</b> Saldo kas/bank dan neraca belum benar sampai saldo riil per tanggal mulai ERP disimpan.
        <a href="{{ route('opening.edit') }}" class="underline font-medium">Isi Saldo Awal →</a>
    </div>
@endif
@php $gaHas = $ga['pendingApproval'] || $ga['awaitingRealization'] || $ga['vehicles']->isNotEmpty() || $ga['cameras']->isNotEmpty() || $ga['checkOverdue']; @endphp
@if ($gaHas)
<div class="card card-body">
    <div class="card-title">Area GA — perlu perhatian</div>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 text-sm">
        @if ($ga['pendingApproval'] || $ga['awaitingRealization'])
            <div class="space-y-1">
                @if ($ga['pendingApproval'])<a href="{{ route('ga-requests.index', ['status' => 'diajukan']) }}" class="block hover:underline"><span class="badge-red">{{ $ga['pendingApproval'] }}</span> pengajuan menunggu persetujuan Anda</a>@endif
                @if ($ga['awaitingRealization'])<a href="{{ route('ga-requests.index', ['status' => 'disetujui']) }}" class="block hover:underline"><span class="badge-blue">{{ $ga['awaitingRealization'] }}</span> pengajuan disetujui, menunggu pencairan</a>@endif
            </div>
        @endif
        @if ($ga['vehicles']->isNotEmpty())
            <div class="space-y-2">
                @foreach ($ga['vehicles'] as $r)
                    <a href="{{ route('vehicles.show', $r['vehicle']) }}" class="block hover:text-brand-600"><b>{{ $r['vehicle']->plate_number }}</b> · {{ $r['vehicle']->name }}
                        @foreach ($r['items'] as $i)<div class="text-xs"><span class="{{ $i['overdue'] ? 'badge-red' : 'badge-amber' }}">{{ $i['label'] }}</span> {{ $i['text'] }}</div>@endforeach</a>
                @endforeach
            </div>
        @endif
        @if ($ga['cameras']->isNotEmpty() || $ga['checkOverdue'])
            <div class="space-y-1">
                @if ($ga['checkOverdue'])<a href="{{ route('cctv.check') }}" class="block hover:underline"><span class="badge-amber">CCTV</span> belum dicek {{ $ga['lastCheck'] ? 'sejak '.$ga['lastCheck']->checked_at->diffForHumans() : 'sama sekali' }}</a>@endif
                @foreach ($ga['cameras'] as $c)
                    <a href="{{ route('cctv.show', $c) }}" class="block hover:underline"><span class="{{ $c->status === 'bermasalah' ? 'badge-red' : 'badge-amber' }}">{{ $c->status_label }}</span> {{ $c->code }} · {{ $c->name }}</a>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endif
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    @foreach (\App\Models\RentalUnit::STATUSES as $k => $label)
        @continue($k === 'hilang')
        <div class="card card-body">
            <div class="text-xs text-slate-500">Unit {{ $label }}</div>
            <div class="text-2xl font-semibold tabular-nums">{{ $unitStatus[$k] ?? 0 }}</div>
        </div>
    @endforeach
</div>

@isset($cashAccounts)
<div class="grid grid-cols-1 lg:grid-cols-4 gap-4">
    <div class="card card-body"><div class="text-xs text-slate-500">Pendapatan bulan ini</div><div class="text-xl font-semibold">{{ rupiah($revenueMonth) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Laba (rugi) bulan ini</div><div class="text-xl font-semibold {{ $netIncomeMonth < 0 ? 'text-rose-600' : '' }}">{{ rupiah($netIncomeMonth) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Piutang pelanggan</div><div class="text-xl font-semibold">{{ rupiah($receivable) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Aset aktif ({{ $assetCount }} item)</div><div class="text-xl font-semibold">{{ rupiah($assetCost) }}</div></div>
</div>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="card card-body lg:col-span-2">
        <div class="card-title">Pendapatan 6 bulan terakhir</div>
        @php $max = max(1, $trend->max('value')); @endphp
        <div class="flex items-end gap-3 h-48">
            @foreach ($trend as $t)
                <div class="flex-1 flex flex-col items-center justify-end h-full gap-1">
                    <div class="text-[11px] text-slate-500 tabular-nums">{{ number_format($t['value'] / 1e6, 1, ',', '.') }} jt</div>
                    <div class="w-full rounded-t bg-brand-500" style="height: {{ max(2, $t['value'] / $max * 100) }}%"></div>
                    <div class="text-[11px] text-slate-600">{{ $t['label'] }}</div>
                </div>
            @endforeach
        </div>
    </div>
    <div class="card card-body">
        <div class="card-title">Saldo kas & bank</div>
        <table class="table">
            @foreach ($cashAccounts as $c)
                <tr><td>{{ $c['account']->name }}</td><td class="num">{{ rupiah($c['balance']) }}</td></tr>
            @endforeach
            <tr class="font-semibold"><td>Total</td><td class="num">{{ rupiah($cashAccounts->sum('balance')) }}</td></tr>
        </table>
    </div>
</div>
@endisset

<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <div class="card card-body">
        <div class="card-title">Jadwal ambil hari ini ({{ $pickupsToday->count() }})</div>
        @forelse ($pickupsToday as $r)
            <a href="{{ route('rentals.show', $r) }}" class="flex justify-between py-1.5 border-b border-slate-100 text-sm hover:text-brand-600">
                <span>{{ $r->pickup_at->format('H:i') }} · {{ $r->customer->name }}</span><span class="text-slate-500">{{ $r->number }}</span>
            </a>
        @empty <div class="text-sm text-slate-500">Tidak ada.</div> @endforelse
    </div>
    <div class="card card-body">
        <div class="card-title">Harus kembali hari ini / terlambat ({{ $returnsToday->count() }})</div>
        @forelse ($returnsToday as $r)
            <a href="{{ route('rentals.show', $r) }}" class="flex justify-between py-1.5 border-b border-slate-100 text-sm hover:text-brand-600">
                <span>{{ $r->due_at->format('d/m H:i') }} · {{ $r->customer->name }}</span>
                <span class="{{ $r->isOverdue() ? 'badge-red' : 'badge-amber' }}">{{ $r->isOverdue() ? 'Terlambat' : 'Hari ini' }}</span>
            </a>
        @empty <div class="text-sm text-slate-500">Tidak ada.</div> @endforelse
    </div>
</div>
<div class="text-xs text-slate-500">Uang masuk dari kasir hari ini: <b>{{ rupiah($cashInToday) }}</b></div>
@endsection
