{{-- Satu sel metrik: nilai (atau N/A), pembilang/pembagi, ukuran sampel, target --}}
@php $isRate = $m['unit'] === '%'; @endphp
<td class="num align-top {{ $m['value'] === null ? 'text-slate-400' : '' }}">
    @if ($m['value'] === null)
        <span title="Sumber data tidak tersedia / pembagi nol — bukan nol">N/A</span>
    @elseif ($isRate)
        {{ number_format($m['value'], 1, ',', '.') }}%
    @else
        {{ number_format($m['value'], 0, ',', '.') }}
    @endif
    <div class="text-[11px] text-slate-500 font-normal">
        @if ($isRate)
            {{ $m['num'] ?? '–' }}/{{ $m['den'] }} · n={{ $m['den'] }}
            @if ($m['small_sample'] ?? false)<span class="badge-amber">sampel kecil</span>@endif
        @else
            n={{ $m['n'] }} catatan
        @endif
    </div>
    <div class="text-[11px] text-slate-500 font-normal">target {{ $m['target'] === null ? '–' : ($isRate ? number_format($m['target'], 0, ',', '.').'%' : number_format($m['target'], 1, ',', '.')) }}</div>
    @if (($m['pending'] ?? 0) > 0)<div class="text-[11px] text-slate-500">{{ $m['pending'] }} belum diverifikasi</div>@endif
</td>
