@php
    $member = auth('customer')->user();
    $cartCount = app(\App\Services\CatalogCart::class)->count();
    $adminWa = app(\App\Services\RentalPolicy::class)->whatsapp();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Katalog' }} · {{ config('erp.company.name') }}</title>
    <meta name="description" content="Sewa kamera, lensa, dan perlengkapan foto/video di {{ config('erp.company.name') }}.">
    @vite(['resources/css/app.css'])
</head>
<body class="bg-canvas text-ink antialiased min-h-screen flex flex-col">
<header class="bg-white/80 backdrop-blur border-b border-black/[0.06] sticky top-0 z-10">
    <div class="max-w-6xl mx-auto px-4 h-14 flex items-center gap-4">
        <a href="{{ route('catalog.index') }}" class="font-semibold tracking-tight">{{ config('erp.company.name') }}</a>
        <nav class="ml-auto flex items-center gap-4 text-sm">
            <a href="{{ route('catalog.index') }}" class="{{ request()->routeIs('catalog.*') ? 'text-brand-600' : '' }}">Katalog</a>
            <a href="{{ route('cart.show') }}" class="{{ request()->routeIs('cart.*') ? 'text-brand-600' : '' }}">Keranjang @if ($cartCount)<span class="badge-blue">{{ $cartCount }}</span>@endif</a>
            @if ($member)
                <a href="{{ route('member.account') }}" class="{{ request()->routeIs('member.*') ? 'text-brand-600' : '' }}">Akun saya</a>
            @else
                <a href="{{ route('member.login') }}" class="btn-primary btn-sm">Masuk</a>
            @endif
        </nav>
    </div>
</header>
<main class="max-w-6xl w-full mx-auto px-4 py-6 space-y-4 flex-1">
    @include('partials.flash')
    @yield('content')
</main>
<footer class="border-t border-black/[0.06] bg-white">
    <div class="max-w-6xl mx-auto px-4 py-5 text-xs text-slate-500 flex flex-wrap gap-x-6 gap-y-1">
        <span>{{ config('erp.company.name') }} · {{ config('erp.company.address') }}</span>
        @if ($adminWa)<a class="text-brand-600" href="{{ wa_link($adminWa, 'Halo admin Omah Visual, saya mau tanya soal sewa alat.') }}" target="_blank" rel="noopener">Hubungi admin via WhatsApp</a>@endif
    </div>
</footer>
</body>
</html>
