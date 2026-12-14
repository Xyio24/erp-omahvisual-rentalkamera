@extends('layouts.app')
@section('actions')<a href="{{ route('customers.create') }}" class="btn-primary">+ Customer</a>@endsection
@section('content')
<form class="card card-body flex gap-3"><input name="q" value="{{ request('q') }}" class="input" placeholder="Cari nama / telp / instagram"><button class="btn-secondary">Cari</button></form>
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Nama</th><th>Telepon</th><th>Instagram</th><th>Kategori</th><th class="num">Transaksi</th><th></th></tr></thead>
    @foreach ($customers as $c)
        <tr>
            <td><a href="{{ route('customers.show', $c) }}" class="text-brand-600 font-medium">{{ $c->name }}</a>
                @if ($c->is_member)<span class="badge-blue">Member</span>@endif @if ($c->is_blacklisted)<span class="badge-red">Blacklist</span>@endif</td>
            <td>{{ $c->phone }}</td><td>{{ $c->instagram }}</td><td>{{ \App\Models\Customer::SEGMENTS[$c->segment] ?? '-' }}</td>
            <td class="num">{{ $c->rentals_count }}</td>
            <td>@if (auth()->user()->hasRole('kasir', 'akuntan'))<a href="{{ route('rentals.create', ['customer_id' => $c->id]) }}" class="text-xs text-brand-600">+ Sewa</a>@endif</td>
        </tr>
    @endforeach
</table>
</div>
{{ $customers->links() }}
@endsection
