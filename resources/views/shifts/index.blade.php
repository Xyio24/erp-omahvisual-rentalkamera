@extends('layouts.app')
@section('content')
@php($canManage = auth()->user()->hasRole('super_admin'))
<div class="space-y-4">
    <div class="flex items-center gap-2">
        <a href="{{ route('shifts.index', ['minggu' => $start->copy()->subWeek()->toDateString()]) }}" class="btn-secondary btn-sm">&larr; Minggu lalu</a>
        <div class="font-medium">{{ tgl($start) }} – {{ tgl($start->copy()->addDays(6)) }}</div>
        <a href="{{ route('shifts.index', ['minggu' => $start->copy()->addWeek()->toDateString()]) }}" class="btn-secondary btn-sm">Minggu depan &rarr;</a>
        <a href="{{ route('shifts.index') }}" class="text-sm text-brand-600">Minggu ini</a>
    </div>
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Shift</th>@foreach ($days as $d)<th class="{{ $d->isToday() ? 'text-brand-600' : '' }}">{{ tgl($d, 'D d/m') }}</th>@endforeach</tr></thead>
            @forelse ($shifts->where('is_active', true) as $shift)
                <tr>
                    <td class="whitespace-nowrap">{{ $shift->label }}</td>
                    @foreach ($days as $d)
                        <td class="align-top">
                            @foreach ($schedules->get($d->toDateString().'|'.$shift->id, []) as $s)
                                <div class="flex items-center gap-1 text-xs">
                                    <span title="{{ $s->notes }}">{{ $s->employee->name }}</span>
                                    @if ($canManage)
                                        <form method="POST" action="{{ route('shift-schedules.destroy', $s) }}" onsubmit="return confirm('Hapus jadwal {{ $s->employee->name }}?')">@csrf @method('DELETE')<button class="text-slate-400 hover:text-rose-600" title="Hapus">&times;</button></form>
                                    @endif
                                </div>
                            @endforeach
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="8" class="text-slate-500">Belum ada shift. {{ $canManage ? 'Tambahkan di bawah.' : '' }}</td></tr>
            @endforelse
        </table>
    </div>
    @if ($canManage)
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <form method="POST" action="{{ route('shift-schedules.store') }}" class="card card-body space-y-3">
                @csrf
                <div class="card-title mb-0">Tambah jadwal</div>
                <div><label class="label">Shift</label><select name="shift_id" class="input" required>@foreach ($shifts->where('is_active', true) as $shift)<option value="{{ $shift->id }}">{{ $shift->label }}</option>@endforeach</select></div>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="label">Dari tanggal</label><input type="date" name="date_from" value="{{ old('date_from', $start->toDateString()) }}" class="input" required></div>
                    <div><label class="label">Sampai tanggal</label><input type="date" name="date_to" value="{{ old('date_to', $start->copy()->addDays(6)->toDateString()) }}" class="input" required></div>
                </div>
                <div>
                    <label class="label">Hanya hari (kosongkan = setiap hari)</label>
                    <div class="flex flex-wrap gap-3 text-sm">@foreach ([1 => 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $n => $label)<label class="flex items-center gap-1"><input type="checkbox" name="weekdays[]" value="{{ $n }}"> {{ $label }}</label>@endforeach</div>
                </div>
                <div>
                    <label class="label">Karyawan</label>
                    <div class="grid grid-cols-2 gap-1 text-sm">@forelse ($employees as $e)<label class="flex items-center gap-1"><input type="checkbox" name="employee_ids[]" value="{{ $e->id }}"> {{ $e->name }}</label>@empty<span class="text-slate-500">Belum ada karyawan aktif (menu Karyawan).</span>@endforelse</div>
                </div>
                <div><label class="label">Catatan</label><input name="notes" class="input"></div>
                <button class="btn-primary w-full">Simpan jadwal</button>
            </form>
            <div class="card card-body space-y-3">
                <div class="card-title mb-0">Daftar shift</div>
                @foreach ($shifts as $shift)
                    <form method="POST" action="{{ route('shifts.update', $shift) }}" class="grid grid-cols-6 gap-2 items-end">
                        @csrf @method('PUT')
                        <input name="name" value="{{ $shift->name }}" class="input col-span-2" required>
                        <input type="time" name="start_time" value="{{ substr($shift->start_time, 0, 5) }}" class="input" required>
                        <input type="time" name="end_time" value="{{ substr($shift->end_time, 0, 5) }}" class="input" required>
                        <label class="flex items-center gap-1 text-sm"><input type="checkbox" name="is_active" value="1" @checked($shift->is_active)> Aktif</label>
                        <button class="btn-secondary btn-sm">Simpan</button>
                    </form>
                @endforeach
                <form method="POST" action="{{ route('shifts.store') }}" class="grid grid-cols-6 gap-2 items-end border-t border-slate-100 pt-3">
                    @csrf
                    <input name="name" placeholder="Nama shift baru" class="input col-span-2" required>
                    <input type="time" name="start_time" class="input" required>
                    <input type="time" name="end_time" class="input" required>
                    <span></span>
                    <button class="btn-primary btn-sm">Tambah</button>
                </form>
                <p class="text-xs text-slate-500">Jam selesai lebih kecil dari jam mulai berarti shift lewat tengah malam. Jam mulai dipakai untuk menghitung telat.</p>
            </div>
        </div>
    @endif
</div>
@endsection
