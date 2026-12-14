<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} · {{ config('erp.company.name') }} ERP</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-100 text-ink antialiased">
@php
    $u = auth()->user();
    $nav = [
        ['Utama', [
            ['Dashboard', 'dashboard', 'dashboard', null],
        ]],
        ['Rental & Kasir', [
            ['Invoice Sewa', 'rentals.index', 'rentals.*', ['kasir', 'akuntan']],
            ['Kalender Rental', 'rental-calendar', 'rental-calendar', ['kasir', 'akuntan']],
            ['Customer', 'customers.index', 'customers.*', ['kasir', 'akuntan', 'marketing']],
            ['Pengingat & Follow-up', 'reminders.index', 'reminders.*', ['kasir', 'akuntan', 'marketing']],
            ['Unit Rental', 'units.index', 'units.*', ['kasir', 'pic', 'akuntan']],
        ]],
        ['Marketing', [
            ['Dashboard Marketing', 'marketing.dashboard', 'marketing.dashboard', ['marketing']],
            ['CRM Customer', 'marketing.crm', 'marketing.crm', ['marketing']],
            ['Program Loyalitas', 'marketing.loyalty.index', 'marketing.loyalty.*', ['marketing']],
            ['Hampers & Reward', 'marketing.hampers.index', 'marketing.hampers.*', ['marketing']],
            ['Kalender Konten', 'marketing.contents.index', 'marketing.contents.*', ['marketing']],
            ['Kampanye & ROI', 'marketing.campaigns.index', 'marketing.campaigns.*', ['marketing']],
            ['Kode Promo', 'marketing.promos.index', 'marketing.promos.*', ['marketing']],
            ['Biaya Marketing', 'marketing.costs.index', 'marketing.costs.*', ['marketing']],
        ]],
        ['Aset', [
            ['Daftar Aset', 'assets.index', 'assets.*', ['akuntan', 'pic']],
            ['Penyusutan', 'depreciation.index', 'depreciation.*', ['akuntan']],
        ]],
        ['Area GA', [
            ['Pengajuan GA', 'ga-requests.index', 'ga-requests.*', null],
            ['CCTV', 'cctv.index', 'cctv.*', ['ga']],
            ['Kendaraan', 'vehicles.index', 'vehicles.*', ['ga']],
        ]],
        ['Keuangan', [
            ['Pengeluaran', 'expenses.index', 'expenses.*', ['akuntan']],
            ['Penggajian', 'payrolls.index', 'payrolls.*', ['akuntan']],
            ['Karyawan', 'employees.index', 'employees.*', ['akuntan']],
        ]],
        ['Akuntansi', [
            ['Jurnal Umum', 'journals.index', 'journals.*', ['akuntan']],
            ['Buku Besar', 'reports.ledger', 'reports.ledger', ['akuntan']],
            ['Neraca Saldo', 'reports.trial', 'reports.trial', ['akuntan']],
            ['Laba Rugi', 'reports.income', 'reports.income', ['akuntan']],
            ['Neraca', 'reports.balance', 'reports.balance', ['akuntan']],
            ['Laporan Rental', 'reports.rental', 'reports.rental', ['akuntan']],
            ['Investor', 'investors.index', 'investors.*', ['akuntan']],
        ]],
        ['Pengaturan', [
            ['Periode & Tutup Buku', 'periods.index', 'periods.*', ['akuntan']],
            ['Saldo Awal', 'opening.edit', 'opening.*', ['akuntan']],
            ['Daftar Akun', 'accounts.index', 'accounts.*', ['akuntan']],
            ['Data Master', 'master.index', 'master.*', ['akuntan']],
            ['Impor Data', 'import.index', 'import.*', ['akuntan']],
            ['Pengguna', 'users.index', 'users.*', ['owner']],
        ]],
    ];
@endphp
<div class="flex min-h-screen">
    <aside class="no-print w-60 shrink-0 bg-black text-slate-200 flex flex-col sticky top-0 h-screen">
        <div class="px-5 py-4 border-b border-white/10">
            <div class="text-white font-bold leading-tight">Omah Visual Kamera</div>
            <div class="text-xs text-slate-400">ERP Pembukuan & Rental</div>
        </div>
        <nav class="flex-1 overflow-y-auto px-2 pb-4">
            @foreach ($nav as [$head, $items])
                @php $items = array_filter($items, fn ($i) => $i[3] === null || $u->hasRole(...$i[3])); @endphp
                @if ($items)
                    <div class="nav-head">{{ $head }}</div>
                    @foreach ($items as [$label, $route, $pattern])
                        <a href="{{ route($route) }}" class="nav-link {{ request()->routeIs($pattern) ? 'active' : '' }}">{{ $label }}</a>
                    @endforeach
                @endif
            @endforeach
        </nav>
        <div class="border-t border-white/10 px-4 py-3 text-xs">
            <div class="text-white font-medium">{{ $u->name }}</div>
            <div class="text-slate-400 mb-2">{{ $u->role_label }}</div>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="text-slate-300 hover:text-white underline">Keluar</button></form>
        </div>
    </aside>

    <main class="flex-1 min-w-0">
        <header class="no-print bg-white border-b border-slate-200 px-6 py-3 flex items-center justify-between gap-4">
            <h1 class="text-lg font-semibold">{{ $title ?? '' }}</h1>
            <div class="flex items-center gap-2">@yield('actions')</div>
        </header>
        <div class="p-6 space-y-4">
            @include('partials.flash')
            @yield('content')
        </div>
    </main>
</div>
@stack('scripts')
</body>
</html>
