@extends('layouts.app')
@section('actions')
    <a href="{{ route('reminders.index') }}" class="btn-secondary">Pengingat @if ($remindersToday)<span class="badge-red">{{ $remindersToday }}</span>@endif</a>
    <a href="{{ route('marketing.costs.create') }}" class="btn-primary">+ Biaya Marketing</a>
@endsection
@section('content')
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="card card-body"><div class="text-xs text-slate-500">Total customer</div><div class="text-2xl font-semibold">{{ number_format($totalCustomers, 0, ',', '.') }}</div><div class="text-xs text-slate-500">{{ number_format($buyers, 0, ',', '.') }} pernah sewa</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Customer aktif (90 hari)</div><div class="text-2xl font-semibold">{{ number_format($activeCustomers, 0, ',', '.') }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Customer baru bulan ini</div><div class="text-2xl font-semibold">{{ $newThisMonth }}</div><div class="text-xs text-slate-500">sewa pertama bulan ini</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Repeat rate</div><div class="text-2xl font-semibold">{{ number_format($repeatRate, 1, ',', '.') }}%</div><div class="text-xs text-slate-500">customer yang sewa ≥ 2x</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Biaya marketing bulan ini</div><div class="text-xl font-semibold">{{ rupiah($costMonth) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Omzet sewa bulan ini</div><div class="text-xl font-semibold">{{ rupiah($revenueMonth) }}</div>
        @if ($costMonth > 0)<div class="text-xs text-slate-500">biaya marketing = {{ number_format($revenueMonth ? $costMonth / $revenueMonth * 100 : 0, 1, ',', '.') }}% omzet</div>@endif</div>
    <div class="card card-body"><div class="text-xs text-slate-500">Biaya per customer baru (CAC)</div><div class="text-xl font-semibold">{{ $cac !== null ? rupiah($cac) : '-' }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Konten terbit bulan ini</div><div class="text-xl font-semibold">{{ $contentPublished }}</div>
        <div class="text-xs text-slate-500">reach {{ number_format($contentReach, 0, ',', '.') }} · {{ $contentLeads }} lead</div></div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="card lg:col-span-2 overflow-x-auto">
        <div class="card-body pb-0 flex justify-between"><div class="card-title">Segmentasi customer (RFM)</div><a href="{{ route('marketing.crm') }}" class="text-xs text-brand-600">Buka CRM →</a></div>
        <table class="table">
            <thead><tr><th>Segmen</th><th class="num">Customer</th><th class="num">Total belanja</th><th>Saran tindakan</th></tr></thead>
            @foreach ($segments as $k => $s)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('marketing.crm', ['segment' => $k]) }}"><span class="{{ $s['badge'] }}">{{ $s['label'] }}</span></a><div class="text-xs text-slate-500 mt-0.5">{{ $s['desc'] }}</div></td>
                    <td class="num">{{ number_format($s['count'], 0, ',', '.') }}</td>
                    <td class="num">{{ num($s['revenue']) }}</td>
                    <td class="text-xs text-slate-600">{{ $s['action'] }}</td>
                </tr>
            @endforeach
        </table>
    </div>
    <div class="space-y-4">
        <div class="card card-body">
            <div class="card-title">Customer baru per bulan</div>
            @php $max = max(1, $newTrend->max('value')); @endphp
            <div class="flex items-end gap-2 h-36">
                @foreach ($newTrend as $t)
                    <div class="flex-1 flex flex-col items-center justify-end h-full gap-1">
                        <div class="text-[11px] text-slate-500 tabular-nums">{{ $t['value'] }}</div>
                        <div class="w-full rounded-t bg-brand-500" style="height: {{ max(2, $t['value'] / $max * 100) }}%"></div>
                        <div class="text-[10px] text-slate-600">{{ $t['label'] }}</div>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="card card-body">
            <div class="flex justify-between"><div class="card-title">Tier loyalitas</div><a href="{{ route('marketing.loyalty.index') }}" class="text-xs text-brand-600">Atur →</a></div>
            @forelse ($tiers as $t)
                <div class="flex justify-between py-1 text-sm border-b border-slate-100"><a href="{{ route('marketing.crm', ['tier' => $t['tier']->id]) }}">{{ $t['tier']->name }}</a><span class="tabular-nums">{{ number_format($t['count'], 0, ',', '.') }}</span></div>
            @empty <div class="text-sm text-slate-500">Belum ada tier.</div> @endforelse
        </div>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <div class="card overflow-x-auto">
        <div class="card-body pb-0"><div class="card-title">Top 10 customer</div></div>
        <table class="table">
            <thead><tr><th>Customer</th><th>Segmen</th><th class="num">Sewa</th><th class="num">Total</th><th></th></tr></thead>
            @forelse ($topCustomers as $c)
                <tr>
                    <td><a href="{{ route('customers.show', $c) }}" class="text-brand-600">{{ $c->name }}</a>@if ($c->tier) <span class="badge-blue">{{ $c->tier->name }}</span>@endif</td>
                    <td><span class="{{ \App\Services\CustomerAnalytics::SEGMENTS[$c->segment_key]['badge'] }}">{{ \App\Services\CustomerAnalytics::SEGMENTS[$c->segment_key]['label'] }}</span></td>
                    <td class="num">{{ $c->rental_count }}</td><td class="num">{{ rupiah($c->total_spent, false) }}</td>
                    <td>@if ($c->phone)<a href="{{ $c->waLink() }}" target="_blank" class="text-xs text-brand-600">WA</a>@endif</td>
                </tr>
            @empty <tr><td colspan="5" class="text-slate-500">Belum ada transaksi.</td></tr> @endforelse
        </table>
    </div>
    <div class="card overflow-x-auto">
        <div class="card-body pb-0"><div class="card-title">Sumber customer</div></div>
        <table class="table">
            <thead><tr><th>Sumber</th><th class="num">Customer</th><th class="num">Pernah sewa</th><th class="num">Konversi</th><th class="num">Omzet</th></tr></thead>
            @foreach ($sources as $s)
                <tr><td>{{ $s['label'] }}</td><td class="num">{{ number_format($s['count'], 0, ',', '.') }}</td><td class="num">{{ number_format($s['buyers'], 0, ',', '.') }}</td>
                    <td class="num">{{ $s['count'] ? number_format($s['buyers'] / $s['count'] * 100, 0) : 0 }}%</td><td class="num">{{ num($s['revenue']) }}</td></tr>
            @endforeach
        </table>
        <p class="px-4 py-3 text-xs text-slate-500">Isi kolom "Tahu Omah Visual dari" di data customer supaya analisa sumber makin akurat.</p>
    </div>
</div>
@endsection
