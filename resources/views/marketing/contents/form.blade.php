@extends('layouts.app')
@section('content')
<form method="POST" action="{{ $content->exists ? route('marketing.contents.update', $content) : route('marketing.contents.store') }}" class="space-y-4 max-w-4xl">
    @csrf @if ($content->exists) @method('PUT') @endif
    <div class="card card-body grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="md:col-span-3"><label class="label">Judul / ide konten</label><input name="title" value="{{ old('title', $content->title) }}" class="input" required placeholder="mis. 5 setting Sony A6400 untuk foto wisuda"></div>
        <div><label class="label">Platform</label><select name="platform" class="input">@foreach (\App\Models\Content::PLATFORMS as $k => $v)<option value="{{ $k }}" @selected(old('platform', $content->platform) === $k)>{{ $v }}</option>@endforeach</select></div>
        <div><label class="label">Format</label><select name="format" class="input">@foreach (\App\Models\Content::FORMATS as $k => $v)<option value="{{ $k }}" @selected(old('format', $content->format) === $k)>{{ $v }}</option>@endforeach</select></div>
        <div><label class="label">Pilar konten</label><select name="pillar" class="input"><option value="">-</option>@foreach (\App\Models\Content::PILLARS as $k => $v)<option value="{{ $k }}" @selected(old('pillar', $content->pillar) === $k)>{{ $v }}</option>@endforeach</select></div>
        <div><label class="label">Jadwal tayang</label><input type="date" name="planned_at" value="{{ old('planned_at', $content->planned_at?->toDateString()) }}" class="input" required></div>
        <div><label class="label">Status</label><select name="status" class="input">@foreach (\App\Models\Content::STATUSES as $k => $v)<option value="{{ $k }}" @selected(old('status', $content->status) === $k)>{{ $v }}</option>@endforeach</select></div>
        <div><label class="label">Tanggal terbit</label><input type="date" name="published_at" value="{{ old('published_at', $content->published_at?->toDateString()) }}" class="input"></div>
        <div><label class="label">PIC</label><select name="pic_id" class="input"><option value="">-</option>@foreach ($users as $u)<option value="{{ $u->id }}" @selected(old('pic_id', $content->pic_id) == $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        <div class="md:col-span-2"><label class="label">Kampanye</label><select name="campaign_id" class="input"><option value="">-</option>@foreach ($campaigns as $c)<option value="{{ $c->id }}" @selected(old('campaign_id', $content->campaign_id) == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
        <div class="md:col-span-3"><label class="label">Brief / caption</label><textarea name="brief" rows="3" class="input">{{ old('brief', $content->brief) }}</textarea></div>
        <div class="md:col-span-3"><label class="label">Link postingan</label><input type="url" name="link" value="{{ old('link', $content->link) }}" class="input" placeholder="https://instagram.com/p/…"></div>
    </div>
    <div class="card card-body">
        <div class="card-title">Performa <span class="font-normal text-slate-500">(isi setelah terbit, dari insight platform)</span></div>
        <div class="grid grid-cols-3 md:grid-cols-7 gap-3">
            @foreach (['reach' => 'Reach', 'views' => 'Views', 'likes' => 'Likes', 'comments' => 'Komentar', 'shares' => 'Share', 'saves' => 'Save', 'leads' => 'Lead / DM'] as $f => $l)
                <div><label class="label">{{ $l }}</label><input type="number" min="0" name="{{ $f }}" value="{{ old($f, $content->$f ?: '') }}" class="input text-right"></div>
            @endforeach
        </div>
    </div>
    <div class="flex gap-2">
        <button class="btn-primary">Simpan</button>
        <a href="{{ route('marketing.contents.index', ['month' => ($content->planned_at ?? now())->format('Y-m')]) }}" class="btn-secondary">Batal</a>
        @if ($content->exists)<button form="del-content" class="btn-danger ml-auto">Hapus</button>@endif
    </div>
</form>
@if ($content->exists)
<form id="del-content" method="POST" action="{{ route('marketing.contents.destroy', $content) }}" onsubmit="return confirm('Hapus konten ini?')">@csrf @method('DELETE')</form>
@endif
@endsection
