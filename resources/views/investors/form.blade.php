@extends('layouts.app')
@section('content')
<form method="POST" action="{{ $investor->exists ? route('investors.update', $investor) : route('investors.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-2 gap-4 max-w-2xl">
    @csrf @if ($investor->exists) @method('PUT') @endif
    <div><label class="label">Nama</label><input name="name" value="{{ old('name', $investor->name) }}" class="input" required></div>
    <div><label class="label">Telepon</label><input name="phone" value="{{ old('phone', $investor->phone) }}" class="input"></div>
    <div><label class="label">% Bagi hasil (dari pendapatan sewa unit)</label><input type="number" step="0.01" name="share_percent" value="{{ old('share_percent', (float) $investor->share_percent) }}" class="input" required></div>
    <div><label class="label">Rekening</label><input name="bank_account" value="{{ old('bank_account', $investor->bank_account) }}" class="input"></div>
    <div class="md:col-span-2"><label class="label">Catatan</label><textarea name="notes" class="input" rows="2">{{ old('notes', $investor->notes) }}</textarea></div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $investor->is_active))> Aktif</label>
    <div class="md:col-span-2"><button class="btn-primary">Simpan</button></div>
</form>
@endsection
