<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Expense;
use App\Models\Journal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Pengeluaran operasional: Dr Beban (sesuai jenis biaya) — Kr Kas/Bank. */
class ExpenseService
{
    public function __construct(private JournalService $journals) {}

    /** Akun beban yang boleh dipilih di form pengeluaran. */
    public static function expenseAccounts()
    {
        return Account::where('type', 'beban')->where('is_active', true)
            ->whereNotIn('code', config('erp.auto_expense_accounts', []))->orderBy('code')->get();
    }

    public function save(array $data, ?UploadedFile $receipt = null, ?Expense $expense = null): Expense
    {
        $account = Account::findOrFail($data['expense_account_id']);
        if ($account->type !== 'beban' || in_array($account->code, config('erp.auto_expense_accounts', []))) {
            throw ValidationException::withMessages(['expense_account_id' => 'Jenis biaya ini dicatat otomatis oleh sistem, bukan lewat form pengeluaran.']);
        }

        return DB::transaction(function () use ($data, $receipt, $expense, $account) {
            if ($expense) {
                $this->journals->delete($expense->journal);
            }
            $expense ??= new Expense(['number' => $this->nextNumber(Carbon::parse($data['date'])), 'user_id' => auth()->id()]);
            $expense->fill($data);
            if ($receipt) {
                if ($expense->receipt_path) {
                    Storage::disk('public')->delete($expense->receipt_path);
                }
                $expense->receipt_path = $receipt->store('receipts/'.Carbon::parse($data['date'])->format('Y-m'), 'public');
            }
            $expense->save();

            $desc = $data['description'].(! empty($data['vendor']) ? " ({$data['vendor']})" : '');
            $journal = $this->journals->post($data['date'], "{$expense->number} {$desc}", [
                ['account' => $account, 'debit' => (float) $data['amount']],
                ['account' => (int) $data['payment_account_id'], 'credit' => (float) $data['amount']],
            ], 'expense', $expense);
            $expense->update(['journal_id' => $journal->id]);

            return $expense;
        });
    }

    public function delete(Expense $expense): void
    {
        DB::transaction(function () use ($expense) {
            $this->journals->delete($expense->journal);
            if ($expense->receipt_path) {
                Storage::disk('public')->delete($expense->receipt_path);
            }
            $expense->delete();
        });
    }

    private function nextNumber(Carbon $date): string
    {
        $prefix = 'BY'.$date->format('ym').'-';
        $last = Expense::where('number', 'like', $prefix.'%')->orderByDesc('number')->value('number');

        return $prefix.str_pad((string) ($last ? ((int) substr($last, strlen($prefix))) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}
