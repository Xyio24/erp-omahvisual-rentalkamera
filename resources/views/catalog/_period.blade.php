{{-- Form jadwal sewa: satu jadwal untuk seluruh isi keranjang. --}}
<form method="POST" action="{{ route('cart.period') }}" class="card card-body grid grid-cols-1 sm:grid-cols-[1fr_1fr_auto] gap-3 items-end">
    @csrf
    <div><label class="label">Ambil alat (WIB)</label><input type="datetime-local" name="start" value="{{ old('start', $cart['start'] ? \Illuminate\Support\Carbon::parse($cart['start'])->format('Y-m-d\TH:i') : '') }}" min="{{ now()->format('Y-m-d\TH:i') }}" class="input" required></div>
    <div><label class="label">Durasi</label>
        <select name="duration" class="input" required>
            @foreach (\App\Services\OnlineBookingService::durations() as $k => $label)<option value="{{ $k }}" @selected(old('duration', $cart['duration'] ?? '1d') === $k)>{{ $label }}</option>@endforeach
        </select>
    </div>
    <button class="btn-primary">{{ $period ? 'Ubah jadwal' : 'Cek stok' }}</button>
    @if ($period)
        <p class="sm:col-span-3 text-sm text-slate-600">Jadwal: <b>{{ $period['from']->format('d/m/Y H:i') }}</b> s.d. <b>{{ $period['to']->format('d/m/Y H:i') }}</b> ({{ $period['label'] }})</p>
    @endif
</form>
