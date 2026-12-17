@extends('layouts.app')
@section('actions')
    <a href="{{ route('team-kpi.verify') }}" class="btn-secondary">Verifikasi @if ($pendingVerify)<span class="badge-red">{{ $pendingVerify }}</span>@endif</a>
    <a href="{{ route('team-kpi.settings') }}" class="btn-secondary">Target, bobot & jam kerja</a>
@endsection
@section('content')
<div class="rounded-lg border border-dashed border-slate-400 bg-white px-4 py-3 text-sm text-slate-700">
    <b>Versi uji dengan data contoh.</b> Angka di halaman ini adalah indikator untuk bahan diskusi dan pembinaan,
    <b>bukan dasar sanksi atau penggajian otomatis</b>. Selisih, kerusakan dan keterlambatan tidak dianggap kesalahan petugas sebelum diverifikasi.
    Tidak ada isi chat atau data pribadi pelanggan yang dibaca atau ditampilkan.
</div>

<form method="GET" class="no-print card card-body flex flex-wrap items-end gap-3">
    <div><label class="label">Dari</label><input type="date" name="from" value="{{ $from }}" class="input"></div>
    <div><label class="label">Sampai</label><input type="date" name="to" value="{{ $to }}" class="input"></div>
    <div><label class="label">Petugas</label>
        <select name="user_id" class="input">
            <option value="">Semua petugas</option>
            @foreach ($staff as $s)<option value="{{ $s->id }}" @selected($userId === $s->id)>{{ $s->name }}</option>@endforeach
        </select>
    </div>
    <button class="btn-primary">Tampilkan</button>
    <a href="{{ route('team-kpi.index') }}" class="btn-secondary">Reset</a>
</form>

@include('team-kpi._team', ['team' => 'cs', 'data' => $r['cs'], 'heading' => 'Customer Service / Frontline'])
@include('team-kpi._team', ['team' => 'gudang', 'data' => $r['gudang'], 'heading' => 'Gudang (keluar-masuk barang)'])

<div class="card overflow-x-auto">
    <div class="card-body pb-2">
        <div class="card-title mb-1">Selisih & kerusakan saat serah-terima (terpisah, tidak masuk skor)</div>
        <div class="text-xs text-slate-500">Kolom "dicatat pada serah-terima oleh" hanya menunjukkan siapa yang menerima/menyerahkan alat, bukan siapa yang bersalah.</div>
    </div>
    <table class="table">
        <thead><tr><th>Tanggal</th><th>Arah</th><th>Transaksi</th><th>Unit</th><th>Jenis</th><th>Verifikasi</th><th>Dicatat pada serah-terima oleh</th></tr></thead>
        @php $names = $staff->pluck('name', 'id'); @endphp
        @forelse ($r['issues'] as $i)
            <tr>
                <td class="whitespace-nowrap">{{ $i->date->format('d/m/Y H:i') }}</td>
                <td>{{ \App\Models\RentalHandover::DIRECTIONS[$i->direction] }}</td>
                <td>@if ($canOpenRental)<a class="text-brand-600" href="{{ route('rentals.show', $i->rental_id) }}">{{ $i->rental_number }}</a>@else{{ $i->rental_number }}@endif</td>
                <td>{{ $i->unit }}</td>
                <td>{{ \App\Models\RentalHandoverItem::ISSUES[$i->type] ?? $i->type }}</td>
                <td><span class="{{ $i->verification === 'terkonfirmasi' ? 'badge-blue' : ($i->verification === 'belum' ? 'badge-amber' : 'badge-gray') }}">{{ \App\Models\RentalHandoverItem::VERIFICATIONS[$i->verification] ?? $i->verification }}</span></td>
                <td>{{ $i->performed_by ? ($names[$i->performed_by] ?? '#'.$i->performed_by) : 'Belum teratribusi' }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-slate-500">Tidak ada selisih/kerusakan tercatat pada rentang ini.</td></tr>
        @endforelse
    </table>
    @unless ($canOpenRental)<div class="card-body pt-2 text-xs text-slate-500">Nomor transaksi tidak ditautkan karena peran Anda tidak berizin membuka invoice sewa.</div>@endunless
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    @foreach (['cs' => 'Tren CS', 'gudang' => 'Tren Gudang'] as $team => $heading)
        <div class="card overflow-x-auto">
            <div class="card-body pb-2"><div class="card-title mb-0">{{ $heading }} {{ $userId ? '— '.($staff->firstWhere('id', $userId)?->name) : '— seluruh tim' }}</div>
                <div class="text-xs text-slate-500">{{ count($trend) > 0 && str_contains($trend[0]['label'], '–') ? 'Per minggu' : 'Per bulan' }} · nilai (pembagi) / target</div></div>
            <table class="table">
                <thead><tr><th>Metrik</th>@foreach ($trend as $b)<th class="num">{{ $b['label'] }}</th>@endforeach</tr></thead>
                @foreach (\App\Services\TeamKpiService::METRICS[$team] as $key => [$label, $kind])
                    <tr>
                        <td class="whitespace-nowrap">{{ $label }}</td>
                        @foreach ($trend as $b)
                            @php $m = $b[$team][$key]; $t = $b['targets'][$team][$key]; @endphp
                            <td class="num {{ $m['value'] === null ? 'text-slate-400' : '' }}">
                                @if ($m['value'] === null) N/A
                                @elseif ($kind === 'rate') {{ number_format($m['value'], 0, ',', '.') }}% <span class="text-[11px] text-slate-500">({{ $m['den'] }})</span>
                                @else {{ number_format($m['value'], 0, ',', '.') }}
                                @endif
                                <div class="text-[11px] text-slate-500">/ {{ $t === null ? '–' : number_format($t, $kind === 'rate' ? 0 : 1, ',', '.').($kind === 'rate' ? '%' : '') }}</div>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </table>
        </div>
    @endforeach
</div>

<div class="card card-body text-sm">
    <div class="card-title">Kualitas data pada rentang ini</div>
    <table class="table">
        @foreach ($r['quality'] as $label => $n)
            <tr><td>{{ $label }}</td><td class="num">{{ $n }}</td></tr>
        @endforeach
    </table>
    <div class="text-xs text-slate-500 mt-2">
        Atribusi memakai pelaksana tercatat (konfirmasi booking, respons pertama, PIC prospek, pelaksana serah-terima) — bukan pembuat invoice atau pengimpor data.
        Jam kerja SLA: {{ $r['settings']['work_start'] }}–{{ $r['settings']['work_end'] }}, toleransi ketepatan {{ $r['settings']['ontime_tolerance'] }} menit,
        sampel minimum {{ $r['settings']['min_sample'] }}.
    </div>
</div>
@endsection
