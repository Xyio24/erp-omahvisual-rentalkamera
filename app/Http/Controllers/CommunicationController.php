<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerInteraction;
use App\Models\Rental;
use App\Services\MessageTemplates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Kirim WhatsApp dari template (lewat wa.me, tanpa gateway berbayar) dan riwayat komunikasi customer. */
class CommunicationController extends Controller
{
    public function __construct(private MessageTemplates $templates) {}

    public function index(Request $request): View
    {
        $interactions = CustomerInteraction::with(['customer:id,name', 'rental:id,number', 'user:id,name'])
            ->when($request->query('tujuan'), fn ($q, $purpose) => $q->where('purpose', $purpose))
            ->when($request->query('saluran'), fn ($q, $channel) => $q->where('channel', $channel))
            ->when($request->query('cari'), fn ($q, $term) => $q->whereHas('customer', fn ($c) => $c->where('name', 'like', "%$term%")))
            ->latest('interacted_at')->paginate(50)->withQueryString();

        return view('communications.index', ['title' => 'Riwayat Komunikasi', 'interactions' => $interactions]);
    }

    /** Catat pesan ke riwayat, lalu buka WhatsApp dengan teks template yang sudah terisi. */
    public function sendWhatsapp(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'customer_id' => 'required|exists:customers,id', 'rental_id' => 'nullable|exists:rentals,id',
            'template' => ['required', Rule::in(array_keys(MessageTemplates::TEMPLATES))],
        ]);
        $customer = Customer::findOrFail($v['customer_id']);
        $rental = isset($v['rental_id']) ? Rental::where('customer_id', $customer->id)->findOrFail($v['rental_id']) : null;
        $text = $this->templates->render($v['template'], $customer, $rental);
        $link = wa_link($customer->phone, $text);
        if (! $link) {
            return back()->withErrors(['phone' => "{$customer->name} belum punya nomor WhatsApp."]);
        }
        $customer->interactions()->create([
            'rental_id' => $rental?->id, 'user_id' => $request->user()->id, 'channel' => 'whatsapp',
            'purpose' => MessageTemplates::TEMPLATES[$v['template']]['purpose'],
            'note' => MessageTemplates::TEMPLATES[$v['template']]['label'].': '.$text, 'interacted_at' => now(),
        ]);

        return redirect()->away($link);
    }

    public function editTemplates(): View
    {
        return view('communications.templates', ['title' => 'Template Pesan WhatsApp', 'values' => $this->templates->all()]);
    }

    public function updateTemplates(Request $request): RedirectResponse
    {
        $this->templates->save($request->validate(array_fill_keys(array_keys(MessageTemplates::TEMPLATES), 'required|string|max:2000')));

        return back()->with('success', 'Template pesan disimpan.');
    }
}
