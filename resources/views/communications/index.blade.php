@extends('layouts.app')
@section('content')
<div class="space-y-4">
    <form method="GET" class="flex flex-wrap items-end gap-2">
        <div><label class="label">Customer</label><input name="cari" value="{{ request('cari') }}" class="input"></div>
        <div><label class="label">Tujuan</label><select name="tujuan" class="input"><option value="">Semua</option>@foreach (\App\Models\CustomerInteraction::PURPOSES as $k => $label)<option value="{{ $k }}" @selected(request('tujuan') === $k)>{{ $label }}</option>@endforeach</select></div>
        <div><label class="label">Saluran</label><select name="saluran" class="input"><option value="">Semua</option>@foreach (\App\Models\CustomerInteraction::CHANNELS as $k => $label)<option value="{{ $k }}" @selected(request('saluran') === $k)>{{ $label }}</option>@endforeach</select></div>
        <button class="btn-secondary">Filter</button>
    </form>
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Waktu</th><th>Customer</th><th>Invoice</th><th>Saluran</th><th>Tujuan</th><th>Isi / hasil</th><th>Oleh</th></tr></thead>
            @forelse ($interactions as $i)
                <tr>
                    <td class="whitespace-nowrap">{{ tgl($i->interacted_at, 'd M Y H:i') }}</td>
                    <td><a class="text-brand-600" href="{{ route('customers.show', $i->customer_id) }}">{{ $i->customer?->name }}</a></td>
                    <td>@if ($i->rental)<a class="text-brand-600" href="{{ route('rentals.show', $i->rental) }}">{{ $i->rental->number }}</a>@else - @endif</td>
                    <td>{{ \App\Models\CustomerInteraction::CHANNELS[$i->channel] ?? $i->channel }}</td>
                    <td>{{ \App\Models\CustomerInteraction::PURPOSES[$i->purpose] ?? $i->purpose }}</td>
                    <td class="text-xs max-w-md whitespace-pre-line">{{ $i->note }}@if ($i->promised_at)<div class="text-emerald-700">Janji bayar {{ tgl($i->promised_at) }}</div>@endif</td>
                    <td>{{ $i->user?->name }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-slate-500">Belum ada komunikasi tercatat.</td></tr>
            @endforelse
        </table>
    </div>
    {{ $interactions->links() }}
</div>
@endsection
