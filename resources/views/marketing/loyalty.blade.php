@extends('layouts.app')
@section('content')
<div class="card card-body text-sm text-slate-600">
    Customer otomatis masuk tier bila <b>jumlah sewa ≥ minimal sewa</b> <i>atau</i> <b>total belanja ≥ minimal belanja</b> (dihitung dari semua sewa yang sudah diambil). Tier tertinggi yang memenuhi yang dipakai.
    Saran diskon tampil di form invoice sewa saat customer dipilih, dan kasir tinggal klik untuk memakainya.
</div>
@foreach ($tiers as $t)
    <form id="tier-{{ $t->id }}" method="POST" action="{{ route('marketing.loyalty.update', $t) }}">@csrf @method('PUT')</form>
    <form id="tier-del-{{ $t->id }}" method="POST" action="{{ route('marketing.loyalty.destroy', $t) }}" onsubmit="return confirm('Hapus tier {{ $t->name }}?')">@csrf @method('DELETE')</form>
@endforeach
<form id="tier-new" method="POST" action="{{ route('marketing.loyalty.store') }}">@csrf</form>
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Nama tier</th><th class="num">Min. sewa</th><th class="num">Min. belanja</th><th class="num">Saran diskon %</th><th>Benefit</th><th class="num">Anggota</th><th class="num">Belanja anggota</th><th></th></tr></thead>
    @foreach ($tiers as $t)
        @php $f = 'tier-'.$t->id; @endphp
        <tr>
            <td><input form="{{ $f }}" name="name" value="{{ $t->name }}" class="input w-28" required></td>
            <td class="num"><input form="{{ $f }}" type="number" name="min_rentals" value="{{ $t->min_rentals }}" min="0" class="input w-20 text-right"></td>
            <td class="num"><input form="{{ $f }}" type="number" name="min_spent" value="{{ (float) $t->min_spent }}" min="0" class="input w-32 text-right"></td>
            <td class="num"><input form="{{ $f }}" type="number" step="0.5" name="discount_percent" value="{{ (float) $t->discount_percent }}" min="0" max="100" class="input w-20 text-right"></td>
            <td><input form="{{ $f }}" name="benefit" value="{{ $t->benefit }}" class="input min-w-40"></td>
            <td class="num"><a href="{{ route('marketing.crm', ['tier' => $t->id]) }}" class="text-brand-600">{{ number_format($t->member_count, 0, ',', '.') }}</a></td>
            <td class="num">{{ num($t->member_spent) }}</td>
            <td class="whitespace-nowrap"><button form="{{ $f }}" class="btn-secondary btn-sm">Simpan</button>
                <button form="tier-del-{{ $t->id }}" class="btn-danger btn-sm" title="Hapus">×</button></td>
        </tr>
    @endforeach
    <tr>
        <td><input form="tier-new" name="name" class="input w-32" placeholder="Tier baru" required></td>
        <td class="num"><input form="tier-new" type="number" name="min_rentals" min="0" class="input w-20 text-right"></td>
        <td class="num"><input form="tier-new" type="number" name="min_spent" min="0" class="input w-32 text-right"></td>
        <td class="num"><input form="tier-new" type="number" step="0.5" name="discount_percent" min="0" max="100" class="input w-20 text-right"></td>
        <td><input form="tier-new" name="benefit" class="input min-w-40" placeholder="mis. prioritas booking, free charger"></td>
        <td colspan="2" class="text-xs text-slate-500">{{ number_format($noTier, 0, ',', '.') }} customer pernah sewa tapi belum masuk tier</td>
        <td><button form="tier-new" class="btn-primary btn-sm">Tambah</button></td>
    </tr>
</table>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
<form method="POST" action="{{ route('marketing.points.settings') }}" class="card card-body space-y-3 lg:col-span-1">
    @csrf @method('PUT')
    <div class="card-title mb-0">Aturan poin loyalitas</div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="enabled" value="1" @checked($pointSettings['enabled'])> Program poin aktif</label>
    <div class="grid grid-cols-2 gap-3">
        <div><label class="label">Dapat 1 poin tiap (Rp)</label><input type="number" name="earn_per" min="1000" value="{{ $pointSettings['earn_per'] }}" class="input text-right"></div>
        <div><label class="label">Nilai 1 poin (Rp)</label><input type="number" step="0.01" name="value" min="1" value="{{ $pointSettings['value'] }}" class="input text-right"></div>
        <div><label class="label">Minimal tukar (poin)</label><input type="number" name="min_redeem" min="0" value="{{ $pointSettings['min_redeem'] }}" class="input text-right"></div>
        <div><label class="label">Maks. % subtotal</label><input type="number" name="max_percent" min="1" max="100" value="{{ $pointSettings['max_percent'] }}" class="input text-right"></div>
    </div>
    <p class="text-xs text-slate-500">Saat ini: sewa Rp{{ number_format($pointSettings['earn_per'], 0, ',', '.') }} = 1 poin = Rp{{ number_format($pointSettings['value'], 0, ',', '.') }}
        → cashback ±{{ number_format($pointSettings['value'] / $pointSettings['earn_per'] * 100, 1, ',', '.') }}%. Poin didapat saat alat dikembalikan (denda tidak dihitung), ditukar di form invoice sebagai diskon.</p>
    <button class="btn-primary">Simpan aturan</button>
</form>
<div class="card card-body lg:col-span-2">
    <div class="grid grid-cols-3 gap-4 mb-3">
        <div><div class="text-xs text-slate-500">Poin beredar</div><div class="text-lg font-semibold">{{ number_format($pointsOutstanding, 0, ',', '.') }}</div>
            <div class="text-xs text-slate-500">≈ {{ rupiah($pointsOutstanding * $pointSettings['value']) }} potensi diskon</div></div>
        <div><div class="text-xs text-slate-500">Poin didapat bulan ini</div><div class="text-lg font-semibold">{{ number_format($pointsEarnedMonth, 0, ',', '.') }}</div></div>
        <div><div class="text-xs text-slate-500">Poin ditukar bulan ini</div><div class="text-lg font-semibold">{{ number_format($pointsRedeemedMonth, 0, ',', '.') }}</div></div>
    </div>
    <div class="card-title">Pemilik poin terbanyak</div>
    @forelse ($topHolders as $c)
        <div class="flex justify-between py-1 text-sm border-b border-slate-100"><a href="{{ route('customers.show', $c) }}" class="text-brand-600">{{ $c->name }}</a><span class="tabular-nums">{{ number_format($c->points, 0, ',', '.') }} poin</span></div>
    @empty <div class="text-sm text-slate-500">Belum ada customer yang punya poin.</div> @endforelse
</div>
</div>

<div class="card overflow-x-auto">
    <div class="card-body pb-0"><div class="card-title mb-1">Sekali sewa lagi naik tier ({{ $nearNext->count() }})</div>
        <p class="text-xs text-slate-500 mb-3">Momen bagus untuk dihubungi: beri tahu benefit tier berikutnya.</p></div>
    <table class="table">
        <thead><tr><th>Customer</th><th>Tier sekarang</th><th>Tier berikutnya</th><th class="num">Sewa</th><th class="num">Total</th><th></th></tr></thead>
        @forelse ($nearNext as $c)
            <tr><td><a href="{{ route('customers.show', $c) }}" class="text-brand-600">{{ $c->name }}</a></td><td>{{ $c->tier?->name ?? '-' }}</td><td class="font-medium">{{ $c->next_tier->name }}</td>
                <td class="num">{{ $c->rental_count }}</td><td class="num">{{ rupiah($c->total_spent, false) }}</td>
                <td>@include('marketing._contact', ['c' => $c, 'purpose' => 'promo', 'template' => 'umum'])</td></tr>
        @empty <tr><td colspan="6" class="text-slate-500">Tidak ada.</td></tr> @endforelse
    </table>
</div>
@endsection
