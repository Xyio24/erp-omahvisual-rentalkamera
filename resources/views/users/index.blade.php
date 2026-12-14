@extends('layouts.app')
@section('actions')<a href="{{ route('users.create') }}" class="btn-primary">+ Pengguna</a>@endsection
@section('content')
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Nama</th><th>Email</th><th>Peran</th><th>Status</th><th></th></tr></thead>
    @foreach ($users as $u)
        <tr><td>{{ $u->name }}</td><td>{{ $u->email }}</td><td>{{ $u->role_label }}</td>
            <td>{!! $u->is_active ? '<span class="badge-green">Aktif</span>' : '<span class="badge-gray">Nonaktif</span>' !!}</td>
            <td><a href="{{ route('users.edit', $u) }}" class="text-xs text-brand-600">Ubah</a></td></tr>
    @endforeach
</table>
</div>
<div class="card card-body text-xs text-slate-600 space-y-1">
    <div><b>Owner</b>: semua menu.</div>
    <div><b>Admin Keuangan / Akuntan</b>: akuntansi, aset, penyusutan, investor, laporan, tutup buku, serta kasir.</div>
    <div><b>Kasir</b>: invoice sewa, pembayaran, customer, melihat unit.</div>
    <div><b>PIC Inventaris</b>: unit rental (status, posisi, log maintenance) dan melihat daftar aset.</div>
</div>
@endsection
