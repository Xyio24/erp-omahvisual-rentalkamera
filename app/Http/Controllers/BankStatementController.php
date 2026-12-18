<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\PaymentProof;
use App\Services\BankReconciliationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Mutasi rekening: unggah file BCA/BRI, cocokkan otomatis dengan jurnal, tangani sisanya manual. */
class BankStatementController extends Controller
{
    public function __construct(private BankReconciliationService $reconciliation) {}

    public function index(Request $request): View
    {
        $accountId = $request->query('akun');
        $open = BankStatementLine::with('account:id,code,name')->where('status', 'belum')
            ->when($accountId, fn ($q) => $q->where('account_id', $accountId))->orderBy('date')->limit(200)->get()
            ->each(fn (BankStatementLine $line) => $line->setRelation('candidates', $this->reconciliation->candidates($line)));
        $pendingProofs = PaymentProof::with('rental:id,number')->where('status', 'menunggu')->get()->groupBy(fn (PaymentProof $p) => number_format((float) $p->amount, 2, '.', ''));

        return view('bank-statements.index', [
            'title' => 'Mutasi Rekening',
            'summary' => $this->reconciliation->summary(),
            'open' => $open,
            'pendingProofs' => $pendingProofs,
            'recent' => BankStatementLine::with(['account:id,code,name', 'journalLine.journal'])->where('status', '!=', 'belum')
                ->when($accountId, fn ($q) => $q->where('account_id', $accountId))->latest('updated_at')->limit(50)->get(),
            'statements' => BankStatement::with(['account:id,code,name', 'user:id,name'])->latest()->limit(20)->get(),
            'cashAccounts' => Account::cash()->get(),
            'accountId' => $accountId,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'account_id' => 'required|exists:accounts,id', 'bank' => ['required', Rule::in(array_keys(BankStatement::BANKS))],
            'file' => 'required|file|max:5120|mimes:csv,txt,xls,xlsx', 'year' => 'nullable|integer|min:2020|max:2100',
        ], [], ['account_id' => 'rekening', 'file' => 'file mutasi']);
        $statement = $this->reconciliation->import($request->file('file'), Account::findOrFail($v['account_id']), $v['bank'], $v['year'] ?? null, $request->user());
        $matched = $statement->lines()->where('status', 'cocok')->count();

        return redirect()->route('bank-statements.index', ['akun' => $statement->account_id])->with('success',
            "{$statement->line_count} baris diimpor ({$statement->skipped_count} sudah pernah diimpor dilewati), $matched otomatis cocok dengan jurnal.");
    }

    public function match(Request $request, BankStatementLine $line): RedirectResponse
    {
        $v = $request->validate(['journal_line_id' => 'required|integer']);
        $this->reconciliation->match($line, (int) $v['journal_line_id'], $request->user());

        return back()->with('success', 'Baris mutasi dipasangkan.');
    }

    public function ignore(Request $request, BankStatementLine $line): RedirectResponse
    {
        $v = $request->validate(['notes' => 'required|string|max:255'], [], ['notes' => 'alasan']);
        $this->reconciliation->ignore($line, $v['notes'], $request->user());

        return back()->with('success', 'Baris mutasi diabaikan.');
    }

    public function reset(BankStatementLine $line): RedirectResponse
    {
        $this->reconciliation->reset($line);

        return back()->with('success', 'Baris mutasi dikembalikan ke Belum cocok.');
    }

    public function destroy(BankStatement $statement): RedirectResponse
    {
        $statement->delete();

        return back()->with('success', "File {$statement->original_name} dan barisnya dihapus.");
    }
}
