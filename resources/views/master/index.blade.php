@extends('layouts.app')
@section('content')
@php $accSelect = fn ($name, $sel) => '<select name="'.$name.'" class="input">'.$accounts->map(fn ($a) => '<option value="'.$a->id.'" '.($a->id == $sel ? 'selected' : '').'>'.e($a->code.' '.$a->name).'</option>')->implode('').'</select>'; @endphp
<div class="card overflow-x-auto">
    <div class="card-body pb-2 card-title">Kategori aset & akun jurnal otomatis</div>
    <table class="table">
        <thead><tr><th>Kategori</th><th>Akun Aset</th><th>Akun Akumulasi</th><th>Akun Beban Penyusutan</th><th>Umur default (bln)</th><th></th></tr></thead>
        @foreach ($categories as $c)
            <tr><form method="POST" action="{{ route('master.category.update', $c) }}">@csrf @method('PUT')
                <td class="font-medium">{{ $c->name }}</td>
                <td>{!! $accSelect('asset_account_id', $c->asset_account_id) !!}</td>
                <td>{!! $accSelect('accumulated_account_id', $c->accumulated_account_id) !!}</td>
                <td>{!! $accSelect('expense_account_id', $c->expense_account_id) !!}</td>
                <td><input type="number" name="default_life_months" value="{{ $c->default_life_months }}" class="input w-24"></td>
                <td><button class="btn-secondary btn-sm">Simpan</button></td>
            </form></tr>
        @endforeach
        <tr><form method="POST" action="{{ route('master.store', 'category') }}">@csrf
            <td><input name="name" class="input" placeholder="Kategori baru"></td>
            <td>{!! $accSelect('asset_account_id', null) !!}</td><td>{!! $accSelect('accumulated_account_id', null) !!}</td><td>{!! $accSelect('expense_account_id', null) !!}</td>
            <td><input type="number" name="default_life_months" class="input w-24"></td><td><button class="btn-primary btn-sm">Tambah</button></td>
        </form></tr>
    </table>
</div>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    @foreach (['brand' => ['Merek', $brands], 'type' => ['Jenis Alat', $types]] as $key => [$label, $list])
        <div class="card card-body">
            <div class="card-title">{{ $label }} ({{ $list->count() }})</div>
            <form method="POST" action="{{ route('master.store', $key) }}" class="flex gap-2 mb-3">@csrf<input name="name" class="input" placeholder="Tambah {{ strtolower($label) }}"><button class="btn-primary">Tambah</button></form>
            <div class="flex flex-wrap gap-1.5">@foreach ($list as $x)<span class="badge-gray">{{ $x->name }}</span>@endforeach</div>
        </div>
    @endforeach
</div>
@endsection
