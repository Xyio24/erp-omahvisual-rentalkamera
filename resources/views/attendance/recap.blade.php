@extends('layouts.app')
@section('content')
<div class="space-y-4">
    <form method="GET" class="flex items-end gap-2">
        <div><label class="label">Bulan</label><input type="month" name="bulan" value="{{ $month->format('Y-m') }}" class="input"></div>
        <button class="btn-secondary">Tampilkan</button>
    </form>
    <div class="card overflow-x-auto">
        <div class="card-body pb-2"><div class="card-title mb-0">Rekap {{ tgl($month, 'F Y') }}</div><p class="text-xs text-slate-500">Hari terjadwal yang sudah lewat tanpa absen dihitung tidak hadir. Usulan potongan otomatis masuk ke kolom Potongan lain saat draft gaji periode ini dibuat.</p></div>
        <table class="table">
            <thead><tr><th>Karyawan</th><th class="num">Hadir</th><th class="num">Telat</th><th class="num">Total telat</th><th class="num">Izin</th><th class="num">Sakit</th><th class="num">Tidak hadir</th><th class="num">Usulan potongan</th></tr></thead>
            @forelse ($recap as $r)
                <tr>
                    <td>{{ $r['employee']->name }}@unless ($r['employee']->user_id) <span class="badge-gray">belum punya akun</span>@endunless</td>
                    <td class="num">{{ $r['hadir'] }}</td><td class="num">{{ $r['telat'] }}</td><td class="num">{{ $r['late_minutes'] }} mnt</td>
                    <td class="num">{{ $r['izin'] }}</td><td class="num">{{ $r['sakit'] }}</td>
                    <td class="num {{ $r['alpa'] ? 'text-rose-600 font-medium' : '' }}">{{ $r['alpa'] }}</td>
                    <td class="num">{{ num($r['deduction']) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-slate-500">Belum ada karyawan aktif.</td></tr>
            @endforelse
        </table>
    </div>
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div class="card overflow-x-auto lg:col-span-2">
            <div class="card-body pb-2"><div class="card-title mb-0">Catatan kehadiran</div></div>
            <table class="table">
                <thead><tr><th>Tanggal</th><th>Karyawan</th><th>Masuk</th><th>Pulang</th><th>Status</th><th>Catatan</th></tr></thead>
                @forelse ($rows as $a)
                    <tr><td>{{ tgl($a->date) }}</td><td>{{ $a->employee->name }}</td><td>{{ $a->clock_in?->format('H:i') ?? '-' }}</td><td>{{ $a->clock_out?->format('H:i') ?? '-' }}</td>
                        <td><span class="{{ $a->status_badge }}">{{ \App\Models\Attendance::STATUSES[$a->status] }}</span>@if ($a->late_minutes) <span class="text-xs text-rose-600">{{ $a->late_minutes }} mnt</span>@endif @if ($a->corrected_by)<span class="text-xs text-slate-400">dikoreksi</span>@endif</td>
                        <td class="text-xs">{{ $a->notes }}</td></tr>
                @empty
                    <tr><td colspan="6" class="text-slate-500">Belum ada catatan bulan ini.</td></tr>
                @endforelse
            </table>
        </div>
        <div class="space-y-4">
            <form method="POST" action="{{ route('attendance.correct') }}" class="card card-body space-y-3">
                @csrf
                <div class="card-title mb-0">Catat / koreksi kehadiran</div>
                <div><label class="label">Karyawan</label><select name="employee_id" class="input" required><option value="">Pilih</option>@foreach ($employees as $e)<option value="{{ $e->id }}" @selected(old('employee_id') == $e->id)>{{ $e->name }}</option>@endforeach</select></div>
                <div><label class="label">Tanggal</label><input type="date" name="date" value="{{ old('date', today()->toDateString()) }}" class="input" required></div>
                <div><label class="label">Status</label><select name="status" class="input">@foreach (\App\Models\Attendance::STATUSES as $k => $label)<option value="{{ $k }}" @selected(old('status') === $k)>{{ $label }}</option>@endforeach</select></div>
                <div class="grid grid-cols-2 gap-2">
                    <div><label class="label">Jam masuk</label><input type="time" name="clock_in" value="{{ old('clock_in') }}" class="input"></div>
                    <div><label class="label">Jam pulang</label><input type="time" name="clock_out" value="{{ old('clock_out') }}" class="input"></div>
                </div>
                <div><label class="label">Catatan</label><input name="notes" value="{{ old('notes') }}" class="input" placeholder="Alasan koreksi / izin"></div>
                <button class="btn-primary w-full">Simpan</button>
                <p class="text-xs text-slate-500">Menimpa catatan karyawan pada tanggal itu. Status Hadir/Telat ditentukan ulang dari jam masuk dan jadwal shift.</p>
            </form>
            @if (auth()->user()->hasRole('owner'))
                <form method="POST" action="{{ route('attendance.policy') }}" class="card card-body space-y-3">
                    @csrf @method('PUT')
                    <div class="card-title mb-0">Aturan absensi</div>
                    @foreach (\App\Services\TeamPolicy::FIELDS as $key => $f)
                        <div><label class="label">{{ $f['label'] }}</label><input type="number" min="0" name="{{ $key }}" value="{{ old($key, (int) $policy[$key]) }}" class="input" required><p class="text-xs text-slate-500 mt-1">{{ $f['help'] }}</p></div>
                    @endforeach
                    <button class="btn-primary w-full">Simpan aturan</button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
