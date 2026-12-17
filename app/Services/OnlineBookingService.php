<?php

namespace App\Services;

use App\Models\CatalogProduct;
use App\Models\Customer;
use App\Models\PaymentProof;
use App\Models\Rental;
use App\Models\RentalItem;
use App\Models\RentalUnit;
use App\Models\UnitBlock;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Booking dari katalog publik: hitung periode & ketersediaan, buat booking (jadwal langsung ditahan),
 * bukti transfer & verifikasinya, serta pembatalan otomatis bila lewat batas bayar.
 */
class OnlineBookingService
{
    /** Durasi yang bisa dipilih member. Kunci "Nd" = N hari (tarif 24 jam × N). */
    public const MAX_DAYS = 30;

    public function __construct(private RentalService $rentals, private RentalPolicy $policy) {}

    /** @return array<string, string> */
    public static function durations(): array
    {
        $options = ['6h' => '6 jam', '12h' => '12 jam'];
        foreach (range(1, self::MAX_DAYS) as $day) {
            $options[$day.'d'] = $day.' hari';
        }

        return $options;
    }

    /**
     * Periode sewa dari jam mulai + durasi.
     *
     * @return array{from: Carbon, to: Carbon, rate_type: string, quantity: int, duration: string, label: string}
     */
    public function period(string $start, string $duration): array
    {
        if (! array_key_exists($duration, self::durations())) {
            throw ValidationException::withMessages(['duration' => 'Durasi sewa tidak valid.']);
        }
        try {
            $from = Carbon::parse($start)->seconds(0);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['start' => 'Tanggal & jam mulai tidak valid.']);
        }
        [$rateType, $quantity, $hours] = match ($duration) {
            '6h' => ['6h', 1, 6],
            '12h' => ['12h', 1, 12],
            default => ['24h', (int) $duration, 24 * (int) $duration],
        };

        return [
            'from' => $from, 'to' => $from->copy()->addHours($hours), 'rate_type' => $rateType, 'quantity' => $quantity,
            'duration' => $duration, 'label' => self::durations()[$duration],
        ];
    }

    /**
     * Unit kosong per produk pada rentang waktu. Booking online yang lewat batas bayar dilepas dulu.
     *
     * @param  Collection<int, CatalogProduct>  $products
     * @return array<int, Collection<int, RentalUnit>> kunci = catalog_product_id
     */
    public function availability(Collection $products, Carbon $from, Carbon $to): array
    {
        $this->expireUnpaid();
        $units = RentalUnit::whereIn('catalog_product_id', $products->pluck('id'))
            ->where('is_active', true)->whereNotIn('status', ['rusak', 'hilang'])
            ->whereDoesntHave('repairs', fn ($q) => $q->where('status', 'proses'))
            ->orderBy('price_24h')->orderBy('id')->get();
        $ids = $units->pluck('id');

        $busy = RentalItem::whereIn('rental_unit_id', $ids)->whereHas('rental', fn ($q) => $q
            ->where(fn ($w) => $w
                ->where(fn ($b) => $b->whereIn('status', ['booking', 'disewa'])->where('pickup_at', '<', $to)->where('due_at', '>', $from))
                // Alat yang terlambat kembali belum pasti tersedia: anggap terpakai.
                ->orWhere(fn ($late) => $late->where('status', 'disewa')->where('due_at', '<', now()))))
            ->pluck('rental_unit_id');
        $blocked = UnitBlock::whereIn('rental_unit_id', $ids)->overlapping($from, $to)->pluck('rental_unit_id');
        $taken = $busy->merge($blocked)->unique()->flip();

        $free = $units->reject(fn (RentalUnit $u) => $taken->has($u->id))->groupBy('catalog_product_id');

        return $products->mapWithKeys(fn (CatalogProduct $p) => [$p->id => $free->get($p->id, collect())->values()])->all();
    }

    /**
     * Buat booking dari keranjang. Jadwal langsung ditahan sampai batas bayar.
     *
     * @param  array<int, int>  $items  catalog_product_id => jumlah unit
     */
    public function checkout(Customer $customer, string $start, string $duration, array $items, ?string $notes = null): Rental
    {
        if (! $this->policy->onlineEnabled()) {
            throw ValidationException::withMessages(['cart' => 'Booking online sedang ditutup. Silakan hubungi admin.']);
        }
        if ($customer->is_blacklisted) {
            throw ValidationException::withMessages(['cart' => 'Akun Anda tidak bisa melakukan booking online. Silakan hubungi admin.']);
        }
        $items = array_filter(array_map('intval', $items), fn ($qty) => $qty > 0);
        if (! $items) {
            throw ValidationException::withMessages(['cart' => 'Keranjang masih kosong.']);
        }
        $period = $this->period($start, $duration);
        $earliest = now()->addHours($this->policy->onlineMinLeadHours());
        if ($period['from']->lt($earliest)) {
            throw ValidationException::withMessages(['start' => 'Jam ambil paling cepat '.$earliest->format('d/m/Y H:i').'.']);
        }

        return Cache::lock('online-checkout', 15)->block(10, function () use ($customer, $period, $items, $notes) {
            $products = CatalogProduct::where('is_published', true)->whereIn('id', array_keys($items))->get()->keyBy('id');
            $free = $this->availability($products, $period['from'], $period['to']);
            $lines = [];
            foreach ($items as $productId => $qty) {
                $product = $products->get($productId);
                if (! $product) {
                    throw ValidationException::withMessages(['cart' => 'Ada produk yang sudah tidak tersedia di katalog.']);
                }
                if ($free[$productId]->count() < $qty) {
                    throw ValidationException::withMessages(['cart' => "{$product->name}: tersisa {$free[$productId]->count()} unit untuk jadwal ini."]);
                }
                foreach ($free[$productId]->take($qty) as $unit) {
                    $lines[] = ['rental_unit_id' => $unit->id, 'rate_type' => $period['rate_type'], 'quantity' => $period['quantity']];
                }
            }
            $dueAt = now()->addHours($this->policy->onlinePaymentHours());

            return $this->rentals->save([
                'customer_id' => $customer->id, 'pickup_at' => $period['from'], 'due_at' => $period['to'], 'discount' => 0,
                'guarantee' => $this->policy->defaultGuarantee(), 'notes' => trim('Booking online. '.($notes ?? '')),
                'source' => 'online', 'payment_due_at' => $dueAt->min($period['from']),
            ], $lines);
        });
    }

    /** Nominal transfer pertama minimal (dibulatkan ke atas ke ribuan, maksimal total). */
    public function minimumDp(Rental $rental): float
    {
        $min = ceil((float) $rental->total * $this->policy->onlineMinDpPercent() / 100 / 1000) * 1000;

        return (float) min($min, (float) $rental->total);
    }

    public function submitProof(Rental $rental, Customer $customer, UploadedFile $file, float $amount, ?string $senderName): PaymentProof
    {
        if ($rental->customer_id !== $customer->id) {
            abort(404);
        }
        if ($rental->status === 'batal') {
            throw ValidationException::withMessages(['file' => 'Booking ini sudah dibatalkan.']);
        }
        $pending = (float) $rental->paymentProofs()->where('status', 'menunggu')->sum('amount');
        $open = $rental->balance() - $pending;
        if ($open <= 0) {
            throw ValidationException::withMessages(['amount' => 'Tagihan sudah lunas atau menunggu verifikasi.']);
        }
        if ($amount > $open) {
            throw ValidationException::withMessages(['amount' => 'Nominal melebihi sisa tagihan ('.rupiah($open).').']);
        }
        if ((float) $rental->paid <= 0 && $pending <= 0 && $amount < $this->minimumDp($rental)) {
            throw ValidationException::withMessages(['amount' => 'Transfer pertama minimal '.rupiah($this->minimumDp($rental)).'.']);
        }

        return $rental->paymentProofs()->create([
            'customer_id' => $customer->id, 'amount' => $amount, 'sender_name' => $senderName,
            'file_path' => $file->store('payment-proofs/'.$rental->id, 'local'),
        ]);
    }

    /** Terima bukti: pembayaran dicatat & dijurnal lewat alur kasir biasa. */
    public function approveProof(PaymentProof $proof, int $accountId, float $amount, User $reviewer): PaymentProof
    {
        return DB::transaction(function () use ($proof, $accountId, $amount, $reviewer) {
            $proof = PaymentProof::lockForUpdate()->findOrFail($proof->id);
            if ($proof->status !== 'menunggu') {
                throw ValidationException::withMessages(['proof' => 'Bukti ini sudah diproses.']);
            }
            $payment = $this->rentals->addPayment($proof->rental, $amount, $accountId, now()->toDateTimeString(), "Transfer online (bukti #{$proof->id})");
            $proof->update([
                'status' => 'diterima', 'amount' => $amount, 'account_id' => $accountId, 'rental_payment_id' => $payment->id,
                'reviewed_by' => $reviewer->id, 'reviewed_at' => now(),
            ]);

            return $proof;
        });
    }

    /** Tolak bukti. Bila belum ada pembayaran sama sekali, batas bayar diperpanjang agar member bisa mengunggah ulang. */
    public function rejectProof(PaymentProof $proof, string $reason, User $reviewer): PaymentProof
    {
        if ($proof->status !== 'menunggu') {
            throw ValidationException::withMessages(['proof' => 'Bukti ini sudah diproses.']);
        }
        $proof->update(['status' => 'ditolak', 'reject_reason' => $reason, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);
        $rental = $proof->rental;
        if ($rental->status === 'booking' && (float) $rental->paid <= 0) {
            $extended = now()->addHours($this->policy->onlinePaymentHours())->min($rental->pickup_at);
            $rental->update(['payment_due_at' => $rental->payment_due_at?->max($extended) ?? $extended]);
        }

        return $proof;
    }

    /** Member membatalkan sendiri: hanya selama belum ada pembayaran & tidak ada bukti yang menunggu. */
    public function cancelByCustomer(Rental $rental): void
    {
        if ($rental->status !== 'booking' || (float) $rental->paid > 0 || $rental->paymentProofs()->where('status', 'menunggu')->exists()) {
            throw ValidationException::withMessages(['cancel' => 'Booking ini tidak bisa dibatalkan sendiri. Silakan hubungi admin.']);
        }
        $this->rentals->cancel($rental, 'forfeit', null, now()->toDateTimeString());
        $rental->update(['notes' => trim($rental->notes."\nDibatalkan member ".now()->format('d/m/Y H:i').'.')]);
    }

    /** Batalkan booking online yang lewat batas bayar, belum ada pembayaran & tidak ada bukti yang menunggu. */
    public function expireUnpaid(): int
    {
        $expired = Rental::where('source', 'online')->where('status', 'booking')->where('paid', '<=', 0)
            ->whereNotNull('payment_due_at')->where('payment_due_at', '<', now())
            ->whereDoesntHave('paymentProofs', fn ($q) => $q->where('status', 'menunggu'))
            ->get();
        foreach ($expired as $rental) {
            $this->rentals->cancel($rental, 'forfeit', null, now()->toDateTimeString());
            $rental->update(['notes' => trim($rental->notes."\nBatal otomatis: melewati batas pembayaran ".$rental->payment_due_at->format('d/m/Y H:i').'.')]);
        }

        return $expired->count();
    }

    public function proofFile(PaymentProof $proof): StreamedResponse
    {
        return Storage::disk('local')->response($proof->file_path);
    }
}
