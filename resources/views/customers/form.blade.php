@extends('layouts.app')
@section('content')
<form method="POST" action="{{ $customer->exists ? route('customers.update', $customer) : route('customers.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-2 gap-4 max-w-3xl">
    @csrf @if ($customer->exists) @method('PUT') @endif
    <div><label class="label">Nama</label><input name="name" value="{{ old('name', $customer->name) }}" class="input" required></div>
    <div><label class="label">No. Telepon / WA</label><input name="phone" value="{{ old('phone', $customer->phone) }}" class="input" required></div>
    <div><label class="label">NIK / No. Identitas</label><input name="id_number" value="{{ old('id_number', $customer->id_number) }}" class="input"></div>
    <div><label class="label">Instagram</label><input name="instagram" value="{{ old('instagram', $customer->instagram) }}" class="input"></div>
    <div><label class="label">Kategori</label><select name="segment" class="input"><option value="">-</option>@foreach (\App\Models\Customer::SEGMENTS as $k => $v)<option value="{{ $k }}" @selected(old('segment', $customer->segment) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="flex items-end gap-4">
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_member" value="1" @checked(old('is_member', $customer->is_member))> Member</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_blacklisted" value="1" @checked(old('is_blacklisted', $customer->is_blacklisted))> Blacklist</label>
    </div>
    <div><label class="label">Tanggal lahir <span class="text-slate-400">(untuk pengingat ulang tahun)</span></label><input type="date" name="birth_date" value="{{ old('birth_date', $customer->birth_date?->toDateString()) }}" class="input"></div>
    <div><label class="label">Tahu Omah Visual dari</label><select name="source" class="input"><option value="">-</option>@foreach (\App\Models\Customer::SOURCES as $k => $v)<option value="{{ $k }}" @selected(old('source', $customer->source) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Dari kampanye <span class="text-slate-400">(opsional)</span></label><select name="campaign_id" class="input"><option value="">-</option>@foreach ($campaigns as $cp)<option value="{{ $cp->id }}" @selected(old('campaign_id', $customer->campaign_id) == $cp->id)>{{ $cp->name }}</option>@endforeach</select></div>
    <div><label class="label">Tag <span class="text-slate-400">(pisahkan koma, mis. videografer, wedding)</span></label><input name="tags" value="{{ old('tags', $customer->tags) }}" class="input"></div>
    <div class="md:col-span-2"><label class="label">Alamat</label><textarea name="address" class="input" rows="2">{{ old('address', $customer->address) }}</textarea></div>
    <div class="md:col-span-2"><label class="label">Catatan</label><textarea name="notes" class="input" rows="2">{{ old('notes', $customer->notes) }}</textarea></div>
    <div><button class="btn-primary">Simpan</button></div>
</form>
@endsection
