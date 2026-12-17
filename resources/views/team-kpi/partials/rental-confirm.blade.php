{{-- Pelaksana konfirmasi booking (dasar atribusi KPI CS). Disisipkan di halaman invoice. --}}
@if ($rental->confirmed_by)
    <div class="no-print text-xs text-slate-500">Booking dikonfirmasi oleh <b>{{ $rental->confirmer?->name ?? '#'.$rental->confirmed_by }}</b> · {{ $rental->confirmed_at?->format('d/m/Y H:i') }}</div>
@elseif (in_array($rental->status, ['booking', 'disewa'], true) && auth()->user()->hasRole('kasir'))
    <form method="POST" action="{{ route('rentals.confirm', $rental) }}" class="no-print card card-body flex flex-wrap items-center justify-between gap-3">
        @csrf
        <div class="text-sm">Booking belum dikonfirmasi. <span class="text-slate-500">Konfirmasi dicatat atas nama Anda sebagai pelaksana (untuk Monitoring Tim).</span></div>
        <button class="btn-primary btn-sm">Konfirmasi booking</button>
    </form>
@endif
