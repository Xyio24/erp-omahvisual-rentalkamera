@extends('layouts.app')
@section('actions')<a href="{{ route('vehicles.create') }}" class="btn-primary">+ Kendaraan</a>@endsection
@section('content')
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>No. polisi</th><th>Kendaraan</th><th>Pemegang</th><th class="num">KM</th><th>Pajak</th><th>Servis berikutnya</th><th>Pengingat</th><th class="num">Biaya bln ini</th></tr></thead>
        @forelse ($vehicles as $v)
            @php $rem = $v->reminders(); @endphp
            <tr class="{{ $v->status === 'nonaktif' ? 'opacity-50' : '' }}">
                <td class="whitespace-nowrap font-medium"><a href="{{ route('vehicles.show', $v) }}" class="text-brand-600">{{ $v->plate_number }}</a></td>
                <td>{{ $v->name }}<div class="text-xs text-slate-500">{{ \App\Models\Vehicle::TYPES[$v->type] }}{{ $v->year ? ' · '.$v->year : '' }} · {{ $v->status_label }}</div></td>
                <td class="text-xs">{{ $v->holder ?: '-' }}</td>
                <td class="num">{{ number_format($v->current_km, 0, ',', '.') }}</td>
                <td class="text-xs whitespace-nowrap">{{ tgl($v->tax_due_date, 'd/m/Y') }}</td>
                <td class="text-xs whitespace-nowrap">
                    @if ($v->nextServiceKm()){{ number_format($v->nextServiceKm(), 0, ',', '.') }} km @endif
                    @if ($v->nextServiceDate())<div>{{ tgl($v->nextServiceDate(), 'd/m/Y') }}</div>@endif
                    @if (! $v->nextServiceKm() && ! $v->nextServiceDate()) - @endif
                </td>
                <td class="text-xs">@foreach ($rem as $r)<div><span class="{{ $r['overdue'] ? 'badge-red' : 'badge-amber' }}">{{ $r['label'] }}</span> {{ $r['text'] }}</div>@endforeach</td>
                <td class="num">{{ num($monthCost[$v->id] ?? 0) }}</td>
            </tr>
        @empty <tr><td colspan="8" class="text-center text-slate-500 py-6">Belum ada kendaraan.</td></tr> @endforelse
    </table>
</div>
@endsection
