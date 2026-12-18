<div class="card card-body">
    <div class="card-title">Untuk shift berikutnya (24 jam)</div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
        <div>
            <div class="font-medium mb-1">Akan diambil ({{ $upcoming['pickups']->count() }})</div>
            @forelse ($upcoming['pickups'] as $r)
                <div class="py-1 border-b border-slate-100 last:border-0"><a class="text-brand-600" href="{{ route('rentals.show', $r) }}">{{ $r->number }}</a> · {{ $r->customer->name }} · <span class="{{ $r->pickup_at->isPast() ? 'text-rose-600' : '' }}">{{ tgl($r->pickup_at, 'D d M H:i') }}</span></div>
            @empty
                <p class="text-slate-500">Tidak ada.</p>
            @endforelse
        </div>
        <div>
            <div class="font-medium mb-1">Harus kembali ({{ $upcoming['returns']->count() }})</div>
            @forelse ($upcoming['returns'] as $r)
                <div class="py-1 border-b border-slate-100 last:border-0"><a class="text-brand-600" href="{{ route('rentals.show', $r) }}">{{ $r->number }}</a> · {{ $r->customer->name }} · <span class="{{ $r->due_at->isPast() ? 'text-rose-600 font-medium' : '' }}">{{ tgl($r->due_at, 'D d M H:i') }}{{ $r->due_at->isPast() ? ' (terlambat)' : '' }}</span></div>
            @empty
                <p class="text-slate-500">Tidak ada.</p>
            @endforelse
        </div>
    </div>
</div>
