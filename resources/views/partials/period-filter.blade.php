{{-- Filter tanggal dari - sampai --}}
<form method="GET" class="no-print card card-body flex flex-wrap items-end gap-3">
    {{ $slot ?? '' }}
    <div><label class="label">Dari</label><input type="date" name="from" value="{{ $from }}" class="input"></div>
    <div><label class="label">Sampai</label><input type="date" name="to" value="{{ $to }}" class="input"></div>
    @isset($extra){!! $extra !!}@endisset
    <button class="btn-primary">Tampilkan</button>
    <button type="button" onclick="window.print()" class="btn-secondary">Cetak</button>
</form>
