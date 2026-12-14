@extends('layouts.app')
@section('actions')@if (auth()->user()->hasRole('pic', 'akuntan'))<a href="{{ route('units.edit', $unit) }}" class="btn-secondary">Ubah</a>@endif @endsection
@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 space-y-4">
        <div class="card card-body grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
            <div><div class="label">Kode</div>{{ $unit->code ?: '-' }}</div>
            <div><div class="label">Status</div>{{ \App\Models\RentalUnit::STATUSES[$unit->status] }}</div>
            <div><div class="label">Posisi</div>{{ $unit->position ?: '-' }}</div>
            <div><div class="label">Pemilik</div>{{ $unit->owner_type === 'investor' ? 'Investor: '.$unit->investor?->name.' ('.$unit->investorShare().'%)' : 'Omah Visual' }}</div>
            <div><div class="label">Harga 24/12/6 jam</div>{{ num($unit->price_24h) }} / {{ num($unit->price_12h) }} / {{ num($unit->price_6h) }}</div>
            <div><div class="label">Harga member</div>{{ num($unit->price_member) }}</div>
            <div><div class="label">Total pendapatan unit</div>{{ rupiah($revenue) }}</div>
            <div><div class="label">Aset</div>@if ($unit->asset)<a class="text-brand-600" href="{{ route('assets.show', $unit->asset) }}">{{ $unit->asset->name }}</a>@else - @endif</div>
            <div class="col-span-4"><div class="label">Kelengkapan</div>{{ $unit->completeness ?: '-' }}</div>
        </div>
        <div class="card"><div class="card-body pb-2 card-title">Riwayat sewa</div>
            <table class="table">
                <thead><tr><th>Invoice</th><th>Customer</th><th>Ambil</th><th>Kondisi kembali</th><th class="num">Subtotal</th></tr></thead>
                @forelse ($history as $h)
                    <tr><td><a class="text-brand-600" href="{{ route('rentals.show', $h->rental) }}">{{ $h->rental->number }}</a></td><td>{{ $h->rental->customer->name }}</td><td>{{ $h->rental->pickup_at->format('d/m/Y') }}</td><td>{{ $h->return_condition ?? '-' }}</td><td class="num">{{ rupiah($h->subtotal) }}</td></tr>
                @empty <tr><td colspan="5" class="text-slate-500">Belum pernah disewa.</td></tr> @endforelse
            </table>
        </div>
        <div class="card"><div class="card-body pb-2 card-title">Log PIC</div>
            <table class="table">
                <thead><tr><th>Tanggal</th><th>Jenis</th><th>Catatan</th><th class="num">Biaya</th><th>Oleh</th></tr></thead>
                @forelse ($unit->logs->sortByDesc('date') as $l)
                    <tr><td>{{ tgl($l->date) }}</td><td>{{ \App\Models\UnitLog::TYPES[$l->type] }}</td><td>{{ $l->notes }}</td><td class="num">{{ num($l->cost) }}</td><td>{{ $l->user?->name }}</td></tr>
                @empty <tr><td colspan="5" class="text-slate-500">Belum ada log.</td></tr> @endforelse
            </table>
        </div>
    </div>
    @if (auth()->user()->hasRole('pic', 'akuntan'))
    <form method="POST" action="{{ route('units.logs.store', $unit) }}" class="card card-body space-y-3 self-start">
        @csrf
        <div class="card-title mb-0">Catat log unit</div>
        <div><label class="label">Tanggal</label><input type="date" name="date" value="{{ now()->toDateString() }}" class="input"></div>
        <div><label class="label">Jenis</label><select name="type" class="input">@foreach (\App\Models\UnitLog::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
        <div><label class="label">Biaya (opsional)</label><input type="number" name="cost" min="0" class="input"></div>
        <div><label class="label">Dibayar dari</label><select name="payment_account_id" class="input"><option value="">-</option>@foreach ($cashAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
        <div><label class="label">Catatan</label><textarea name="notes" class="input" rows="2"></textarea></div>
        <button class="btn-primary w-full">Simpan Log</button>
        <p class="text-xs text-slate-500">Biaya maintenance otomatis dijurnal ke Beban Maintenance.</p>
    </form>
    @endif
</div>
@endsection
