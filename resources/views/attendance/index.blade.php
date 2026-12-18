@extends('layouts.app')
@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="space-y-4">
        <div class="card card-body space-y-3">
            <div class="card-title mb-0">Absen hari ini · {{ tgl(today(), 'l, d M Y') }}</div>
            @if (! $employee)
                <p class="text-sm text-slate-600">Akun Anda belum ditautkan ke data karyawan. Minta admin keuangan memilih akun Anda di menu <b>Karyawan</b> agar bisa absen.</p>
            @else
                <div class="text-3xl font-semibold tabular-nums" id="clock">{{ now()->format('H:i') }}</div>
                @if ($today)
                    <div class="text-sm space-y-1">
                        <div>Masuk: <b>{{ $today->clock_in?->format('H:i') ?? '-' }}</b> <span class="{{ $today->status_badge }}">{{ \App\Models\Attendance::STATUSES[$today->status] }}</span>
                            @if ($today->late_minutes) <span class="text-rose-600">telat {{ $today->late_minutes }} menit</span>@endif</div>
                        <div>Pulang: <b>{{ $today->clock_out?->format('H:i') ?? '-' }}</b></div>
                    </div>
                @endif
                <div class="flex gap-2">
                    @if (! $today)
                        <form method="POST" action="{{ route('attendance.clock-in') }}" class="flex-1">@csrf<button class="btn-primary w-full">Absen Masuk</button></form>
                    @elseif ($today->clock_in && ! $today->clock_out)
                        <form method="POST" action="{{ route('attendance.clock-out') }}" class="flex-1">@csrf<button class="btn-secondary w-full">Absen Pulang</button></form>
                    @endif
                </div>
            @endif
        </div>
        @if ($employee)
            <div class="card card-body">
                <div class="card-title">Jadwal saya 7 hari ke depan</div>
                @forelse ($mySchedules as $s)
                    <div class="flex justify-between text-sm py-1 border-b border-slate-100 last:border-0"><span>{{ tgl($s->date, 'D, d M') }}</span><span>{{ $s->shift->label }}</span></div>
                @empty
                    <p class="text-sm text-slate-500">Belum ada jadwal.</p>
                @endforelse
            </div>
        @endif
    </div>
    <div class="lg:col-span-2 space-y-4">
        <div class="card overflow-x-auto">
            <div class="card-body pb-2"><div class="card-title mb-0">Tim hari ini</div></div>
            <table class="table">
                <thead><tr><th>Nama</th><th>Shift</th><th>Masuk</th><th>Pulang</th><th>Status</th></tr></thead>
                @forelse ($teamToday as $s)
                    @php($a = $teamAttendance->get($s->employee_id))
                    <tr>
                        <td>{{ $s->employee->name }}</td><td>{{ $s->shift->label }}</td>
                        <td>{{ $a?->clock_in?->format('H:i') ?? '-' }}</td><td>{{ $a?->clock_out?->format('H:i') ?? '-' }}</td>
                        <td>@if ($a)<span class="{{ $a->status_badge }}">{{ \App\Models\Attendance::STATUSES[$a->status] }}</span>@elseif (now()->gte($s->shift->startsOn($s->date)))<span class="badge-red">Belum absen</span>@else<span class="badge-gray">Belum mulai</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-slate-500">Tidak ada jadwal shift hari ini.</td></tr>
                @endforelse
            </table>
        </div>
        @if ($employee)
            <div class="card overflow-x-auto">
                <div class="card-body pb-2"><div class="card-title mb-0">Riwayat absen saya</div></div>
                <table class="table">
                    <thead><tr><th>Tanggal</th><th>Masuk</th><th>Pulang</th><th>Status</th><th>Catatan</th></tr></thead>
                    @forelse ($history as $a)
                        <tr><td>{{ tgl($a->date) }}</td><td>{{ $a->clock_in?->format('H:i') ?? '-' }}</td><td>{{ $a->clock_out?->format('H:i') ?? '-' }}</td>
                            <td><span class="{{ $a->status_badge }}">{{ \App\Models\Attendance::STATUSES[$a->status] }}</span>@if ($a->late_minutes) <span class="text-xs text-rose-600">{{ $a->late_minutes }} mnt</span>@endif</td>
                            <td class="text-xs">{{ $a->notes }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="text-slate-500">Belum ada riwayat.</td></tr>
                    @endforelse
                </table>
            </div>
        @endif
    </div>
</div>
<script>
    setInterval(() => { const el = document.getElementById('clock'); if (el) { el.textContent = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }); } }, 15000);
</script>
@endsection
