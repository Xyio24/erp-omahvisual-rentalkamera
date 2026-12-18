@extends('layouts.app')
@section('content')
<div class="space-y-4">
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
        <a href="{{ route('receivables.index') }}" class="card card-body {{ $bucket ? '' : 'ring-2 ring-brand-500' }}">
            <div class="text-xs text-slate-500">Total piutang</div><div class="text-lg font-semibold">{{ rupiah($grandTotal) }}</div>
            <div class="text-xs text-slate-500">{{ $promisedToday }} janji bayar jatuh tempo</div>
        </a>
        @foreach ($totals as $key => $t)
            <a href="{{ route('receivables.index', ['umur' => $key]) }}" class="card card-body {{ $bucket === $key ? 'ring-2 ring-brand-500' : '' }}">
                <div class="text-xs text-slate-500">{{ $t['label'] }} ({{ $t['count'] }})</div>
                <div class="text-lg font-semibold {{ $key === '30+' && $t['amount'] > 0 ? 'text-rose-600' : '' }}">{{ rupiah($t['amount']) }}</div>
            </a>
        @endforeach
    </div>
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Invoice</th><th>Customer</th><th>Jatuh tempo</th><th class="num">Sisa</th><th>Follow-up terakhir</th><th></th></tr></thead>
            @forelse ($rentals as $r)
                @php($last = $r->interactions->first())
                <tr>
                    <td><a class="text-brand-600 font-medium" href="{{ route('rentals.show', $r) }}">{{ $r->number }}</a><div class="text-xs text-slate-500">{{ \App\Models\Rental::STATUSES[$r->status] }}</div></td>
                    <td>{{ $r->customer->name }}<div class="text-xs text-slate-500">{{ $r->customer->phone }}</div></td>
                    <td class="whitespace-nowrap">{{ tgl($r->returned_at ?? $r->due_at) }}
                        <div class="text-xs {{ $r->bucket === '30+' ? 'text-rose-600 font-medium' : 'text-slate-500' }}">{{ $r->bucket === 'berjalan' ? 'masih disewa' : $r->age_days.' hari' }}</div></td>
                    <td class="num">{{ num($r->balance()) }}<div class="text-xs text-slate-500">dari {{ num($r->total) }}</div></td>
                    <td class="text-xs max-w-xs">
                        @if ($last)
                            <div>{{ tgl($last->interacted_at, 'd M H:i') }} · {{ $last->user?->name }}</div>
                            <div class="text-slate-500 truncate" title="{{ $last->note }}">{{ $last->note }}</div>
                            @if ($last->promised_at)<div class="{{ $last->promised_at->lte(today()) ? 'text-rose-600 font-medium' : 'text-emerald-700' }}">Janji bayar {{ tgl($last->promised_at) }}</div>@endif
                        @else
                            <span class="text-slate-400">Belum pernah</span>
                        @endif
                    </td>
                    <td class="text-right space-y-1">
                        @include('communications._wa-form', ['customer' => $r->customer, 'rental' => $r, 'template' => 'tagihan'])
                        <button type="button" class="btn-secondary btn-sm" onclick="document.getElementById('fu-{{ $r->id }}').classList.toggle('hidden')">Catat follow-up</button>
                    </td>
                </tr>
                <tr id="fu-{{ $r->id }}" class="hidden">
                    <td colspan="6">
                        <form method="POST" action="{{ route('receivables.follow-up', $r) }}" class="grid grid-cols-1 md:grid-cols-5 gap-2 items-end">
                            @csrf
                            <div><label class="label">Saluran</label><select name="channel" class="input">@foreach (\App\Models\CustomerInteraction::CHANNELS as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
                            <div class="md:col-span-2"><label class="label">Hasil follow-up</label><input name="note" class="input" required placeholder="Contoh: janji transfer setelah gajian"></div>
                            <div><label class="label">Janji bayar</label><input type="date" name="promised_at" min="{{ today()->toDateString() }}" class="input"></div>
                            <div><button class="btn-primary btn-sm">Simpan</button></div>
                        </form>
                        @if ($r->interactions->count() > 1)
                            <div class="mt-2 text-xs text-slate-500 space-y-1">@foreach ($r->interactions->skip(1)->take(5) as $i)<div>{{ tgl($i->interacted_at, 'd M H:i') }} · {{ $i->user?->name }} · {{ $i->note }}</div>@endforeach</div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-slate-500">Tidak ada piutang{{ $bucket ? ' di kelompok ini' : '' }}.</td></tr>
            @endforelse
        </table>
    </div>
    <p class="text-xs text-slate-500">Umur dihitung dari tanggal alat kembali (atau jadwal kembali bila belum kembali). Tombol WA mencatat pesan ke Riwayat Komunikasi lalu membuka WhatsApp.</p>
</div>
@endsection
