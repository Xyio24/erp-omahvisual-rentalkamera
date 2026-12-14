@extends('layouts.app')
@section('actions')
    <a href="{{ route('marketing.promos.index') }}" class="btn-secondary">Kode Promo</a>
    <a href="{{ route('marketing.campaigns.create') }}" class="btn-primary">+ Kampanye</a>
@endsection
@section('content')
<div class="card card-body text-xs text-slate-500">
    <b>Omzet terkait</b> = invoice yang memakai kode promo kampanye + seluruh invoice dari customer yang tercatat berasal dari kampanye ini.
    <b>ROI</b> = (omzet terkait − biaya) ÷ biaya. <b>CAC</b> = biaya ÷ customer baru.
</div>
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Kampanye</th><th>Channel</th><th>Periode</th><th>Status</th><th class="num">Budget</th><th class="num">Biaya</th><th class="num">Customer baru</th><th class="num">Pakai promo</th><th class="num">Omzet terkait</th><th class="num">CAC</th><th class="num">ROI</th></tr></thead>
    @forelse ($campaigns as $c)
        @php $s = $c->stats; @endphp
        <tr>
            <td><a href="{{ route('marketing.campaigns.show', $c) }}" class="text-brand-600">{{ $c->name }}</a>@if ($c->objective)<div class="text-xs text-slate-500">{{ $c->objective }}</div>@endif</td>
            <td class="text-xs">{{ \App\Models\Campaign::CHANNELS[$c->channel] ?? $c->channel }}</td>
            <td class="text-xs whitespace-nowrap">{{ tgl($c->start_date, 'd/m/y') }} – {{ $c->end_date ? tgl($c->end_date, 'd/m/y') : '…' }}</td>
            <td><span class="{{ ['rencana' => 'badge-gray', 'berjalan' => 'badge-blue', 'selesai' => 'badge-green'][$c->status] }}">{{ \App\Models\Campaign::STATUSES[$c->status] }}</span></td>
            <td class="num">{{ num($c->budget) }}</td>
            <td class="num">{{ num($s['cost']) }}@if ($c->budget > 0 && $s['cost'] > $c->budget)<div class="text-xs font-semibold">lewat budget</div>@endif</td>
            <td class="num">{{ $s['new_customers'] }}</td>
            <td class="num">{{ $s['promo_uses'] }}</td>
            <td class="num">{{ num($s['revenue']) }}</td>
            <td class="num">{{ $s['cac'] !== null ? rupiah($s['cac'], false) : '-' }}</td>
            <td class="num font-medium">{{ $s['roi'] !== null ? number_format($s['roi'], 0, ',', '.').'%' : '-' }}</td>
        </tr>
    @empty <tr><td colspan="11" class="text-slate-500">Belum ada kampanye.</td></tr> @endforelse
</table>
</div>
@endsection
