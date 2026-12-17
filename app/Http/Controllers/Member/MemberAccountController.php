<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\PaymentProof;
use App\Models\Rental;
use App\Services\OnlineBookingService;
use App\Services\RentalPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Halaman "Akun saya": daftar booking, detail & invoice, unggah bukti transfer, batalkan. */
class MemberAccountController extends Controller
{
    public function __construct(private OnlineBookingService $bookings) {}

    public function index(Request $request): View
    {
        $this->bookings->expireUnpaid();
        $customer = $request->user('customer');

        return view('member.account', [
            'customer' => $customer,
            'rentals' => $customer->rentals()->withCount('items')->orderByDesc('pickup_at')->paginate(20),
        ]);
    }

    public function show(Request $request, Rental $rental, RentalPolicy $policy): View
    {
        $this->owned($request, $rental);
        $this->bookings->expireUnpaid();
        $rental->refresh()->load(['items.unit.catalogProduct', 'paymentProofs' => fn ($q) => $q->latest()]);
        $pending = (float) $rental->paymentProofs->where('status', 'menunggu')->sum('amount');

        return view('member.booking', [
            'rental' => $rental, 'pending' => $pending, 'open' => max(0, $rental->balance() - $pending),
            'minimumDp' => (float) $rental->paid <= 0 && $pending <= 0 ? $this->bookings->minimumDp($rental) : null,
            'bankInfo' => $policy->bankInfo(), 'whatsapp' => $policy->whatsapp(),
        ]);
    }

    public function uploadProof(Request $request, Rental $rental): RedirectResponse
    {
        $this->owned($request, $rental);
        $v = $request->validate([
            'amount' => 'required|numeric|min:1', 'sender_name' => 'nullable|string|max:255',
            'file' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
        ], [], ['file' => 'bukti transfer', 'amount' => 'nominal']);
        $this->bookings->submitProof($rental, $request->user('customer'), $request->file('file'), (float) $v['amount'], $v['sender_name'] ?? null);

        return back()->with('success', 'Bukti transfer terkirim. Admin akan memverifikasi, jadwal Anda tetap ditahan selama menunggu.');
    }

    public function proofFile(Request $request, PaymentProof $proof): StreamedResponse
    {
        abort_unless($proof->customer_id === $request->user('customer')->id, 404);

        return $this->bookings->proofFile($proof);
    }

    public function cancel(Request $request, Rental $rental): RedirectResponse
    {
        $this->owned($request, $rental);
        $this->bookings->cancelByCustomer($rental);

        return back()->with('success', 'Booking dibatalkan.');
    }

    /** Member hanya boleh melihat booking miliknya sendiri. */
    private function owned(Request $request, Rental $rental): void
    {
        abort_unless($rental->customer_id === $request->user('customer')->id, 404);
    }
}
