@if (session('success'))
    <div class="no-print rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>
@endif
@if (session('info'))
    <div class="no-print rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800">{!! session('info') !!}</div>
@endif
@if ($errors->any())
    <div class="no-print rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
        <ul class="list-disc pl-5 space-y-0.5">
            @foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach
        </ul>
    </div>
@endif
