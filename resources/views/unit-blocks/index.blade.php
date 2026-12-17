@extends('layouts.app')
@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 card overflow-x-auto self-start">
        <div class="card-body pb-2 flex items-center justify-between">
            <div class="card-title mb-0">{{ request()->boolean('all') ? 'Semua blokir' : 'Blokir aktif & mendatang' }}</div>
            <a href="{{ route('unit-blocks.index', request()->boolean('all') ? [] : ['all' => 1]) }}" class="text-xs text-brand-600">{{ request()->boolean('all') ? 'Sembunyikan yang lewat' : 'Tampilkan semua' }}</a>
        </div>
        <table class="table">
            <thead><tr><th>Unit</th><th>Mulai</th><th>Selesai</th><th>Alasan</th><th>Oleh</th><th></th></tr></thead>
            @forelse ($blocks as $b)
                <tr class="{{ $b->ends_at->isPast() ? 'text-slate-400' : '' }}">
                    <td>{{ $b->unit->label }}</td>
                    <td class="whitespace-nowrap">{{ $b->starts_at->format('d/m/Y H:i') }}</td>
                    <td class="whitespace-nowrap">{{ $b->ends_at->format('d/m/Y H:i') }}</td>
                    <td>{{ $b->reason }}</td>
                    <td>{{ $b->user?->name }}</td>
                    <td class="text-right">
                        <form method="POST" action="{{ route('unit-blocks.destroy', $b) }}" onsubmit="return confirm('Hapus blokir ini?')">@csrf @method('DELETE')<button class="text-xs text-rose-600">Hapus</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-slate-500">Tidak ada blokir jadwal.</td></tr>
            @endforelse
        </table>
        <div class="card-body">{{ $blocks->links() }}</div>
    </div>
    <form method="POST" action="{{ route('unit-blocks.store') }}" class="card card-body space-y-3 self-start">
        @csrf
        <div class="card-title mb-0">Blokir jadwal unit</div>
        <div>
            <label class="label">Unit (bisa pilih beberapa)</label>
            <select name="rental_unit_ids[]" class="input" multiple size="8" required>
                @foreach ($units as $unit)<option value="{{ $unit->id }}" @selected(in_array($unit->id, old('rental_unit_ids', [])))>{{ $unit->label }}</option>@endforeach
            </select>
        </div>
        <div><label class="label">Mulai</label><input type="datetime-local" name="starts_at" value="{{ old('starts_at', now()->startOfHour()->format('Y-m-d\TH:i')) }}" class="input" required></div>
        <div><label class="label">Selesai</label><input type="datetime-local" name="ends_at" value="{{ old('ends_at', now()->startOfHour()->addDay()->format('Y-m-d\TH:i')) }}" class="input" required></div>
        <div><label class="label">Alasan</label><input name="reason" value="{{ old('reason') }}" class="input" placeholder="Dipakai produksi internal, dipinjam mitra, …" required></div>
        <button class="btn-primary w-full">Simpan Blokir</button>
        <p class="text-xs text-slate-500">Unit yang diblokir tidak bisa dimasukkan ke invoice pada rentang waktu itu, termasuk dengan opsi "abaikan bentrok".</p>
    </form>
</div>
@endsection
