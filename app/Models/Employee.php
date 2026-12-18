<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    public const TYPES = ['tetap' => 'Karyawan Tetap', 'part_time' => 'Part Time', 'magang' => 'Magang'];

    protected $attributes = ['employment_type' => 'tetap', 'is_active' => true, 'base_salary' => 0, 'allowance' => 0];

    protected $fillable = ['user_id', 'name', 'position', 'employment_type', 'base_salary', 'allowance', 'phone', 'bank_account', 'join_date', 'is_active', 'notes'];

    protected function casts(): array
    {
        return ['base_salary' => 'decimal:2', 'allowance' => 'decimal:2', 'join_date' => 'date', 'is_active' => 'boolean'];
    }

    /** Akun login untuk absensi. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ShiftSchedule::class);
    }

    public function advances(): HasMany
    {
        return $this->hasMany(EmployeeAdvance::class);
    }

    public function payrollItems(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    /** Sisa kasbon = total kasbon - potongan kasbon pada gaji yang sudah diposting. */
    public function outstandingAdvance(?int $exceptPayrollId = null): float
    {
        $taken = (float) $this->advances()->sum('amount');
        $repaid = (float) $this->payrollItems()
            ->whereHas('payroll', fn ($q) => $q->whereIn('status', ['posted', 'paid'])->when($exceptPayrollId, fn ($q) => $q->where('id', '!=', $exceptPayrollId)))
            ->sum('advance_deduction');

        return max(0, $taken - $repaid);
    }
}
