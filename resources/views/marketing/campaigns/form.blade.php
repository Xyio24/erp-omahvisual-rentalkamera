@extends('layouts.app')
@section('content')
<form method="POST" action="{{ $campaign->exists ? route('marketing.campaigns.update', $campaign) : route('marketing.campaigns.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-2 gap-4 max-w-3xl">
    @csrf @if ($campaign->exists) @method('PUT') @endif
    <div class="md:col-span-2"><label class="label">Nama kampanye</label><input name="name" value="{{ old('name', $campaign->name) }}" class="input" required placeholder="mis. IG Ads Wisuda Desember"></div>
    <div><label class="label">Channel</label><select name="channel" class="input" required>@foreach (\App\Models\Campaign::CHANNELS as $k => $v)<option value="{{ $k }}" @selected(old('channel', $campaign->channel) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Status</label><select name="status" class="input">@foreach (\App\Models\Campaign::STATUSES as $k => $v)<option value="{{ $k }}" @selected(old('status', $campaign->status) === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Mulai</label><input type="date" name="start_date" value="{{ old('start_date', $campaign->start_date?->toDateString()) }}" class="input" required></div>
    <div><label class="label">Selesai</label><input type="date" name="end_date" value="{{ old('end_date', $campaign->end_date?->toDateString()) }}" class="input"></div>
    <div><label class="label">Budget</label><input type="number" name="budget" min="0" value="{{ old('budget', (float) $campaign->budget ?: '') }}" class="input text-right"></div>
    <div><label class="label">Tujuan</label><input name="objective" value="{{ old('objective', $campaign->objective) }}" class="input" placeholder="mis. customer baru mahasiswa"></div>
    <div class="md:col-span-2"><label class="label">Catatan</label><textarea name="notes" rows="3" class="input">{{ old('notes', $campaign->notes) }}</textarea></div>
    <div class="flex gap-2"><button class="btn-primary">Simpan</button><a href="{{ route('marketing.campaigns.index') }}" class="btn-secondary">Batal</a></div>
</form>
@endsection
