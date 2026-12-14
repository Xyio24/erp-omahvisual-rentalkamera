@php
    $cls = match ($r->status) { 'booking' => 'badge-blue', 'disewa' => 'badge-amber', 'selesai' => $r->balance() > 0 ? 'badge-red' : 'badge-green', default => 'badge-gray' };
@endphp
<span class="{{ $cls }}">{{ $r->status_label }}</span>
@if ($r->has_issue)<span class="badge-red">Bermasalah</span>@endif
