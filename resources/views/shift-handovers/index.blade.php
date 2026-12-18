@extends('layouts.app')
@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 space-y-4">
        @if ($pending->isNotEmpty())
            <div class="card overflow-x-auto">
                <div class="card-body pb-2"><div class="card-title mb-0">Menunggu konfirmasi penerima</div></div>
                <table class="table">
                    <thead><tr><th>Diserahkan</th><th>Oleh</th><th class="num">Selisih kas</th><th></th></tr></thead>
                    @foreach ($pending as $h)
                        <tr><td>{{ tgl($h->period_end, 'd M H:i') }}</td><td>{{ $h->user->name }}</td>
                            <td class="num {{ $h->difference() != 0 ? 'text-rose-600 font-medium' : '' }}">{{ num($h->difference()) }}</td>
                            <td class="text-right"><a href="{{ route('shift-handovers.show', $h) }}" class="btn-secondary btn-sm">Buka</a></td></tr>
                    @endforeach
                </table>
            </div>
        @endif
        @include('shift-handovers._upcoming')
        <div class="card overflow-x-auto">
            <div class="card-body pb-2"><div class="card-title mb-0">Riwayat serah terima</div></div>
            <table class="table">
                <thead><tr><th>Periode</th><th>Shift</th><th>Dari</th><th>Diterima</th><th class="num">Kas dihitung</th><th class="num">Selisih</th></tr></thead>
                @forelse ($history as $h)
                    <tr>
                        <td class="whitespace-nowrap"><a class="text-brand-600" href="{{ route('shift-handovers.show', $h) }}">{{ tgl($h->period_start, 'd M H:i') }} – {{ tgl($h->period_end, 'H:i') }}</a></td>
                        <td>{{ $h->shift?->name ?? '-' }}</td><td>{{ $h->user->name }}</td><td>{{ $h->receiver?->name }}</td>
                        <td class="num">{{ num($h->counted_cash) }}</td>
                        <td class="num {{ $h->difference() != 0 ? 'text-rose-600 font-medium' : '' }}">{{ num($h->difference()) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-slate-500">Belum ada serah terima.</td></tr>
                @endforelse
            </table>
        </div>
    </div>
    <form method="POST" action="{{ route('shift-handovers.store') }}" class="card card-body space-y-3 self-start">
        @csrf
        <div class="card-title mb-0">Serahkan shift saya</div>
        <div class="text-xs text-slate-500">Periode: {{ tgl($draft['period_start'], 'd M H:i') }} – sekarang</div>
        <div><label class="label">Shift</label><select name="shift_id" class="input"><option value="">-</option>@foreach ($shifts as $shift)<option value="{{ $shift->id }}">{{ $shift->label }}</option>@endforeach</select></div>
        <table class="w-full text-sm">
            <tr><td>Kas awal laci</td><td class="text-right">
                @if ($draft['opening_cash'] === null)
                    <input type="number" name="opening_cash" min="0" value="{{ old('opening_cash') }}" class="input w-36 text-right" required>
                @else
                    {{ num($draft['opening_cash']) }}
                @endif
            </td></tr>
            <tr><td>Kas tunai masuk</td><td class="text-right text-emerald-700">+{{ num($draft['cash_in']) }}</td></tr>
            <tr><td>Kas tunai keluar</td><td class="text-right text-rose-600">-{{ num($draft['cash_out']) }}</td></tr>
            @if ($draft['opening_cash'] !== null)
                <tr class="font-medium border-t border-slate-200"><td>Seharusnya di laci</td><td class="text-right">{{ num($draft['opening_cash'] + $draft['cash_in'] - $draft['cash_out']) }}</td></tr>
            @endif
        </table>
        <div><label class="label">Hasil hitung uang di laci</label><input type="number" name="counted_cash" min="0" value="{{ old('counted_cash') }}" class="input" required></div>
        <div><label class="label">Catatan untuk shift berikutnya</label><textarea name="notes" rows="4" class="input" placeholder="Customer yang perlu di-follow up, alat bermasalah, titipan…">{{ old('notes') }}</textarea></div>
        <button class="btn-primary w-full">Serahkan</button>
        <p class="text-xs text-slate-500">Kas masuk/keluar dihitung dari jurnal akun Kas Tunai sejak serah terima terakhir. Kas awal berikutnya = hasil hitung Anda.</p>
    </form>
</div>
@endsection
