@extends('layouts.app')
@section('actions')<a href="{{ route('catalog.index') }}" target="_blank" class="btn-secondary">Lihat katalog publik</a>@endsection
@section('content')
<div class="card overflow-x-auto">
    <div class="card-body pb-2"><div class="card-title mb-0">Bukti transfer menunggu verifikasi ({{ $proofs->count() }})</div></div>
    <table class="table">
        <thead><tr><th>Dikirim</th><th>Booking</th><th>Customer</th><th>Pengirim</th><th class="num">Nominal</th><th>Bukti</th><th>Tindakan</th></tr></thead>
        @forelse ($proofs as $p)
            <tr>
                <td class="whitespace-nowrap">{{ $p->created_at->format('d/m H:i') }}</td>
                <td><a class="text-brand-600" href="{{ route('rentals.show', $p->rental_id) }}">{{ $p->rental->number }}</a><div class="text-xs text-slate-500">Sisa {{ rupiah($p->rental->balance()) }}</div></td>
                <td>{{ $p->customer->name }}<div class="text-xs text-slate-500">{{ $p->customer->phone }}</div></td>
                <td>{{ $p->sender_name ?: '-' }}</td>
                <td class="num">{{ rupiah($p->amount) }}</td>
                <td><a class="text-brand-600 text-sm" href="{{ route('online-bookings.proof', $p) }}" target="_blank">Buka</a></td>
                <td class="space-y-2 min-w-72">
                    <form method="POST" action="{{ route('online-bookings.approve', $p) }}" class="flex gap-1">@csrf
                        <select name="account_id" class="input" required><option value="">Masuk ke rekening…</option>@foreach ($cashAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                        <input type="number" name="amount" value="{{ (float) $p->amount }}" min="1" class="input w-28" required>
                        <button class="btn-success btn-sm">Terima</button>
                    </form>
                    <form method="POST" action="{{ route('online-bookings.reject', $p) }}" class="flex gap-1">@csrf
                        <input name="reject_reason" class="input" placeholder="Alasan tolak (dikirim ke member)" required>
                        <button class="btn-danger btn-sm">Tolak</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-slate-500">Tidak ada bukti yang menunggu.</td></tr>
        @endforelse
    </table>
</div>
<div class="card overflow-x-auto">
    <div class="card-body pb-2"><div class="card-title mb-0">Menunggu pembayaran ({{ $awaiting->count() }})</div></div>
    <table class="table">
        <thead><tr><th>Booking</th><th>Customer</th><th>Ambil</th><th class="num">Total</th><th>Batas bayar</th><th></th></tr></thead>
        @forelse ($awaiting as $r)
            <tr>
                <td><a class="text-brand-600" href="{{ route('rentals.show', $r) }}">{{ $r->number }}</a></td>
                <td>{{ $r->customer->name }}</td>
                <td class="whitespace-nowrap">{{ $r->pickup_at->format('d/m H:i') }}</td>
                <td class="num">{{ rupiah($r->total) }}</td>
                <td class="whitespace-nowrap">{{ $r->payment_due_at?->format('d/m H:i') }}</td>
                <td class="text-right">@if ($r->customer->phone)<a class="text-sm text-brand-600" target="_blank" href="{{ wa_link($r->customer->phone, "Halo kak {nama}, booking {$r->number} di Omah Visual menunggu pembayaran sampai {$r->payment_due_at?->format('d/m H:i')}. Bukti transfer bisa diunggah di halaman Akun saya ya kak 🙏", $r->customer->name) }}">Ingatkan via WA</a>@endif</td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-slate-500">Tidak ada.</td></tr>
        @endforelse
    </table>
</div>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <div class="card overflow-x-auto">
        <div class="card-body pb-2"><div class="card-title mb-0">Booking online terbaru</div></div>
        <table class="table">
            <thead><tr><th>Booking</th><th>Customer</th><th>Ambil</th><th>Status</th></tr></thead>
            @foreach ($recent as $r)
                <tr><td><a class="text-brand-600" href="{{ route('rentals.show', $r) }}">{{ $r->number }}</a></td><td>{{ $r->customer->name }}</td><td>{{ $r->pickup_at->format('d/m H:i') }}</td><td>{{ $r->status_label }}</td></tr>
            @endforeach
        </table>
    </div>
    <div class="card overflow-x-auto">
        <div class="card-body pb-2"><div class="card-title mb-0">Verifikasi terakhir</div></div>
        <table class="table">
            <thead><tr><th>Waktu</th><th>Booking</th><th class="num">Nominal</th><th>Hasil</th><th>Oleh</th></tr></thead>
            @foreach ($reviewed as $p)
                <tr><td>{{ $p->reviewed_at?->format('d/m H:i') }}</td><td>{{ $p->rental->number }}</td><td class="num">{{ rupiah($p->amount) }}</td><td>{{ \App\Models\PaymentProof::STATUSES[$p->status] }}</td><td>{{ $p->reviewer?->name }}</td></tr>
            @endforeach
        </table>
    </div>
</div>
@endsection
