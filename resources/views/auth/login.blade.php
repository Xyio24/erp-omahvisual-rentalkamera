<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · Omah Visual Kamera ERP</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-canvas flex items-center justify-center p-4">
<form method="POST" action="/login" class="card w-full max-w-sm space-y-4 p-8">
    @csrf
    <div class="text-center">
        <div class="text-2xl font-semibold tracking-tight">Omah Visual Kamera ERP</div>
        <div class="text-sm text-slate-500 mt-1">Pembukuan, aset & rental</div>
    </div>
    @include('partials.flash')
    <div><label class="label">Email</label><input name="email" type="email" value="{{ old('email') }}" class="input" required autofocus></div>
    <div><label class="label">Password</label><input name="password" type="password" class="input" required></div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember"> Ingat saya</label>
    <button class="btn-primary w-full">Masuk</button>
</form>
</body>
</html>
