<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Campaign;
use App\Models\Expense;
use App\Models\HamperProgram;
use App\Services\ExpenseService;
use App\Services\MarketingService;
use Illuminate\Http\Request;

class MarketingCostController extends Controller
{
    public function __construct(private MarketingService $service) {}

    public function index(Request $request)
    {
        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to = $request->input('to', now()->endOfMonth()->toDateString());
        $query = Expense::with(['paymentAccount', 'campaign', 'hamperProgram', 'expenseAccount'])->whereNotNull('marketing_type')
            ->whereBetween('date', [$from, $to.' 23:59:59'])
            ->when($request->type, fn ($q, $t) => $q->where('marketing_type', $t));
        $costs = $query->orderByDesc('date')->orderByDesc('id')->get();

        return view('marketing.costs.index', [
            'title' => 'Biaya Marketing', 'from' => $from, 'to' => $to, 'costs' => $costs,
            'byType' => $costs->groupBy('marketing_type')->map->sum('amount')->sortDesc(),
        ]);
    }

    public function create(Request $request)
    {
        return view('marketing.costs.form', $this->formData(new Expense([
            'date' => now(), 'marketing_type' => $request->hamper ? 'hampers' : null,
            'campaign_id' => $request->campaign, 'hamper_program_id' => $request->hamper,
        ]), 'Catat Biaya Marketing'));
    }

    public function store(Request $request)
    {
        $expense = $this->service->saveCost($this->validated($request), $request->file('receipt'));

        return redirect()->to($request->input('back') ?: route('marketing.costs.index'))
            ->with('success', "Biaya {$expense->number} dicatat & dijurnal ke {$expense->expenseAccount->name}.");
    }

    public function edit(Expense $cost)
    {
        abort_unless($cost->marketing_type, 404);

        return view('marketing.costs.form', $this->formData($cost, 'Ubah '.$cost->number));
    }

    public function update(Request $request, Expense $cost)
    {
        abort_unless($cost->marketing_type, 404);
        $this->service->saveCost($this->validated($request), $request->file('receipt'), $cost);

        return redirect()->route('marketing.costs.index')->with('success', 'Biaya marketing diperbarui.');
    }

    public function destroy(Expense $cost, ExpenseService $expenses)
    {
        abort_unless($cost->marketing_type, 404);
        $expenses->delete($cost);

        return back()->with('success', 'Biaya dihapus beserta jurnalnya.');
    }

    private function formData(Expense $expense, string $title): array
    {
        return [
            'title' => $title, 'expense' => $expense, 'cashAccounts' => Account::cash()->get(),
            'campaigns' => Campaign::orderByDesc('start_date')->get(), 'hampers' => HamperProgram::orderByDesc('created_at')->get(),
            'adAccount' => MarketingService::accountFor('iklan'), 'mktAccount' => MarketingService::accountFor('lainnya'),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'date' => 'required|date', 'amount' => 'required|numeric|min:1',
            'marketing_type' => 'required|in:'.implode(',', array_keys(Expense::MARKETING_TYPES)),
            'payment_account_id' => 'required|exists:accounts,id',
            'description' => 'required|string|max:255', 'vendor' => 'nullable|string|max:255',
            'campaign_id' => 'nullable|exists:campaigns,id', 'hamper_program_id' => 'nullable|exists:hamper_programs,id',
            'receipt' => 'nullable|image|max:5120',
        ], [], ['marketing_type' => 'jenis biaya', 'payment_account_id' => 'akun pembayaran']);
    }
}
