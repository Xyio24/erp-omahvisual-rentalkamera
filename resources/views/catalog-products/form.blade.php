@extends('layouts.app')
@section('content')
<form method="POST" enctype="multipart/form-data" action="{{ $product->exists ? route('catalog-products.update', $product) : route('catalog-products.store') }}" class="card card-body grid grid-cols-1 md:grid-cols-2 gap-4">
    @csrf @if ($product->exists) @method('PUT') @endif
    <div><label class="label">Nama produk</label><input name="name" value="{{ old('name', $product->name) }}" class="input" required></div>
    <div><label class="label">Kategori</label><input name="category" list="categories" value="{{ old('category', $product->category) }}" class="input" placeholder="Camera Mirrorless, Lensa, …"><datalist id="categories">@foreach ($categories as $c)<option value="{{ $c }}">@endforeach</datalist></div>
    <div class="md:col-span-2"><label class="label">Deskripsi</label><textarea name="description" rows="3" class="input">{{ old('description', $product->description) }}</textarea></div>
    <div class="md:col-span-2"><label class="label">Kelengkapan yang didapat penyewa</label><textarea name="includes" rows="2" class="input">{{ old('includes', $product->includes) }}</textarea></div>
    <div>
        <label class="label">Foto (maks. 4 MB)</label>
        @if ($product->photoUrl())<img src="{{ $product->photoUrl() }}" alt="" class="h-24 rounded mb-2">@endif
        <input type="file" name="photo" accept="image/*" class="input">
    </div>
    <div><label class="label">Urutan tampil</label><input type="number" name="sort" min="0" value="{{ old('sort', $product->sort) }}" class="input"></div>
    <div class="md:col-span-2">
        <label class="label">Unit yang termasuk (stok = unit yang kosong di jadwal penyewa)</label>
        @php $selected = collect(old('unit_ids', $product->exists ? $product->units()->pluck('id')->all() : []))->map(fn ($id) => (int) $id)->all(); @endphp
        <select name="unit_ids[]" multiple size="10" class="input">
            @foreach ($units as $u)<option value="{{ $u->id }}" @selected(in_array($u->id, $selected, true))>{{ $u->label }} · {{ num($u->price_24h) }} · {{ \App\Models\RentalUnit::STATUSES[$u->status] }}</option>@endforeach
        </select>
        <p class="text-xs text-slate-500 mt-1">Tahan Ctrl/Cmd untuk memilih beberapa. Harga sewa diambil dari data unit.</p>
    </div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_published" value="1" @checked(old('is_published', $product->is_published))> Tayang di katalog publik</label>
    <div class="md:col-span-2 flex gap-2">
        <button class="btn-primary">Simpan</button>
    </div>
</form>
@if ($product->exists)
    <form method="POST" action="{{ route('catalog-products.destroy', $product) }}" onsubmit="return confirm('Hapus produk ini? Unit-unitnya tidak ikut terhapus.')">@csrf @method('DELETE')<button class="text-sm text-rose-600">Hapus produk</button></form>
@endif
@endsection
