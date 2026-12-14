{{-- Tombol WA + "sudah dihubungi" (mencatat interaksi). Param: $c (customer), $purpose, $template --}}
<div class="flex items-center gap-1.5 justify-end whitespace-nowrap">
    @if ($c->phone)<a href="{{ $c->waLink($template ?? $purpose) }}" target="_blank" class="btn-secondary btn-sm">Kirim WA</a>@endif
    <form method="POST" action="{{ route('customers.interactions.store', $c) }}">
        @csrf
        <input type="hidden" name="channel" value="whatsapp"><input type="hidden" name="purpose" value="{{ $purpose }}">
        @isset($reminderId)<input type="hidden" name="reminder_id" value="{{ $reminderId }}">@endisset
        <button class="btn-primary btn-sm">Sudah dihubungi</button>
    </form>
</div>
