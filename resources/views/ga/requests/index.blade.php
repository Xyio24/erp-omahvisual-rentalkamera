@extends('layouts.app')
@section('actions')<a href="{{ route('ga-requests.create') }}" class="btn-primary">+ Buat Pengajuan</a>@endsection
@section('content')
<div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
    @foreach (['diajukan' => 'Menunggu approval', 'disetujui' => 'Menunggu realisasi', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak'] as $k => $label)
        <a href="{{ route('ga-requests.index', ['status' => $k]) }}" class="card card-body {{ $status === $k ? 'ring-2 ring-black' : '' }}">
            <div class="text-xs text-slate-500">{{ $label }}</div><div class="text-2xl font-semibold tabular-nums">{{ $counts[$k] ?? 0 }}</div>
        </a>
    @endforeach
    <div class="card card-body"><div class="text-xs text-slate-500">Realisasi GA bulan ini</div><div class="text-xl font-semibold">{{ rupiah($spentMonth) }}</div></div>
</div>
<form class="no-print card card-body flex flex-wrap items-end gap-3">
    <div><label class="label">Status</label><select name="status" class="input"><option value="">Semua</option>@foreach (\App\Models\GaRequest::STATUSES as $k => $v)<option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Kategori</label><select name="category" class="input"><option value="">Semua</option>@foreach (\App\Models\GaRequest::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected(request('category') === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="flex-1 min-w-40"><label class="label">Cari</label><input name="q" value="{{ request('q') }}" class="input" placeholder="judul / nomor"></div>
    <button class="btn-secondary">Tampilkan</button>
</form>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Tanggal</th><th>No.</th><th>Pengajuan</th><th>Kategori</th><th>Prioritas</th><th>Pemohon</th><th class="num">Estimasi</th><th class="num">Realisasi</th><th>Status</th></tr></thead>
        @forelse ($requests as $r)
            <tr>
                <td class="whitespace-nowrap">{{ tgl($r->date, 'd/m/Y') }}</td>
                <td class="text-xs whitespace-nowrap"><a href="{{ route('ga-requests.show', $r) }}" class="text-brand-600">{{ $r->number }}</a></td>
                <td><a href="{{ route('ga-requests.show', $r) }}" class="font-medium hover:underline">{{ $r->title }}</a>
                    @if ($s = $r->subjectLabel())<div class="text-xs text-slate-500">{{ $s }}</div>@endif</td>
                <td class="text-xs">{{ $r->category_label }}</td>
                <td><span class="{{ in_array($r->priority, ['darurat', 'tinggi']) ? 'badge-red' : 'badge-gray' }}">{{ \App\Models\GaRequest::PRIORITIES[$r->priority] }}</span></td>
                <td class="text-xs">{{ $r->requester?->name }}</td>
                <td class="num">{{ num($r->estimated_cost) }}</td>
                <td class="num">{{ num($r->actual_cost) }}</td>
                <td><span class="{{ $r->status_badge }}">{{ $r->status_label }}</span></td>
            </tr>
        @empty <tr><td colspan="9" class="text-center text-slate-500 py-6">Belum ada pengajuan.</td></tr> @endforelse
    </table>
</div>
{{ $requests->links() }}
@endsection
