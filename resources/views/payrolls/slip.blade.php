<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8"><title>Slip Gaji {{ $payroll->period->name }}</title>@vite(['resources/css/app.css'])
<style>@page { size: A5 landscape; margin: 10mm; } .slip { break-after: page; }</style></head>
<body class="bg-white text-sm" onload="window.print()">
@foreach ($payroll->items as $i)
    <div class="slip max-w-2xl mx-auto p-6">
        <div class="flex justify-between border-b pb-2 mb-3">
            <div><div class="font-bold">{{ strtoupper(config('erp.company.name')) }}</div><div class="text-xs">{{ config('erp.company.address') }}</div></div>
            <div class="text-right"><div class="font-semibold">SLIP GAJI</div><div>{{ $payroll->period->name }}</div></div>
        </div>
        <div class="mb-3">Nama: <b>{{ $i->employee->name }}</b> · {{ $i->employee->position }} · {{ \App\Models\Employee::TYPES[$i->employee->employment_type] }}</div>
        <table class="w-full">
            <tr><td>Gaji pokok</td><td class="text-right">{{ rupiah($i->base_salary) }}</td></tr>
            <tr><td>Tunjangan / insentif</td><td class="text-right">{{ rupiah($i->allowance) }}</td></tr>
            <tr><td>Bonus / lembur / THR</td><td class="text-right">{{ rupiah($i->bonus) }}</td></tr>
            <tr class="border-t font-medium"><td>Total pendapatan</td><td class="text-right">{{ rupiah($i->gross()) }}</td></tr>
            <tr><td>Potongan kasbon</td><td class="text-right">- {{ rupiah($i->advance_deduction) }}</td></tr>
            <tr><td>Potongan lain</td><td class="text-right">- {{ rupiah($i->other_deduction) }}</td></tr>
            <tr class="border-t font-bold"><td>DITERIMA</td><td class="text-right">{{ rupiah($i->net()) }}</td></tr>
        </table>
        @if ($i->notes)<div class="text-xs mt-2">Catatan: {{ $i->notes }}</div>@endif
        <div class="grid grid-cols-2 text-center text-xs mt-8"><div>Penerima<br><br><br>( {{ $i->employee->name }} )</div><div>Omah Visual<br><br><br>( ........................ )</div></div>
    </div>
@endforeach
</body>
</html>
