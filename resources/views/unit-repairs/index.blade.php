@extends('layouts.app')
@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 space-y-4">
        <div class="card overflow-x-auto">
            <div class="card-body pb-2"><div class="card-title mb-0">Sedang diservis ({{ $open->count() }})</div></div>
            <table class="table">
                <thead><tr><th>Unit</th><th>Dikirim</th><th>Tempat servis</th><th>Keluhan</th><th>Estimasi</th><th></th></tr></thead>
                @forelse ($open as $r)
                    <tr>
                        <td>{{ $r->unit->label }}</td>
                        <td class="whitespace-nowrap">{{ tgl($r->sent_at) }}</td>
                        <td>{{ $r->workshop ?: '-' }}</td>
                        <td class="text-xs">{{ $r->complaint }}</td>
                        <td class="whitespace-nowrap {{ $r->isOverdue() ? 'text-rose-600 font-medium' : '' }}">{{ $r->estimated_done_at ? tgl($r->estimated_done_at) : '-' }}</td>
                        <td class="text-right"><button type="button" class="btn-secondary btn-sm" onclick="document.getElementById('finish-{{ $r->id }}').classList.toggle('hidden')">Tutup servis</button></td>
                    </tr>
                    <tr id="finish-{{ $r->id }}" class="hidden">
                        <td colspan="6">
                            <form method="POST" action="{{ route('unit-repairs.finish', $r) }}" class="grid grid-cols-2 md:grid-cols-5 gap-2 items-end">
                                @csrf
                                <div><label class="label">Hasil</label><select name="status" class="input">@foreach (['selesai', 'gagal', 'batal'] as $s)<option value="{{ $s }}">{{ \App\Models\UnitRepair::STATUSES[$s] }}</option>@endforeach</select></div>
                                <div><label class="label">Tanggal</label><input type="date" name="finished_at" value="{{ now()->toDateString() }}" class="input" required></div>
                                <div><label class="label">Biaya</label><input type="number" name="cost" min="0" class="input"></div>
                                <div><label class="label">Dibayar dari</label><select name="payment_account_id" class="input"><option value="">-</option>@foreach ($cashAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
                                <div><label class="label">Catatan hasil</label><input name="result_notes" class="input"></div>
                                <div class="col-span-2 md:col-span-5"><button class="btn-primary btn-sm">Simpan</button></div>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-slate-500">Tidak ada alat yang sedang diservis.</td></tr>
                @endforelse
            </table>
        </div>
        <div class="card overflow-x-auto">
            <div class="card-body pb-2 flex justify-between"><div class="card-title mb-0">Riwayat servis</div><div class="text-sm text-slate-500">Biaya bulan ini: {{ rupiah($monthCost) }}</div></div>
            <table class="table">
                <thead><tr><th>Unit</th><th>Dikirim</th><th>Selesai</th><th>Hasil</th><th>Tempat</th><th class="num">Biaya</th></tr></thead>
                @forelse ($closed as $r)
                    <tr>
                        <td><a class="text-brand-600" href="{{ route('units.show', $r->rental_unit_id) }}">{{ $r->unit->label }}</a></td>
                        <td>{{ tgl($r->sent_at) }}</td><td>{{ $r->finished_at ? tgl($r->finished_at) : '-' }}</td>
                        <td>{{ \App\Models\UnitRepair::STATUSES[$r->status] }}</td><td>{{ $r->workshop ?: '-' }}</td>
                        <td class="num">{{ num($r->cost) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-slate-500">Belum ada riwayat.</td></tr>
                @endforelse
            </table>
        </div>
    </div>
    <form method="POST" action="{{ route('unit-repairs.store') }}" class="card card-body space-y-3 self-start">
        @csrf
        <div class="card-title mb-0">Kirim alat ke servis</div>
        <div><label class="label">Unit</label><select name="rental_unit_id" class="input" required><option value="">Pilih unit</option>@foreach ($units as $unit)<option value="{{ $unit->id }}" @selected(old('rental_unit_id') == $unit->id)>{{ $unit->label }}</option>@endforeach</select></div>
        <div><label class="label">Tanggal kirim</label><input type="date" name="sent_at" value="{{ old('sent_at', now()->toDateString()) }}" class="input" required></div>
        <div><label class="label">Tempat servis / teknisi</label><input name="workshop" value="{{ old('workshop') }}" class="input"></div>
        <div><label class="label">Keluhan</label><textarea name="complaint" class="input" rows="2" required>{{ old('complaint') }}</textarea></div>
        <div><label class="label">Estimasi selesai</label><input type="date" name="estimated_done_at" value="{{ old('estimated_done_at') }}" class="input"></div>
        <button class="btn-primary w-full">Simpan</button>
        <p class="text-xs text-slate-500">Status unit otomatis menjadi Maintenance. Biaya servis dijurnal ke Beban Maintenance saat servis ditutup.</p>
    </form>
</div>
@endsection
