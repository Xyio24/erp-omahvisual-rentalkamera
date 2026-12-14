@extends('layouts.app')
@section('actions')<a href="{{ route('rentals.create') }}" class="btn-primary">+ Invoice Baru</a>@endsection
@section('content')
<form class="card card-body flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-48"><label class="label">Cari (no. invoice / nama / telp)</label><input name="q" value="{{ request('q') }}" class="input"></div>
    <div><label class="label">Status</label>
        <select name="status" class="input">
            <option value="">Semua</option>
            @foreach (\App\Models\Rental::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach
            <option value="belum_lunas" @selected(request('status') === 'belum_lunas')>Belum Lunas</option>
        </select></div>
    <div><label class="label">Tanggal ambil</label><input type="date" name="date" value="{{ request('date') }}" class="input"></div>
    <button class="btn-secondary">Filter</button>
</form>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>No. Invoice</th><th>Customer</th><th>Ambil</th><th>Kembali</th><th>Status</th><th class="num">Total</th><th class="num">Sisa</th></tr></thead>
        <tbody>
        @forelse ($rentals as $r)
            <tr>
                <td><a href="{{ route('rentals.show', $r) }}" class="text-brand-600 font-medium">{{ $r->number }}</a></td>
                <td>{{ $r->customer->name }}<div class="text-xs text-slate-500">{{ $r->customer->phone }}</div></td>
                <td>{{ $r->pickup_at->format('d/m/Y H:i') }}</td>
                <td>{{ $r->due_at->format('d/m/Y H:i') }} @if ($r->isOverdue())<span class="badge-red">Terlambat</span>@endif</td>
                <td>@include('rentals.status', ['r' => $r])</td>
                <td class="num">{{ rupiah($r->total) }}</td>
                <td class="num {{ $r->balance() > 0 ? 'text-rose-600' : '' }}">{{ num($r->balance()) }}</td>
            </tr>
        @empty <tr><td colspan="7" class="text-center text-slate-500 py-6">Belum ada invoice.</td></tr> @endforelse
        </tbody>
    </table>
</div>
{{ $rentals->links() }}
@endsection
