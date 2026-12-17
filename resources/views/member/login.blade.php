@extends('layouts.public', ['title' => 'Masuk'])
@section('content')
<form method="POST" action="{{ route('member.login') }}" class="card card-body space-y-4 max-w-sm mx-auto">
    @csrf
    <h1 class="text-xl font-semibold tracking-tight">Masuk akun member</h1>
    <div><label class="label">Nomor WhatsApp</label><input name="phone" value="{{ old('phone') }}" class="input" inputmode="tel" placeholder="08xxxxxxxxxx" required autofocus></div>
    <div><label class="label">Password</label><input type="password" name="password" class="input" required></div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" value="1"> Ingat saya</label>
    <button class="btn-primary w-full">Masuk</button>
    <p class="text-sm text-slate-500">Belum punya akun? <a class="text-brand-600" href="{{ route('member.register') }}">Daftar</a></p>
    <p class="text-xs text-slate-500">Lupa password atau pelanggan lama? Minta link aktivasi ke admin via WhatsApp.</p>
</form>
@endsection
