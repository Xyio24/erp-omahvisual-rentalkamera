<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\Journal;
use App\Models\Payroll;
use App\Models\Period;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penggajian:
 *  - Kasbon        : Dr Piutang Karyawan                         Kr Kas/Bank
 *  - Posting gaji  : Dr Beban Gaji (bruto - potongan lain)       Kr Piutang Karyawan (potong kasbon), Kr Hutang Gaji (gaji bersih)
 *  - Bayar gaji    : Dr Hutang Gaji                              Kr Kas/Bank
 */
class PayrollService
{
    public function __construct(private JournalService $journals, private AttendanceService $attendance) {}

    public function recordAdvance(Employee $employee, float $amount, int $accountId, string $date, ?string $notes = null): EmployeeAdvance
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Nominal kasbon harus lebih dari 0.']);
        }

        return DB::transaction(function () use ($employee, $amount, $accountId, $date, $notes) {
            $adv = $employee->advances()->create(['date' => $date, 'amount' => $amount, 'account_id' => $accountId, 'notes' => $notes]);
            $j = $this->journals->post($date, "Kasbon {$employee->name}".($notes ? " - $notes" : ''), [
                ['account' => 'employee_advance', 'debit' => $amount],
                ['account' => $accountId, 'credit' => $amount],
            ], 'payroll', $adv);
            $adv->update(['journal_id' => $j->id]);

            return $adv;
        });
    }

    public function deleteAdvance(EmployeeAdvance $advance): void
    {
        $employee = $advance->employee;
        if ($employee->outstandingAdvance() < (float) $advance->amount) {
            throw ValidationException::withMessages(['amount' => 'Kasbon ini sudah dipotong dari gaji, tidak bisa dihapus.']);
        }
        DB::transaction(function () use ($advance) {
            $this->journals->delete(Journal::find($advance->journal_id));
            $advance->delete();
        });
    }

    /** Buat draft gaji untuk satu periode dari data karyawan aktif. */
    public function createDraft(Period $period): Payroll
    {
        if (Payroll::where('period_id', $period->id)->exists()) {
            throw ValidationException::withMessages(['period_id' => "Gaji periode {$period->name} sudah dibuat."]);
        }

        $recap = $this->attendance->recap($period->start_date, $period->end_date)->keyBy(fn (array $row) => $row['employee']->id);

        return DB::transaction(function () use ($period, $recap) {
            $payroll = Payroll::create(['period_id' => $period->id]);
            foreach (Employee::where('is_active', true)->orderBy('name')->get() as $e) {
                $gross = (float) $e->base_salary + (float) $e->allowance;
                $advance = min($e->outstandingAdvance(), $gross);
                $row = $recap->get($e->id);
                $attendanceDeduction = $row ? min($row['deduction'], $gross - $advance) : 0;
                $payroll->items()->create([
                    'employee_id' => $e->id, 'base_salary' => $e->base_salary, 'allowance' => $e->allowance,
                    'advance_deduction' => $advance,
                    'other_deduction' => $attendanceDeduction,
                    'notes' => $attendanceDeduction > 0 ? "Usulan potongan absensi: {$row['telat']}x telat, {$row['alpa']}x tidak hadir" : null,
                ]);
            }

            return $payroll;
        });
    }

    /** @param array<int, array> $items payroll_item_id => [base_salary, allowance, bonus, advance_deduction, other_deduction, notes] */
    public function updateItems(Payroll $payroll, array $items): void
    {
        if ($payroll->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Gaji yang sudah diposting tidak bisa diubah. Batalkan posting dulu.']);
        }
        DB::transaction(function () use ($payroll, $items) {
            foreach ($payroll->items()->with('employee')->get() as $item) {
                if (! isset($items[$item->id])) {
                    continue;
                }
                $item->fill(array_intersect_key($items[$item->id], array_flip(['base_salary', 'allowance', 'bonus', 'advance_deduction', 'other_deduction', 'notes'])));
                $outstanding = $item->employee->outstandingAdvance($payroll->id);
                if ((float) $item->advance_deduction > $outstanding) {
                    throw ValidationException::withMessages(['items' => "Potongan kasbon {$item->employee->name} melebihi sisa kasbon (".rupiah($outstanding).').']);
                }
                if ($item->net() < 0) {
                    throw ValidationException::withMessages(['items' => "Gaji bersih {$item->employee->name} tidak boleh minus."]);
                }
                $item->save();
            }
        });
    }

    public function post(Payroll $payroll, string $date): void
    {
        if ($payroll->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Gaji sudah diposting.']);
        }
        $t = $payroll->totals();
        if ($t['gross'] <= 0) {
            throw ValidationException::withMessages(['items' => 'Total gaji masih 0.']);
        }
        DB::transaction(function () use ($payroll, $date, $t) {
            $j = $this->journals->post($date, "Gaji karyawan periode {$payroll->period->name}", [
                ['account' => 'salary_expense', 'debit' => $t['gross'] - $t['other'], 'memo' => 'Bruto '.rupiah($t['gross']).($t['other'] ? ' - potongan '.rupiah($t['other']) : '')],
                ['account' => 'employee_advance', 'credit' => $t['advance'], 'memo' => 'Potong kasbon'],
                ['account' => 'salary_payable', 'credit' => $t['net'], 'memo' => 'Gaji bersih'],
            ], 'payroll', $payroll);
            $payroll->update(['status' => 'posted', 'posted_date' => $date, 'journal_id' => $j->id]);
        });
    }

    public function unpost(Payroll $payroll): void
    {
        if ($payroll->status !== 'posted') {
            throw ValidationException::withMessages(['status' => $payroll->status === 'paid' ? 'Gaji sudah dibayar, tidak bisa dibatalkan.' : 'Gaji belum diposting.']);
        }
        DB::transaction(function () use ($payroll) {
            $this->journals->delete(Journal::find($payroll->journal_id));
            $payroll->update(['status' => 'draft', 'posted_date' => null, 'journal_id' => null]);
        });
    }

    public function pay(Payroll $payroll, int $accountId, string $paidAt): void
    {
        if ($payroll->status !== 'posted') {
            throw ValidationException::withMessages(['status' => 'Posting gaji dulu sebelum dibayar.']);
        }
        $net = $payroll->totals()['net'];
        DB::transaction(function () use ($payroll, $accountId, $paidAt, $net) {
            $j = $this->journals->post($paidAt, "Pembayaran gaji periode {$payroll->period->name}", [
                ['account' => 'salary_payable', 'debit' => $net],
                ['account' => $accountId, 'credit' => $net],
            ], 'payroll', $payroll);
            $payroll->update(['status' => 'paid', 'paid_at' => $paidAt, 'paid_account_id' => $accountId, 'paid_journal_id' => $j->id]);
        });
    }

    public function unpay(Payroll $payroll): void
    {
        if ($payroll->status !== 'paid') {
            throw ValidationException::withMessages(['status' => 'Gaji belum dibayar.']);
        }
        DB::transaction(function () use ($payroll) {
            $this->journals->delete(Journal::find($payroll->paid_journal_id));
            $payroll->update(['status' => 'posted', 'paid_at' => null, 'paid_account_id' => null, 'paid_journal_id' => null]);
        });
    }

    /** Hapus draft gaji. */
    public function delete(Payroll $payroll): void
    {
        if ($payroll->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'Hanya draft yang bisa dihapus.']);
        }
        $payroll->delete();
    }
}
