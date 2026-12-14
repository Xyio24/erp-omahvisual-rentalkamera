@extends('layouts.app')
@php $SEG = \App\Services\CustomerAnalytics::SEGMENTS; @endphp
@section('actions')
    <a href="{{ request()->fullUrlWithQuery(['export' => 1]) }}" class="btn-secondary">Ekspor CSV</a>
    <a href="{{ route('customers.create') }}" class="btn-primary">+ Customer</a>
@endsection
@section('content')
<form class="card card-body flex flex-wrap items-end gap-3">
    <div class="flex-1 min-w-48"><label class="label">Cari</label><input name="q" value="{{ request('q') }}" class="input" placeholder="nama / telp / instagram / tag"></div>
    <div><label class="label">Segmen</label><select name="segment" class="input"><option value="">Semua</option>@foreach ($SEG as $k => $s)<option value="{{ $k }}" @selected(request('segment') === $k)>{{ $s['label'] }}</option>@endforeach</select></div>
    <div><label class="label">Tier</label><select name="tier" class="input"><option value="">Semua</option>@foreach ($tiers as $t)<option value="{{ $t->id }}" @selected(request('tier') == $t->id)>{{ $t->name }}</option>@endforeach<option value="none" @selected(request('tier') === 'none')>Tanpa tier</option></select></div>
    <div><label class="label">Sumber</label><select name="source" class="input"><option value="">Semua</option>@foreach (\App\Models\Customer::SOURCES as $k => $v)<option value="{{ $k }}" @selected(request('source') === $k)>{{ $v }}</option>@endforeach<option value="-" @selected(request('source') === '-')>Belum diisi</option></select></div>
    <div><label class="label">Urutkan</label><select name="sort" class="input">
        @foreach (['spent' => 'Total belanja', 'count' => 'Jumlah sewa', 'recent' => 'Sewa terbaru', 'name' => 'Nama'] as $k => $v)<option value="{{ $k }}" @selected(request('sort', 'spent') === $k)>{{ $v }}</option>@endforeach</select></div>
    <button class="btn-primary">Filter</button>
</form>
<div class="text-sm text-slate-600">{{ number_format($total, 0, ',', '.') }} customer · total belanja {{ rupiah($totalSpent) }}
    @if (request('segment')) · <span class="font-medium">Saran:</span> {{ $SEG[request('segment')]['action'] ?? '' }}@endif</div>
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Customer</th><th>Segmen</th><th>Tier</th><th class="num">Sewa</th><th class="num">Total belanja</th><th>Sewa terakhir</th><th>Sumber</th><th></th></tr></thead>
    @forelse ($customers as $c)
        <tr>
            <td><a href="{{ route('customers.show', $c) }}" class="text-brand-600">{{ $c->name }}</a>
                @if ($c->is_blacklisted)<span class="badge-red">Blacklist</span>@endif
                <div class="text-xs text-slate-500">{{ $c->phone }}@if ($c->tags) · {{ $c->tags }}@endif</div></td>
            <td><span class="{{ $SEG[$c->segment_key]['badge'] }}">{{ $SEG[$c->segment_key]['label'] }}</span></td>
            <td>{{ $c->tier?->name ?? '-' }}</td>
            <td class="num">{{ $c->rental_count }}</td>
            <td class="num">{{ num($c->total_spent) }}</td>
            <td class="whitespace-nowrap">{{ $c->last_rental_at ? tgl($c->last_rental_at, 'd/m/Y') : '-' }}@if ($c->recency_days !== null)<div class="text-xs text-slate-500">{{ $c->recency_days }} hari lalu</div>@endif</td>
            <td class="text-xs">{{ \App\Models\Customer::SOURCES[$c->source] ?? '-' }}</td>
            <td>@if ($c->phone)<a href="{{ $c->waLink(in_array($c->segment_key, ['at_risk', 'attention', 'lost']) ? 'winback' : 'umum') }}" target="_blank" class="btn-secondary btn-sm">WA</a>@endif</td>
        </tr>
    @empty <tr><td colspan="8" class="text-slate-500">Tidak ada customer.</td></tr> @endforelse
</table>
</div>
{{ $customers->links() }}
@endsection
