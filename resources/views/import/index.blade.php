@extends('layouts.app')
@section('content')
<div class="grid grid-cols-3 gap-4">
    <div class="card card-body"><div class="text-xs text-slate-500">Aset</div><div class="text-xl font-semibold">{{ $counts['aset'] }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Unit rental</div><div class="text-xl font-semibold">{{ $counts['unit'] }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Customer</div><div class="text-xl font-semibold">{{ $counts['customer'] }}</div></div>
</div>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <form method="POST" action="{{ route('import.workbook') }}" enctype="multipart/form-data" class="card card-body space-y-3">
        @csrf
        <div class="card-title mb-0">1. Spreadsheet "Omah Visual Pembukuan"</div>
        <p class="text-sm text-slate-600">Di Google Sheets: <i>File → Download → Microsoft Excel (.xlsx)</i>. Yang diimpor: sheet <b>Aset Omah Visual</b>, <b>Aset Rental Omah Visual</b>, dan <b>Inventory Rental</b>.</p>
        <div><label class="label">File .xlsx</label><input type="file" name="file" accept=".xlsx" class="input" required></div>
        <div><label class="label">Tanggal mulai ERP</label><input type="date" name="cutover" value="2026-12-01" class="input"></div>
        <p class="text-xs text-slate-500">Aset yang dibeli sebelum tanggal ini masuk sebagai saldo awal (akumulasi penyusutan dihitung ulang). Aset yang dibeli setelahnya dibuatkan jurnal pembelian.</p>
        <button class="btn-primary">Impor</button>
    </form>
    <form method="POST" action="{{ route('import.customers') }}" enctype="multipart/form-data" class="card card-body space-y-3">
        @csrf
        <div class="card-title mb-0">2. Data customer (KASIR 1)</div>
        <p class="text-sm text-slate-600">Buka spreadsheet KASIR 1 → sheet <b>DATA CUSTOMER</b> → <i>File → Download → CSV</i>. Kolom dikenali otomatis: Nama, No. Telp/WA, NIK/KTP, Instagram, Alamat, Kategori.</p>
        <div><label class="label">File .csv</label><input type="file" name="file" accept=".csv,.txt" class="input" required></div>
        <p class="text-xs text-slate-500">Customer dengan nomor telepon yang sama akan diperbarui, tidak dobel.</p>
        <button class="btn-primary">Impor Customer</button>
    </form>
</div>
<div class="card card-body text-sm text-slate-600">
    <b>Langkah setelah impor:</b> lengkapi nama investor di menu Investor → isi Saldo Awal (saldo riil kas & bank) → posting penyusutan bulan berjalan.
</div>
@endsection
