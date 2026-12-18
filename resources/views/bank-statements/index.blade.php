@extends('layouts.app')
@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <div class="lg:col-span-2 space-y-4">
        @if ($summary)
            <div class="card overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Rekening</th><th>Per tanggal</th><th class="num">Saldo bank</th><th class="num">Saldo buku besar</th><th class="num">Selisih</th><th class="num">Belum cocok</th></tr></thead>
                    @foreach ($summary as $s)
                        <tr>
                            <td><a class="text-brand-600" href="{{ route('bank-statements.index', ['akun' => $s['account']->id]) }}">{{ $s['account']->name }}</a></td>
                            <td>{{ $s['date'] ? tgl($s['date']) : '-' }}</td>
                            <td class="num">{{ $s['bank_balance'] !== null ? num($s['bank_balance']) : '-' }}</td>
                            <td class="num">{{ $s['ledger_balance'] !== null ? num($s['ledger_balance']) : '-' }}</td>
                            @php($diff = $s['bank_balance'] !== null ? $s['bank_balance'] - $s['ledger_balance'] : null)
                            <td class="num {{ $diff !== null && abs($diff) >= 0.01 ? 'text-rose-600 font-medium' : 'text-emerald-700' }}">{{ $diff === null ? '-' : (abs($diff) < 0.01 ? 'Cocok' : num($diff)) }}</td>
                            <td class="num">{{ $s['open'] }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @endif
        <div class="card overflow-x-auto">
            <div class="card-body pb-2 flex justify-between items-center">
                <div class="card-title mb-0">Belum cocok ({{ $open->count() }})</div>
                @if ($accountId)<a href="{{ route('bank-statements.index') }}" class="text-sm text-brand-600">Semua rekening</a>@endif
            </div>
            <table class="table">
                <thead><tr><th>Tanggal</th><th>Keterangan</th><th class="num">Nominal</th><th>Tindakan</th></tr></thead>
                @forelse ($open as $line)
                    @php($proofs = $line->isIncoming() ? $pendingProofs->get(number_format((float) $line->amount, 2, '.', ''), collect()) : collect())
                    <tr>
                        <td class="whitespace-nowrap">{{ tgl($line->date) }}<div class="text-xs text-slate-500">{{ $line->account->name }}</div></td>
                        <td class="text-xs max-w-sm">{{ $line->description }}
                            @foreach ($proofs as $p)<div class="text-amber-700">Ada bukti transfer menunggu: <a class="underline" href="{{ route('online-bookings.index') }}">{{ $p->rental->number }}</a> a.n. {{ $p->sender_name }}</div>@endforeach
                        </td>
                        <td class="num whitespace-nowrap {{ $line->isIncoming() ? 'text-emerald-700' : 'text-rose-600' }}">{{ $line->isIncoming() ? '+' : '' }}{{ num($line->amount) }}</td>
                        <td class="space-y-1">
                            @if ($line->candidates->isNotEmpty())
                                <form method="POST" action="{{ route('bank-statements.match', $line) }}" class="flex gap-1">
                                    @csrf
                                    <select name="journal_line_id" class="input py-1 text-xs">@foreach ($line->candidates as $j)<option value="{{ $j->id }}">{{ tgl($j->journal->date, 'd M') }} · {{ $j->journal->number }} · {{ \Illuminate\Support\Str::limit($j->journal->description, 40) }}</option>@endforeach</select>
                                    <button class="btn-primary btn-sm">Cocokkan</button>
                                </form>
                            @else
                                <div class="text-xs text-rose-600">Belum ada jurnal dengan nominal ini (±7 hari). Catat transaksinya dulu (pembayaran invoice, pengeluaran, atau jurnal umum).</div>
                            @endif
                            <form method="POST" action="{{ route('bank-statements.ignore', $line) }}" class="flex gap-1">
                                @csrf
                                <input name="notes" class="input py-1 text-xs" placeholder="Alasan diabaikan" required>
                                <button class="btn-secondary btn-sm">Abaikan</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-slate-500">Semua baris mutasi sudah cocok atau diabaikan.</td></tr>
                @endforelse
            </table>
        </div>
        <div class="card overflow-x-auto">
            <div class="card-body pb-2"><div class="card-title mb-0">Baru ditangani</div></div>
            <table class="table">
                @forelse ($recent as $line)
                    <tr>
                        <td class="whitespace-nowrap">{{ tgl($line->date) }}</td>
                        <td class="text-xs">{{ \Illuminate\Support\Str::limit($line->description, 60) }}</td>
                        <td class="num">{{ num($line->amount) }}</td>
                        <td class="text-xs">@if ($line->status === 'cocok')<span class="badge-green">Cocok</span> {{ $line->journalLine?->journal?->number }}@else<span class="badge-gray">Diabaikan</span> {{ $line->notes }}@endif</td>
                        <td class="text-right"><form method="POST" action="{{ route('bank-statements.reset', $line) }}">@csrf<button class="text-xs text-slate-500 hover:text-rose-600">Batalkan</button></form></td>
                    </tr>
                @empty
                    <tr><td class="text-slate-500">Belum ada.</td></tr>
                @endforelse
            </table>
        </div>
    </div>
    <div class="space-y-4">
        <form method="POST" action="{{ route('bank-statements.store') }}" enctype="multipart/form-data" class="card card-body space-y-3">
            @csrf
            <div class="card-title mb-0">Unggah mutasi rekening</div>
            <div><label class="label">Rekening di ERP</label><select name="account_id" class="input" required>@foreach ($cashAccounts as $a)<option value="{{ $a->id }}" @selected(old('account_id', $accountId) == $a->id)>{{ $a->code }} · {{ $a->name }}</option>@endforeach</select></div>
            <div><label class="label">Bank</label><select name="bank" class="input">@foreach (\App\Models\BankStatement::BANKS as $k => $label)<option value="{{ $k }}" @selected(old('bank') === $k)>{{ $label }}</option>@endforeach</select></div>
            <div><label class="label">File mutasi (CSV / Excel)</label><input type="file" name="file" accept=".csv,.txt,.xls,.xlsx" class="input" required></div>
            <div><label class="label">Tahun (bila tanggal di file tanpa tahun)</label><input type="number" name="year" value="{{ old('year', now()->year) }}" class="input"></div>
            <button class="btn-primary w-full">Unggah & cocokkan</button>
            <p class="text-xs text-slate-500">BCA: unduh mutasi dari KlikBCA/myBCA format CSV. BRI: unduh dari BRImo/Qlola format Excel/CSV. Baris yang sudah pernah diunggah otomatis dilewati, jadi aman mengunggah periode yang tumpang tindih. File tidak disimpan, hanya barisnya.</p>
        </form>
        <div class="card card-body">
            <div class="card-title">File diunggah</div>
            @forelse ($statements as $st)
                <div class="flex justify-between items-start text-sm py-1 border-b border-slate-100 last:border-0">
                    <div><div>{{ $st->original_name }}</div><div class="text-xs text-slate-500">{{ \App\Models\BankStatement::BANKS[$st->bank] }} · {{ $st->account->name }} · {{ tgl($st->date_from, 'd M') }}–{{ tgl($st->date_to, 'd M Y') }} · {{ $st->line_count }} baris</div></div>
                    <form method="POST" action="{{ route('bank-statements.destroy', $st) }}" onsubmit="return confirm('Hapus file ini beserta {{ $st->line_count }} barisnya?')">@csrf @method('DELETE')<button class="text-xs text-slate-400 hover:text-rose-600">Hapus</button></form>
                </div>
            @empty
                <p class="text-sm text-slate-500">Belum ada.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
