<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Investor;
use App\Models\InvestorSettlement;
use App\Models\Period;
use App\Services\InvestorService;
use Illuminate\Http\Request;

class InvestorController extends Controller
{
    public function __construct(private InvestorService $service) {}

    public function index()
    {
        $investors = Investor::withCount('units')->with('settlements')->orderBy('name')->get();

        return view('investors.index', ['title' => 'Investor & Bagi Hasil', 'investors' => $investors]);
    }

    public function create()
    {
        return view('investors.form', ['title' => 'Investor Baru', 'investor' => new Investor(['share_percent' => 50, 'is_active' => true])]);
    }

    public function store(Request $request)
    {
        $investor = Investor::create($this->validated($request));

        return redirect()->route('investors.show', $investor)->with('success', 'Investor disimpan.');
    }

    public function show(Request $request, Investor $investor)
    {
        $period = $request->period ? Period::findOrFail($request->period) : Period::forDate(now());

        return view('investors.show', [
            'title' => $investor->name, 'investor' => $investor->load(['units', 'settlements.period']),
            'period' => $period, 'periods' => Period::orderByDesc('year')->orderByDesc('month')->get(),
            'calc' => $this->service->calculate($investor, $period),
            'settled' => $investor->settlements->firstWhere('period_id', $period->id),
            'cashAccounts' => Account::cash()->get(),
        ]);
    }

    public function edit(Investor $investor)
    {
        return view('investors.form', ['title' => 'Ubah Investor', 'investor' => $investor]);
    }

    public function update(Request $request, Investor $investor)
    {
        $investor->update($this->validated($request));

        return redirect()->route('investors.show', $investor)->with('success', 'Investor diperbarui.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'phone' => 'nullable|string|max:30', 'share_percent' => 'required|numeric|between:0,100',
            'bank_account' => 'nullable|string|max:255', 'notes' => 'nullable|string',
        ]);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    public function settle(Request $request, Investor $investor)
    {
        $period = Period::findOrFail($request->validate(['period_id' => 'required|exists:periods,id'])['period_id']);
        $this->service->settle($investor, $period);

        return back()->with('success', "Bagi hasil {$period->name} dihitung & dijurnal sebagai hutang ke investor.");
    }

    public function pay(Request $request, InvestorSettlement $settlement)
    {
        $v = $request->validate(['account_id' => 'required|exists:accounts,id', 'paid_at' => 'required|date']);
        $this->service->pay($settlement, (int) $v['account_id'], $v['paid_at']);

        return back()->with('success', 'Pembayaran bagi hasil dicatat.');
    }

    public function cancelSettlement(InvestorSettlement $settlement)
    {
        $this->service->cancel($settlement);

        return back()->with('success', 'Perhitungan bagi hasil dibatalkan.');
    }
}
