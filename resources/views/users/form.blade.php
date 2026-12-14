@extends('layouts.app')
@section('content')
<form method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-2 gap-4 max-w-2xl">
    @csrf @if ($user->exists) @method('PUT') @endif
    <div><label class="label">Nama</label><input name="name" value="{{ old('name', $user->name) }}" class="input" required></div>
    <div><label class="label">Email</label><input type="email" name="email" value="{{ old('email', $user->email) }}" class="input" required></div>
    <div><label class="label">Peran</label><select name="role" class="input">@foreach (\App\Models\User::ROLES as $k => $v)<option value="{{ $k }}" @selected(old('role', $user->role) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Password {{ $user->exists ? '(kosongkan jika tidak diganti)' : '' }}</label><input type="password" name="password" class="input" {{ $user->exists ? '' : 'required' }}></div>
    @if ($user->exists)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active))> Aktif</label>@endif
    <div class="md:col-span-2"><button class="btn-primary">Simpan</button></div>
</form>
@endsection
