<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8"><title>Nota {{ $rental->number }}</title>
    @vite(['resources/css/app.css'])
    <style>@page { size: A5; margin: 10mm; }</style>
</head>
<body class="bg-white text-sm p-6 max-w-2xl mx-auto" onload="window.print()">
    <div class="flex justify-between border-b pb-3 mb-3">
        <div>
            <div class="text-lg font-bold">{{ strtoupper(config('erp.company.name')) }}</div>
            <div class="text-xs">{{ config('erp.company.tagline') }}</div>
            <div class="text-xs">{{ config('erp.company.address') }}</div>
        </div>
        <div class="text-right">
            <div class="font-semibold">NOTA SEWA</div>
            <div>{{ $rental->number }}</div>
            <div class="text-xs">{{ $rental->status_label }}</div>
        </div>
    </div>
    <div class="grid grid-cols-2 gap-2 mb-3 text-xs">
        <div>Nama: <b>{{ $rental->customer->name }}</b><br>Telp: {{ $rental->customer->phone }}<br>Jaminan: {{ $rental->guarantee ?: '-' }}</div>
        <div>Ambil: {{ $rental->pickup_at->format('d/m/Y H:i') }}<br>Kembali: {{ $rental->due_at->format('d/m/Y H:i') }}<br>CS: {{ $rental->user?->name }}</div>
    </div>
    <table class="w-full text-xs border-collapse">
        <thead><tr class="border-y"><th class="text-left py-1">Alat</th><th>Tarif</th><th class="text-right">Durasi</th><th class="text-right">Subtotal</th></tr></thead>
        @foreach ($rental->items as $i)
            <tr class="border-b"><td class="py-1">{{ $i->unit->name }}</td><td class="text-center">{{ \App\Models\RentalUnit::RATE_TYPES[$i->rate_type] }}</td><td class="text-right">{{ (float) $i->quantity }}x</td><td class="text-right">{{ rupiah($i->subtotal, false) }}</td></tr>
        @endforeach
        <tr><td colspan="3" class="text-right pt-2">Subtotal</td><td class="text-right pt-2">{{ rupiah($rental->subtotal, false) }}</td></tr>
        @if ($rental->discount > 0)<tr><td colspan="3" class="text-right">Diskon{{ $rental->promo ? " (promo ".$rental->promo->code.")" : "" }}</td><td class="text-right">-{{ rupiah($rental->discount, false) }}</td></tr>@endif
        @if ($rental->late_fee + $rental->damage_fee > 0)<tr><td colspan="3" class="text-right">Denda</td><td class="text-right">{{ rupiah($rental->late_fee + $rental->damage_fee, false) }}</td></tr>@endif
        <tr class="font-bold"><td colspan="3" class="text-right">TOTAL</td><td class="text-right">{{ rupiah($rental->total) }}</td></tr>
        <tr><td colspan="3" class="text-right">Dibayar</td><td class="text-right">{{ rupiah($rental->paid) }}</td></tr>
        <tr class="font-bold"><td colspan="3" class="text-right">Sisa</td><td class="text-right">{{ rupiah($rental->balance()) }}</td></tr>
    </table>
    @if ($terms)
        <div class="mt-4 text-[10px] leading-snug">
            <div class="font-semibold">Syarat & ketentuan</div>
            <ol class="list-decimal pl-4">@foreach ($terms as $term)<li>{{ $term }}</li>@endforeach</ol>
        </div>
    @endif
    <div class="grid grid-cols-2 text-center text-xs mt-10">
        <div>Penyewa<br><br><br>( {{ $rental->customer->name }} )</div>
        <div>Omah Visual<br><br><br>( {{ $rental->user?->name ?? '..............' }} )</div>
    </div>
    <p class="text-[10px] text-slate-500 mt-6">Penyewa bertanggung jawab penuh atas kerusakan/kehilangan alat selama masa sewa. Keterlambatan pengembalian dikenakan denda sesuai ketentuan.</p>
</body>
</html>
