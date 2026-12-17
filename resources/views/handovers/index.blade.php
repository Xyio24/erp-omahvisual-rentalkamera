@extends('layouts.app')
@section('content')
<div class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700">
    Catat setiap serah-terima fisik di sini. Pelaksana tercatat = akun yang sedang login. Status invoice, pembayaran & denda tetap diurus CS/Kasir di invoice.
</div>
@foreach ([['Siap keluar (ke pelanggan)', $out, 'keluar', 'pickup_at', 'Jadwal ambil'], ['Menunggu kembali', $in, 'masuk', 'due_at', 'Jatuh tempo']] as [$heading, $list, $dir, $col, $colLabel])
    <div class="card overflow-x-auto">
        <div class="card-body pb-2"><div class="card-title mb-0">{{ $heading }} ({{ $list->count() }})</div></div>
        <table class="table">
            <thead><tr><th>Invoice</th><th>{{ $colLabel }}</th><th>Unit belum diserah-terimakan</th><th></th></tr></thead>
            @forelse ($list as [$r, $pending])
                <tr>
                    <td class="whitespace-nowrap">{{ $r->number }}</td>
                    <td class="whitespace-nowrap {{ $r->$col->isPast() ? 'text-rose-600' : '' }}">{{ $r->$col->format('d/m/Y H:i') }}</td>
                    <td class="text-xs">{{ $pending->map(fn ($i) => $i->unit?->code ?: $i->unit?->name)->implode(', ') }}</td>
                    <td class="text-right"><a href="{{ route('handovers.create', ['rental' => $r->id, 'direction' => $dir]) }}" class="btn-primary btn-sm">Catat {{ $dir }}</a></td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-slate-500">Tidak ada.</td></tr>
            @endforelse
        </table>
    </div>
@endforeach
<div class="card overflow-x-auto">
    <div class="card-body pb-2"><div class="card-title mb-0">Catatan terbaru</div></div>
    <table class="table">
        <thead><tr><th>Waktu</th><th>Arah</th><th>Invoice</th><th class="num">Unit</th><th class="num">Checklist</th><th>Pelaksana</th><th>Status</th><th></th></tr></thead>
        @foreach ($recent as $h)
            <tr class="{{ $h->status === 'dibatalkan' ? 'text-slate-400 line-through' : '' }}">
                <td class="whitespace-nowrap">{{ $h->performed_at->format('d/m H:i') }}</td>
                <td>{{ \App\Models\RentalHandover::DIRECTIONS[$h->direction] }}</td>
                <td>{{ $h->rental?->number }}</td>
                <td class="num">{{ $h->items_count }}</td>
                <td class="num">{{ $h->checklist_total ? $h->checklist_done.'/'.$h->checklist_total : 'N/A' }}</td>
                <td>{{ $h->performer?->name ?? 'Belum teratribusi' }}</td>
                <td>{{ $h->status }}</td>
                <td class="text-right">
                    @if ($h->status === 'selesai' && (($h->performed_by === auth()->id() && $h->created_at->isToday()) || auth()->user()->hasRole('super_admin')))
                        <form method="POST" action="{{ route('handovers.void', $h) }}" onsubmit="return confirm('Batalkan catatan ini (salah input)?')">@csrf<button class="text-xs text-rose-600">Batalkan</button></form>
                    @endif
                </td>
            </tr>
        @endforeach
    </table>
</div>
@endsection
