<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Customer;
use App\Models\Journal;
use App\Models\Promo;
use App\Models\Rental;
use App\Models\RentalPayment;
use App\Models\RentalUnit;
use App\Services\CustomerAnalytics;
use App\Services\LoyaltyPointService;
use App\Services\RentalService;
use Illuminate\Http\Request;

class RentalController extends Controller
{
    /**
     * Jam ambil/kembali boleh sedikit di depan jam server (dibulatkan kasir, beda jam perangkat), tetapi tidak lebih.
     * Dengan begitu "kembali = sekarang" selalu bisa disimpan walau jam ambil sempat diisi sedikit ke depan.
     */
    private const FUTURE_TOLERANCE_MINUTES = 15;

    public function __construct(private RentalService $service) {}

    private function notInFuture(): string
    {
        return 'before_or_equal:'.now()->addMinutes(self::FUTURE_TOLERANCE_MINUTES)->format('Y-m-d H:i:s');
    }

    public function index(Request $request)
    {
        $rentals = Rental::with('customer')
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('number', 'like', "%$s%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%$s%")->orWhere('phone', 'like', "%$s%"))))
            ->when($request->status, fn ($q, $s) => $s === 'belum_lunas'
                ? $q->whereIn('status', ['disewa', 'selesai'])->whereColumn('paid', '<', 'total')
                : $q->where('status', $s))
            ->when($request->date, fn ($q, $d) => $q->whereDate('pickup_at', $d))
            ->orderByDesc('pickup_at')->paginate(30)->withQueryString();

        return view('rentals.index', ['title' => 'Invoice Sewa', 'rentals' => $rentals]);
    }

    public function create(Request $request)
    {
        $rental = new Rental([
            'pickup_at' => now()->setTime(now()->hour, 0), 'due_at' => now()->setTime(now()->hour, 0)->addDay(),
            'customer_id' => $request->customer_id,
        ]);

        return view('rentals.form', ['title' => 'Invoice Sewa Baru', 'rental' => $rental, 'items' => []]);
    }

    public function store(Request $request)
    {
        [$data, $items] = $this->validated($request);
        $rental = $this->service->save($data, $items);

        return redirect()->route('rentals.show', $rental)->with('success', "Invoice {$rental->number} dibuat.");
    }

    public function show(Rental $rental)
    {
        $rental->load(['customer', 'items.unit', 'payments.account', 'payments.user', 'user']);
        $journals = Journal::with('lines.account')->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('sourceable_type', $rental->getMorphClass())->where('sourceable_id', $rental->id))
            ->orWhereIn('id', $rental->payments->pluck('journal_id')->filter()))->orderBy('id')->get();

        return view('rentals.show', [
            'title' => 'Invoice '.$rental->number, 'rental' => $rental, 'journals' => $journals,
            'cashAccounts' => Account::cash()->get(),
            'late' => $rental->status === 'disewa' ? $this->service->lateFee($rental, now()) : null,
            'hourlyRate' => $this->service->hourlyLateRate($rental),
        ]);
    }

    public function edit(Rental $rental)
    {
        abort_if($rental->status !== 'booking', 403, 'Invoice hanya bisa diubah selama status Booking.');
        $rental->load('items.unit', 'customer');
        $items = $rental->items->map(fn ($i) => [
            'rental_unit_id' => $i->rental_unit_id, 'label' => $i->unit->label, 'rate_type' => $i->rate_type,
            'quantity' => (float) $i->quantity, 'unit_price' => (float) $i->unit_price, 'prices' => $this->prices($i->unit),
        ])->all();

        return view('rentals.form', ['title' => 'Ubah '.$rental->number, 'rental' => $rental, 'items' => $items]);
    }

    public function update(Request $request, Rental $rental)
    {
        [$data, $items] = $this->validated($request);
        $this->service->save($data, $items, $rental);

        return redirect()->route('rentals.show', $rental)->with('success', 'Invoice diperbarui.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'pickup_at' => 'required|date',
            'due_at' => 'required|date|after:pickup_at',
            'discount' => 'nullable|numeric|min:0',
            'promo_code' => 'nullable|string|max:30',
            'points_redeemed' => 'nullable|integer|min:0',
            'guarantee' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'ignore_conflict' => 'nullable|boolean',
            'items' => 'required|array|min:1',
            'items.*.rental_unit_id' => 'required|exists:rental_units,id',
            'items.*.rate_type' => 'required|in:24h,12h,6h,member',
            'items.*.quantity' => 'required|numeric|min:0.5',
            'items.*.unit_price' => 'nullable|numeric|min:0',
        ], [], ['customer_id' => 'customer', 'due_at' => 'waktu kembali', 'items' => 'alat']);
        $items = $data['items'];
        unset($data['items']);
        $data['discount'] = (float) ($data['discount'] ?? 0);

        return [$data, array_values($items)];
    }

    public function addPayment(Request $request, Rental $rental)
    {
        $v = $request->validate([
            'amount' => 'required|numeric', 'account_id' => 'required|exists:accounts,id',
            'paid_at' => 'required|date', 'notes' => 'nullable|string|max:255',
        ]);
        $this->service->addPayment($rental, (float) $v['amount'], (int) $v['account_id'], $v['paid_at'], $v['notes'] ?? null);

        return back()->with('success', 'Pembayaran dicatat & dijurnal.');
    }

    public function deletePayment(RentalPayment $payment)
    {
        $this->service->deletePayment($payment);

        return back()->with('success', 'Pembayaran dihapus beserta jurnalnya.');
    }

    public function pickup(Request $request, Rental $rental)
    {
        $v = $request->validate(
            ['picked_up_at' => ['bail', 'required', 'date', $this->notInFuture()]],
            ['picked_up_at.before_or_equal' => 'Waktu ambil tidak boleh lebih dari '.self::FUTURE_TOLERANCE_MINUTES.' menit setelah sekarang.'],
            ['picked_up_at' => 'waktu ambil'],
        );
        $this->service->pickup($rental, $v['picked_up_at']);

        return back()->with('success', 'Alat diambil. Pendapatan sewa diakui di jurnal.');
    }

    public function returnItems(Request $request, Rental $rental)
    {
        $returnedAt = ['bail', 'required', 'date', $this->notInFuture()];
        $messages = ['returned_at.before_or_equal' => 'Waktu kembali tidak boleh lebih dari '.self::FUTURE_TOLERANCE_MINUTES.' menit setelah sekarang.'];
        // Jam kembali tidak boleh sebelum jam ambil (dibandingkan per menit, sesuai isian form).
        // Data lama yang jam ambilnya terlanjur jauh di masa depan dikecualikan agar pengembalian tetap bisa dicatat.
        $picked = $rental->picked_up_at?->copy()->startOfMinute();
        if ($picked && $picked->lte(now()->addMinutes(self::FUTURE_TOLERANCE_MINUTES))) {
            $returnedAt[] = 'after_or_equal:'.$picked->format('Y-m-d H:i:s');
            $messages['returned_at.after_or_equal'] = 'Waktu kembali tidak boleh sebelum waktu ambil ('.$picked->format('d/m/Y H:i').').';
        }
        $v = $request->validate([
            'returned_at' => $returnedAt, 'late_fee' => 'nullable|numeric|min:0', 'damage_fee' => 'nullable|numeric|min:0',
            'conditions' => 'array', 'conditions.*' => 'in:normal,rusak,hilang', 'has_issue' => 'nullable|boolean',
        ], $messages, ['returned_at' => 'waktu kembali']);
        $this->service->returnItems($rental, $v['returned_at'], (float) ($v['late_fee'] ?? 0), (float) ($v['damage_fee'] ?? 0), $v['conditions'] ?? [], (bool) ($v['has_issue'] ?? false));

        return back()->with('success', 'Alat dikembalikan.');
    }

    public function cancel(Request $request, Rental $rental)
    {
        $v = $request->validate(['dp_action' => 'required|in:refund,forfeit', 'account_id' => 'required_if:dp_action,refund|nullable|exists:accounts,id']);
        $this->service->cancel($rental, $v['dp_action'], $v['account_id'] ?? null, now()->toDateTimeString());

        return back()->with('success', 'Booking dibatalkan.');
    }

    public function print(Rental $rental)
    {
        $rental->load(['customer', 'items.unit', 'payments.account', 'user']);

        return view('rentals.print', ['rental' => $rental]);
    }

    private function prices(RentalUnit $u): array
    {
        return ['24h' => $u->priceFor('24h'), '12h' => $u->priceFor('12h'), '6h' => $u->priceFor('6h'), 'member' => $u->priceFor('member')];
    }

    public function searchUnits(Request $request)
    {
        $s = $request->q;

        return RentalUnit::where('is_active', true)
            ->when($s, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('code', 'like', "%$s%")->orWhere('global_name', 'like', "%$s%")))
            ->orderBy('name')->limit(20)->get()
            ->map(fn ($u) => ['id' => $u->id, 'label' => $u->label, 'status' => $u->status, 'prices' => $this->prices($u)]);
    }

    public function searchCustomers(Request $request)
    {
        $s = $request->q;

        $customers = Customer::when($s, fn ($q) => $q->where('name', 'like', "%$s%")->orWhere('phone', 'like', "%$s%"))
            ->orderBy('name')->limit(15)->get(['id', 'name', 'phone', 'is_member', 'is_blacklisted']);
        $stats = app(CustomerAnalytics::class)->forIds($customers->pluck('id')->all());

        $points = app(LoyaltyPointService::class);

        return $customers->map(function ($c) use ($stats, $points) {
            $st = $stats[$c->id] ?? null;

            return $c->toArray() + [
                'rental_count' => (int) ($st?->rental_count ?? 0),
                'segment' => $st ? CustomerAnalytics::SEGMENTS[$st->segment_key]['label'] : null,
                'tier' => $st?->tier?->name,
                'tier_discount' => (float) ($st?->tier?->discount_percent ?? 0),
                'points' => $points->balance($c->id),
            ];
        });
    }

    /** Cek kode promo dari form invoice (live preview). */
    public function checkPromo(Request $request)
    {
        $promo = Promo::where('code', strtoupper(trim((string) $request->code)))->first();
        if (! $promo) {
            return response()->json(['ok' => false, 'message' => 'Kode promo tidak ditemukan.']);
        }
        $subtotal = (float) $request->subtotal;
        $reason = $promo->invalidReason($subtotal, $request->date ?: now(), $request->integer('rental') ?: null);

        return response()->json($reason ? ['ok' => false, 'message' => $reason] : [
            'ok' => true, 'discount' => $promo->discountFor($subtotal), 'message' => "{$promo->name} ({$promo->value_label})",
        ]);
    }
}
