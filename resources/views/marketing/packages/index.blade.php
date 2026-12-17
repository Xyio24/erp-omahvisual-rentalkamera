@extends('layouts.app')
@section('actions')<a href="{{ route('marketing.packages.create') }}" class="btn-primary">+ Paket</a>@endsection
@section('content')
<div class="card card-body text-xs text-slate-500">Paket per kebutuhan (wisuda, vlog, podcast, wedding lite) dengan isi tertulis. Margin kontribusi = harga paket − bagi hasil investor − fee pembayaran − biaya habis pakai. Tingkat ambil = paket diambil ÷ ditawarkan, dari catatan uji.</div>
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Paket</th><th>Status</th><th class="num">Isi</th><th class="num">Harga normal</th><th class="num">Harga paket</th><th class="num">Hemat</th><th class="num">Margin</th><th class="num">Tingkat ambil</th></tr></thead>
    @forelse ($packages as $p)
        @php $e = $p->economics(); @endphp
        <tr>
            <td><a href="{{ route('marketing.packages.show', $p) }}" class="text-brand-600 font-medium">{{ $p->name }}</a><div class="text-xs text-slate-500">{{ $p->purpose }}</div></td>
            <td><span class="{{ ['aktif' => 'badge-green', 'uji' => 'badge-blue', 'draft' => 'badge-gray', 'stop' => 'badge-red'][$p->status] ?? 'badge-gray' }}">{{ \App\Models\RentalPackage::STATUSES[$p->status] ?? $p->status }}</span></td>
            <td class="num">{{ $p->items->count() }}</td>
            <td class="num">{{ num($e['normal']) }}</td>
            <td class="num font-medium">{{ num($e['price']) }}</td>
            <td class="num">{{ $e['discount_percent'] !== null ? $e['discount_percent'].'%' : '–' }}</td>
            <td class="num">{{ num($e['margin']) }}@if ($e['margin_percent'] !== null)<div class="text-xs text-slate-500">{{ $e['margin_percent'] }}%</div>@endif</td>
            <td class="num">{{ $e['take_rate'] !== null ? $e['take_rate'].'%' : '–' }}<div class="text-xs text-slate-500">{{ $e['taken'] }}/{{ $e['offered'] }}</div></td>
        </tr>
    @empty <tr><td colspan="8" class="text-slate-500">Belum ada paket. Mulai dari 2 paket uji (minggu 5–6 rencana).</td></tr> @endforelse
</table>
</div>
@endsection
