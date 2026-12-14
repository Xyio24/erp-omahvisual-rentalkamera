@extends('layouts.app')
@section('content')
<form method="POST" action="{{ route('journals.store') }}" class="space-y-4">
    @csrf
    <div class="card card-body grid grid-cols-1 md:grid-cols-4 gap-4">
        <div><label class="label">Tanggal</label><input type="date" name="date" value="{{ old('date', now()->toDateString()) }}" class="input" required></div>
        <div class="md:col-span-3"><label class="label">Keterangan</label><input name="description" value="{{ old('description') }}" class="input" required placeholder="mis. Bayar listrik & internet Desember"></div>
    </div>
    <div class="card overflow-x-auto">
        <table class="table" id="lines">
            <thead><tr><th class="w-1/2">Akun</th><th>Memo</th><th class="num">Debet</th><th class="num">Kredit</th></tr></thead>
            <tbody>
            @for ($i = 0; $i < max(4, count(old('lines', []))); $i++)
                <tr>
                    <td><select name="lines[{{ $i }}][account_id]" class="input"><option value="">— pilih akun —</option>
                        @foreach ($accounts->groupBy('group') as $g => $accs)<optgroup label="{{ $g }}">@foreach ($accs as $a)<option value="{{ $a->id }}" @selected(old("lines.$i.account_id") == $a->id)>{{ $a->code }} - {{ $a->name }}</option>@endforeach</optgroup>@endforeach
                    </select></td>
                    <td><input name="lines[{{ $i }}][memo]" value="{{ old("lines.$i.memo") }}" class="input"></td>
                    <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][debit]" value="{{ old("lines.$i.debit") }}" class="input text-right amt-d"></td>
                    <td><input type="number" step="0.01" min="0" name="lines[{{ $i }}][credit]" value="{{ old("lines.$i.credit") }}" class="input text-right amt-c"></td>
                </tr>
            @endfor
            </tbody>
            <tfoot><tr class="font-semibold"><td><button type="button" id="add" class="btn-secondary btn-sm">+ Baris</button></td><td class="num">Total</td><td class="num" id="td">0</td><td class="num" id="tc">0</td></tr>
                <tr><td colspan="4" class="num" id="bal"></td></tr></tfoot>
        </table>
    </div>
    <button class="btn-primary">Simpan Jurnal</button>
</form>
@endsection
@push('scripts')
<script>
const fmt = n => new Intl.NumberFormat('id-ID').format(n);
function sum() {
    const s = c => [...document.querySelectorAll(c)].reduce((a, e) => a + (+e.value || 0), 0);
    const d = s('.amt-d'), c = s('.amt-c');
    document.getElementById('td').textContent = fmt(d);
    document.getElementById('tc').textContent = fmt(c);
    const b = document.getElementById('bal');
    b.textContent = d === c ? (d ? '✓ Balance' : '') : 'Selisih: ' + fmt(d - c);
    b.className = 'num ' + (d === c ? 'text-emerald-600' : 'text-rose-600');
}
document.getElementById('lines').addEventListener('input', sum);
document.getElementById('add').onclick = () => {
    const body = document.querySelector('#lines tbody');
    const row = body.rows[0].cloneNode(true);
    const i = body.rows.length;
    row.querySelectorAll('[name]').forEach(el => { el.name = el.name.replace(/\[\d+\]/, `[${i}]`); el.value = ''; });
    body.appendChild(row);
};
sum();
</script>
@endpush
