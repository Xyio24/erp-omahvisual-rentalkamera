@extends('layouts.app')
@section('actions')<a href="{{ route('marketing.promos.create') }}" class="btn-primary">+ Kode Promo</a>@endsection
@section('content')
<div class="card card-body text-xs text-slate-500">Kasir memasukkan kode promo di form invoice sewa. Diskon dihitung otomatis dan tercatat di akun Diskon Sewa saat alat diambil.</div>
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Kode</th><th>Nama</th><th>Kampanye</th><th>Diskon</th><th>Syarat</th><th>Berlaku</th><th class="num">Dipakai</th><th class="num">Total diskon</th><th class="num">Omzet</th><th></th></tr></thead>
    @forelse ($promos as $p)
        <tr>
            <td class="font-mono font-medium">{{ $p->code }}@unless ($p->is_active)<div><span class="badge-gray">nonaktif</span></div>@endunless</td>
            <td>{{ $p->name }}</td>
            <td class="text-xs">@if ($p->campaign)<a href="{{ route('marketing.campaigns.show', $p->campaign) }}" class="text-brand-600">{{ $p->campaign->name }}</a>@else - @endif</td>
            <td class="whitespace-nowrap">{{ $p->value_label }}@if ($p->max_discount)<div class="text-xs text-slate-500">maks {{ rupiah($p->max_discount) }}</div>@endif</td>
            <td class="text-xs">{{ $p->min_total > 0 ? 'min. '.rupiah($p->min_total) : '-' }}</td>
            <td class="text-xs whitespace-nowrap">{{ $p->start_date ? tgl($p->start_date, 'd/m/y') : '…' }} – {{ $p->end_date ? tgl($p->end_date, 'd/m/y') : '…' }}</td>
            <td class="num">{{ $p->rentals_count }}{{ $p->quota ? ' / '.$p->quota : '' }}</td>
            <td class="num">{{ num($p->discount_given) }}</td>
            <td class="num">{{ num($p->revenue) }}</td>
            <td class="whitespace-nowrap text-xs"><a href="{{ route('marketing.promos.edit', $p) }}" class="text-brand-600">Ubah</a>
                <form method="POST" action="{{ route('marketing.promos.destroy', $p) }}" class="inline" onsubmit="return confirm('Hapus / nonaktifkan promo {{ $p->code }}?')">@csrf @method('DELETE')<button class="ml-2 underline">Hapus</button></form></td>
        </tr>
    @empty <tr><td colspan="10" class="text-slate-500">Belum ada kode promo.</td></tr> @endforelse
</table>
</div>
@endsection
