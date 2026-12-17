@extends('layouts.public', ['title' => 'Daftar'])
@section('content')
<form method="POST" action="{{ route('member.register') }}" class="card card-body space-y-4 max-w-sm mx-auto">
    @csrf
    <h1 class="text-xl font-semibold tracking-tight">Daftar akun member</h1>
    <div><label class="label">Nama lengkap (sesuai KTP)</label><input name="name" value="{{ old('name') }}" class="input" required></div>
    <div><label class="label">Nomor WhatsApp aktif</label><input name="phone" value="{{ old('phone') }}" class="input" inputmode="tel" placeholder="08xxxxxxxxxx" required></div>
    <div><label class="label">Email (opsional)</label><input type="email" name="email" value="{{ old('email') }}" class="input"></div>
    <div><label class="label">Password (min. 8 karakter)</label><input type="password" name="password" class="input" required></div>
    <div><label class="label">Ulangi password</label><input type="password" name="password_confirmation" class="input" required></div>
    <button class="btn-primary w-full">Daftar</button>
    <p class="text-sm text-slate-500">Sudah punya akun? <a class="text-brand-600" href="{{ route('member.login') }}">Masuk</a></p>
</form>
@endsection
