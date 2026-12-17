@extends('layouts.app')
@section('actions')<a href="{{ route('marketing.briefings.create') }}" class="btn-primary">+ Catat Briefing</a>@endsection
@section('content')
<div class="card card-body text-xs text-slate-500">
    Format 20 menit tiap Senin: 0–3 kejadian penting & cek aksi minggu lalu · 3–8 scorecard (hanya kuning/merah/abu-abu) · 8–13 masalah & aksi koreksi · 13–15 rencana minggu ini · 15–18 keputusan Owner · 18–20 ulang daftar aksi. Maksimal 3 aksi baru per minggu.
</div>
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Tanggal</th><th>Pemimpin</th><th>Keputusan</th><th class="num">Aksi</th><th class="num">Belum selesai</th></tr></thead>
    @forelse ($briefings as $b)
        <tr><td><a href="{{ route('marketing.briefings.show', $b) }}" class="text-brand-600 font-medium">{{ tgl($b->meeting_date) }}</a></td>
            <td class="text-xs">{{ $b->leader }}</td><td class="text-xs max-w-md">{{ \Illuminate\Support\Str::limit($b->decisions, 120) }}</td>
            <td class="num">{{ $b->actions_count }}</td><td class="num">{{ $b->open_actions_count }}</td></tr>
    @empty <tr><td colspan="5" class="text-slate-500">Belum ada catatan briefing.</td></tr> @endforelse
</table>
</div>
@endsection
