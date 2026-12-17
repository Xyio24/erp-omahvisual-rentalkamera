@extends('layouts.app')
@section('actions')
    <form method="POST" action="{{ route('marketing.briefings.destroy', $briefing) }}" onsubmit="return confirm('Hapus catatan briefing ini?')">@csrf @method('DELETE')<button class="btn-danger">Hapus</button></form>
@endsection
@section('content')
<div class="card card-body grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
    <div><div class="label">Pemimpin</div>{{ $briefing->leader ?: '–' }}</div>
    <div></div>
    <div><div class="label">Kejadian penting</div><div class="whitespace-pre-line">{{ $briefing->incidents ?: '–' }}</div></div>
    <div><div class="label">Masalah & penyebab</div><div class="whitespace-pre-line">{{ $briefing->problems ?: '–' }}</div></div>
    <div><div class="label">Keputusan Owner</div><div class="whitespace-pre-line">{{ $briefing->decisions ?: '–' }}</div></div>
    <div><div class="label">Catatan</div><div class="whitespace-pre-line">{{ $briefing->notes ?: '–' }}</div></div>
</div>
<div class="card overflow-x-auto">
    <div class="card-body pb-0"><div class="card-title">Daftar aksi</div></div>
    <table class="table">
        <thead><tr><th>Aksi</th><th>Pemilik</th><th>Tenggat</th><th>Status</th><th></th></tr></thead>
        @forelse ($briefing->actions as $a)
            <tr><td class="{{ $a->is_done ? 'line-through text-slate-400' : '' }}">{{ $a->action }}</td><td class="text-xs">{{ $a->owner }}</td>
                <td class="text-xs">{{ $a->due_date ? tgl($a->due_date, 'd/m/y') : '–' }}</td>
                <td><span class="{{ $a->is_done ? 'badge-green' : 'badge-amber' }}">{{ $a->is_done ? 'Selesai' : 'Terbuka' }}</span></td>
                <td><form method="POST" action="{{ route('marketing.briefings.actions.toggle', $a) }}">@csrf<button class="btn-secondary btn-sm">{{ $a->is_done ? 'Buka lagi' : 'Selesai' }}</button></form></td></tr>
        @empty <tr><td colspan="5" class="text-slate-500">Tidak ada aksi.</td></tr> @endforelse
    </table>
</div>
@endsection
