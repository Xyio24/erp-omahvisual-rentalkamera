@extends('layouts.app')
@section('content')
<form method="POST" action="{{ route('payrolls.store') }}" class="card card-body flex flex-wrap items-end gap-3">
    @csrf
    <div><label class="label">Buat gaji untuk periode</label><select name="period_id" class="input">@foreach ($periods as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
    <button class="btn-primary">Buat Draft Gaji</button>
    <a href="{{ route('employees.index') }}" class="text-sm text-brand-600">Kelola data karyawan →</a>
</form>
<div class="card overflow-x-auto">
<table class="table">
    <thead><tr><th>Periode</th><th class="num">Karyawan</th><th class="num">Bruto</th><th class="num">Potongan</th><th class="num">Gaji bersih</th><th>Status</th></tr></thead>
    @forelse ($payrolls as $p)
        @php $t = $p->totals(); @endphp
        <tr>
            <td><a href="{{ route('payrolls.show', $p) }}" class="text-brand-600 font-medium">{{ $p->period->name }}</a></td>
            <td class="num">{{ $p->items->count() }}</td><td class="num">{{ rupiah($t['gross'], false) }}</td>
            <td class="num">{{ num($t['advance'] + $t['other']) }}</td><td class="num">{{ rupiah($t['net'], false) }}</td>
            <td><span class="{{ ['draft' => 'badge-gray', 'posted' => 'badge-amber', 'paid' => 'badge-green'][$p->status] }}">{{ \App\Models\Payroll::STATUSES[$p->status] }}</span></td>
        </tr>
    @empty <tr><td colspan="6" class="text-center text-slate-500 py-6">Belum ada data gaji.</td></tr> @endforelse
</table>
</div>
@endsection
