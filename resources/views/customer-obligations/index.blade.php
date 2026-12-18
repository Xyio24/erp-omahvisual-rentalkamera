@extends('layouts.app')
@section('content')
<div class="space-y-4">
    <div class="grid grid-cols-2 gap-3 max-w-xl">
        <div class="card card-body"><div class="text-xs text-slate-500">Denda & kerusakan belum dibayar</div><div class="text-lg font-semibold">{{ rupiah($totalOwed) }}</div></div>
        <div class="card card-body"><div class="text-xs text-slate-500">Jaminan masih dipegang</div><div class="text-lg font-semibold">{{ $totalGuarantees }}</div></div>
    </div>
    @forelse ($customers as $c)
        <div class="card overflow-x-auto">
            <div class="card-body pb-2 flex justify-between items-center">
                <div>
                    <a href="{{ route('customers.show', $c['customer']) }}" class="card-title mb-0 text-brand-600">{{ $c['customer']->name }}</a>
                    @if ($c['customer']->is_blacklisted)<span class="badge-red">Blacklist</span>@endif
                    <div class="text-xs text-slate-500">{{ $c['customer']->phone }} · tanggungan {{ rupiah($c['owed']) }} · {{ $c['guarantees'] }} jaminan dipegang</div>
                </div>
            </div>
            <table class="table">
                <thead><tr><th>Invoice</th><th>Status</th><th class="num">Denda</th><th class="num">Kerusakan</th><th class="num">Sisa tagihan</th><th>Jaminan</th><th></th></tr></thead>
                @foreach ($c['rentals'] as $r)
                    <tr>
                        <td><a class="text-brand-600" href="{{ route('rentals.show', $r) }}">{{ $r->number }}</a><div class="text-xs text-slate-500">kembali {{ tgl($r->returned_at ?? $r->due_at) }}</div></td>
                        <td>{{ \App\Models\Rental::STATUSES[$r->status] }}</td>
                        <td class="num">{{ num($r->late_fee) }}</td>
                        <td class="num">{{ num($r->damage_fee) }}</td>
                        <td class="num {{ $r->balance() > 0 ? 'text-rose-600 font-medium' : '' }}">{{ num(max(0, $r->balance())) }}</td>
                        <td>@if ($r->isGuaranteeHeld())<span class="badge-amber">{{ $r->guarantee }}</span>@else<span class="text-slate-400">-</span>@endif</td>
                        <td class="text-right space-y-1">
                            @include('communications._wa-form', ['customer' => $c['customer'], 'rental' => $r, 'template' => 'tanggungan'])
                            @if ($r->isGuaranteeHeld() && $r->status === 'selesai')
                                <form method="POST" action="{{ route('customer-obligations.return-guarantee', $r) }}" onsubmit="return confirm('{{ $r->balance() > 0 ? 'Masih ada sisa tagihan. ' : '' }}Catat jaminan {{ $r->guarantee }} sudah dikembalikan?')">@csrf<button class="btn-secondary btn-sm">Jaminan dikembalikan</button></form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </table>
        </div>
    @empty
        <div class="card card-body text-slate-500">Tidak ada tanggungan customer.</div>
    @endforelse
    <p class="text-xs text-slate-500">Saat alat kembali, jaminan otomatis tercatat dikembalikan bila invoice lunas. Bila masih ada denda/kerusakan yang belum dibayar, jaminan tercatat ditahan dan muncul di sini.</p>
</div>
@endsection
