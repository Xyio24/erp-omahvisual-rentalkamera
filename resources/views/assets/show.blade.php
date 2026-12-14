@extends('layouts.app')
@section('actions')@if (auth()->user()->hasRole('akuntan'))<a href="{{ route('assets.edit', $asset) }}" class="btn-secondary">Ubah</a>@endif @endsection
@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 space-y-4">
        <div class="card card-body grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
            <div><div class="label">Tanggal beli</div>{{ tgl($asset->purchase_date) }}</div>
            <div><div class="label">Kategori</div>{{ $asset->category->name }}</div>
            <div><div class="label">Status</div>{{ \App\Models\Asset::STATUSES[$asset->status] }} · {{ \App\Models\Asset::CONDITIONS[$asset->condition] ?? '' }}</div>
            <div><div class="label">Dibayar dari</div>{{ $asset->paymentAccount?->name ?? '-' }}</div>
            <div><div class="label">Harga perolehan</div>{{ rupiah($asset->cost) }} <span class="text-xs text-slate-500">({{ $asset->quantity }} × {{ rupiah($asset->unit_price) }})</span></div>
            <div><div class="label">Nilai sisa</div>{{ rupiah($asset->residual_value) }}</div>
            <div><div class="label">Umur</div>{{ $asset->useful_life_months ? $asset->useful_life_months.' bulan' : '-' }}</div>
            <div><div class="label">Penyusutan / bulan</div>{{ rupiah($asset->monthlyDepreciation()) }}</div>
            <div><div class="label">Akumulasi penyusutan</div>{{ rupiah($asset->accumulatedDepreciation()) }}</div>
            <div><div class="label">Nilai buku</div><b>{{ rupiah($asset->bookValue()) }}</b></div>
            <div><div class="label">Merek / jenis</div>{{ $asset->brand?->name }} {{ $asset->equipmentType?->name }}</div>
            <div><div class="label">No. seri</div>{{ $asset->serial_number ?: '-' }}</div>
            @if ($asset->opening_date)<div class="col-span-4 text-xs text-slate-500">Aset saldo awal: akumulasi penyusutan s/d {{ tgl($asset->opening_date) }} = {{ rupiah($asset->opening_accumulated) }}</div>@endif
            @if ($asset->rentalUnit)<div class="col-span-4">Unit rental: <a class="text-brand-600" href="{{ route('units.show', $asset->rentalUnit) }}">{{ $asset->rentalUnit->label }}</a></div>@endif
            @if ($asset->notes)<div class="col-span-4"><div class="label">Catatan</div>{{ $asset->notes }}</div>@endif
        </div>
        @if ($schedule)
        <div class="card overflow-x-auto">
            <div class="card-body pb-2 card-title">Jadwal penyusutan</div>
            <table class="table">
                <thead><tr><th>Bulan ke</th><th>Periode</th><th class="num">Penyusutan</th><th class="num">Akumulasi</th><th class="num">Nilai buku</th><th>Status</th></tr></thead>
                @foreach ($schedule as $i => $s)
                    <tr>
                        <td>{{ $i + 1 }}</td><td>{{ $s['month']->translatedFormat('F Y') }}</td>
                        <td class="num">{{ num($s['amount']) }}</td><td class="num">{{ num($s['accumulated']) }}</td>
                        <td class="num">{{ rupiah($asset->cost - $s['accumulated'], false) }}</td>
                        <td>@if ($s['posted'])<span class="badge-green">Diposting</span>@elseif ($asset->opening_date && $s['month']->lte($asset->opening_date))<span class="badge-gray">Saldo awal</span>@endif</td>
                    </tr>
                @endforeach
            </table>
        </div>
        @endif
    </div>
    @if (auth()->user()->hasRole('akuntan') && $asset->status === 'aktif')
    <form method="POST" action="{{ route('assets.dispose', $asset) }}" class="card card-body space-y-3 self-start" onsubmit="return confirm('Catat pelepasan aset ini?')">
        @csrf
        <div class="card-title mb-0">Pelepasan aset</div>
        <div><label class="label">Jenis</label><select name="status" class="input"><option value="hilang">Hilang</option><option value="dijual">Dijual</option><option value="dihapus">Dihapus / rusak total</option></select></div>
        <div><label class="label">Tanggal</label><input type="date" name="date" value="{{ now()->toDateString() }}" class="input"></div>
        <div><label class="label">Hasil penjualan / ganti rugi</label><input type="number" name="proceeds" value="0" min="0" class="input"></div>
        <div><label class="label">Diterima di</label><select name="cash_account_id" class="input"><option value="">-</option>@foreach ($cashAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
        <div><label class="label">Catatan</label><input name="note" class="input"></div>
        <button class="btn-danger w-full">Catat Pelepasan</button>
        <p class="text-xs text-slate-500">Nilai buku {{ rupiah($asset->bookValue()) }} dibebankan ke Beban Kehilangan & Penghapusan Aset (dikurangi hasil penjualan).</p>
    </form>
    @endif
</div>
@endsection
