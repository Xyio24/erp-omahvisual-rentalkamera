@extends('layouts.app')
@section('actions')
    <a href="{{ route('handovers.index') }}" class="btn-secondary">← Serah-Terima</a>
@endsection
@section('content')
<form method="POST" action="{{ route('handovers.store') }}" class="space-y-4">
    @csrf
    <input type="hidden" name="rental_id" value="{{ $rental->id }}"><input type="hidden" name="direction" value="{{ $direction }}">
    <div class="card card-body grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
        <div><div class="label">{{ $direction === 'keluar' ? 'Jadwal ambil' : 'Jatuh tempo' }}</div>{{ ($direction === 'keluar' ? $rental->pickup_at : $rental->due_at)->format('d/m/Y H:i') }}</div>
        <div><label class="label">Waktu serah-terima</label><input type="datetime-local" name="performed_at" value="{{ old('performed_at', now()->format('Y-m-d\TH:i')) }}" class="input"></div>
        <div><label class="label">Dioper dari rekan (opsional)</label>
            <select name="handoff_from" class="input"><option value="">— tidak ada —</option>@foreach ($colleagues as $c)<option value="{{ $c->id }}" @selected(old('handoff_from') == $c->id)>{{ $c->name }}</option>@endforeach</select>
            <div class="text-xs text-slate-500 mt-1">Hanya informasi; unit tetap dihitung sekali untuk Anda sebagai pelaksana.</div></div>
    </div>
    <div class="card overflow-x-auto">
        <div class="card-body pb-2"><div class="card-title mb-0">Unit ({{ $pending->count() }} belum diserah-terimakan {{ $direction }})</div>
            <div class="text-xs text-slate-500">Hilangkan centang unit yang tidak ikut (retur parsial). Tandai selisih/kerusakan bila ada — akan diverifikasi Owner, tidak otomatis dianggap kesalahan.</div></div>
        <table class="table">
            <thead><tr><th></th><th>Unit</th><th>Selisih / kerusakan</th><th>Keterangan</th></tr></thead>
            @forelse ($pending as $it)
                <tr>
                    <td><input type="checkbox" name="items[]" value="{{ $it->id }}" @checked(in_array($it->id, old('items', $pending->pluck('id')->all())))></td>
                    <td>{{ $it->unit?->code }} · {{ $it->unit?->name }}</td>
                    <td><select name="issue[{{ $it->id }}]" class="input py-1"><option value="">Tidak ada</option>@foreach (\App\Models\RentalHandoverItem::ISSUES as $k => $l)<option value="{{ $k }}" @selected(old("issue.$it->id") === $k)>{{ $l }}</option>@endforeach</select></td>
                    <td><input name="issue_note[{{ $it->id }}]" value="{{ old("issue_note.$it->id") }}" class="input py-1" maxlength="255" placeholder="Kondisi yang terlihat"></td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-slate-500">Semua unit sudah tercatat untuk arah ini.</td></tr>
            @endforelse
        </table>
    </div>
    <div class="card card-body">
        <div class="card-title">Checklist {{ $direction }}</div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-sm">
            @foreach (\App\Models\RentalHandover::CHECKLIST[$direction] as $k => $l)
                <label class="flex items-center gap-2"><input type="checkbox" name="checklist[]" value="{{ $k }}" @checked(in_array($k, old('checklist', [])))> {{ $l }}</label>
            @endforeach
        </div>
        <div class="mt-3"><label class="label">Catatan (opsional)</label><input name="notes" value="{{ old('notes') }}" class="input" maxlength="255"></div>
    </div>
    @if ($pending->isNotEmpty())<button class="btn-primary">Simpan serah-terima</button>@endif
</form>
@endsection
