@extends('layouts.app')
@section('actions')
    <a href="{{ route('ga-requests.create', ['category' => 'kendaraan', 'vehicle' => $vehicle->id, 'title' => 'Servis '.$vehicle->plate_number]) }}" class="btn-primary">Ajukan servis / perbaikan</a>
    <a href="{{ route('vehicles.edit', $vehicle) }}" class="btn-secondary">Ubah</a>
@endsection
@section('content')
@if ($reminders)
    <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 space-y-1">
        @foreach ($reminders as $r)<div><span class="{{ $r['overdue'] ? 'badge-red' : 'badge-amber' }}">{{ $r['label'] }}</span> {{ $r['text'] }}</div>@endforeach
    </div>
@endif
<div class="card card-body grid grid-cols-2 md:grid-cols-5 gap-4 text-sm">
    <div><div class="label">Jenis / tahun</div>{{ \App\Models\Vehicle::TYPES[$vehicle->type] }} {{ $vehicle->brand }} {{ $vehicle->year }}</div>
    <div><div class="label">Pemegang</div>{{ $vehicle->holder ?: '-' }}</div>
    <div><div class="label">KM saat ini</div>{{ number_format($vehicle->current_km, 0, ',', '.') }}</div>
    <div><div class="label">Servis terakhir</div>{{ tgl($vehicle->last_service_date, 'd/m/Y') }}{{ $vehicle->last_service_km ? ' · '.number_format($vehicle->last_service_km, 0, ',', '.').' km' : '' }}</div>
    <div><div class="label">Biaya tahun ini</div>{{ rupiah($yearCost) }}</div>
    @foreach (\App\Models\Vehicle::DUE_FIELDS as $f => $label)<div><div class="label">{{ $label }}</div>{{ tgl($vehicle->{$f}, 'd/m/Y') }}</div>@endforeach
    <div><div class="label">Status</div>{{ $vehicle->status_label }}</div>
</div>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <form method="POST" enctype="multipart/form-data" action="{{ route('vehicles.logs.store', $vehicle) }}" class="card card-body space-y-3 self-start">@csrf
        <div class="card-title mb-0">Catat BBM / tol / biaya / KM</div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Tanggal</label><input type="date" name="date" value="{{ old('date', now()->toDateString()) }}" class="input" required></div>
            <div><label class="label">Jenis</label><select name="type" class="input">@foreach (\App\Models\VehicleLog::TYPES as $k => $v)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div><label class="label">KM odometer</label><input type="number" name="km" min="0" value="{{ old('km') }}" class="input"></div>
            <div><label class="label">Nominal</label><input type="number" name="amount" min="0" value="{{ old('amount') }}" class="input text-right"></div>
        </div>
        <div><label class="label">Akun beban</label><select name="expense_account_id" class="input">@foreach ($expenseAccounts as $a)<option value="{{ $a->id }}" @selected(old('expense_account_id', $defaultExpense) == $a->id)>{{ $a->code }} · {{ $a->name }}</option>@endforeach</select></div>
        <div><label class="label">Dibayar dari</label><select name="payment_account_id" class="input">@foreach ($cashAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
        <div><label class="label">Keterangan</label><input name="notes" value="{{ old('notes') }}" class="input" placeholder="mis. Pertalite antar alat ke Batu"></div>
        <div><label class="label">Foto nota</label><input type="file" name="receipt" accept="image/*" capture="environment" class="input"></div>
        <button class="btn-primary">Simpan</button>
        <p class="text-xs text-slate-500">Bila ada nominal: otomatis dijurnal Dr akun beban — Kr akun pembayaran. Servis besar / pajak sebaiknya lewat "Ajukan servis" agar disetujui Owner.</p>
    </form>
    <div class="card lg:col-span-2 overflow-x-auto self-start">
        <table class="table">
            <thead><tr><th>Tanggal</th><th>Jenis</th><th class="num">KM</th><th>Keterangan</th><th class="num">Nominal</th><th></th></tr></thead>
            @forelse ($logs as $l)
                <tr>
                    <td class="whitespace-nowrap">{{ tgl($l->date, 'd/m/Y') }}</td>
                    <td class="text-xs">{{ $l->type_label }}</td>
                    <td class="num">{{ $l->km ? number_format($l->km, 0, ',', '.') : '-' }}</td>
                    <td class="text-xs">{{ $l->notes }}
                        @if ($l->gaRequest)<div><a href="{{ route('ga-requests.show', $l->gaRequest) }}" class="text-brand-600">{{ $l->gaRequest->number }}</a></div>@endif
                        @if ($l->receipt_path)<a href="{{ asset('storage/'.$l->receipt_path) }}" target="_blank" class="text-brand-600">nota</a>@endif
                        <div class="text-slate-400">{{ $l->user?->name }}</div></td>
                    <td class="num">{{ num($l->amount) }}</td>
                    <td class="text-xs">@unless ($l->ga_request_id)<form method="POST" action="{{ route('vehicles.logs.destroy', $l) }}" onsubmit="return confirm('Hapus catatan ini beserta jurnalnya?')">@csrf @method('DELETE')<button class="text-rose-600">Hapus</button></form>@endunless</td>
                </tr>
            @empty <tr><td colspan="6" class="text-center text-slate-500 py-6">Belum ada catatan.</td></tr> @endforelse
        </table>
        <div class="p-3">{{ $logs->links() }}</div>
    </div>
</div>
@if ($requests->isNotEmpty())
<div class="card card-body">
    <div class="card-title">Pengajuan GA kendaraan ini</div>
    <table class="table">@foreach ($requests as $r)<tr><td class="whitespace-nowrap">{{ tgl($r->date, 'd/m/Y') }}</td><td><a href="{{ route('ga-requests.show', $r) }}" class="text-brand-600">{{ $r->title }}</a></td><td class="num">{{ num($r->actual_cost ?? $r->estimated_cost) }}</td><td><span class="{{ $r->status_badge }}">{{ $r->status_label }}</span></td></tr>@endforeach</table>
</div>
@endif
@endsection
