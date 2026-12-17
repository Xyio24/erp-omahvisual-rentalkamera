@extends('layouts.app')
@php
    $seg = \App\Services\CustomerAnalytics::SEGMENTS[$stats->segment_key];
    $canRent = auth()->user()->hasRole('kasir', 'akuntan');
@endphp
@section('actions')
    @if ($customer->phone)<a href="{{ $customer->waLink() }}" target="_blank" class="btn-secondary">WhatsApp</a>@endif
    <a href="{{ route('customers.edit', $customer) }}" class="btn-secondary">Ubah</a>
    @if ($canRent)<a href="{{ route('rentals.create', ['customer_id' => $customer->id]) }}" class="btn-primary">+ Sewa</a>@endif
@endsection
@section('content')
<div class="grid grid-cols-2 md:grid-cols-6 gap-4">
    <div class="card card-body"><div class="text-xs text-slate-500">Segmen RFM</div><div class="mt-1"><span class="{{ $seg['badge'] }}">{{ $seg['label'] }}</span></div><div class="text-xs text-slate-500 mt-1">{{ $seg['desc'] }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Tier loyalitas</div><div class="text-lg font-semibold">{{ $stats->tier?->name ?? '-' }}</div>
        @if ($stats->tier?->benefit)<div class="text-xs text-slate-500">{{ $stats->tier->benefit }}</div>@endif</div>
    <div class="card card-body"><div class="text-xs text-slate-500">Poin loyalitas</div><div class="text-lg font-semibold">{{ number_format($pointBalance, 0, ',', '.') }}</div>
        <div class="text-xs text-slate-500">≈ {{ rupiah($pointBalance * \App\Services\LoyaltyPointService::settings()['value']) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Jumlah sewa</div><div class="text-lg font-semibold">{{ $stats->rental_count }}x</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Total belanja</div><div class="text-lg font-semibold">{{ rupiah($stats->total_spent) }}</div>
        @if ($stats->rental_count)<div class="text-xs text-slate-500">rata-rata {{ rupiah($stats->total_spent / $stats->rental_count) }}</div>@endif</div>
    <div class="card card-body"><div class="text-xs text-slate-500">Sewa terakhir</div><div class="text-lg font-semibold">{{ $stats->last_rental_at ? tgl($stats->last_rental_at) : '-' }}</div>
        @if ($stats->recency_days !== null)<div class="text-xs text-slate-500">{{ $stats->recency_days }} hari lalu</div>@endif</div>
</div>
<div class="card card-body text-sm"><span class="font-medium">Saran tindakan:</span> {{ $seg['action'] }}</div>
@if (auth()->user()->hasRole('kasir'))
    <div class="card card-body text-sm flex flex-wrap items-center gap-3">
        <span><span class="font-medium">Akun member katalog:</span> {{ $customer->hasAccount() ? 'aktif'.($customer->last_login_at ? ', terakhir masuk '.$customer->last_login_at->format('d/m/Y H:i') : '') : 'belum ada' }}.</span>
        <form method="POST" action="{{ route('customers.activation-link', $customer) }}">@csrf<button class="btn-secondary btn-sm">{{ $customer->hasAccount() ? 'Buat link reset password' : 'Buat link aktivasi' }}</button></form>
        @if (session('activation_link'))
            <input readonly value="{{ session('activation_link') }}" class="input flex-1 min-w-64" onclick="this.select()">
            @if ($customer->phone)<a target="_blank" class="btn-primary btn-sm" href="{{ wa_link($customer->phone, 'Halo kak {nama}, ini link untuk membuat password akun member Omah Visual (berlaku 3 hari): '.session('activation_link'), $customer->name) }}">Kirim via WhatsApp</a>@endif
        @endif
    </div>
@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 space-y-4">
        <div class="card card-body grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
            <div><div class="label">Telepon</div>{{ $customer->phone }}</div>
            <div><div class="label">NIK</div>{{ $customer->id_number ?: '-' }}</div>
            <div><div class="label">Instagram</div>{{ $customer->instagram ?: '-' }}</div>
            <div><div class="label">Kategori</div>{{ \App\Models\Customer::SEGMENTS[$customer->segment] ?? '-' }}
                @if ($customer->is_member)<span class="badge-blue">Member</span>@endif @if ($customer->is_blacklisted)<span class="badge-red">Blacklist</span>@endif</div>
            <div><div class="label">Tanggal lahir</div>{{ $customer->birth_date ? tgl($customer->birth_date) : '-' }}</div>
            <div><div class="label">Sumber</div>{{ \App\Models\Customer::SOURCES[$customer->source] ?? '-' }}</div>
            <div><div class="label">Kampanye</div>{{ $customer->campaign?->name ?? '-' }}</div>
            <div><div class="label">Tag</div>{{ $customer->tags ?: '-' }}</div>
            <div class="col-span-2"><div class="label">Alamat</div>{{ $customer->address ?: '-' }}</div>
            <div class="col-span-2"><div class="label">Catatan</div>{{ $customer->notes ?: '-' }}</div>
        </div>
        <div class="card overflow-x-auto">
            <div class="card-body pb-0"><div class="card-title">Riwayat sewa</div></div>
            <table class="table">
                <thead><tr><th>Invoice</th><th>Ambil</th><th>Status</th><th>Promo</th><th class="num">Total</th><th class="num">Sisa</th></tr></thead>
                @forelse ($rentals as $r)
                    <tr><td>@if ($canRent)<a href="{{ route('rentals.show', $r) }}" class="text-brand-600">{{ $r->number }}</a>@else {{ $r->number }} @endif</td><td>{{ $r->pickup_at->format('d/m/Y H:i') }}</td>
                        <td>@include('rentals.status', ['r' => $r])</td><td>{{ $r->promo?->code ?? '' }}</td><td class="num">{{ rupiah($r->total) }}</td><td class="num">{{ num($r->balance()) }}</td></tr>
                @empty <tr><td colspan="6" class="text-slate-500">Belum ada transaksi.</td></tr> @endforelse
            </table>
        </div>
        {{ $rentals->links() }}
    </div>

    <div class="space-y-4">
        <form method="POST" action="{{ route('customers.interactions.store', $customer) }}" class="card card-body space-y-3">
            @csrf
            <div class="card-title mb-0">Catat kontak / follow-up</div>
            <div class="grid grid-cols-2 gap-2">
                <select name="channel" class="input">@foreach (\App\Models\CustomerInteraction::CHANNELS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                <select name="purpose" class="input">@foreach (\App\Models\CustomerInteraction::PURPOSES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
            </div>
            <textarea name="note" rows="2" class="input" placeholder="Hasil obrolan, mis. tertarik sewa Sony A7III bulan depan"></textarea>
            <div class="grid grid-cols-2 gap-2">
                <div><label class="label">Ingatkan follow-up tgl</label><input type="date" name="follow_up_date" class="input"></div>
                <div><label class="label">Judul pengingat</label><input name="follow_up_title" class="input" placeholder="opsional"></div>
            </div>
            <button class="btn-primary">Simpan</button>
        </form>

        @if ($reminders->isNotEmpty())
        <div class="card card-body">
            <div class="card-title">Pengingat aktif</div>
            @foreach ($reminders as $rm)
                <div class="flex items-center justify-between gap-2 py-1.5 border-b border-slate-100 text-sm">
                    <div><div>{{ $rm->title }}</div><div class="text-xs text-slate-500">{{ tgl($rm->due_date) }}</div></div>
                    <form method="POST" action="{{ route('reminders.done', $rm) }}">@csrf<button class="btn-secondary btn-sm">Selesai</button></form>
                </div>
            @endforeach
        </div>
        @endif

        <div class="card card-body">
            <div class="card-title">Riwayat kontak</div>
            @forelse ($interactions as $i)
                <div class="py-2 border-b border-slate-100 text-sm">
                    <div class="flex justify-between gap-2"><span class="font-medium">{{ \App\Models\CustomerInteraction::PURPOSES[$i->purpose] ?? $i->purpose }}</span>
                        <span class="text-xs text-slate-500">{{ $i->interacted_at->format('d/m/Y H:i') }}</span></div>
                    <div class="text-xs text-slate-500">{{ \App\Models\CustomerInteraction::CHANNELS[$i->channel] ?? $i->channel }} · {{ $i->user?->name }}</div>
                    @if ($i->note)<div class="mt-1">{{ $i->note }}</div>@endif
                </div>
            @empty <div class="text-sm text-slate-500">Belum ada catatan kontak.</div> @endforelse
        </div>

        <div class="card card-body">
            <div class="card-title">Riwayat poin</div>
            @forelse ($pointHistory as $p)
                <div class="flex justify-between gap-2 py-1.5 border-b border-slate-100 text-sm">
                    <div>{{ $p->note ?: \App\Models\LoyaltyPoint::TYPES[$p->type] }}<div class="text-xs text-slate-500">{{ $p->created_at->format('d/m/Y') }} · {{ \App\Models\LoyaltyPoint::TYPES[$p->type] }}</div></div>
                    <span class="tabular-nums font-medium">{{ $p->points > 0 ? '+' : '' }}{{ number_format($p->points, 0, ',', '.') }}</span>
                </div>
            @empty <div class="text-sm text-slate-500">Belum ada poin.</div> @endforelse
            @if (auth()->user()->hasRole('marketing'))
                <form method="POST" action="{{ route('marketing.points.adjust', $customer) }}" class="grid grid-cols-3 gap-2 mt-3">
                    @csrf
                    <input type="number" name="points" class="input text-right" placeholder="+/- poin" required>
                    <input name="note" class="input col-span-2" placeholder="Alasan, mis. bonus ulang tahun" required>
                    <button class="btn-secondary btn-sm col-span-3">Sesuaikan poin</button>
                </form>
            @endif
        </div>

        @if ($hampers->isNotEmpty())
        <div class="card card-body">
            <div class="card-title">Hampers</div>
            @foreach ($hampers as $h)
                <div class="flex justify-between py-1 text-sm border-b border-slate-100"><span>{{ $h->program->name }}</span><span class="{{ \App\Models\HamperRecipient::BADGES[$h->status] }}">{{ \App\Models\HamperRecipient::STATUSES[$h->status] }}</span></div>
            @endforeach
        </div>
        @endif
    </div>
</div>
@endsection
