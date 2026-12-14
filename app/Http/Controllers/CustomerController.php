<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\CustomerAnalytics;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $customers = Customer::withCount('rentals')
            ->when($request->q, fn ($q, $s) => $q->where('name', 'like', "%$s%")->orWhere('phone', 'like', "%$s%")->orWhere('instagram', 'like', "%$s%"))
            ->orderBy('name')->paginate(30)->withQueryString();

        return view('customers.index', ['title' => 'Customer', 'customers' => $customers]);
    }

    public function create()
    {
        return view('customers.form', ['title' => 'Customer Baru', 'customer' => new Customer, 'campaigns' => $this->campaigns()]);
    }

    public function store(Request $request)
    {
        $customer = Customer::create($this->validated($request));

        return redirect()->route('customers.show', $customer)->with('success', 'Customer disimpan.');
    }

    public function show(Customer $customer)
    {
        $rentals = $customer->rentals()->with('promo')->orderByDesc('pickup_at')->paginate(20);

        return view('customers.show', [
            'title' => $customer->name, 'customer' => $customer->load('campaign'), 'rentals' => $rentals,
            'stats' => app(CustomerAnalytics::class)->forCustomer($customer),
            'interactions' => $customer->interactions()->with('user')->latest('interacted_at')->limit(30)->get(),
            'reminders' => $customer->reminders()->where('is_done', false)->orderBy('due_date')->get(),
            'hampers' => $customer->hamperRecipients()->with('program')->latest()->get(),
            'pointBalance' => app(\App\Services\LoyaltyPointService::class)->balance($customer),
            'pointHistory' => $customer->loyaltyPoints()->with('rental')->latest()->limit(20)->get(),
        ]);
    }

    public function edit(Customer $customer)
    {
        return view('customers.form', ['title' => 'Ubah Customer', 'customer' => $customer, 'campaigns' => $this->campaigns()]);
    }

    public function update(Request $request, Customer $customer)
    {
        $customer->update($this->validated($request, $customer));

        return redirect()->route('customers.show', $customer)->with('success', 'Customer diperbarui.');
    }

    private function campaigns()
    {
        return \App\Models\Campaign::orderByDesc('start_date')->get();
    }

    private function validated(Request $request, ?Customer $customer = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:30|unique:customers,phone'.($customer ? ','.$customer->id : ''),
            'id_number' => 'nullable|string|max:40', 'instagram' => 'nullable|string|max:255',
            'address' => 'nullable|string', 'segment' => 'nullable|in:'.implode(',', array_keys(Customer::SEGMENTS)),
            'notes' => 'nullable|string', 'birth_date' => 'nullable|date|before:today',
            'source' => 'nullable|in:'.implode(',', array_keys(Customer::SOURCES)),
            'campaign_id' => 'nullable|exists:campaigns,id', 'tags' => 'nullable|string|max:255',
        ], ['phone.unique' => 'Nomor telepon sudah terdaftar atas customer lain.']);
        $data['is_member'] = $request->boolean('is_member');
        $data['is_blacklisted'] = $request->boolean('is_blacklisted');

        return $data;
    }
}
