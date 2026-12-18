<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} · {{ config('erp.company.name') }} ERP</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-canvas text-ink antialiased">
@php
    $u = auth()->user();
    $nav = [
        ['Utama', [
            ['Dashboard', 'dashboard', 'dashboard', null],
            ['Monitoring Tim', 'team-kpi.index', 'team-kpi.*', ['super_admin']],
        ]],
        ['Rental & Kasir', [
            ['Invoice Sewa', 'rentals.index', 'rentals.*', ['kasir', 'akuntan']],
            ['Log Prospek', 'leads.index', 'leads.*', ['kasir']],
            ['Serah-Terima Barang', 'handovers.index', 'handovers.*', ['gudang', 'pic']],
            ['Kalender Rental', 'rental-calendar', 'rental-calendar', ['kasir', 'akuntan']],
            ['Customer', 'customers.index', 'customers.*', ['kasir', 'akuntan', 'marketing']],
            ['Pengingat & Follow-up', 'reminders.index', 'reminders.*', ['kasir', 'akuntan', 'marketing']],
            ['Riwayat Komunikasi', 'communications.index', 'communications.*', ['kasir', 'akuntan', 'marketing']],
            ['Unit Rental', 'units.index', 'units.*', ['kasir', 'pic', 'akuntan']],
            ['Blokir Jadwal', 'unit-blocks.index', 'unit-blocks.*', ['kasir', 'pic', 'akuntan']],
            ['Servis Alat', 'unit-repairs.index', 'unit-repairs.*', ['pic', 'gudang', 'akuntan']],
            ['Stock Opname', 'stocktakes.index', 'stocktakes.*', ['pic', 'gudang', 'akuntan']],
        ]],
        ['Tim & Shift', [
            ['Absensi', 'attendance.index', 'attendance.index', null],
            ['Rekap Absensi', 'attendance.recap', 'attendance.recap', ['super_admin', 'akuntan']],
            ['Jadwal Shift', 'shifts.index', 'shifts.*', null],
            ['Serah Terima Shift', 'shift-handovers.index', 'shift-handovers.*', ['kasir', 'gudang']],
            ['Tugas & Checklist', 'staff-tasks.index', 'staff-tasks.*', null],
        ]],
        ['Online', [
            ['Booking Online', 'online-bookings.index', 'online-bookings.*', ['kasir']],
            ['Katalog Online', 'catalog-products.index', 'catalog-products.*', ['kasir', 'marketing']],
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
        ['Rencana 90 Hari', [
            ['Scorecard Mingguan', 'marketing.scorecard', 'marketing.scorecard*', ['marketing', 'akuntan', 'kasir', 'pic']],
            ['Rencana Kerja', 'marketing.plan', 'marketing.plan*', ['marketing', 'akuntan', 'kasir', 'pic']],
            ['Briefing Mingguan', 'marketing.briefings.index', 'marketing.briefings.*', ['marketing', 'akuntan', 'kasir', 'pic']],
            ['Paket Unggulan', 'marketing.packages.index', 'marketing.packages.*', ['marketing']],
            ['Benchmark Pesaing', 'marketing.competitors.index', 'marketing.competitors.*', ['marketing']],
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
            ['Piutang & Follow-up', 'receivables.index', 'receivables.index', ['kasir', 'akuntan']],
            ['Saldo Piutang Akhir Bulan', 'receivables.monthly', 'receivables.monthly', ['akuntan']],
            ['Tanggungan Customer', 'customer-obligations.index', 'customer-obligations.*', ['kasir', 'akuntan']],
            ['Mutasi Rekening', 'bank-statements.index', 'bank-statements.*', ['akuntan']],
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
            ['Kebijakan Transaksi', 'rental-policy.edit', 'rental-policy.*', ['owner']],
            ['Template Pesan WA', 'message-templates.edit', 'message-templates.*', ['owner']],
            ['Pengguna', 'users.index', 'users.*', ['owner']],
        ]],
    ];
@endphp
<div class="flex min-h-screen">
    <aside class="no-print w-60 shrink-0 bg-white/60 backdrop-blur-2xl border-r border-black/[0.06] flex flex-col sticky top-0 h-screen">
        <div class="px-5 pt-5 pb-3">
            <div class="text-ink text-[15px] font-semibold tracking-tight leading-tight">Omah Visual Kamera</div>
            <div class="text-xs text-slate-500">ERP Pembukuan & Rental</div>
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
        <div class="border-t border-black/[0.06] px-4 py-3 text-xs flex items-center gap-2.5">
            <div class="size-8 shrink-0 rounded-full bg-gradient-to-b from-slate-400 to-slate-500 text-white flex items-center justify-center text-[13px] font-semibold">{{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}</div>
            <div class="min-w-0 flex-1">
                <div class="text-ink font-medium truncate">{{ $u->name }}</div>
                <div class="text-slate-500 truncate">{{ $u->role_label }}</div>
            </div>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="text-brand-600 hover:underline">Keluar</button></form>
        </div>
    </aside>

    <main class="flex-1 min-w-0">
        <header class="no-print sticky top-0 z-30 bg-canvas/75 backdrop-blur-2xl border-b border-black/[0.06] px-8 py-3.5 flex items-center justify-between gap-4">
            <h1 class="text-[22px] font-semibold tracking-tight">{{ $title ?? '' }}</h1>
            <div class="flex items-center gap-2">@yield('actions')</div>
        </header>
        <div class="px-8 py-6 space-y-5">
            @include('partials.flash')
            @yield('content')
        </div>
    </main>
</div>
@stack('scripts')
</body>
</html>
