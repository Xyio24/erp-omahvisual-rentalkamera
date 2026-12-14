@extends('layouts.app')
@section('content')
<form method="POST" action="{{ $asset->exists ? route('assets.update', $asset) : route('assets.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-3 gap-4">
    @csrf @if ($asset->exists) @method('PUT') @endif
    <div><label class="label">Tanggal Pembelian</label><input type="date" name="purchase_date" value="{{ old('purchase_date', $asset->purchase_date?->toDateString()) }}" class="input" required></div>
    <div><label class="label">No. Inventaris</label><input name="code" value="{{ old('code', $asset->code) }}" class="input"></div>
    <div><label class="label">Kategori</label><select name="asset_category_id" class="input" required>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(old('asset_category_id', $asset->asset_category_id) == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="md:col-span-2"><label class="label">Nama Barang</label><input name="name" value="{{ old('name', $asset->name) }}" class="input" required></div>
    <div><label class="label">Keterangan</label><select name="acquisition_note" class="input"><option value="">-</option><option value="baru" @selected(old('acquisition_note', $asset->acquisition_note) === 'baru')>Baru</option><option value="bekas" @selected(old('acquisition_note', $asset->acquisition_note) === 'bekas')>Bekas</option></select></div>
    <div><label class="label">Merek</label><select name="brand_id" class="input"><option value="">-</option>@foreach ($brands as $b)<option value="{{ $b->id }}" @selected(old('brand_id', $asset->brand_id) == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <div><label class="label">Jenis Alat</label><select name="equipment_type_id" class="input"><option value="">-</option>@foreach ($types as $t)<option value="{{ $t->id }}" @selected(old('equipment_type_id', $asset->equipment_type_id) == $t->id)>{{ $t->name }}</option>@endforeach</select></div>
    <div><label class="label">No. Seri</label><input name="serial_number" value="{{ old('serial_number', $asset->serial_number) }}" class="input"></div>
    <div class="md:col-span-3"><label class="label">Kelengkapan</label><input name="completeness" value="{{ old('completeness', $asset->completeness) }}" class="input"></div>
    <div><label class="label">Jumlah</label><input type="number" name="quantity" min="1" value="{{ old('quantity', $asset->quantity) }}" class="input" required></div>
    <div><label class="label">Harga per Unit</label><input type="number" name="unit_price" min="0" value="{{ old('unit_price', (float) $asset->unit_price) }}" class="input" required></div>
    <div><label class="label">Dibayar dari</label><select name="payment_account_id" class="input" required>@foreach ($cashAccounts as $a)<option value="{{ $a->id }}" @selected(old('payment_account_id', $asset->payment_account_id) == $a->id)>{{ $a->label }}</option>@endforeach</select></div>
    <label class="flex items-center gap-2 text-sm md:pt-6"><input type="hidden" name="is_depreciable" value="0"><input type="checkbox" name="is_depreciable" value="1" @checked(old('is_depreciable', $asset->is_depreciable))> Disusutkan (Aset Penyusutan)</label>
    <div><label class="label">Nilai Sisa (residu)</label><input type="number" name="residual_value" min="0" value="{{ old('residual_value', (float) $asset->residual_value) }}" class="input"></div>
    <div><label class="label">Umur Ekonomis (bulan)</label><input type="number" name="useful_life_months" min="1" value="{{ old('useful_life_months', $asset->useful_life_months) }}" class="input"></div>
    <div><label class="label">Kondisi</label><select name="condition" class="input">@foreach (\App\Models\Asset::CONDITIONS as $k => $v)<option value="{{ $k }}" @selected(old('condition', $asset->condition) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Pemilik</label><select name="owner_type" class="input"><option value="omah_visual">Omah Visual</option><option value="investor" @selected(old('owner_type', $asset->owner_type) === 'investor')>Investor</option></select></div>
    <div><label class="label">Investor</label><select name="investor_id" class="input"><option value="">-</option>@foreach ($investors as $i)<option value="{{ $i->id }}" @selected(old('investor_id', $asset->investor_id) == $i->id)>{{ $i->name }}</option>@endforeach</select></div>
    <div class="md:col-span-3"><label class="label">Catatan</label><textarea name="notes" class="input" rows="2">{{ old('notes', $asset->notes) }}</textarea></div>
    @unless ($asset->exists)
        <label class="flex items-center gap-2 text-sm md:col-span-3"><input type="hidden" name="post_journal" value="0"><input type="checkbox" name="post_journal" value="1" checked> Buat jurnal pembelian otomatis (Dr Aset, Kr Kas/Bank)</label>
    @endunless
    <div class="md:col-span-3 text-xs text-slate-500">Penyusutan garis lurus: (harga perolehan − nilai sisa) ÷ umur, dibulatkan ke Rp10.000, dimulai bulan setelah pembelian.</div>
    <div><button class="btn-primary">Simpan</button></div>
</form>
@endsection
