@extends('layouts.app')
@section('content')
<form method="POST" action="{{ route('message-templates.update') }}" class="card card-body space-y-4 max-w-3xl">
    @csrf @method('PUT')
    <p class="text-sm text-slate-600">Kata dalam kurung kurawal diganti otomatis: <code>{nama}</code> <code>{nomor}</code> <code>{ambil}</code> <code>{kembali}</code> <code>{total}</code> <code>{sisa}</code> <code>{denda}</code> <code>{jaminan}</code> <code>{rekening}</code> (dari Kebijakan Transaksi).</p>
    @foreach (\App\Services\MessageTemplates::TEMPLATES as $key => $t)
        <div><label class="label">{{ $t['label'] }}</label><textarea name="{{ $key }}" rows="4" class="input" required>{{ old($key, $values[$key]) }}</textarea></div>
    @endforeach
    <button class="btn-primary">Simpan</button>
</form>
@endsection
