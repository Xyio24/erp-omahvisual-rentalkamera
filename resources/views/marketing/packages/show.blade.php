@extends('layouts.app')
@section('actions')
    <a href="{{ route('marketing.packages.edit', $package) }}" class="btn-secondary">Ubah</a>
    <form method="POST" action="{{ route('marketing.packages.destroy', $package) }}" onsubmit="return confirm('Hapus paket {{ $package->name }}?')">@csrf @method('DELETE')<button class="btn-danger">Hapus</button></form>
@endsection
@section('content')
<div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
    <div class="card card-body"><div class="text-xs text-slate-500">Harga paket / 24 jam</div><div class="text-xl font-semibold">{{ rupiah($eco['price']) }}</div><div class="text-xs text-slate-500">normal {{ rupiah($eco['normal']) }}@if ($eco['discount_percent'] !== null) · hemat {{ $eco['discount_percent'] }}%@endif</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Biaya variabel</div><div class="text-xl font-semibold">{{ rupiah($eco['variable']) }}</div><div class="text-xs text-slate-500">investor {{ num($eco['investor']) }} · fee {{ num($eco['fee']) }} · habis pakai {{ num($eco['consumable']) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Margin kontribusi</div><div class="text-xl font-semibold">{{ rupiah($eco['margin']) }}</div><div class="text-xs text-slate-500">{{ $eco['margin_percent'] !== null ? $eco['margin_percent'].'%' : '–' }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Tingkat ambil</div><div class="text-xl font-semibold">{{ $eco['take_rate'] !== null ? $eco['take_rate'].'%' : '–' }}</div><div class="text-xs text-slate-500">{{ $eco['taken'] }} diambil dari {{ $eco['offered'] }} ditawarkan</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Status · masa uji</div><div class="text-xl font-semibold">{{ \App\Models\RentalPackage::STATUSES[$package->status] ?? $package->status }}</div><div class="text-xs text-slate-500">{{ $package->test_start ? tgl($package->test_start, 'd/m/y') : '…' }} – {{ $package->test_end ? tgl($package->test_end, 'd/m/y') : '…' }}</div></div>
</div>
@if ($package->description)<div class="card card-body text-sm"><div class="label">Deskripsi</div>{{ $package->description }}</div>@endif
<div class="grid lg:grid-cols-2 gap-5">
    <div class="card overflow-x-auto">
        <div class="card-body pb-0"><div class="card-title">Isi paket</div></div>
        <table class="table">
            <thead><tr><th>Barang</th><th class="num">Qty</th><th class="num">Nilai normal</th><th>Pemilik</th></tr></thead>
            @forelse ($package->items as $it)
                <tr><td>{{ $it->label }}</td><td class="num">{{ $it->quantity }}</td>
                    <td class="num">{{ num(($it->unit ? (float) $it->unit->price_24h : (float) $it->item_value) * $it->quantity) }}</td>
                    <td class="text-xs">@if ($it->unit?->owner_type === 'investor')Investor {{ $it->unit->investorShare() }}%@elseif ($it->unit)Omah Visual@else – @endif</td></tr>
            @empty <tr><td colspan="4" class="text-slate-500">Isi paket belum diisi.</td></tr> @endforelse
        </table>
    </div>
    <div class="card">
        <div class="card-body pb-0"><div class="card-title">Catatan uji (ditawarkan vs diambil)</div></div>
        <form method="POST" action="{{ route('marketing.packages.logs.store', $package) }}" class="card-body grid grid-cols-2 md:grid-cols-5 gap-2 items-end">
            @csrf
            <div><label class="label">Tanggal</label><input type="date" name="date" value="{{ old('date', now()->toDateString()) }}" class="input" required></div>
            <div><label class="label">Ditawarkan</label><input type="number" name="offered" min="0" value="{{ old('offered') }}" class="input text-right" required></div>
            <div><label class="label">Diambil</label><input type="number" name="taken" min="0" value="{{ old('taken') }}" class="input text-right" required></div>
            <div><label class="label">Catatan</label><input name="note" value="{{ old('note') }}" class="input"></div>
            <div><button class="btn-primary">Tambah</button></div>
        </form>
        <table class="table">
            <thead><tr><th>Tanggal</th><th class="num">Ditawarkan</th><th class="num">Diambil</th><th>Catatan</th><th></th></tr></thead>
            @forelse ($package->logs as $l)
                <tr><td>{{ tgl($l->date, 'd/m/y') }}</td><td class="num">{{ $l->offered }}</td><td class="num">{{ $l->taken }}</td><td class="text-xs">{{ $l->note }}</td>
                    <td><form method="POST" action="{{ route('marketing.packages.logs.destroy', $l) }}" onsubmit="return confirm('Hapus catatan?')">@csrf @method('DELETE')<button class="text-xs underline">Hapus</button></form></td></tr>
            @empty <tr><td colspan="5" class="text-slate-500">Belum ada catatan uji.</td></tr> @endforelse
        </table>
    </div>
</div>
@endsection
