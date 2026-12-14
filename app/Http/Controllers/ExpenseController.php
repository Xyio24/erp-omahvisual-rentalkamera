<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Expense;
use App\Services\ExpenseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExpenseController extends Controller
{
    public function __construct(private ExpenseService $service) {}

    public function index(Request $request)
    {
        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to = $request->input('to', now()->endOfMonth()->toDateString());
        $query = Expense::with(['expenseAccount', 'paymentAccount', 'user'])
            ->whereBetween('expenses.date', [$from, $to.' 23:59:59'])
            ->when($request->account, fn ($q, $a) => $q->where('expenses.expense_account_id', $a))
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w->where('expenses.description', 'like', "%$s%")->orWhere('expenses.vendor', 'like', "%$s%")->orWhere('expenses.number', 'like', "%$s%")));

        $byAccount = (clone $query)->reorder()->join('accounts', 'accounts.id', '=', 'expenses.expense_account_id')
            ->groupBy('accounts.name')->select('accounts.name', DB::raw('SUM(expenses.amount) as total'))->orderByDesc('total')->get();

        return view('expenses.index', [
            'title' => 'Pengeluaran Operasional', 'from' => $from, 'to' => $to,
            'expenses' => $query->orderByDesc('expenses.date')->orderByDesc('expenses.id')->paginate(50)->withQueryString(),
            'byAccount' => $byAccount, 'accounts' => ExpenseService::expenseAccounts(),
        ]);
    }

    public function create()
    {
        return view('expenses.form', $this->formData(new Expense(['date' => now()]), 'Catat Pengeluaran'));
    }

    public function store(Request $request)
    {
        $expense = $this->service->save($this->validated($request), $request->file('receipt'));

        if ($request->boolean('again')) {
            return redirect()->route('expenses.create')->with('success', "Pengeluaran {$expense->number} disimpan. Silakan input berikutnya.");
        }

        return redirect()->route('expenses.index')->with('success', "Pengeluaran {$expense->number} disimpan & dijurnal.");
    }

    public function edit(Expense $expense)
    {
        return view('expenses.form', $this->formData($expense, 'Ubah '.$expense->number));
    }

    public function update(Request $request, Expense $expense)
    {
        $this->service->save($this->validated($request), $request->file('receipt'), $expense);

        return redirect()->route('expenses.index')->with('success', 'Pengeluaran diperbarui.');
    }

    public function destroy(Expense $expense)
    {
        $this->service->delete($expense);

        return back()->with('success', 'Pengeluaran dihapus beserta jurnalnya.');
    }

    private function formData(Expense $expense, string $title): array
    {
        return [
            'title' => $title, 'expense' => $expense,
            'accounts' => ExpenseService::expenseAccounts(), 'cashAccounts' => Account::cash()->get(),
            'recent' => Expense::with('expenseAccount')->latest()->limit(8)->get(),
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'date' => 'required|date', 'expense_account_id' => 'required|exists:accounts,id',
            'payment_account_id' => 'required|exists:accounts,id', 'amount' => 'required|numeric|min:1',
            'description' => 'required|string|max:255', 'vendor' => 'nullable|string|max:255',
            'receipt' => 'nullable|image|max:5120',
        ], [], ['expense_account_id' => 'jenis biaya', 'payment_account_id' => 'dibayar dari', 'receipt' => 'foto nota']);
    }
}
