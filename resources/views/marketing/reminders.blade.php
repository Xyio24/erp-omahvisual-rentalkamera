@extends('layouts.app')
@section('content')
<form class="card card-body flex flex-wrap items-end gap-3">
    <div><label class="label">Tampilkan untuk</label>
        <select name="days" class="input" onchange="this.form.submit()">@foreach ([0 => 'Hari ini', 3 => '3 hari ke depan', 7 => '7 hari ke depan', 14 => '14 hari ke depan', 30 => '30 hari ke depan'] as $k => $v)<option value="{{ $k }}" @selected($days == $k)>{{ $v }}</option>@endforeach</select></div>
    <p class="text-xs text-slate-500 flex-1">Daftar dibuat otomatis dari data sewa, customer, hampers & konten. Klik <b>Kirim WA</b> untuk membuka pesan siap kirim, lalu <b>Sudah dihubungi</b> supaya tercatat di riwayat CRM dan hilang dari daftar.</p>
</form>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
    {{-- Manual --}}
    <div class="card">
        <div class="card-body pb-2"><div class="card-title mb-0">Pengingat manual ({{ $r['manual']->count() }})</div></div>
        <form method="POST" action="{{ route('reminders.store') }}" class="px-5 pb-4 grid grid-cols-6 gap-2">
            @csrf
            <input name="title" class="input col-span-3" placeholder="mis. Tawarkan paket wedding ke WO langganan" required>
            <input type="date" name="due_date" value="{{ now()->toDateString() }}" class="input col-span-2" required>
            <button class="btn-primary">Tambah</button>
        </form>
        <table class="table">
            @forelse ($r['manual'] as $m)
                <tr>
                    <td class="whitespace-nowrap {{ $m->due_date->isPast() && ! $m->due_date->isToday() ? 'font-semibold' : '' }}">{{ tgl($m->due_date, 'd/m') }}@if ($m->due_date->isPast() && ! $m->due_date->isToday())<div class="text-xs">terlewat</div>@endif</td>
                    <td>{{ $m->title }}@if ($m->customer)<div class="text-xs"><a href="{{ route('customers.show', $m->customer) }}" class="text-brand-600">{{ $m->customer->name }}</a></div>@endif</td>
                    <td class="text-right">
                        @if ($m->customer)
                            @include('marketing._contact', ['c' => $m->customer, 'purpose' => 'follow_up', 'template' => 'umum', 'reminderId' => $m->id])
                        @else
                            <form method="POST" action="{{ route('reminders.done', $m) }}">@csrf<button class="btn-primary btn-sm">Selesai</button></form>
                        @endif
                    </td>
                </tr>
            @empty <tr><td class="text-slate-500">Tidak ada.</td></tr> @endforelse
        </table>
    </div>

    {{-- Konfirmasi booking --}}
    <div class="card">
        <div class="card-body pb-2"><div class="card-title mb-0">Konfirmasi pengambilan besok ({{ $r['confirm']->count() }})</div></div>
        <table class="table">
            @forelse ($r['confirm'] as $x)
                <tr><td><a href="{{ route('customers.show', $x->customer) }}" class="text-brand-600">{{ $x->customer->name }}</a><div class="text-xs text-slate-500">{{ $x->number }} · ambil {{ $x->pickup_at->format('d/m H:i') }}</div></td>
                    <td>@include('marketing._contact', ['c' => $x->customer, 'purpose' => 'konfirmasi'])</td></tr>
            @empty <tr><td class="text-slate-500">Tidak ada.</td></tr> @endforelse
        </table>
    </div>

    {{-- Ulang tahun --}}
    <div class="card">
        <div class="card-body pb-2"><div class="card-title mb-0">Ulang tahun ({{ $r['birthdays']->count() }})</div></div>
        <table class="table">
            @forelse ($r['birthdays'] as $c)
                <tr><td><a href="{{ route('customers.show', $c) }}" class="text-brand-600">{{ $c->name }}</a><div class="text-xs text-slate-500">{{ $c->next_birthday->isToday() ? 'Hari ini!' : tgl($c->next_birthday, 'd M') }} · {{ $c->next_birthday->year - $c->birth_date->year }} tahun</div></td>
                    <td>@include('marketing._contact', ['c' => $c, 'purpose' => 'ulang_tahun'])</td></tr>
            @empty <tr><td class="text-slate-500">Tidak ada. Isi tanggal lahir customer supaya muncul di sini.</td></tr> @endforelse
        </table>
    </div>

    {{-- Minta review --}}
    <div class="card">
        <div class="card-body pb-2"><div class="card-title mb-0">Minta review / testimoni ({{ $r['review']->count() }})</div></div>
        <table class="table">
            @forelse ($r['review'] as $x)
                <tr><td><a href="{{ route('customers.show', $x->customer) }}" class="text-brand-600">{{ $x->customer->name }}</a><div class="text-xs text-slate-500">{{ $x->number }} · kembali {{ $x->returned_at->format('d/m H:i') }}</div></td>
                    <td>@include('marketing._contact', ['c' => $x->customer, 'purpose' => 'review'])</td></tr>
            @empty <tr><td class="text-slate-500">Tidak ada.</td></tr> @endforelse
        </table>
    </div>

    {{-- Ajak sewa lagi --}}
    <div class="card">
        <div class="card-body pb-2"><div class="card-title mb-0">Ajak sewa lagi — customer mulai pasif ({{ $r['winback']->count() }})</div></div>
        <table class="table">
            @forelse ($r['winback'] as $c)
                <tr><td><a href="{{ route('customers.show', $c) }}" class="text-brand-600">{{ $c->name }}</a>
                        <div class="text-xs text-slate-500">{{ $c->rental_count }}x sewa · {{ rupiah($c->total_spent) }} · terakhir {{ $c->recency_days }} hari lalu</div></td>
                    <td>@include('marketing._contact', ['c' => $c, 'purpose' => 'winback'])</td></tr>
            @empty <tr><td class="text-slate-500">Tidak ada.</td></tr> @endforelse
        </table>
    </div>

    {{-- Tagihan --}}
    <div class="card">
        <div class="card-body pb-2"><div class="card-title mb-0">Tagihan belum lunas ({{ $r['unpaid']->count() }})</div></div>
        <table class="table">
            @forelse ($r['unpaid'] as $x)
                <tr><td><a href="{{ route('customers.show', $x->customer) }}" class="text-brand-600">{{ $x->customer->name }}</a><div class="text-xs text-slate-500">{{ $x->number }} · sisa {{ rupiah($x->balance()) }}</div></td>
                    <td>@include('marketing._contact', ['c' => $x->customer, 'purpose' => 'tagihan'])</td></tr>
            @empty <tr><td class="text-slate-500">Tidak ada.</td></tr> @endforelse
        </table>
    </div>

    {{-- Hampers --}}
    <div class="card">
        <div class="card-body pb-2"><div class="card-title mb-0">Hampers siap dikirim ({{ $r['hampers']->count() }})</div></div>
        <table class="table">
            @forelse ($r['hampers'] as $h)
                <tr><td><a href="{{ route('customers.show', $h->customer) }}" class="text-brand-600">{{ $h->customer->name }}</a><div class="text-xs text-slate-500">{{ $h->program->name }}@if ($h->program->send_date) · kirim {{ tgl($h->program->send_date, 'd/m') }}@endif</div></td>
                    <td class="text-right">@if (auth()->user()->hasRole('marketing'))<a href="{{ route('marketing.hampers.show', $h->program) }}" class="btn-secondary btn-sm">Buka program</a>@endif</td></tr>
            @empty <tr><td class="text-slate-500">Tidak ada.</td></tr> @endforelse
        </table>
    </div>

    {{-- Konten --}}
    <div class="card">
        <div class="card-body pb-2"><div class="card-title mb-0">Konten mendekati jadwal / belum terbit ({{ $r['contents']->count() }})</div></div>
        <table class="table">
            @forelse ($r['contents'] as $ct)
                <tr><td>{{ $ct->title }}<div class="text-xs text-slate-500">{{ \App\Models\Content::PLATFORMS[$ct->platform] }} · {{ tgl($ct->planned_at, 'd/m') }} · {{ $ct->pic?->name ?? 'tanpa PIC' }}</div></td>
                    <td><span class="{{ \App\Models\Content::BADGES[$ct->status] }}">{{ \App\Models\Content::STATUSES[$ct->status] }}</span></td>
                    <td class="text-right">@if (auth()->user()->hasRole('marketing'))<a href="{{ route('marketing.contents.edit', $ct) }}" class="btn-secondary btn-sm">Ubah</a>@endif</td></tr>
            @empty <tr><td class="text-slate-500">Tidak ada.</td></tr> @endforelse
        </table>
    </div>
</div>
@endsection
