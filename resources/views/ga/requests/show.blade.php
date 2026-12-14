@extends('layouts.app')
@php $u = auth()->user(); @endphp
@section('actions')
    @if ($req->isEditableBy($u))<a href="{{ route('ga-requests.edit', $req) }}" class="btn-secondary">Ubah</a>@endif
    @if (in_array($req->status, ['diajukan', 'disetujui']) && ($req->requested_by === $u->id || $u->hasRole('ga')))
        <form method="POST" action="{{ route('ga-requests.cancel', $req) }}" onsubmit="return confirm('Batalkan pengajuan ini?')">@csrf<button class="btn-danger">Batalkan</button></form>
    @endif
@endsection
@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
<div class="lg:col-span-2 space-y-4">
    <div class="card card-body space-y-3">
        <div class="flex flex-wrap items-center gap-2">
            <span class="{{ $req->status_badge }}">{{ $req->status_label }}</span>
            <span class="badge-gray">{{ $req->category_label }}</span>
            <span class="{{ in_array($req->priority, ['darurat', 'tinggi']) ? 'badge-red' : 'badge-gray' }}">Prioritas {{ \App\Models\GaRequest::PRIORITIES[$req->priority] }}</span>
        </div>
        <h2 class="text-lg font-semibold">{{ $req->title }}</h2>
        @if ($s = $req->subjectLabel())
            <div class="text-sm">Terkait:
                @if ($req->camera && $u->hasRole('ga'))<a href="{{ route('cctv.show', $req->camera) }}" class="text-brand-600">{{ $s }}</a>
                @elseif ($req->vehicle && $u->hasRole('ga'))<a href="{{ route('vehicles.show', $req->vehicle) }}" class="text-brand-600">{{ $s }}</a>
                @else {{ $s }} @endif
            </div>
        @endif
        @if ($req->description)<div class="text-sm whitespace-pre-line text-slate-700">{{ $req->description }}</div>@endif
        @if ($req->photo_path)<a href="{{ asset('storage/'.$req->photo_path) }}" target="_blank"><img src="{{ asset('storage/'.$req->photo_path) }}" class="max-h-64 rounded-lg border border-slate-200" alt="Foto pengajuan"></a>@endif
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm pt-2 border-t border-slate-100">
            <div><div class="label">Tanggal</div>{{ tgl($req->date) }}</div>
            <div><div class="label">Pemohon</div>{{ $req->requester?->name ?? '-' }}</div>
            <div><div class="label">Estimasi biaya</div>{{ rupiah($req->estimated_cost) }}</div>
            @if ($req->approved_amount !== null)<div><div class="label">Disetujui</div>{{ rupiah($req->approved_amount) }}</div>@endif
        </div>
    </div>

    {{-- Approval Owner --}}
    @if ($req->status === 'diajukan' && $u->role === 'owner')
        <div class="card card-body">
            <div class="card-title">Persetujuan Owner</div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <form method="POST" action="{{ route('ga-requests.approve', $req) }}" class="space-y-3">@csrf
                    <div><label class="label">Nominal disetujui</label><input type="number" name="approved_amount" min="0" value="{{ (float) $req->estimated_cost ?: '' }}" class="input text-right"></div>
                    <div><label class="label">Catatan (opsional)</label><input name="approval_note" class="input" placeholder="mis. cari pembanding harga dulu"></div>
                    <button class="btn-primary">Setujui</button>
                </form>
                <form method="POST" action="{{ route('ga-requests.reject', $req) }}" class="space-y-3">@csrf
                    <div><label class="label">Alasan penolakan</label><textarea name="approval_note" rows="3" class="input" required></textarea></div>
                    <button class="btn-danger">Tolak</button>
                </form>
            </div>
        </div>
    @elseif ($req->status === 'diajukan')
        <div class="rounded-lg border border-dashed border-slate-400 bg-white px-4 py-3 text-sm">Menunggu persetujuan Owner.</div>
    @endif

    {{-- Realisasi Akuntan --}}
    @if ($req->status === 'disetujui' && $u->hasRole('akuntan'))
        <form method="POST" enctype="multipart/form-data" action="{{ route('ga-requests.realize', $req) }}" class="card card-body grid grid-cols-1 md:grid-cols-2 gap-4">@csrf
            <div class="md:col-span-2 card-title mb-0">Realisasi & pencairan dana</div>
            <div><label class="label">Tanggal bayar</label><input type="date" name="realized_date" value="{{ old('realized_date', now()->toDateString()) }}" class="input" required></div>
            <div><label class="label">Biaya riil</label><input type="number" name="actual_cost" min="1" value="{{ old('actual_cost', (float) ($req->approved_amount ?? $req->estimated_cost) ?: '') }}" class="input text-right" required></div>
            <div><label class="label">Dibayar dari</label><select name="payment_account_id" class="input" required>@foreach ($cashAccounts as $a)<option value="{{ $a->id }}" @selected(old('payment_account_id') == $a->id)>{{ $a->name }}</option>@endforeach</select></div>
            <div><label class="label">Toko / vendor</label><input name="vendor" value="{{ old('vendor') }}" class="input"></div>
            <div class="md:col-span-2"><label class="label">Dicatat sebagai</label>
                <div class="flex flex-wrap gap-4 text-sm">
                    <label class="flex items-center gap-2"><input type="radio" name="realization_type" value="beban" @checked(old('realization_type', $req->category === 'pengadaan' ? 'aset' : 'beban') === 'beban')> Beban (perbaikan, jasa, barang habis pakai)</label>
                    <label class="flex items-center gap-2"><input type="radio" name="realization_type" value="aset" @checked(old('realization_type', $req->category === 'pengadaan' ? 'aset' : 'beban') === 'aset')> Aset tetap (barang tahan lama, disusutkan)</label>
                </div></div>
            <div data-type="beban"><label class="label">Akun beban</label>
                <select name="expense_account_id" class="input">@foreach ($expenseAccounts->groupBy('group') as $g => $accs)<optgroup label="{{ $g }}">@foreach ($accs as $a)<option value="{{ $a->id }}" @selected(old('expense_account_id', $defaultExpense) == $a->id)>{{ $a->code }} · {{ $a->name }}</option>@endforeach</optgroup>@endforeach</select></div>
            <div data-type="aset"><label class="label">Kategori aset</label>
                <select name="asset_category_id" class="input">@foreach ($categories as $c)<option value="{{ $c->id }}" data-life="{{ $c->default_life_months }}" @selected(old('asset_category_id', $defaultCategory) == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
            <div data-type="aset"><label class="label">Nama aset</label><input name="asset_name" value="{{ old('asset_name', $req->title) }}" class="input"></div>
            <div data-type="aset"><label class="label">Umur manfaat (bulan, kosong = default kategori)</label><input type="number" name="useful_life_months" min="1" value="{{ old('useful_life_months') }}" class="input"></div>
            @if ($req->vehicle)<div><label class="label">KM saat servis</label><input type="number" name="vehicle_km" min="0" value="{{ old('vehicle_km', $req->vehicle->current_km ?: '') }}" class="input"></div>@endif
            <div><label class="label">Foto nota</label><input type="file" name="receipt" accept="image/*" capture="environment" class="input"></div>
            <div class="md:col-span-2"><label class="label">Catatan</label><input name="realization_note" value="{{ old('realization_note') }}" class="input"></div>
            <div class="md:col-span-2"><button class="btn-primary">Simpan realisasi & jurnal</button></div>
            <p class="md:col-span-2 text-xs text-slate-500">Beban: Dr akun beban — Kr akun pembayaran. Aset: barang masuk Daftar Aset (Dr akun aset kategori — Kr akun pembayaran) dan disusutkan mulai bulan berikutnya.</p>
        </form>
        @push('scripts')
        <script>
        (() => {
            const sync = () => {
                const t = document.querySelector('[name=realization_type]:checked')?.value;
                document.querySelectorAll('[data-type]').forEach(el => {
                    const on = el.dataset.type === t; el.style.display = on ? '' : 'none';
                    el.querySelectorAll('select,input').forEach(i => i.disabled = !on);
                });
            };
            document.querySelectorAll('[name=realization_type]').forEach(r => r.addEventListener('change', sync)); sync();
        })();
        </script>
        @endpush
    @elseif ($req->status === 'disetujui')
        <div class="rounded-lg border border-dashed border-slate-400 bg-white px-4 py-3 text-sm">Disetujui Owner — menunggu pencairan dana oleh Akuntan.</div>
    @endif

    @if ($req->status === 'selesai')
        <div class="card card-body space-y-2 text-sm">
            <div class="card-title">Realisasi</div>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                <div><div class="label">Tanggal</div>{{ tgl($req->realized_date) }}</div>
                <div><div class="label">Biaya riil</div>{{ rupiah($req->actual_cost) }}
                    @if ($req->approved_amount && (float) $req->actual_cost > (float) $req->approved_amount)<div class="badge-red mt-1">melebihi yang disetujui</div>@endif</div>
                <div><div class="label">Dibayar dari</div>{{ $req->paymentAccount?->name }}</div>
                <div><div class="label">Vendor</div>{{ $req->vendor ?: '-' }}</div>
                <div><div class="label">Dicatat sebagai</div>{{ $req->realization_type === 'aset' ? 'Aset · '.$req->assetCategory?->name : 'Beban · '.$req->expenseAccount?->name }}</div>
                @if ($req->resultAsset)<div><div class="label">Aset</div>@if ($u->hasRole('akuntan', 'pic'))<a href="{{ route('assets.show', $req->resultAsset) }}" class="text-brand-600">{{ $req->resultAsset->name }}</a>@else{{ $req->resultAsset->name }}@endif</div>@endif
                @if ($req->journal && $u->hasRole('akuntan'))<div><div class="label">Jurnal</div><a href="{{ route('journals.show', $req->journal) }}" class="text-brand-600">{{ $req->journal->number }}</a></div>@endif
                <div><div class="label">Oleh</div>{{ $req->realizer?->name }}</div>
            </div>
            @if ($req->realization_note)<div>{{ $req->realization_note }}</div>@endif
            @if ($req->receipt_path)<a href="{{ asset('storage/'.$req->receipt_path) }}" target="_blank" class="text-brand-600">Lihat nota</a>@endif
            @if ($u->hasRole('akuntan'))
                <form method="POST" action="{{ route('ga-requests.unrealize', $req) }}" onsubmit="return confirm('Batalkan realisasi? Jurnal (dan aset yang dibuat) akan dihapus.')">@csrf<button class="btn-secondary btn-sm">Batalkan realisasi</button></form>
            @endif
        </div>
    @endif
</div>

<div class="card card-body self-start text-sm space-y-3">
    <div class="card-title">Riwayat</div>
    <div><b>Diajukan</b> · {{ tgl($req->created_at, 'd/m/Y H:i') }}<div class="text-slate-500">{{ $req->requester?->name }}</div></div>
    @if ($req->approved_at)
        <div><b>{{ $req->status === 'ditolak' ? 'Ditolak' : 'Disetujui' }}</b> · {{ tgl($req->approved_at, 'd/m/Y H:i') }}<div class="text-slate-500">{{ $req->approver?->name }}</div>
            @if ($req->approval_note)<div class="mt-1 italic">"{{ $req->approval_note }}"</div>@endif</div>
    @endif
    @if ($req->realized_date)<div><b>Direalisasi</b> · {{ tgl($req->realized_date, 'd/m/Y') }}<div class="text-slate-500">{{ $req->realizer?->name }}</div></div>@endif
    @if ($req->status === 'dibatalkan')<div><b>Dibatalkan</b> · {{ tgl($req->updated_at, 'd/m/Y H:i') }}</div>@endif
</div>
</div>
@endsection
