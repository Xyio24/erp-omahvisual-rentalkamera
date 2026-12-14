@extends('layouts.app')
@php $ST = \App\Models\HamperRecipient::STATUSES; $BD = \App\Models\HamperRecipient::BADGES; @endphp
@section('actions')
    <a href="{{ route('marketing.hampers.edit', $program) }}" class="btn-secondary">Ubah</a>
    <a href="{{ route('marketing.costs.create', ['hamper' => $program->id]) }}" class="btn-primary">+ Catat Biaya Hampers</a>
@endsection
@section('content')
<div class="card card-body grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
    <div class="col-span-2"><div class="label">Kriteria</div>{{ $program->criteriaLabel() }}</div>
    <div><div class="label">Rencana kirim</div>{{ $program->send_date ? tgl($program->send_date) : '-' }}</div>
    <div><div class="label">Budget / paket</div>{{ rupiah($program->budget_per_package) }}</div>
    @if ($program->package_contents)<div class="col-span-4"><div class="label">Isi paket</div>{{ $program->package_contents }}</div>@endif
</div>
<div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
    @foreach ($ST as $k => $v)
        <div class="card card-body"><div class="text-xs text-slate-500">{{ $v }}</div><div class="text-xl font-semibold">{{ $summary['by_status'][$k] ?? 0 }}</div></div>
    @endforeach
</div>
<div class="grid grid-cols-2 lg:grid-cols-3 gap-4">
    <div class="card card-body"><div class="text-xs text-slate-500">Rencana biaya (penerima aktif × budget)</div><div class="text-xl font-semibold">{{ rupiah($summary['planned_budget']) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Realisasi biaya (dijurnal)</div><div class="text-xl font-semibold">{{ rupiah($summary['cost']) }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Biaya per paket terkirim</div><div class="text-xl font-semibold">{{ $summary['cost_per_package'] !== null ? rupiah($summary['cost_per_package']) : '-' }}</div></div>
</div>

<div class="card card-body flex flex-wrap items-center justify-between gap-3">
    <div class="text-sm"><b>{{ $candidates->count() }}</b> customer lagi memenuhi kriteria dan belum ada di daftar.
        @if ($candidates->isNotEmpty())<span class="text-slate-500">Teratas: {{ $candidates->take(3)->pluck('name')->implode(', ') }}</span>@endif</div>
    <div class="flex items-center gap-2">
        @if ($candidates->isNotEmpty())
            <form method="POST" action="{{ route('marketing.hampers.generate', $program) }}">@csrf<button class="btn-primary">Masukkan calon penerima</button></form>
        @endif
        <form method="POST" action="{{ route('marketing.hampers.recipients.store', $program) }}" class="flex items-center gap-2 relative">
            @csrf
            <input type="hidden" name="customer_id" id="add_customer_id">
            <input id="add_customer" class="input w-64" autocomplete="off" placeholder="Tambah manual: cari customer…">
            <div id="add_results" class="absolute top-full z-10 mt-1 w-64 card hidden max-h-64 overflow-y-auto"></div>
            <button class="btn-secondary">Tambah</button>
        </form>
    </div>
</div>

<form method="POST" action="{{ route('marketing.hampers.recipients.status', $program) }}" class="card overflow-x-auto">
    @csrf
    <div class="card-body pb-3 flex flex-wrap items-end gap-3">
        <div class="card-title mb-0 flex-1">Daftar penerima ({{ $recipients->count() }})</div>
        <div><label class="label">Ubah status yang dicentang</label><select name="status" class="input">@foreach ($ST as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
        <div><label class="label">Tgl kirim</label><input type="date" name="sent_at" value="{{ now()->toDateString() }}" class="input"></div>
        <button class="btn-primary">Terapkan</button>
    </div>
    <table class="table">
        <thead><tr><th><input type="checkbox" onclick="document.querySelectorAll('.rcp').forEach(c => c.checked = this.checked)"></th><th>Customer</th><th>Alamat</th><th class="num">Sewa (periode)</th><th class="num">Belanja (periode)</th><th>Status</th><th></th></tr></thead>
        @forelse ($recipients as $rc)
            @php $st = $stats[$rc->customer_id] ?? null; @endphp
            <tr>
                <td><input type="checkbox" name="ids[]" value="{{ $rc->id }}" class="rcp"></td>
                <td><a href="{{ route('customers.show', $rc->customer) }}" class="text-brand-600">{{ $rc->customer->name }}</a><div class="text-xs text-slate-500">{{ $rc->customer->phone }}@if ($rc->note) · {{ $rc->note }}@endif</div></td>
                <td class="text-xs max-w-xs">{{ $rc->customer->address ?: '— belum ada alamat' }}</td>
                <td class="num">{{ $st->rental_count ?? 0 }}</td>
                <td class="num">{{ num($st->total_spent ?? 0) }}</td>
                <td class="whitespace-nowrap"><span class="{{ $BD[$rc->status] }}">{{ $ST[$rc->status] }}</span>@if ($rc->sent_at)<div class="text-xs text-slate-500">{{ tgl($rc->sent_at, 'd/m') }}</div>@endif</td>
                <td class="whitespace-nowrap text-right">
                    @if ($rc->customer->phone)<a href="{{ $rc->customer->waLink('hampers') }}" target="_blank" class="btn-secondary btn-sm">WA</a>@endif
                    <button form="del-{{ $rc->id }}" class="btn-danger btn-sm">×</button>
                </td>
            </tr>
        @empty <tr><td colspan="7" class="text-slate-500">Belum ada penerima. Klik "Masukkan calon penerima" atau tambah manual.</td></tr> @endforelse
    </table>
</form>
@foreach ($recipients as $rc)
    <form id="del-{{ $rc->id }}" method="POST" action="{{ route('marketing.hampers.recipients.destroy', $rc) }}" onsubmit="return confirm('Hapus {{ $rc->customer->name }} dari daftar?')">@csrf @method('DELETE')</form>
@endforeach

<div class="card overflow-x-auto">
    <div class="card-body pb-0"><div class="card-title">Biaya hampers</div></div>
    <table class="table">
        <thead><tr><th>Tanggal</th><th>Keterangan</th><th>Dari</th><th class="num">Nominal</th></tr></thead>
        @forelse ($costs as $e)
            <tr><td>{{ tgl($e->date, 'd/m/Y') }}</td><td>{{ $e->description }}<div class="text-xs text-slate-500">{{ $e->number }}</div></td><td class="text-xs">{{ $e->paymentAccount->name }}</td><td class="num">{{ rupiah($e->amount, false) }}</td></tr>
        @empty <tr><td colspan="4" class="text-slate-500">Belum ada biaya. Catat pembelian isi hampers lewat tombol "+ Catat Biaya Hampers" (otomatis dijurnal ke Beban Pemasaran).</td></tr> @endforelse
    </table>
</div>
@unless ($costs->count())
<form method="POST" action="{{ route('marketing.hampers.destroy', $program) }}" onsubmit="return confirm('Hapus program ini beserta daftar penerimanya?')">@csrf @method('DELETE')<button class="btn-danger btn-sm">Hapus program</button></form>
@endunless
@endsection
@push('scripts')
<script>
(() => {
    const input = document.getElementById('add_customer'), box = document.getElementById('add_results'), hid = document.getElementById('add_customer_id');
    let t;
    input.addEventListener('input', () => {
        clearTimeout(t);
        t = setTimeout(async () => {
            const data = await (await fetch(@json(route('api.customers.search')) + '?q=' + encodeURIComponent(input.value), {headers: {Accept: 'application/json'}})).json();
            box.innerHTML = data.map((d, i) => `<div data-i="${i}" class="px-3 py-2 text-sm hover:bg-slate-50 cursor-pointer border-b border-slate-100">${d.name} <span class="text-slate-500">${d.phone ?? ''}</span></div>`).join('') || '<div class="px-3 py-2 text-sm text-slate-500">Tidak ditemukan</div>';
            box.classList.remove('hidden');
            box.querySelectorAll('[data-i]').forEach(el => el.onclick = () => { const d = data[el.dataset.i]; hid.value = d.id; input.value = d.name; box.classList.add('hidden'); });
        }, 250);
    });
    document.addEventListener('click', e => { if (!box.contains(e.target) && e.target !== input) box.classList.add('hidden'); });
})();
</script>
@endpush
