<?php

namespace App\Services;

use App\Models\Account;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\JournalLine;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mutasi rekening: impor file bank, lalu cocokkan tiap baris dengan baris jurnal akun bank itu
 * (nominal sama, tanggal jurnal berdekatan). Baris yang tidak punya pasangan = transaksi bank yang belum dicatat di ERP.
 */
class BankReconciliationService
{
    public const AUTO_MATCH_DAYS = 3;

    public const CANDIDATE_DAYS = 7;

    public function __construct(private BankStatementParser $parser) {}

    public function import(UploadedFile $file, Account $account, string $bank, ?int $year, User $user): BankStatement
    {
        if (! $account->is_cash) {
            throw ValidationException::withMessages(['account_id' => 'Pilih akun kas/bank.']);
        }
        $lines = $this->parser->parse($file->getRealPath(), $file->getClientOriginalExtension(), $year);

        return DB::transaction(function () use ($lines, $file, $account, $bank, $user) {
            $statement = BankStatement::create([
                'account_id' => $account->id, 'bank' => $bank, 'original_name' => $file->getClientOriginalName(),
                'date_from' => min(array_column($lines, 'date')), 'date_to' => max(array_column($lines, 'date')), 'user_id' => $user->id,
            ]);
            $seen = [];
            $created = 0;
            foreach ($lines as $line) {
                $key = implode('|', [$account->id, $line['date'], number_format($line['amount'], 2, '.', ''), $line['description'], $line['balance']]);
                $seen[$key] = ($seen[$key] ?? 0) + 1;
                $fingerprint = hash('sha256', $key.'|'.$seen[$key]);
                if (BankStatementLine::where('fingerprint', $fingerprint)->exists()) {
                    continue;
                }
                $statement->lines()->create($line + ['account_id' => $account->id, 'fingerprint' => $fingerprint]);
                $created++;
            }
            $statement->update(['line_count' => $created, 'skipped_count' => count($lines) - $created]);
            $this->autoMatch($statement->lines()->where('status', 'belum')->get());

            return $statement;
        });
    }

    /** @param Collection<int, BankStatementLine> $lines */
    public function autoMatch(Collection $lines): int
    {
        $matched = 0;
        foreach ($lines as $line) {
            $candidates = $this->candidates($line, self::AUTO_MATCH_DAYS);
            if ($candidates->isEmpty()) {
                continue;
            }
            $distance = fn (JournalLine $j) => abs($j->journal->date->diffInDays($line->date));
            $best = $candidates->sortBy($distance)->values();
            if ($best->count() > 1 && $distance($best[0]) === $distance($best[1])) {
                continue; // dua jurnal sama-sama cocok: biar staf yang memilih
            }
            $line->update(['status' => 'cocok', 'journal_line_id' => $best[0]->id, 'matched_at' => now()]);
            $matched++;
        }

        return $matched;
    }

    /** @return Collection<int, JournalLine> baris jurnal akun ini dengan nominal sama yang belum dipasangkan */
    public function candidates(BankStatementLine $line, int $days = self::CANDIDATE_DAYS): Collection
    {
        $amount = abs((float) $line->amount);

        return JournalLine::with('journal')
            ->where('account_id', $line->account_id)
            ->where($line->isIncoming() ? 'debit' : 'credit', $amount)
            ->whereHas('journal', fn ($q) => $q->whereDate('date', '>=', $line->date->copy()->subDays($days))
                ->whereDate('date', '<=', $line->date->copy()->addDays($days)))
            ->whereNotIn('id', BankStatementLine::whereNotNull('journal_line_id')->select('journal_line_id'))
            ->get();
    }

    public function match(BankStatementLine $line, int $journalLineId, User $user): void
    {
        if (! $this->candidates($line)->contains('id', $journalLineId)) {
            throw ValidationException::withMessages(['journal_line_id' => 'Jurnal itu tidak cocok (akun, nominal, atau tanggal berbeda) atau sudah dipasangkan.']);
        }
        $line->update(['status' => 'cocok', 'journal_line_id' => $journalLineId, 'matched_by' => $user->id, 'matched_at' => now(), 'notes' => null]);
    }

    public function ignore(BankStatementLine $line, string $notes, User $user): void
    {
        $line->update(['status' => 'abaikan', 'journal_line_id' => null, 'notes' => $notes, 'matched_by' => $user->id, 'matched_at' => now()]);
    }

    public function reset(BankStatementLine $line): void
    {
        $line->update(['status' => 'belum', 'journal_line_id' => null, 'notes' => null, 'matched_by' => null, 'matched_at' => null]);
    }

    /**
     * Saldo terakhir di rekening koran dibanding saldo buku besar pada tanggal yang sama.
     *
     * @return list<array{account: Account, date: Carbon, bank_balance: float, ledger_balance: float, open: int}>
     */
    public function summary(): array
    {
        $result = [];
        foreach (Account::whereIn('id', BankStatementLine::distinct()->pluck('account_id'))->orderBy('code')->get() as $account) {
            $last = BankStatementLine::where('account_id', $account->id)->whereNotNull('balance')->orderByDesc('date')->orderByDesc('id')->first();
            $open = BankStatementLine::where('account_id', $account->id)->where('status', 'belum')->count();
            if (! $last) {
                $result[] = ['account' => $account, 'date' => null, 'bank_balance' => null, 'ledger_balance' => null, 'open' => $open];

                continue;
            }
            $ledger = (float) JournalLine::where('account_id', $account->id)
                ->whereHas('journal', fn ($q) => $q->whereDate('date', '<=', $last->date))
                ->selectRaw('COALESCE(SUM(debit - credit), 0) as balance')->value('balance');
            $result[] = ['account' => $account, 'date' => $last->date, 'bank_balance' => (float) $last->balance, 'ledger_balance' => $ledger, 'open' => $open];
        }

        return $result;
    }
}
