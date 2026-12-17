@extends('layouts.app')
@php
    $rows = old('items', $package->items->map(fn ($i) => ['rental_unit_id' => $i->rental_unit_id, 'item_name' => $i->item_name, 'item_value' => (float) $i->item_value, 'quantity' => $i->quantity])->all());
    $rows = array_values($rows);
    $want = max(4, count($rows) + 2);
    while (count($rows) < $want) { $rows[] = ['rental_unit_id' => null, 'item_name' => null, 'item_value' => null, 'quantity' => 1]; }
@endphp
@section('content')
<form method="POST" action="{{ $package->exists ? route('marketing.packages.update', $package) : route('marketing.packages.store') }}" class="space-y-5">
    @csrf @if ($package->exists) @method('PUT') @endif
    <div class="card card-body grid grid-cols-1 md:grid-cols-4 gap-4">
        <div class="md:col-span-2"><label class="label">Nama paket</label><input name="name" value="{{ old('name', $package->name) }}" class="input" required placeholder="Paket Wisuda"></div>
        <div><label class="label">Kebutuhan</label><input name="purpose" value="{{ old('purpose', $package->purpose) }}" class="input" placeholder="wisuda / vlog / podcast"></div>
        <div><label class="label">Status</label><select name="status" class="input">@foreach (\App\Models\RentalPackage::STATUSES as $k => $v)<option value="{{ $k }}" @selected(old('status', $package->status) === $k)>{{ $v }}</option>@endforeach</select></div>
        <div><label class="label">Harga paket / 24 jam (Rp)</label><input type="number" name="price_24h" min="0" value="{{ old('price_24h', $package->price_24h !== null ? (float) $package->price_24h : '') }}" class="input text-right" required></div>
        <div><label class="label">Biaya habis pakai / sewa (Rp)</label><input type="number" name="consumable_cost" min="0" value="{{ old('consumable_cost', (float) $package->consumable_cost) }}" class="input text-right"></div>
        <div><label class="label">Fee pembayaran (%)</label><input type="number" step="0.01" name="payment_fee_percent" min="0" max="100" value="{{ old('payment_fee_percent', (float) $package->payment_fee_percent) }}" class="input text-right"></div>
        <div></div>
        <div><label class="label">Uji mulai</label><input type="date" name="test_start" value="{{ old('test_start', $package->test_start?->toDateString()) }}" class="input"></div>
        <div><label class="label">Uji sampai</label><input type="date" name="test_end" value="{{ old('test_end', $package->test_end?->toDateString()) }}" class="input"></div>
        <div class="md:col-span-4"><label class="label">Deskripsi untuk pelanggan</label><textarea name="description" rows="2" class="input">{{ old('description', $package->description) }}</textarea></div>
    </div>
    <div class="card overflow-x-auto">
        <div class="card-body pb-0"><div class="card-title">Isi paket</div><div class="text-xs text-slate-500">Pilih unit dari daftar (harga normal & bagi hasil investor ikut terhitung), atau tulis barang lain beserta nilai normalnya per 24 jam.</div></div>
        <table class="table" id="items">
            <thead><tr><th>Unit rental</th><th>atau barang lain</th><th class="num w-40">Nilai normal (Rp)</th><th class="num w-24">Qty</th></tr></thead>
            @foreach ($rows as $i => $row)
                <tr>
                    <td><select name="items[{{ $i }}][rental_unit_id]" class="input"><option value="">–</option>@foreach ($units as $u)<option value="{{ $u->id }}" @selected(($row['rental_unit_id'] ?? null) == $u->id)>{{ $u->label }} · {{ num($u->price_24h) }}</option>@endforeach</select></td>
                    <td><input name="items[{{ $i }}][item_name]" value="{{ $row['item_name'] ?? '' }}" class="input" placeholder="Reflektor, kartu memori…"></td>
                    <td><input type="number" min="0" name="items[{{ $i }}][item_value]" value="{{ $row['item_value'] ?? '' }}" class="input text-right"></td>
                    <td><input type="number" min="1" max="99" name="items[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? 1 }}" class="input text-right"></td>
                </tr>
            @endforeach
        </table>
    </div>
    <div class="card card-body"><label class="label">Catatan internal</label><textarea name="notes" rows="2" class="input">{{ old('notes', $package->notes) }}</textarea></div>
    <div class="flex gap-2"><button class="btn-primary">Simpan</button><a href="{{ $package->exists ? route('marketing.packages.show', $package) : route('marketing.packages.index') }}" class="btn-secondary">Batal</a></div>
</form>
@endsection
