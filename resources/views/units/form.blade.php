@extends('layouts.app')
@section('content')
<form method="POST" action="{{ $unit->exists ? route('units.update', $unit) : route('units.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-3 gap-4">
    @csrf @if ($unit->exists) @method('PUT') @endif
    <div><label class="label">Kode Barang</label><input name="code" value="{{ old('code', $unit->code) }}" class="input"></div>
    <div class="md:col-span-2"><label class="label">Nama Unit</label><input name="name" value="{{ old('name', $unit->name) }}" class="input" required></div>
    <div><label class="label">Nama Global</label><input name="global_name" value="{{ old('global_name', $unit->global_name) }}" class="input"></div>
    <div><label class="label">Kelompok (Jenis Alat)</label><input name="group_name" list="groups" value="{{ old('group_name', $unit->group_name) }}" class="input"><datalist id="groups">@foreach ($groups as $g)<option value="{{ $g }}">@endforeach</datalist></div>
    <div><label class="label">Tipe</label><select name="equipment_type_id" class="input"><option value="">-</option>@foreach ($types as $t)<option value="{{ $t->id }}" @selected(old('equipment_type_id', $unit->equipment_type_id) == $t->id)>{{ $t->name }}</option>@endforeach</select></div>
    <div><label class="label">Merek</label><select name="brand_id" class="input"><option value="">-</option>@foreach ($brands as $b)<option value="{{ $b->id }}" @selected(old('brand_id', $unit->brand_id) == $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <div><label class="label">Posisi (rak/almari)</label><input name="position" value="{{ old('position', $unit->position) }}" class="input"></div>
    <div><label class="label">Status</label><select name="status" class="input">@foreach (\App\Models\RentalUnit::STATUSES as $k => $v)<option value="{{ $k }}" @selected(old('status', $unit->status) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="md:col-span-3"><label class="label">Kelengkapan Unit</label><textarea name="completeness" class="input" rows="2">{{ old('completeness', $unit->completeness) }}</textarea></div>
    <div><label class="label">Harga 24 Jam</label><input type="number" name="price_24h" value="{{ old('price_24h', (float) $unit->price_24h) }}" class="input" required></div>
    <div><label class="label">Harga 12 Jam</label><input type="number" name="price_12h" value="{{ old('price_12h', $unit->price_12h ? (float) $unit->price_12h : '') }}" class="input"></div>
    <div><label class="label">Harga 6 Jam</label><input type="number" name="price_6h" value="{{ old('price_6h', $unit->price_6h ? (float) $unit->price_6h : '') }}" class="input"></div>
    <div><label class="label">Harga Member (24 Jam)</label><input type="number" name="price_member" value="{{ old('price_member', $unit->price_member ? (float) $unit->price_member : '') }}" class="input"></div>
    <div><label class="label">Terhubung ke Aset</label><select name="asset_id" class="input"><option value="">-</option>@foreach ($assets as $a)<option value="{{ $a->id }}" @selected(old('asset_id', $unit->asset_id) == $a->id)>{{ $a->name }}</option>@endforeach</select></div>
    <div><label class="label">Pemilik</label><select name="owner_type" class="input"><option value="omah_visual" @selected(old('owner_type', $unit->owner_type) === 'omah_visual')>Omah Visual</option><option value="investor" @selected(old('owner_type', $unit->owner_type) === 'investor')>Investor</option></select></div>
    <div><label class="label">Investor</label><select name="investor_id" class="input"><option value="">-</option>@foreach ($investors as $i)<option value="{{ $i->id }}" @selected(old('investor_id', $unit->investor_id) == $i->id)>{{ $i->name }} ({{ (float) $i->share_percent }}%)</option>@endforeach</select></div>
    <div><label class="label">% Bagi hasil khusus unit ini</label><input type="number" step="0.01" name="investor_share_percent" value="{{ old('investor_share_percent', $unit->investor_share_percent) }}" class="input" placeholder="Kosongkan = ikut investor"></div>
    <div class="md:col-span-3"><label class="label">Catatan</label><textarea name="notes" class="input" rows="2">{{ old('notes', $unit->notes) }}</textarea></div>
    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $unit->is_active ?? true))> Aktif disewakan</label>
    <div class="md:col-span-3"><button class="btn-primary">Simpan</button></div>
</form>
@endsection
