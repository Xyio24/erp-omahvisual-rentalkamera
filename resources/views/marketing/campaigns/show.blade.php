@extends('layouts.app')
@section('actions')
    <a href="{{ route('marketing.campaigns.edit', $campaign) }}" class="btn-secondary">Ubah</a>
    <a href="{{ route('marketing.promos.create', ['campaign' => $campaign->id]) }}" class="btn-secondary">+ Kode Promo</a>
    <a href="{{ route('marketing.costs.create', ['campaign' => $campaign->id]) }}" class="btn-primary">+ Catat Biaya</a>
@endsection
@section('content')
<div class="card card-body grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
    <div><div class="label">Channel</div>{{ \App\Models\Campaign::CHANNELS[$campaign->channel] ?? $campaign->channel }}</div>
    <div><div class="label">Periode</div>{{ tgl($campaign->start_date) }} – {{ $campaign->end_date ? tgl($campaign->end_date) : 'berjalan' }}</div>
    <div><div class="label">Status</div>{{ \App\Models\Campaign::STATUSES[$campaign->status] }}</div>
    <div><div class="label">Tujuan</div>{{ $campaign->objective ?: '-' }}</div>
    @if ($campaign->notes)<div class="col-span-4"><div class="label">Catatan</div>{{ $campaign->notes }}</div>@endif
</div>
<div class="grid grid-cols-2 lg:grid-cols-6 gap-4">
    <div class="card card-body"><div class="text-xs text-slate-500">Budget</div><div class="text-lg font-semibold">{{ rupiah($campaign->budget) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Biaya terpakai</div><div class="text-lg font-semibold">{{ rupiah($stats['cost']) }}</div>
        @if ($campaign->budget > 0)<div class="text-xs text-slate-500">{{ number_format($stats['cost'] / $campaign->budget * 100, 0) }}% budget</div>@endif</div>
    <div class="card card-body"><div class="text-xs text-slate-500">Customer baru</div><div class="text-lg font-semibold">{{ $stats['new_customers'] }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Omzet terkait</div><div class="text-lg font-semibold">{{ rupiah($stats['revenue']) }}</div>
        <div class="text-xs text-slate-500">promo {{ rupiah($stats['promo_revenue'], false) }} · customer {{ rupiah($stats['acquired_revenue'], false) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">CAC</div><div class="text-lg font-semibold">{{ $stats['cac'] !== null ? rupiah($stats['cac']) : '-' }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">ROI</div><div class="text-lg font-semibold">{{ $stats['roi'] !== null ? number_format($stats['roi'], 0, ',', '.').'%' : '-' }}</div></div>
</div>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <div class="card overflow-x-auto">
        <div class="card-body pb-0"><div class="card-title">Biaya</div></div>
        <table class="table">
            <thead><tr><th>Tanggal</th><th>Keterangan</th><th>Jenis</th><th class="num">Nominal</th></tr></thead>
            @forelse ($costs as $e)
                <tr><td>{{ tgl($e->date, 'd/m/Y') }}</td><td>{{ $e->description }}<div class="text-xs text-slate-500">{{ $e->number }} · {{ $e->paymentAccount->name }}</div></td>
                    <td class="text-xs">{{ \App\Models\Expense::MARKETING_TYPES[$e->marketing_type] ?? '' }}</td><td class="num">{{ rupiah($e->amount, false) }}</td></tr>
            @empty <tr><td colspan="4" class="text-slate-500">Belum ada biaya.</td></tr> @endforelse
        </table>
    </div>
    <div class="card overflow-x-auto">
        <div class="card-body pb-0"><div class="card-title">Kode promo</div></div>
        <table class="table">
            <thead><tr><th>Kode</th><th>Diskon</th><th>Berlaku</th><th class="num">Dipakai</th></tr></thead>
            @forelse ($campaign->promos as $p)
                <tr><td><a href="{{ route('marketing.promos.edit', $p) }}" class="text-brand-600 font-mono">{{ $p->code }}</a>@unless ($p->is_active) <span class="badge-gray">nonaktif</span>@endunless</td>
                    <td>{{ $p->value_label }}</td><td class="text-xs">{{ $p->start_date ? tgl($p->start_date, 'd/m') : '…' }} – {{ $p->end_date ? tgl($p->end_date, 'd/m') : '…' }}</td>
                    <td class="num">{{ $p->rentals_count }}{{ $p->quota ? ' / '.$p->quota : '' }}</td></tr>
            @empty <tr><td colspan="4" class="text-slate-500">Belum ada kode promo.</td></tr> @endforelse
        </table>
    </div>
    <div class="card overflow-x-auto">
        <div class="card-body pb-0"><div class="card-title">Customer dari kampanye ini</div></div>
        <table class="table">
            <thead><tr><th>Customer</th><th>Daftar</th><th class="num">Sewa</th></tr></thead>
            @forelse ($customers as $c)
                <tr><td><a href="{{ route('customers.show', $c) }}" class="text-brand-600">{{ $c->name }}</a></td><td>{{ tgl($c->created_at, 'd/m/Y') }}</td><td class="num">{{ $c->rentals_count }}</td></tr>
            @empty <tr><td colspan="3" class="text-slate-500">Pilih kampanye di data customer ("Dari kampanye") supaya terhitung di sini.</td></tr> @endforelse
        </table>
    </div>
    <div class="card overflow-x-auto">
        <div class="card-body pb-0"><div class="card-title">Konten</div></div>
        <table class="table">
            <thead><tr><th>Konten</th><th>Status</th><th class="num">Reach</th><th class="num">Lead</th></tr></thead>
            @forelse ($contents as $ct)
                <tr><td><a href="{{ route('marketing.contents.edit', $ct) }}" class="text-brand-600">{{ $ct->title }}</a><div class="text-xs text-slate-500">{{ \App\Models\Content::PLATFORMS[$ct->platform] }} · {{ tgl($ct->planned_at, 'd/m') }}</div></td>
                    <td><span class="{{ \App\Models\Content::BADGES[$ct->status] }}">{{ \App\Models\Content::STATUSES[$ct->status] }}</span></td>
                    <td class="num">{{ number_format($ct->reach, 0, ',', '.') }}</td><td class="num">{{ $ct->leads }}</td></tr>
            @empty <tr><td colspan="4" class="text-slate-500">Belum ada konten.</td></tr> @endforelse
        </table>
    </div>
</div>
@unless ($costs->count())
<form method="POST" action="{{ route('marketing.campaigns.destroy', $campaign) }}" onsubmit="return confirm('Hapus kampanye ini?')">@csrf @method('DELETE')<button class="btn-danger btn-sm">Hapus kampanye</button></form>
@endunless
@endsection
