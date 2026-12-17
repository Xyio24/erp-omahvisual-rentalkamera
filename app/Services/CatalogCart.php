<?php

namespace App\Services;

use App\Models\CatalogProduct;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Keranjang katalog di session: satu periode sewa untuk semua alat + jumlah unit per produk.
 */
class CatalogCart
{
    private const KEY = 'catalog.cart';

    public function __construct(private OnlineBookingService $bookings) {}

    /** @return array{start: ?string, duration: ?string, items: array<int, int>} */
    public function get(): array
    {
        return session(self::KEY, []) + ['start' => null, 'duration' => null, 'items' => []];
    }

    public function setPeriod(string $start, string $duration): void
    {
        $this->bookings->period($start, $duration);
        session([self::KEY => ['start' => $start, 'duration' => $duration] + $this->get()]);
    }

    public function add(int $productId, int $qty): void
    {
        $cart = $this->get();
        $cart['items'][$productId] = min(20, max(1, $qty + ($cart['items'][$productId] ?? 0)));
        session([self::KEY => $cart]);
    }

    public function update(int $productId, int $qty): void
    {
        $cart = $this->get();
        if ($qty < 1) {
            unset($cart['items'][$productId]);
        } else {
            $cart['items'][$productId] = min(20, $qty);
        }
        session([self::KEY => $cart]);
    }

    public function clearItems(): void
    {
        session([self::KEY => ['items' => []] + $this->get()]);
    }

    public function count(): int
    {
        return array_sum($this->get()['items']);
    }

    /** @return array{from: Carbon, to: Carbon, rate_type: string, quantity: int, duration: string, label: string}|null */
    public function period(): ?array
    {
        $cart = $this->get();
        if (! $cart['start'] || ! $cart['duration']) {
            return null;
        }
        try {
            return $this->bookings->period($cart['start'], $cart['duration']);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Isi keranjang beserta ketersediaan & estimasi harga untuk periode terpilih.
     *
     * @return Collection<int, array{product: CatalogProduct, qty: int, available: ?int, subtotal: ?float}>
     */
    public function lines(): Collection
    {
        $items = $this->get()['items'];
        $products = CatalogProduct::where('is_published', true)->whereIn('id', array_keys($items))->with('rentableUnits')->get();
        $period = $this->period();
        $free = $period ? $this->bookings->availability($products, $period['from'], $period['to']) : [];

        return $products->map(function (CatalogProduct $product) use ($items, $period, $free) {
            $qty = $items[$product->id];
            $units = $free[$product->id] ?? null;
            $subtotal = $units && $units->count() >= $qty
                ? (float) $units->take($qty)->sum(fn ($u) => $u->priceFor($period['rate_type']) * $period['quantity'])
                : null;

            return ['product' => $product, 'qty' => $qty, 'available' => $units?->count(), 'subtotal' => $subtotal];
        })->values();
    }
}
