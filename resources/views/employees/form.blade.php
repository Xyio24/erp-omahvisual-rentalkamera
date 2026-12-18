@extends('layouts.app')
@section('content')
<form method="POST" action="{{ $employee->exists ? route('employees.update', $employee) : route('employees.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-3 gap-4 max-w-4xl">
    @csrf @if ($employee->exists) @method('PUT') @endif
    <div><label class="label">Nama</label><input name="name" value="{{ old('name', $employee->name) }}" class="input" required></div>
    <div><label class="label">Jabatan</label><input name="position" value="{{ old('position', $employee->position) }}" class="input" placeholder="CS, PIC, Akuntan…"></div>
    <div><label class="label">Status</label><select name="employment_type" class="input">@foreach (\App\Models\Employee::TYPES as $k => $v)<option value="{{ $k }}" @selected(old('employment_type', $employee->employment_type) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Gaji pokok / bulan</label><input type="number" name="base_salary" min="0" value="{{ old('base_salary', (float) $employee->base_salary) }}" class="input" required></div>
    <div><label class="label">Tunjangan / insentif tetap</label><input type="number" name="allowance" min="0" value="{{ old('allowance', (float) $employee->allowance) }}" class="input"></div>
    <div><label class="label">Tanggal masuk</label><input type="date" name="join_date" value="{{ old('join_date', $employee->join_date?->toDateString()) }}" class="input"></div>
    <div><label class="label">Telepon</label><input name="phone" value="{{ old('phone', $employee->phone) }}" class="input"></div>
    <div><label class="label">Akun login (untuk absensi)</label><select name="user_id" class="input"><option value="">Belum ditautkan</option>@foreach ($users as $user)<option value="{{ $user->id }}" @selected(old('user_id', $employee->user_id) == $user->id)>{{ $user->name }} · {{ $user->role_label }}</option>@endforeach</select></div>
    <div><label class="label">Rekening</label><input name="bank_account" value="{{ old('bank_account', $employee->bank_account) }}" class="input"></div>
    <div class="md:col-span-3"><label class="label">Catatan</label><textarea name="notes" class="input" rows="2">{{ old('notes', $employee->notes) }}</textarea></div>
    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $employee->is_active))> Aktif</label>
    <div class="md:col-span-3"><button class="btn-primary">Simpan</button></div>
</form>
@endsection
