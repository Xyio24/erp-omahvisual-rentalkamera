@extends('layouts.app')
@section('content')
@php $open = $stocktake->status === 'berjalan'; $discrepancies = $items->filter->isDiscrepancy(); @endphp
<div class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700">
    Dimulai {{ tgl($stocktake->date) }} oleh {{ $stocktake->user?->name }}. Dicek {{ $items->whereNotNull('result')->count() }}/{{ $items->count() }} unit.
    @if (! $open) Selesai {{ $stocktake->finished_at?->format('d/m/Y H:i') }}. @endif
    @if ($stocktake->notes) Catatan: {{ $stocktake->notes }} @endif
</div>
@if ($discrepancies->isNotEmpty())
    <div class="card card-body">
        <div class="card-title">Selisih ({{ $discrepancies->count() }})</div>
        <ul class="text-sm list-disc pl-5">
            @foreach ($discrepancies as $i)
                <li><a class="text-brand-600" href="{{ route('units.show', $i->rental_unit_id) }}">{{ $i->unit->label }}</a>: {{ \App\Models\StocktakeItem::RESULTS[$i->result] }}{{ $i->notes ? ' — '.$i->notes : '' }}</li>
            @endforeach
        </ul>
        <p class="text-xs text-slate-500 mt-2">Status unit tidak diubah otomatis. Tindak lanjuti lewat log unit (rusak/hilang) atau Servis Alat.</p>
    </div>
@endif
<form method="POST" action="{{ route('stocktakes.update', $stocktake) }}" class="card overflow-x-auto">
    @csrf @method('PUT')
    <table class="table">
        <thead><tr><th>Unit</th><th>Posisi di sistem</th><th>Status sistem</th><th>Hasil cek</th><th>Posisi aktual</th><th>Catatan</th></tr></thead>
        @foreach ($items as $i)
            <tr class="{{ $i->isOutOnRent() ? 'text-slate-400' : '' }}">
                <td>{{ $i->unit->label }}@if ($i->unit->completeness)<div class="text-xs text-slate-500">{{ $i->unit->completeness }}</div>@endif</td>
                <td>{{ $i->expected_position ?: '-' }}</td>
                <td>{{ \App\Models\RentalUnit::STATUSES[$i->expected_status] ?? $i->expected_status }}</td>
                <td>
                    @if ($open)
                        <select name="rows[{{ $i->id }}][result]" class="input">
                            <option value="">{{ $i->isOutOnRent() ? 'Sedang disewa' : 'Belum dicek' }}</option>
                            @foreach (\App\Models\StocktakeItem::RESULTS as $k => $v)<option value="{{ $k }}" @selected($i->result === $k)>{{ $v }}</option>@endforeach
                        </select>
                    @else
                        {{ $i->result ? \App\Models\StocktakeItem::RESULTS[$i->result] : ($i->isOutOnRent() ? 'Sedang disewa' : '-') }}
                    @endif
                </td>
                <td>@if ($open)<input name="rows[{{ $i->id }}][position]" value="{{ $i->position }}" class="input" placeholder="{{ $i->expected_position }}">@else {{ $i->position ?: '-' }} @endif</td>
                <td>@if ($open)<input name="rows[{{ $i->id }}][notes]" value="{{ $i->notes }}" class="input">@else {{ $i->notes }} @endif</td>
            </tr>
        @endforeach
    </table>
    @if ($open)
        <div class="card-body flex gap-2">
            <button class="btn-secondary">Simpan sementara</button>
            <button name="finish" value="1" class="btn-primary" onclick="return confirm('Selesaikan stock opname? Posisi aktual yang diisi akan diterapkan ke data unit.')">Simpan & selesaikan</button>
        </div>
    @endif
</form>
@endsection
