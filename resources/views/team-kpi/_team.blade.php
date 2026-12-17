{{-- Tabel satu tim. $team = cs|gudang, $data = $r[$team] --}}
@php
    $metrics = \App\Services\TeamKpiService::METRICS[$team];
    $components = \App\Services\TeamKpiService::COMPONENTS[$team];
    $weights = $r['settings']['weights'][$team];
@endphp
<div class="card overflow-x-auto">
    <div class="card-body pb-2">
        <div class="card-title mb-1">{{ $heading }}</div>
        <div class="text-xs text-slate-500">
            Bobot usulan: @foreach ($components as $c => $label){{ $label }} {{ rtrim(rtrim(number_format($weights[$c], 1, ',', '.'), '0'), ',') }}%@if (! $loop->last) · @endif @endforeach
            · Skor komponen = min(aktual ÷ target, 1) × 100 · Target jumlah dibagi rata per hari ({{ $r['days'] }} hari).
        </div>
    </div>
    <table class="table">
        <thead><tr>
            <th>Petugas</th>
            @foreach ($metrics as [$label])<th class="num">{{ $label }}</th>@endforeach
            @foreach ($components as $label)<th class="num">Skor {{ $label }}</th>@endforeach
            <th class="num">Skor total</th>
        </tr></thead>
        @foreach ($data['rows']->values()->concat([$data['team']]) as $row)
            <tr class="{{ $loop->last ? 'font-semibold bg-slate-50' : '' }}">
                <td class="align-top whitespace-nowrap">{{ $row['name'] }}</td>
                @foreach ($metrics as $key => $_)@include('team-kpi._cell', ['m' => $row['metrics'][$key]])@endforeach
                @foreach ($components as $c => $_)
                    <td class="num align-top">{{ $row['components'][$c] === null ? '–' : number_format($row['components'][$c], 0, ',', '.') }}</td>
                @endforeach
                <td class="num align-top">
                    @if ($row['total'] !== null)
                        <span class="text-base">{{ number_format($row['total'], 0, ',', '.') }}</span>
                    @else
                        <span class="badge-gray">Belum cukup data</span>
                        <div class="text-[11px] text-slate-500 font-normal text-right ml-auto" style="max-width:14rem">{{ implode('; ', $row['missing']) }}</div>
                    @endif
                </td>
            </tr>
        @endforeach
        @foreach ($data['unattributed'] as [$label, $count, $unit])
            @if ($count)
                <tr class="text-slate-600">
                    <td colspan="{{ 2 + count($metrics) + count($components) }}"><span class="badge-amber">Belum teratribusi</span> {{ $label }}</td>
                    <td class="num">{{ $count }} {{ $unit }}</td>
                </tr>
            @endif
        @endforeach
    </table>
    <div class="card-body pt-3 text-xs text-slate-500 space-y-0.5">
        <div class="font-semibold text-slate-600">Sumber & pembagi</div>
        @foreach ($metrics as $key => [$label])
            <div><span class="text-slate-700">{{ $label }}:</span> {{ $data['team']['metrics'][$key]['source'] }}</div>
        @endforeach
        <div>Total tim menghitung pelanggan/unit berbeda sekali saja, sehingga bisa lebih kecil dari jumlah baris petugas (satu pelanggan bisa ditangani beberapa CS).</div>
    </div>
</div>
