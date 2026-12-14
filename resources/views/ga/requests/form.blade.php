@extends('layouts.app')
@section('content')
<form method="POST" enctype="multipart/form-data" action="{{ $req->exists ? route('ga-requests.update', $req) : route('ga-requests.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-2 gap-4 max-w-3xl">
    @csrf @if ($req->exists) @method('PUT') @endif
    <div><label class="label">Tanggal</label><input type="date" name="date" value="{{ old('date', $req->date?->toDateString()) }}" class="input" required></div>
    <div><label class="label">Kategori</label>
        <select name="category" id="ga-category" class="input" required>@foreach (\App\Models\GaRequest::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected(old('category', $req->category) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div class="md:col-span-2"><label class="label">Judul pengajuan</label><input name="title" value="{{ old('title', $req->title) }}" class="input" required placeholder="mis. Ganti lampu gudang, servis AC, perbaikan CCTV gudang, beli rak alat"></div>

    <div data-cat="cctv"><label class="label">Kamera CCTV</label>
        <select name="cctv_camera_id" class="input"><option value="">— pilih —</option>@foreach ($cameras as $c)<option value="{{ $c->id }}" @selected(old('cctv_camera_id', $req->cctv_camera_id) == $c->id)>{{ $c->code }} · {{ $c->name }}</option>@endforeach</select>
        @if ($cameras->isEmpty())<p class="text-xs text-slate-500 mt-1">Belum ada kamera terdaftar (menu CCTV).</p>@endif</div>
    <div data-cat="kendaraan"><label class="label">Kendaraan</label>
        <select name="vehicle_id" class="input"><option value="">— pilih —</option>@foreach ($vehicles as $v)<option value="{{ $v->id }}" @selected(old('vehicle_id', $req->vehicle_id) == $v->id)>{{ $v->plate_number }} · {{ $v->name }}</option>@endforeach</select></div>
    <div data-cat="maintenance lainnya"><label class="label">Aset yang diperbaiki (opsional)</label>
        <select name="asset_id" class="input"><option value="">— tidak ada —</option>@foreach ($assets as $a)<option value="{{ $a->id }}" @selected(old('asset_id', $req->asset_id) == $a->id)>{{ $a->code ? $a->code.' · ' : '' }}{{ $a->name }}</option>@endforeach</select></div>

    <div><label class="label">Prioritas</label>
        <select name="priority" class="input">@foreach (\App\Models\GaRequest::PRIORITIES as $k => $v)<option value="{{ $k }}" @selected(old('priority', $req->priority) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Estimasi biaya</label><input type="number" name="estimated_cost" min="0" value="{{ old('estimated_cost', (float) $req->estimated_cost ?: '') }}" class="input text-right"></div>
    <div class="md:col-span-2"><label class="label">Uraian / alasan</label><textarea name="description" rows="4" class="input" placeholder="Kondisi saat ini, kebutuhan, spesifikasi / link barang, penawaran vendor, dll.">{{ old('description', $req->description) }}</textarea></div>
    <div><label class="label">Foto kondisi / barang (opsional)</label><input type="file" name="photo" accept="image/*" capture="environment" class="input">
        @if ($req->photo_path)<a href="{{ asset('storage/'.$req->photo_path) }}" target="_blank" class="text-xs text-brand-600">Foto saat ini</a>@endif</div>
    <div class="md:col-span-2 flex gap-2">
        <button class="btn-primary">{{ $req->exists ? 'Simpan' : 'Kirim Pengajuan' }}</button>
        <a href="{{ $req->exists ? route('ga-requests.show', $req) : route('ga-requests.index') }}" class="btn-secondary">Batal</a>
    </div>
    <p class="md:col-span-2 text-xs text-slate-500">Alur: pengajuan → disetujui/ditolak Owner → dana dicairkan & dicatat oleh Akuntan (otomatis masuk jurnal; barang tahan lama bisa masuk Daftar Aset).</p>
</form>
@push('scripts')
<script>
(() => {
    const sel = document.getElementById('ga-category');
    const sync = () => document.querySelectorAll('[data-cat]').forEach(el => {
        const on = el.dataset.cat.split(' ').includes(sel.value);
        el.style.display = on ? '' : 'none';
        el.querySelectorAll('select').forEach(s => s.disabled = !on);
    });
    sel.addEventListener('change', sync); sync();
})();
</script>
@endpush
@endsection
