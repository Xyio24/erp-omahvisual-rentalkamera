{{-- Kirim WA dari template: dicatat ke Riwayat Komunikasi lalu WhatsApp terbuka di tab baru. Param: $customer, $rental (opsional), $template (bawaan) --}}
<form method="POST" action="{{ route('communications.whatsapp') }}" target="_blank" class="flex gap-1 items-center">
    @csrf
    <input type="hidden" name="customer_id" value="{{ $customer->id }}">
    @if (! empty($rental))<input type="hidden" name="rental_id" value="{{ $rental->id }}">@endif
    <select name="template" class="input py-1 text-xs w-auto">
        @foreach (\App\Services\MessageTemplates::TEMPLATES as $key => $t)
            @if (! empty($rental) || ! str_contains($t['default'], '{nomor}'))
                <option value="{{ $key }}" @selected(($template ?? '') === $key)>{{ $t['label'] }}</option>
            @endif
        @endforeach
    </select>
    <button class="btn-secondary btn-sm whitespace-nowrap" @disabled(! $customer->phone) title="{{ $customer->phone ? 'Buka WhatsApp' : 'Customer belum punya nomor' }}">WA</button>
</form>
