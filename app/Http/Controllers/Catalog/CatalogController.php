<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\CatalogProduct;
use App\Services\CatalogCart;
use App\Services\OnlineBookingService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Katalog publik: daftar & detail produk, dengan stok sesuai periode di keranjang. */
class CatalogController extends Controller
{
    public function __construct(private CatalogCart $cart, private OnlineBookingService $bookings) {}

    public function index(Request $request): View
    {
        $all = CatalogProduct::where('is_published', true)->with('rentableUnits')->orderBy('sort')->orderBy('name')->get();
        $products = $all
            ->when($request->filled('kategori'), fn ($c) => $c->where('category', $request->kategori))
            ->when($request->filled('q'), fn ($c) => $c->filter(fn ($p) => str_contains(mb_strtolower($p->name.' '.$p->category), mb_strtolower($request->q))))
            ->values();
        $period = $this->cart->period();

        return view('catalog.index', [
            'products' => $products, 'period' => $period, 'cart' => $this->cart->get(),
            'categories' => $all->pluck('category')->filter()->unique()->sort()->values(),
            'free' => $period ? $this->bookings->availability($products, $period['from'], $period['to']) : null,
        ]);
    }

    public function show(CatalogProduct $product): View
    {
        abort_unless($product->is_published, 404);
        $product->load('rentableUnits');
        $period = $this->cart->period();

        return view('catalog.show', [
            'product' => $product, 'period' => $period, 'cart' => $this->cart->get(),
            'available' => $period ? $this->bookings->availability(collect([$product]), $period['from'], $period['to'])[$product->id]->count() : null,
        ]);
    }
}
