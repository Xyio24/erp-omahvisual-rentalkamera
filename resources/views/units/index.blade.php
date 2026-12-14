@extends('layouts.app')
@section('actions')@if (auth()->user()->hasRole('pic', 'akuntan'))<a href="{{ route('units.create') }}" class="btn-primary">+ Unit</a>@endif @endsection
@section('content')
<form class="card card-body flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-48"><label class="label">Cari nama / kode / posisi</label><input name="q" value="{{ request('q') }}" class="input"></div>
    <div><label class="label">Kelompok</label><select name="group" class="input"><option value="">Semua</option>@foreach ($groups as $g)<option @selected(request('group') === $g)>{{ $g }}</option>@endforeach</select></div>
    <div><label class="label">Status</label><select name="status" class="input"><option value="">Semua</option>@foreach (\App\Models\RentalUnit::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Pemilik</label><select name="owner" class="input"><option value="">Semua</option><option value="omah_visual" @selected(request('owner') === 'omah_visual')>Omah Visual</option><option value="investor" @selected(request('owner') === 'investor')>Investor</option></select></div>
    <button class="btn-secondary">Filter</button>
</form>
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Kode</th><th>Nama Unit</th><th>Kelompok</th><th>Posisi</th><th>Status</th><th class="num">24 Jam</th><th class="num">12 Jam</th><th class="num">6 Jam</th><th>Pemilik</th></tr></thead>
    @foreach ($units as $u)
        @php $cls = ['tersedia' => 'badge-green', 'disewa' => 'badge-blue', 'maintenance' => 'badge-amber', 'rusak' => 'badge-red', 'hilang' => 'badge-gray'][$u->status]; @endphp
        <tr>
            <td class="text-xs text-slate-500">{{ $u->code }}</td>
            <td><a href="{{ route('units.show', $u) }}" class="text-brand-600 font-medium">{{ $u->name }}</a></td>
            <td class="text-xs">{{ $u->group_name }}</td><td>{{ $u->position }}</td>
            <td><span class="{{ $cls }}">{{ \App\Models\RentalUnit::STATUSES[$u->status] }}</span></td>
            <td class="num">{{ num($u->price_24h) }}</td><td class="num">{{ num($u->price_12h) }}</td><td class="num">{{ num($u->price_6h) }}</td>
            <td class="text-xs">{{ $u->owner_type === 'investor' ? 'Investor: '.$u->investor?->name : 'Omah Visual' }}</td>
        </tr>
    @endforeach
</table>
</div>
{{ $units->links() }}
@endsection
