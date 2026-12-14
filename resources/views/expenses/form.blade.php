@extends('layouts.app')
@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
<form method="POST" enctype="multipart/form-data" action="{{ $expense->exists ? route('expenses.update', $expense) : route('expenses.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-2 gap-4 lg:col-span-2 self-start">
    @csrf @if ($expense->exists) @method('PUT') @endif
    <div><label class="label">Tanggal</label><input type="date" name="date" value="{{ old('date', $expense->date?->toDateString()) }}" class="input" required></div>
    <div><label class="label">Nominal</label><input type="number" name="amount" min="1" value="{{ old('amount', $expense->amount ? (float) $expense->amount : '') }}" class="input text-right" required autofocus></div>
    <div><label class="label">Jenis biaya</label>
        <select name="expense_account_id" class="input" required>
            <option value="">— pilih —</option>
            @foreach ($accounts->groupBy('group') as $g => $accs)<optgroup label="{{ $g }}">@foreach ($accs as $a)<option value="{{ $a->id }}" @selected(old('expense_account_id', $expense->expense_account_id) == $a->id)>{{ $a->name }}</option>@endforeach</optgroup>@endforeach
        </select></div>
    <div><label class="label">Dibayar dari</label>
        <select name="payment_account_id" class="input" required>@foreach ($cashAccounts as $a)<option value="{{ $a->id }}" @selected(old('payment_account_id', $expense->payment_account_id) == $a->id)>{{ $a->name }}</option>@endforeach</select></div>
    <div class="md:col-span-2"><label class="label">Keterangan</label><input name="description" value="{{ old('description', $expense->description) }}" class="input" required placeholder="mis. Token listrik Desember, galon 4 buah, bensin antar alat"></div>
    <div><label class="label">Toko / penerima (opsional)</label><input name="vendor" value="{{ old('vendor', $expense->vendor) }}" class="input"></div>
    <div><label class="label">Foto nota (opsional)</label><input type="file" name="receipt" accept="image/*" capture="environment" class="input">
        @if ($expense->receipt_path)<a href="{{ asset('storage/'.$expense->receipt_path) }}" target="_blank" class="text-xs text-brand-600">Nota saat ini</a>@endif</div>
    <div class="md:col-span-2 flex flex-wrap gap-2">
        <button class="btn-primary">Simpan</button>
        @unless ($expense->exists)<button name="again" value="1" class="btn-secondary">Simpan & input lagi</button>@endunless
        <a href="{{ route('expenses.index') }}" class="btn-secondary">Batal</a>
    </div>
    <p class="md:col-span-2 text-xs text-slate-500">Jurnal otomatis: Dr jenis biaya — Kr akun pembayaran. Penyusutan, gaji, dan bagi hasil investor dicatat otomatis di menunya masing-masing.</p>
</form>
<div class="card card-body self-start">
    <div class="card-title">Input terakhir</div>
    @forelse ($recent as $r)
        <div class="flex justify-between text-sm py-1 border-b border-slate-100"><span>{{ tgl($r->date, 'd/m') }} · {{ $r->description }}</span><span class="tabular-nums">{{ rupiah($r->amount, false) }}</span></div>
    @empty <div class="text-sm text-slate-500">Belum ada.</div> @endforelse
</div>
</div>
@endsection
