@extends('layouts.app')
@section('actions')
    <a href="{{ route('team-kpi.index') }}" class="btn-secondary">← Monitoring Tim</a>
@endsection
@section('content')
<div class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700">
    Keterlambatan dan selisih/kerusakan <b>tidak dihitung sebagai kesalahan petugas</b> sampai diverifikasi di sini.
    Pilih "Internal" hanya bila sudah dipastikan penyebabnya dari pihak toko.
</div>

<div class="card overflow-x-auto">
    <div class="card-body pb-2"><div class="card-title mb-0">Serah-terima terlambat — belum diverifikasi ({{ $late->count() }})</div></div>
    <table class="table">
        <thead><tr><th>Waktu</th><th>Arah</th><th>Transaksi</th><th>Jadwal</th><th class="num">Selisih</th><th>Pelaksana</th><th>Penyebab</th></tr></thead>
        @forelse ($late as $h)
            <tr>
                <td class="whitespace-nowrap">{{ $h->performed_at->format('d/m/Y H:i') }}</td>
                <td>{{ \App\Models\RentalHandover::DIRECTIONS[$h->direction] }}</td>
                <td>@if ($canOpenRental)<a class="text-brand-600" href="{{ route('rentals.show', $h->rental_id) }}">{{ $h->rental?->number }}</a>@else{{ $h->rental?->number }}@endif</td>
                <td class="whitespace-nowrap">{{ $h->scheduled_at->format('d/m/Y H:i') }}</td>
                <td class="num">{{ (int) $h->scheduled_at->diffInMinutes($h->performed_at) }} mnt</td>
                <td>{{ $h->performer?->name ?? 'Belum teratribusi' }}</td>
                <td>
                    <form method="POST" action="{{ route('team-kpi.verify.delay', $h) }}" class="flex gap-2">@csrf
                        <select name="delay_reason" class="input py-1">@foreach (\App\Models\RentalHandover::DELAY_REASONS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                        <button class="btn-secondary btn-sm">Simpan</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-slate-500">Tidak ada keterlambatan yang menunggu verifikasi.</td></tr>
        @endforelse
    </table>
</div>

<div class="card overflow-x-auto">
    <div class="card-body pb-2"><div class="card-title mb-0">Selisih & kerusakan (100 terbaru)</div></div>
    <table class="table">
        <thead><tr><th>Waktu</th><th>Transaksi</th><th>Unit</th><th>Jenis</th><th>Catatan</th><th>Dicatat pada serah-terima oleh</th><th>Verifikasi</th></tr></thead>
        @forelse ($issues as $i)
            <tr>
                <td class="whitespace-nowrap">{{ $i->handover->performed_at->format('d/m/Y H:i') }}</td>
                <td>@if ($canOpenRental)<a class="text-brand-600" href="{{ route('rentals.show', $i->handover->rental_id) }}">{{ $i->handover->rental?->number }}</a>@else{{ $i->handover->rental?->number }}@endif</td>
                <td>{{ $i->unit?->code ?: $i->unit?->name }}</td>
                <td>{{ \App\Models\RentalHandoverItem::ISSUES[$i->issue_type] ?? $i->issue_type }}</td>
                <td class="text-xs">{{ $i->issue_note }}</td>
                <td>{{ $i->handover->performer?->name ?? 'Belum teratribusi' }}</td>
                <td>
                    <form method="POST" action="{{ route('team-kpi.verify.issue', $i) }}" class="flex gap-2">@csrf
                        <select name="issue_verification" class="input py-1">@foreach (\App\Models\RentalHandoverItem::VERIFICATIONS as $k => $l)<option value="{{ $k }}" @selected($i->issue_verification === $k)>{{ $l }}</option>@endforeach</select>
                        <button class="btn-secondary btn-sm">Simpan</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-slate-500">Belum ada selisih/kerusakan tercatat.</td></tr>
        @endforelse
    </table>
</div>
@endsection
