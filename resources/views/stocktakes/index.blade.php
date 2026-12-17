@extends('layouts.app')
@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 card overflow-x-auto self-start">
        <table class="table">
            <thead><tr><th>Tanggal</th><th>Status</th><th class="num">Dicek</th><th class="num">Selisih</th><th>Oleh</th><th></th></tr></thead>
            @forelse ($stocktakes as $s)
                <tr>
                    <td>{{ tgl($s->date) }}</td>
                    <td>{{ $s->status === 'berjalan' ? 'Berjalan' : 'Selesai' }}</td>
                    <td class="num">{{ $s->checked_count }}/{{ $s->items_count }}</td>
                    <td class="num {{ $s->discrepancy_count ? 'text-rose-600 font-medium' : '' }}">{{ $s->discrepancy_count }}</td>
                    <td>{{ $s->user?->name }}</td>
                    <td class="text-right"><a href="{{ route('stocktakes.show', $s) }}" class="text-brand-600 text-sm">{{ $s->status === 'berjalan' ? 'Lanjutkan' : 'Lihat' }}</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-slate-500">Belum pernah stock opname.</td></tr>
            @endforelse
        </table>
        <div class="card-body">{{ $stocktakes->links() }}</div>
    </div>
    <form method="POST" action="{{ route('stocktakes.store') }}" class="card card-body space-y-3 self-start">
        @csrf
        <div class="card-title mb-0">Mulai stock opname</div>
        <div><label class="label">Tanggal</label><input type="date" name="date" value="{{ now()->toDateString() }}" class="input" required></div>
        <div><label class="label">Catatan</label><input name="notes" class="input"></div>
        <button class="btn-primary w-full">Mulai</button>
        <p class="text-xs text-slate-500">Semua unit aktif dimasukkan ke daftar cek. Unit yang sedang disewa ditandai dan tidak dihitung selisih.</p>
    </form>
</div>
@endsection
