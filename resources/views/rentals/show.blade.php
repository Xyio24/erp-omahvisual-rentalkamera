@extends('layouts.app')
@section('actions')
    @if ($rental->status === 'booking')<a href="{{ route('rentals.edit', $rental) }}" class="btn-secondary">Ubah</a>@endif
    @php
        $wa = preg_replace('/^0/', '62', preg_replace('/\D/', '', (string) $rental->customer->phone));
        $msg = "Halo kak {$rental->customer->name}, berikut detail sewa di Omah Visual Kamera:\nNo. Invoice: {$rental->number}\nAmbil: {$rental->pickup_at->format('d/m/Y H:i')}\nKembali: {$rental->due_at->format('d/m/Y H:i')}\n"
            .$rental->items->map(fn ($i) => '- '.$i->unit->name)->implode("\n")
            ."\nTotal: ".rupiah($rental->total)."\nSudah dibayar: ".rupiah($rental->paid)."\nSisa: ".rupiah($rental->balance())."\nTerima kasih 🙏";
    @endphp
    @if ($wa)<a href="https://wa.me/{{ $wa }}?text={{ rawurlencode($msg) }}" target="_blank" class="btn-secondary">Kirim WhatsApp</a>@endif
    <a href="{{ route('rentals.print', $rental) }}" target="_blank" class="btn-secondary">Cetak Nota</a>
@endsection
@if ($rental->status === 'disewa')
@push('scripts')
<script>
(() => {
    const due = new Date(@json($rental->due_at->format('Y-m-d\TH:i:s'))), rate = {{ $hourlyRate }}, grace = {{ (int) config('erp.late_fee.grace_minutes') }}, round = {{ (int) config('erp.late_fee.round_to') }};
    const input = document.getElementById('returned_at'), fee = document.getElementById('late_fee'), info = document.getElementById('late_info');
    input.addEventListener('change', () => {
        const min = Math.max(0, Math.round((new Date(input.value) - due) / 60000));
        const hours = min > grace ? Math.ceil(min / 60) : 0;
        fee.value = hours ? Math.ceil(hours * rate / round) * round : 0;
        info.textContent = hours ? `(${hours} jam terlambat)` : '';
    });
})();
</script>
@endpush
@endif
@section('content')
@include('team-kpi.partials.rental-confirm', ['rental' => $rental])
@if ($rental->isOnline())
    <div class="rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800">
        Booking online dari katalog.
        @if ($rental->status === 'booking' && (float) $rental->paid <= 0 && $rental->payment_due_at) Batal otomatis bila belum ada bukti transfer sampai {{ $rental->payment_due_at->format('d/m/Y H:i') }}. @endif
        <a class="underline" href="{{ route('online-bookings.index') }}">Verifikasi pembayaran</a>
    </div>
@endif
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 space-y-4">
        <div class="card card-body grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
            <div><div class="label">Customer</div><a href="{{ route('customers.show', $rental->customer) }}" class="font-medium text-brand-600">{{ $rental->customer->name }}</a><div class="text-slate-500">{{ $rental->customer->phone }}</div>
                <div class="mt-1">@include('communications._wa-form', ['customer' => $rental->customer, 'rental' => $rental, 'template' => match ($rental->status) { 'booking' => 'konfirmasi_booking', 'disewa' => 'pengingat_kembali', default => $rental->balance() > 0 ? 'tagihan' : 'terima_kasih' }])</div></div>
            <div><div class="label">Ambil</div>{{ $rental->pickup_at->format('d/m/Y H:i') }}@if ($rental->picked_up_at)<div class="text-xs text-slate-500">Diambil {{ $rental->picked_up_at->format('d/m H:i') }}</div>@endif</div>
            <div><div class="label">Kembali</div>{{ $rental->due_at->format('d/m/Y H:i') }}@if ($rental->returned_at)<div class="text-xs text-slate-500">Dikembalikan {{ $rental->returned_at->format('d/m H:i') }}</div>@endif</div>
            <div><div class="label">Status</div>@include('rentals.status', ['r' => $rental])</div>
            <div><div class="label">Jaminan</div>{{ $rental->guarantee ?: '-' }}
                @if ($rental->isGuaranteeHeld())
                    <div class="text-xs text-amber-700">Masih dipegang toko</div>
                    @if ($rental->status === 'selesai')
                        <form method="POST" action="{{ route('customer-obligations.return-guarantee', $rental) }}" onsubmit="return confirm('{{ $rental->balance() > 0 ? 'Masih ada sisa tagihan. ' : '' }}Catat jaminan sudah dikembalikan?')">@csrf<button class="text-xs text-brand-600 underline">Tandai dikembalikan</button></form>
                    @endif
                @elseif ($rental->guarantee_returned_at)
                    <div class="text-xs text-slate-500">Dikembalikan {{ $rental->guarantee_returned_at->format('d/m H:i') }}</div>
                @endif
            </div>
            <div><div class="label">Kasir</div>{{ $rental->user?->name ?? '-' }}</div>
            <div class="col-span-2"><div class="label">Catatan</div>{{ $rental->notes ?: '-' }}</div>
        </div>

        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>Unit</th><th>Tarif</th><th class="num">Durasi</th><th class="num">Harga</th><th class="num">Subtotal</th><th>Kondisi kembali</th></tr></thead>
                <tbody>
                @foreach ($rental->items as $i)
                    <tr>
                        <td>{{ $i->unit->label }}@if ($i->unit->owner_type === 'investor') <span class="badge-gray">Investor</span>@endif</td>
                        <td>{{ \App\Models\RentalUnit::RATE_TYPES[$i->rate_type] }}</td>
                        <td class="num">{{ rtrim(rtrim(number_format($i->quantity, 2, ',', '.'), '0'), ',') }}x</td>
                        <td class="num">{{ rupiah($i->unit_price) }}</td>
                        <td class="num">{{ rupiah($i->subtotal) }}</td>
                        <td>{{ $i->return_condition ? ucfirst($i->return_condition) : '-' }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot class="text-sm">
                    <tr><td colspan="4" class="num">Subtotal</td><td class="num">{{ rupiah($rental->subtotal) }}</td><td></td></tr>
                    @if ($rental->discount > 0)<tr><td colspan="4" class="num">Diskon{{ $rental->promo ? " (termasuk promo ".$rental->promo->code.": ".rupiah($rental->promo_discount).")" : "" }}{{ $rental->points_redeemed ? " (termasuk tukar ".$rental->points_redeemed." poin: ".rupiah($rental->points_discount).")" : "" }}</td><td class="num">- {{ rupiah($rental->discount) }}</td><td></td></tr>@endif
                    @if ($rental->late_fee > 0)<tr><td colspan="4" class="num">Denda keterlambatan</td><td class="num">{{ rupiah($rental->late_fee) }}</td><td></td></tr>@endif
                    @if ($rental->damage_fee > 0)<tr><td colspan="4" class="num">Denda kerusakan/kehilangan</td><td class="num">{{ rupiah($rental->damage_fee) }}</td><td></td></tr>@endif
                    <tr class="font-semibold"><td colspan="4" class="num">Total</td><td class="num">{{ rupiah($rental->total) }}</td><td></td></tr>
                    <tr><td colspan="4" class="num">Dibayar</td><td class="num">{{ rupiah($rental->paid) }}</td><td></td></tr>
                    <tr class="font-semibold {{ $rental->balance() > 0 ? 'text-rose-600' : 'text-emerald-700' }}"><td colspan="4" class="num">Sisa tagihan</td><td class="num">{{ rupiah($rental->balance()) }}</td><td></td></tr>
                </tfoot>
            </table>
        </div>

        <div class="card">
            <div class="card-body pb-2 card-title">Riwayat pembayaran</div>
            <table class="table">
                <thead><tr><th>Waktu</th><th>Jenis</th><th>Metode</th><th class="num">Nominal</th><th>Oleh</th><th></th></tr></thead>
                <tbody>
                @forelse ($rental->payments as $p)
                    <tr>
                        <td>{{ $p->paid_at->format('d/m/Y H:i') }}</td>
                        <td>{{ strtoupper($p->type) }}</td>
                        <td>{{ $p->account->name }}</td>
                        <td class="num">{{ rupiah($p->amount) }}</td>
                        <td>{{ $p->user?->name }}</td>
                        <td>
                            <form method="POST" action="{{ route('rentals.payments.destroy', $p) }}" onsubmit="return confirm('Hapus pembayaran ini beserta jurnalnya?')">@csrf @method('DELETE')<button class="text-xs text-rose-600">Hapus</button></form>
                        </td>
                    </tr>
                @empty <tr><td colspan="6" class="text-slate-500">Belum ada pembayaran.</td></tr> @endforelse
                </tbody>
            </table>
        </div>

        <details class="card card-body">
            <summary class="cursor-pointer text-sm font-semibold text-slate-700">Jurnal otomatis ({{ $journals->count() }})</summary>
            @foreach ($journals as $j)
                <div class="mt-3 text-sm">
                    <a href="{{ route('journals.show', $j) }}" class="font-medium text-brand-600">{{ $j->number }}</a> · {{ tgl($j->date) }} · {{ $j->description }}
                    <table class="table mt-1">
                        @foreach ($j->lines as $l)
                            <tr><td class="{{ $l->credit > 0 ? 'pl-8' : '' }}">{{ $l->account->code }} {{ $l->account->name }}</td><td class="num">{{ num($l->debit) }}</td><td class="num">{{ num($l->credit) }}</td></tr>
                        @endforeach
                    </table>
                </div>
            @endforeach
        </details>
    </div>

    <div class="space-y-4">
        @if ($rental->status !== 'batal')
        <form method="POST" action="{{ route('rentals.payments.store', $rental) }}" class="card card-body space-y-3">
            @csrf
            <div class="card-title mb-0">Terima pembayaran</div>
            <div><label class="label">Nominal</label><input type="number" name="amount" value="{{ max(0, $rental->balance()) }}" class="input" required></div>
            <div><label class="label">Metode</label>
                <select name="account_id" class="input">@foreach ($cashAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
            <div><label class="label">Waktu</label><input type="datetime-local" name="paid_at" value="{{ now()->format('Y-m-d\TH:i') }}" class="input"></div>
            <div><label class="label">Catatan</label><input name="notes" class="input"></div>
            <button class="btn-primary w-full">Simpan Pembayaran</button>
            <p class="text-xs text-slate-500">Isi nominal negatif untuk mencatat pengembalian dana.</p>
        </form>
        @endif

        @if ($rental->status === 'booking')
            <form method="POST" action="{{ route('rentals.pickup', $rental) }}" class="card card-body space-y-3">
                @csrf
                <div class="card-title mb-0">Alat diambil customer</div>
                <input type="datetime-local" name="picked_up_at" value="{{ now()->format('Y-m-d\TH:i') }}" class="input">
                <button class="btn-success w-full">Proses Ambil Alat</button>
                <p class="text-xs text-slate-500">Pendapatan sewa diakui saat alat diambil. DP otomatis dipindah dari Uang Muka.</p>
            </form>
            <form method="POST" action="{{ route('rentals.cancel', $rental) }}" class="card card-body space-y-3" onsubmit="return confirm('Batalkan booking ini?')">
                @csrf
                <div class="card-title mb-0">Batalkan booking</div>
                @if ($rental->paid > 0)
                    <select name="dp_action" class="input">
                        <option value="refund">DP {{ rupiah($rental->paid) }} dikembalikan</option>
                        <option value="forfeit">DP hangus (jadi pendapatan lain-lain)</option>
                    </select>
                    <select name="account_id" class="input">@foreach ($cashAccounts as $a)<option value="{{ $a->id }}">Refund dari: {{ $a->name }}</option>@endforeach</select>
                @else
                    <input type="hidden" name="dp_action" value="forfeit">
                @endif
                <button class="btn-danger w-full">Batalkan</button>
            </form>
        @endif

        @if ($rental->status === 'disewa')
            <form method="POST" action="{{ route('rentals.return', $rental) }}" class="card card-body space-y-3">
                @csrf
                <div class="card-title mb-0">Pengembalian alat</div>
                <div><label class="label">Waktu kembali</label><input type="datetime-local" name="returned_at" id="returned_at" value="{{ now()->format('Y-m-d\TH:i') }}" class="input"></div>
                @foreach ($rental->items as $i)
                    <div><label class="label">{{ $i->unit->name }}</label>
                        <select name="conditions[{{ $i->id }}]" class="input"><option value="normal">Normal</option><option value="rusak">Rusak</option><option value="hilang">Hilang</option></select></div>
                @endforeach
                <div><label class="label">Denda keterlambatan <span id="late_info" class="text-rose-600">@if ($late['hours']) ({{ $late['hours'] }} jam terlambat) @endif</span></label>
                    <input type="number" name="late_fee" id="late_fee" value="{{ $late['fee'] }}" min="0" class="input">
                    <p class="text-[11px] text-slate-500 mt-1">Otomatis: jam terlambat × {{ rupiah($hourlyRate) }}/jam (harga 24 jam ÷ 24), toleransi {{ config('erp.late_fee.grace_minutes') }} menit. Boleh diubah.</p></div>
                <div><label class="label">Denda kerusakan / kehilangan</label><input type="number" name="damage_fee" value="0" min="0" class="input"></div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="has_issue" value="1"> Tandai bermasalah</label>
                <button class="btn-success w-full">Proses Pengembalian</button>
            </form>
        @endif
    </div>
</div>
@endsection
@if ($rental->status === 'disewa')
@push('scripts')
<script>
(() => {
    const due = new Date(@json($rental->due_at->format('Y-m-d\TH:i:s'))), rate = {{ $hourlyRate }}, grace = {{ (int) config('erp.late_fee.grace_minutes') }}, round = {{ (int) config('erp.late_fee.round_to') }};
    const input = document.getElementById('returned_at'), fee = document.getElementById('late_fee'), info = document.getElementById('late_info');
    input.addEventListener('change', () => {
        const min = Math.max(0, Math.round((new Date(input.value) - due) / 60000));
        const hours = min > grace ? Math.ceil(min / 60) : 0;
        fee.value = hours ? Math.ceil(hours * rate / round) * round : 0;
        info.textContent = hours ? `(${hours} jam terlambat)` : '';
    });
})();
</script>
@endpush
@endif
