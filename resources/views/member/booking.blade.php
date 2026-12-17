@extends('layouts.public', ['title' => 'Booking '.$rental->number])
@section('content')
<a href="{{ route('member.account') }}" class="text-sm text-brand-600">← Booking saya</a>
<div class="flex flex-wrap items-center justify-between gap-2">
    <h1 class="text-2xl font-semibold tracking-tight">Booking {{ $rental->number }}</h1>
    <span class="{{ $rental->status === 'batal' ? 'badge-red' : ($rental->balance() <= 0 ? 'badge-green' : 'badge-amber') }}">{{ $rental->status_label }}</span>
</div>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 space-y-4">
        <div class="card card-body grid grid-cols-2 gap-3 text-sm">
            <div><div class="label">Ambil alat</div>{{ $rental->pickup_at->format('d/m/Y H:i') }}</div>
            <div><div class="label">Kembali</div>{{ $rental->due_at->format('d/m/Y H:i') }}</div>
            <div><div class="label">Jaminan</div>{{ $rental->guarantee ?: '-' }}</div>
            @if ($rental->status === 'booking' && $rental->payment_due_at && (float) $rental->paid <= 0)
                <div><div class="label">Batas pembayaran</div><span class="text-rose-600 font-medium">{{ $rental->payment_due_at->format('d/m/Y H:i') }}</span></div>
            @endif
        </div>
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>Alat</th><th>Tarif</th><th class="num">Durasi</th><th class="num">Subtotal</th></tr></thead>
                @foreach ($rental->items as $i)
                    <tr><td>{{ $i->unit->catalogProduct?->name ?? $i->unit->name }}</td><td>{{ \App\Models\RentalUnit::RATE_TYPES[$i->rate_type] ?? $i->rate_type }}</td><td class="num">{{ (float) $i->quantity }}x</td><td class="num">{{ rupiah($i->subtotal) }}</td></tr>
                @endforeach
                @if ($rental->discount > 0)<tr><td colspan="3" class="text-right">Diskon</td><td class="num">-{{ rupiah($rental->discount) }}</td></tr>@endif
                @if ($rental->late_fee + $rental->damage_fee > 0)<tr><td colspan="3" class="text-right">Denda</td><td class="num">{{ rupiah($rental->late_fee + $rental->damage_fee) }}</td></tr>@endif
                <tr class="font-semibold"><td colspan="3" class="text-right">Total</td><td class="num">{{ rupiah($rental->total) }}</td></tr>
                <tr><td colspan="3" class="text-right">Sudah dibayar</td><td class="num">{{ rupiah($rental->paid) }}</td></tr>
                @if ($pending > 0)<tr><td colspan="3" class="text-right">Menunggu verifikasi</td><td class="num">{{ rupiah($pending) }}</td></tr>@endif
                <tr class="font-semibold"><td colspan="3" class="text-right">Sisa tagihan</td><td class="num">{{ $rental->status === 'batal' ? '-' : rupiah($rental->balance()) }}</td></tr>
            </table>
        </div>
        <div class="card overflow-x-auto">
            <div class="card-body pb-2"><div class="card-title mb-0">Bukti transfer</div></div>
            <table class="table">
                <thead><tr><th>Dikirim</th><th class="num">Nominal</th><th>Status</th><th></th></tr></thead>
                @forelse ($rental->paymentProofs as $p)
                    <tr>
                        <td>{{ $p->created_at->format('d/m/Y H:i') }}</td>
                        <td class="num">{{ rupiah($p->amount) }}</td>
                        <td>{{ \App\Models\PaymentProof::STATUSES[$p->status] }}@if ($p->reject_reason)<div class="text-xs text-rose-600">{{ $p->reject_reason }}</div>@endif</td>
                        <td class="text-right"><a class="text-brand-600 text-sm" href="{{ route('member.proofs.file', $p) }}" target="_blank">Lihat</a></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-slate-500">Belum ada.</td></tr>
                @endforelse
            </table>
        </div>
    </div>
    <div class="space-y-4">
        @if ($rental->status !== 'batal' && $open > 0)
            <form method="POST" action="{{ route('member.bookings.proof', $rental) }}" enctype="multipart/form-data" class="card card-body space-y-3">
                @csrf
                <div class="card-title mb-0">Bayar</div>
                @if ($bankInfo)<div class="text-sm whitespace-pre-line rounded-lg bg-slate-100 p-3">{{ $bankInfo }}</div>@endif
                <p class="text-sm">Sisa tagihan <b>{{ rupiah($open) }}</b>@if ($minimumDp), minimal transfer pertama <b>{{ rupiah($minimumDp) }}</b>@endif.</p>
                <div><label class="label">Nominal yang ditransfer</label><input type="number" name="amount" value="{{ old('amount', $minimumDp ?? $open) }}" min="1" max="{{ $open }}" class="input" required></div>
                <div><label class="label">Nama pemilik rekening pengirim</label><input name="sender_name" value="{{ old('sender_name') }}" class="input"></div>
                <div><label class="label">Foto / PDF bukti transfer (maks. 5 MB)</label><input type="file" name="file" accept="image/*,application/pdf" class="input" required></div>
                <button class="btn-primary w-full">Kirim bukti transfer</button>
            </form>
        @endif
        @if ($rental->status === 'booking' && (float) $rental->paid <= 0 && $pending <= 0)
            <form method="POST" action="{{ route('member.bookings.cancel', $rental) }}" onsubmit="return confirm('Batalkan booking ini?')" class="card card-body">
                @csrf
                <button class="btn-danger w-full">Batalkan booking</button>
            </form>
        @endif
        @if ($whatsapp)
            <a class="btn-secondary w-full text-center" target="_blank" rel="noopener" href="{{ wa_link($whatsapp, "Halo admin, saya mau tanya soal booking {$rental->number}.") }}">Hubungi admin</a>
        @endif
    </div>
</div>
@endsection
