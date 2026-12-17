@extends('layouts.app')
@section('content')
<form method="POST" action="{{ route('rental-policy.update') }}" class="card card-body space-y-4 max-w-2xl">
    @csrf @method('PUT')
    @foreach ($fields as $key => $field)
        <div>
            <label class="label">{{ $field['label'] }}</label>
            @if ($field['type'] === 'checkbox')
                <input type="hidden" name="{{ $key }}" value="0">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="{{ $key }}" value="1" @checked(old($key, $values[$key]))> Aktif</label>
            @elseif ($field['type'] === 'textarea')
                <textarea name="{{ $key }}" rows="6" class="input">{{ old($key, $values[$key]) }}</textarea>
            @else
                <input type="{{ $field['type'] }}" name="{{ $key }}" value="{{ old($key, $values[$key]) }}" class="input" @if ($field['type'] === 'number') min="0" required @endif>
            @endif
            <p class="text-xs text-slate-500 mt-1">{{ $field['help'] }}</p>
        </div>
    @endforeach
    <div><button class="btn-primary">Simpan Kebijakan</button></div>
</form>
@endsection
