@extends('layouts.app')
@section('content')
<form method="POST" enctype="multipart/form-data" action="{{ $expense->exists ? route('marketing.costs.update', $expense) : route('marketing.costs.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-2 gap-4 max-w-3xl">
    @csrf @if ($expense->exists) @method('PUT') @endif
    @if (! $expense->exists && url()->previous() !== url()->current())<input type="hidden" name="back" value="{{ url()->previous() }}">@endif
    <div><label class="label">Tanggal</label><input type="date" name="date" value="{{ old('date', $expense->date?->toDateString()) }}" class="input" required></div>
    <div><label class="label">Nominal</label><input type="number" name="amount" min="1" value="{{ old('amount', $expense->amount ? (float) $expense->amount : '') }}" class="input text-right" required autofocus></div>
    <div><label class="label">Jenis biaya</label>
        <select name="marketing_type" id="mtype" class="input" required>
            <option value="">— pilih —</option>
            @foreach (\App\Models\Expense::MARKETING_TYPES as $k => $v)<option value="{{ $k }}" @selected(old('marketing_type', $expense->marketing_type) === $k)>{{ $v }}</option>@endforeach
        </select>
        <div id="acc_hint" class="text-xs text-slate-500 mt-1"></div></div>
    <div><label class="label">Dibayar dari</label>
        <select name="payment_account_id" class="input" required>@foreach ($cashAccounts as $a)<option value="{{ $a->id }}" @selected(old('payment_account_id', $expense->payment_account_id) == $a->id)>{{ $a->name }}</option>@endforeach</select></div>
    <div class="md:col-span-2"><label class="label">Keterangan</label><input name="description" value="{{ old('description', $expense->description) }}" class="input" required placeholder="mis. Boost IG reels promo wisuda 7 hari"></div>
    <div><label class="label">Kampanye (opsional)</label><select name="campaign_id" class="input"><option value="">-</option>@foreach ($campaigns as $c)<option value="{{ $c->id }}" @selected(old('campaign_id', $expense->campaign_id) == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div><label class="label">Program hampers (opsional)</label><select name="hamper_program_id" class="input"><option value="">-</option>@foreach ($hampers as $h)<option value="{{ $h->id }}" @selected(old('hamper_program_id', $expense->hamper_program_id) == $h->id)>{{ $h->name }}</option>@endforeach</select></div>
    <div><label class="label">Toko / vendor (opsional)</label><input name="vendor" value="{{ old('vendor', $expense->vendor) }}" class="input"></div>
    <div><label class="label">Foto nota (opsional)</label><input type="file" name="receipt" accept="image/*" class="input"></div>
    <div class="md:col-span-2 flex gap-2"><button class="btn-primary">Simpan & jurnal</button><a href="{{ route('marketing.costs.index') }}" class="btn-secondary">Batal</a></div>
</form>
@endsection
@push('scripts')
<script>
const ad = @json($adAccount->code.' '.$adAccount->name), mk = @json($mktAccount->code.' '.$mktAccount->name);
const sel = document.getElementById('mtype'), hint = document.getElementById('acc_hint');
const upd = () => hint.textContent = sel.value ? 'Dijurnal ke: ' + (sel.value === 'iklan' ? ad : mk) : '';
sel.addEventListener('change', upd); upd();
</script>
@endpush
