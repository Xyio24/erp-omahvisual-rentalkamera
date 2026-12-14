@extends('layouts.app')
@section('actions')<a href="{{ route('employees.create') }}" class="btn-primary">+ Karyawan</a>@endsection
@section('content')
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Nama</th><th>Jabatan</th><th>Status</th><th class="num">Gaji pokok</th><th class="num">Tunjangan</th><th class="num">Sisa kasbon</th></tr></thead>
    @forelse ($employees as $e)
        <tr class="{{ $e->is_active ? '' : 'opacity-50' }}">
            <td><a href="{{ route('employees.show', $e) }}" class="text-brand-600 font-medium">{{ $e->name }}</a></td>
            <td>{{ $e->position }}</td><td>{{ \App\Models\Employee::TYPES[$e->employment_type] }}@unless ($e->is_active) <span class="badge-gray">Nonaktif</span>@endunless</td>
            <td class="num">{{ rupiah($e->base_salary, false) }}</td><td class="num">{{ num($e->allowance) }}</td>
            <td class="num">{{ num($e->outstandingAdvance()) }}</td>
        </tr>
    @empty <tr><td colspan="6" class="text-center text-slate-500 py-6">Belum ada karyawan.</td></tr> @endforelse
    @if ($employees->isNotEmpty())
        <tr class="font-semibold"><td colspan="3">Total karyawan aktif ({{ $employees->where('is_active', true)->count() }})</td>
            <td class="num">{{ rupiah($employees->where('is_active', true)->sum('base_salary'), false) }}</td><td class="num">{{ rupiah($employees->where('is_active', true)->sum('allowance'), false) }}</td><td></td></tr>
    @endif
</table>
</div>
@endsection
