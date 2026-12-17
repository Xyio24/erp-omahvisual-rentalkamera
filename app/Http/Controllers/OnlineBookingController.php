<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Customer;
use App\Models\PaymentProof;
use App\Models\Rental;
use App\Services\OnlineBookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** CS/Kasir: verifikasi bukti transfer & pantau booking online. */
class OnlineBookingController extends Controller
{
    public function __construct(private OnlineBookingService $bookings) {}

    public function index(): View
    {
        $this->bookings->expireUnpaid();

        return view('online-bookings.index', [
            'title' => 'Booking Online',
            'proofs' => PaymentProof::with(['rental:id,number,total,paid,pickup_at', 'customer:id,name,phone'])->where('status', 'menunggu')->oldest()->get(),
            'awaiting' => Rental::with('customer:id,name,phone')->where('source', 'online')->where('status', 'booking')->where('paid', '<=', 0)
                ->whereDoesntHave('paymentProofs', fn ($q) => $q->where('status', 'menunggu'))->orderBy('payment_due_at')->get(),
            'recent' => Rental::with('customer:id,name')->where('source', 'online')->latest()->limit(30)->get(),
            'reviewed' => PaymentProof::with(['rental:id,number', 'reviewer:id,name'])->where('status', '!=', 'menunggu')->latest('reviewed_at')->limit(20)->get(),
            'cashAccounts' => Account::cash()->get(),
        ]);
    }

    public function approve(Request $request, PaymentProof $proof): RedirectResponse
    {
        $v = $request->validate(['account_id' => 'required|exists:accounts,id', 'amount' => 'required|numeric|min:1'], [], ['account_id' => 'rekening penerima']);
        $this->bookings->approveProof($proof, (int) $v['account_id'], (float) $v['amount'], $request->user());

        return back()->with('success', "Pembayaran {$proof->rental->number} diterima & dijurnal.");
    }

    public function reject(Request $request, PaymentProof $proof): RedirectResponse
    {
        $v = $request->validate(['reject_reason' => 'required|string|max:255'], [], ['reject_reason' => 'alasan']);
        $this->bookings->rejectProof($proof, $v['reject_reason'], $request->user());

        return back()->with('success', 'Bukti ditolak. Member bisa mengunggah ulang.');
    }

    public function proofFile(PaymentProof $proof): StreamedResponse
    {
        return $this->bookings->proofFile($proof);
    }

    /** Link aktivasi akun (berlaku 3 hari) untuk pelanggan lama / lupa password, dikirim admin lewat WhatsApp. */
    public function activationLink(Customer $customer): RedirectResponse
    {
        $link = URL::temporarySignedRoute('member.activate', now()->addDays(3), ['customer' => $customer->id]);

        return back()->with('activation_link', $link);
    }
}
