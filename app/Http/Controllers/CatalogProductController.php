<?php

namespace App\Http\Controllers;

use App\Models\CatalogProduct;
use App\Models\RentalUnit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Kelola produk katalog online: foto, deskripsi, kategori, dan unit yang termasuk. */
class CatalogProductController extends Controller
{
    public function index(): View
    {
        return view('catalog-products.index', [
            'title' => 'Katalog Online',
            'products' => CatalogProduct::withCount(['units', 'rentableUnits'])->orderBy('sort')->orderBy('name')->get(),
            'unassigned' => RentalUnit::where('is_active', true)->whereNull('catalog_product_id')->count(),
        ]);
    }

    public function create(): View
    {
        return view('catalog-products.form', $this->formData(new CatalogProduct(['is_published' => true]), 'Produk Katalog Baru'));
    }

    public function store(Request $request): RedirectResponse
    {
        $product = DB::transaction(fn () => $this->persist($request, new CatalogProduct));

        return redirect()->route('catalog-products.index')->with('success', "Produk {$product->name} disimpan.");
    }

    public function edit(CatalogProduct $catalogProduct): View
    {
        return view('catalog-products.form', $this->formData($catalogProduct, 'Ubah '.$catalogProduct->name));
    }

    public function update(Request $request, CatalogProduct $catalogProduct): RedirectResponse
    {
        DB::transaction(fn () => $this->persist($request, $catalogProduct));

        return redirect()->route('catalog-products.index')->with('success', 'Produk diperbarui.');
    }

    public function destroy(CatalogProduct $catalogProduct): RedirectResponse
    {
        if ($catalogProduct->photo_path) {
            Storage::disk('public')->delete($catalogProduct->photo_path);
        }
        $catalogProduct->delete();

        return redirect()->route('catalog-products.index')->with('success', 'Produk dihapus. Unit-unitnya tidak ikut terhapus.');
    }

    /** Buat produk otomatis dari "Nama Global" unit yang belum masuk katalog (belum dipublikasikan). */
    public function generate(): RedirectResponse
    {
        $created = 0;
        DB::transaction(function () use (&$created) {
            $groups = RentalUnit::where('is_active', true)->whereNull('catalog_product_id')->with('equipmentType')->get()
                ->groupBy(fn (RentalUnit $u) => trim($u->global_name ?: $u->name));
            foreach ($groups as $name => $units) {
                $product = CatalogProduct::where('name', $name)->first() ?? CatalogProduct::create([
                    'name' => $name, 'slug' => $this->uniqueSlug($name),
                    'category' => $units->first()->equipmentType?->name ?? Str::title(Str::lower((string) $units->first()->group_name)) ?: null,
                    'includes' => $units->first()->completeness, 'is_published' => false,
                ]);
                $created += $product->wasRecentlyCreated ? 1 : 0;
                RentalUnit::whereIn('id', $units->pluck('id'))->update(['catalog_product_id' => $product->id]);
            }
        });

        return back()->with('success', "{$created} produk dibuat dari data unit. Periksa foto & deskripsi lalu publikasikan.");
    }

    private function persist(Request $request, CatalogProduct $product): CatalogProduct
    {
        $v = $request->validate([
            'name' => 'required|string|max:255', 'category' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:3000', 'includes' => 'nullable|string|max:2000',
            'sort' => 'nullable|integer|min:0', 'photo' => 'nullable|image|max:4096',
            'unit_ids' => 'array', 'unit_ids.*' => 'exists:rental_units,id',
        ], [], ['photo' => 'foto']);
        $product->fill([
            'name' => $v['name'], 'category' => $v['category'] ?? null, 'description' => $v['description'] ?? null,
            'includes' => $v['includes'] ?? null, 'sort' => $v['sort'] ?? 0, 'is_published' => $request->boolean('is_published'),
        ]);
        $product->slug ??= $this->uniqueSlug($v['name']);
        if ($request->hasFile('photo')) {
            if ($product->photo_path) {
                Storage::disk('public')->delete($product->photo_path);
            }
            $product->photo_path = $request->file('photo')->store('catalog', 'public');
        }
        $product->save();
        $ids = $v['unit_ids'] ?? [];
        $product->units()->whereNotIn('id', $ids)->update(['catalog_product_id' => null]);
        RentalUnit::whereIn('id', $ids)->update(['catalog_product_id' => $product->id]);

        return $product;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'produk';
        $slug = $base;
        for ($i = 2; CatalogProduct::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /** @return array<string, mixed> */
    private function formData(CatalogProduct $product, string $title): array
    {
        return [
            'title' => $title, 'product' => $product,
            'units' => RentalUnit::where('is_active', true)
                ->where(fn ($q) => $q->whereNull('catalog_product_id')->when($product->exists, fn ($w) => $w->orWhere('catalog_product_id', $product->id)))
                ->orderBy('name')->get(['id', 'code', 'name', 'status', 'price_24h', 'catalog_product_id']),
            'categories' => CatalogProduct::whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
        ];
    }
}
