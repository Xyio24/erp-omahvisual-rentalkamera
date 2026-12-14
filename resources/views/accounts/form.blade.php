@extends('layouts.app')
@section('content')
<form method="POST" action="{{ $account->exists ? route('accounts.update', $account) : route('accounts.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-3 gap-4 max-w-3xl">
    @csrf @if ($account->exists) @method('PUT') @endif
    <div><label class="label">Kode</label><input name="code" value="{{ old('code', $account->code) }}" class="input" required></div>
    <div class="md:col-span-2"><label class="label">Nama</label><input name="name" value="{{ old('name', $account->name) }}" class="input" required></div>
    <div><label class="label">Tipe</label><select name="type" class="input">@foreach (\App\Models\Account::TYPES as $k => $v)<option value="{{ $k }}" @selected(old('type', $account->type) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Kelompok</label><select name="group" class="input">@foreach (\App\Models\Account::GROUPS as $g)<option @selected(old('group', $account->group) === $g)>{{ $g }}</option>@endforeach</select></div>
    <div><label class="label">Saldo Normal</label><select name="normal_balance" class="input"><option value="D" @selected(old('normal_balance', $account->normal_balance) === 'D')>Debet</option><option value="K" @selected(old('normal_balance', $account->normal_balance) === 'K')>Kredit</option></select></div>
    <div class="md:col-span-3"><label class="label">Keterangan</label><input name="description" value="{{ old('description', $account->description) }}" class="input"></div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_cash" value="1" @checked(old('is_cash', $account->is_cash))> Akun kas/bank (metode pembayaran)</label>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $account->is_active))> Aktif</label>
    <div class="md:col-span-3"><button class="btn-primary">Simpan</button></div>
</form>
@endsection
