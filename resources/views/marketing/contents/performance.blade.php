@extends('layouts.app')
@section('actions')<a href="{{ route('marketing.contents.index') }}" class="btn-secondary">Kalender</a>@endsection
@section('content')
@include('partials.period-filter')
<div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
    <div class="card card-body"><div class="text-xs text-slate-500">Konten terbit</div><div class="text-xl font-semibold">{{ $contents->count() }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Total reach</div><div class="text-xl font-semibold">{{ number_format($contents->sum('reach'), 0, ',', '.') }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Total views</div><div class="text-xl font-semibold">{{ number_format($contents->sum('views'), 0, ',', '.') }}</div></div>
    @php $eng = $contents->sum(fn ($c) => $c->engagements()); $reach = $contents->sum('reach'); @endphp
    <div class="card card-body"><div class="text-xs text-slate-500">Engagement rate rata-rata</div><div class="text-xl font-semibold">{{ $reach ? number_format($eng / $reach * 100, 2, ',', '.').'%' : '-' }}</div></div>
    <div class="card card-body"><div class="text-xs text-slate-500">Lead / DM</div><div class="text-xl font-semibold">{{ number_format($contents->sum('leads'), 0, ',', '.') }}</div></div>
</div>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    @foreach (['Per platform' => $byPlatform, 'Per pilar konten' => $byPillar, 'Per format' => $byFormat] as $label => $rows)
    <div class="card overflow-x-auto">
        <div class="card-body pb-0"><div class="card-title">{{ $label }}</div></div>
        <table class="table">
            <thead><tr><th></th><th class="num">Jml</th><th class="num">Reach</th><th class="num">ER</th><th class="num">Lead</th></tr></thead>
            @forelse ($rows as $r)
                <tr><td>{{ $r['label'] }}</td><td class="num">{{ $r['count'] }}</td><td class="num">{{ number_format($r['reach'], 0, ',', '.') }}</td>
                    <td class="num">{{ $r['er'] !== null ? number_format($r['er'], 1, ',', '.').'%' : '-' }}</td><td class="num">{{ $r['leads'] }}</td></tr>
            @empty <tr><td colspan="5" class="text-slate-500">-</td></tr> @endforelse
        </table>
    </div>
    @endforeach
</div>
<div class="card overflow-x-auto">
    <div class="card-body pb-0"><div class="card-title">Semua konten terbit</div></div>
    <table class="table">
        <thead><tr><th>Terbit</th><th>Judul</th><th>Platform</th><th>Pilar</th><th class="num">Reach</th><th class="num">Views</th><th class="num">Interaksi</th><th class="num">ER</th><th class="num">Lead</th></tr></thead>
        @forelse ($contents as $c)
            <tr><td class="whitespace-nowrap">{{ tgl($c->published_at, 'd/m/Y') }}</td>
                <td><a href="{{ route('marketing.contents.edit', $c) }}" class="text-brand-600">{{ $c->title }}</a></td>
                <td class="text-xs">{{ \App\Models\Content::PLATFORMS[$c->platform] }} · {{ \App\Models\Content::FORMATS[$c->format] }}</td>
                <td class="text-xs">{{ \App\Models\Content::PILLARS[$c->pillar] ?? '-' }}</td>
                <td class="num">{{ number_format($c->reach, 0, ',', '.') }}</td><td class="num">{{ number_format($c->views, 0, ',', '.') }}</td>
                <td class="num">{{ number_format($c->engagements(), 0, ',', '.') }}</td>
                <td class="num">{{ $c->engagementRate() !== null ? number_format($c->engagementRate(), 1, ',', '.').'%' : '-' }}</td>
                <td class="num">{{ $c->leads }}</td></tr>
        @empty <tr><td colspan="9" class="text-slate-500">Belum ada konten terbit pada periode ini.</td></tr> @endforelse
    </table>
</div>
@endsection
