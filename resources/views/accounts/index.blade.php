@extends('layouts.app')
@section('actions')<a href="{{ route('accounts.create') }}" class="btn-primary">+ Akun</a>@endsection
@section('content')
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Kode</th><th>Nama Akun</th><th>Tipe</th><th>Saldo Normal</th><th>Kas/Bank</th><th>Keterangan</th><th class="num">Dipakai</th><th></th></tr></thead>
    @foreach ($accounts as $group => $accs)
        <tr><td colspan="8" class="font-semibold bg-slate-50">{{ $group }}</td></tr>
        @foreach ($accs as $a)
            <tr class="{{ $a->is_active ? '' : 'opacity-50' }}">
                <td>{{ $a->code }}</td><td>{{ $a->name }}</td><td>{{ \App\Models\Account::TYPES[$a->type] }}</td>
                <td>{{ $a->normal_balance === 'D' ? 'Debet' : 'Kredit' }}</td><td>{!! $a->is_cash ? '<span class="badge-blue">Ya</span>' : '' !!}</td>
                <td class="text-xs text-slate-500">{{ $a->description }}</td><td class="num">{{ $a->lines_count }}</td>
                <td><a href="{{ route('accounts.edit', $a) }}" class="text-xs text-brand-600">Ubah</a></td>
            </tr>
        @endforeach
    @endforeach
</table>
</div>
<p class="text-xs text-slate-500">Akun bertanda "Kas/Bank" muncul sebagai pilihan metode pembayaran di kasir dan pembayaran lainnya.</p>
@endsection
