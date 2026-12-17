@extends('layouts.public', ['title' => 'Aktivasi akun'])
@section('content')
<form method="POST" action="{{ request()->fullUrl() }}" class="card card-body space-y-4 max-w-sm mx-auto">
    @csrf
    <h1 class="text-xl font-semibold tracking-tight">Buat password akun</h1>
    <p class="text-sm text-slate-600">Halo {{ $customer->name }}, buat password untuk masuk ke akun member dengan nomor WhatsApp Anda.</p>
    <div><label class="label">Password baru (min. 8 karakter)</label><input type="password" name="password" class="input" required autofocus></div>
    <div><label class="label">Ulangi password</label><input type="password" name="password_confirmation" class="input" required></div>
    <button class="btn-primary w-full">Simpan password</button>
</form>
@endsection
