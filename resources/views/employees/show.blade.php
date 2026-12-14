@extends('layouts.app')
@section('actions')<a href="{{ route('employees.edit', $employee) }}" class="btn-secondary">Ubah</a>@endsection
@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 space-y-4">
        <div class="card card-body grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
            <div><div class="label">Jabatan</div>{{ $employee->position ?: '-' }}</div>
            <div><div class="label">Status</div>{{ \App\Models\Employee::TYPES[$employee->employment_type] }}</div>
            <div><div class="label">Gaji pokok</div>{{ rupiah($employee->base_salary) }}</div>
            <div><div class="label">Tunjangan</div>{{ rupiah($employee->allowance) }}</div>
            <div><div class="label">Telepon</div>{{ $employee->phone ?: '-' }}</div>
            <div><div class="label">Rekening</div>{{ $employee->bank_account ?: '-' }}</div>
            <div><div class="label">Masuk</div>{{ tgl($employee->join_date) }}</div>
            <div><div class="label">Sisa kasbon</div><b class="{{ $outstanding > 0 ? 'text-rose-600' : '' }}">{{ rupiah($outstanding) }}</b></div>
        </div>
        <div class="card overflow-x-auto"><div class="card-body pb-2 card-title">Kasbon</div>
            <table class="table"><thead><tr><th>Tanggal</th><th>Dari</th><th>Catatan</th><th class="num">Nominal</th><th></th></tr></thead>
                @forelse ($employee->advances->sortByDesc('date') as $a)
                    <tr><td>{{ tgl($a->date, 'd/m/Y') }}</td><td>{{ $a->account->name }}</td><td>{{ $a->notes }}</td><td class="num">{{ rupiah($a->amount, false) }}</td>
                        <td><form method="POST" action="{{ route('employees.advances.destroy', $a) }}" onsubmit="return confirm('Hapus kasbon ini?')">@csrf @method('DELETE')<button class="text-xs text-rose-600">Hapus</button></form></td></tr>
                @empty <tr><td colspan="5" class="text-slate-500">Belum ada kasbon.</td></tr> @endforelse
            </table></div>
        <div class="card overflow-x-auto"><div class="card-body pb-2 card-title">Riwayat gaji</div>
            <table class="table"><thead><tr><th>Periode</th><th class="num">Bruto</th><th class="num">Potongan</th><th class="num">Diterima</th><th>Status</th></tr></thead>
                @forelse ($employee->payrollItems->sortByDesc(fn ($i) => $i->payroll->period->start_date) as $i)
                    <tr><td><a class="text-brand-600" href="{{ route('payrolls.show', $i->payroll) }}">{{ $i->payroll->period->name }}</a></td><td class="num">{{ rupiah($i->gross(), false) }}</td>
                        <td class="num">{{ num($i->advance_deduction + $i->other_deduction) }}</td><td class="num">{{ rupiah($i->net(), false) }}</td><td>{{ \App\Models\Payroll::STATUSES[$i->payroll->status] }}</td></tr>
                @empty <tr><td colspan="5" class="text-slate-500">Belum ada.</td></tr> @endforelse
            </table></div>
    </div>
    <form method="POST" action="{{ route('employees.advances.store', $employee) }}" class="card card-body space-y-3 self-start">
        @csrf
        <div class="card-title mb-0">Catat kasbon</div>
        <div><label class="label">Tanggal</label><input type="date" name="date" value="{{ now()->toDateString() }}" class="input"></div>
        <div><label class="label">Nominal</label><input type="number" name="amount" min="1" class="input" required></div>
        <div><label class="label">Diambil dari</label><select name="account_id" class="input">@foreach ($cashAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
        <div><label class="label">Catatan</label><input name="notes" class="input"></div>
        <button class="btn-primary w-full">Simpan Kasbon</button>
        <p class="text-xs text-slate-500">Kasbon otomatis diusulkan sebagai potongan di draft gaji berikutnya.</p>
    </form>
</div>
@endsection
