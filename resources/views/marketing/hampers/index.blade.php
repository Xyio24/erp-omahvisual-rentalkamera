@extends('layouts.app')
@section('actions')<a href="{{ route('marketing.hampers.create') }}" class="btn-primary">+ Program Hampers</a>@endsection
@section('content')
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Program</th><th>Kriteria penerima</th><th>Kirim</th><th>Status</th><th class="num">Penerima</th><th class="num">Terkirim</th><th class="num">Rencana biaya</th><th class="num">Realisasi</th></tr></thead>
    @forelse ($programs as $p)
        <tr>
            <td><a href="{{ route('marketing.hampers.show', $p) }}" class="text-brand-600">{{ $p->name }}</a>@if ($p->occasion)<div class="text-xs text-slate-500">{{ $p->occasion }}</div>@endif</td>
            <td class="text-xs">{{ $p->criteriaLabel() }}</td>
            <td class="whitespace-nowrap">{{ $p->send_date ? tgl($p->send_date, 'd/m/Y') : '-' }}</td>
            <td><span class="{{ ['rencana' => 'badge-gray', 'berjalan' => 'badge-blue', 'selesai' => 'badge-green'][$p->status] }}">{{ \App\Models\HamperProgram::STATUSES[$p->status] }}</span></td>
            <td class="num">{{ $p->summary['active'] }}</td>
            <td class="num">{{ $p->summary['sent'] }}</td>
            <td class="num">{{ num($p->summary['planned_budget']) }}</td>
            <td class="num">{{ num($p->summary['cost']) }}</td>
        </tr>
    @empty <tr><td colspan="8" class="text-slate-500">Belum ada program hampers. Contoh: "Hampers Akhir Tahun 2026" untuk customer dengan minimal 5x sewa tahun ini.</td></tr> @endforelse
</table>
</div>
@endsection
