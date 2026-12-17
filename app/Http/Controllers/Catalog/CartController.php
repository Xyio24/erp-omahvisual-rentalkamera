<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\CatalogProduct;
use App\Services\CatalogCart;
use App\Services\OnlineBookingService;
use App\Services\RentalPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Keranjang sewa & checkout booking online. */
class CartController extends Controller
{
    public function __construct(private CatalogCart $cart) {}

    public function show(RentalPolicy $policy): View
    {
        $lines = $this->cart->lines();

        return view('catalog.cart', [
            'lines' => $lines, 'period' => $this->cart->period(), 'cart' => $this->cart->get(),
            'total' => $lines->every(fn ($l) => $l['subtotal'] !== null) ? $lines->sum('subtotal') : null,
            'policy' => $policy, 'terms' => $policy->terms(),
        ]);
    }

    public function period(Request $request): RedirectResponse
    {
        $v = $request->validate(['start' => 'required|date|after:now', 'duration' => 'required|string'], [], ['start' => 'jam mulai', 'duration' => 'durasi']);
        $this->cart->setPeriod($v['start'], $v['duration']);

        return back()->with('success', 'Jadwal sewa disimpan. Stok yang tampil sekarang sesuai jadwal ini.');
    }

    public function add(Request $request, CatalogProduct $product): RedirectResponse
    {
        abort_unless($product->is_published, 404);
        $v = $request->validate(['qty' => 'nullable|integer|min:1|max:20']);
        $this->cart->add($product->id, (int) ($v['qty'] ?? 1));

        return back()->with('success', "{$product->name} masuk keranjang.");
    }

    public function update(Request $request, CatalogProduct $product): RedirectResponse
    {
        $v = $request->validate(['qty' => 'required|integer|min:0|max:20']);
        $this->cart->update($product->id, (int) $v['qty']);

        return back();
    }

    public function checkout(Request $request, OnlineBookingService $bookings): RedirectResponse
    {
        $v = $request->validate(['notes' => 'nullable|string|max:500', 'agree' => 'accepted'], [], ['agree' => 'persetujuan syarat & ketentuan']);
        $cart = $this->cart->get();
        if (! $cart['start'] || ! $cart['duration']) {
            return back()->withErrors(['start' => 'Pilih jadwal sewa terlebih dahulu.']);
        }
        $rental = $bookings->checkout($request->user('customer'), $cart['start'], $cart['duration'], $cart['items'], $v['notes'] ?? null);
        $this->cart->clearItems();

        return redirect()->route('member.bookings.show', $rental)->with('success', "Booking {$rental->number} dibuat. Selesaikan pembayaran sebelum {$rental->payment_due_at->format('d/m/Y H:i')} agar jadwal tidak dilepas.");
    }
}
