<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollItem extends Model
{
    protected $fillable = ['payroll_id', 'employee_id', 'base_salary', 'allowance', 'bonus', 'advance_deduction', 'other_deduction', 'notes'];

    protected function casts(): array
    {
        return [
            'base_salary' => 'decimal:2', 'allowance' => 'decimal:2', 'bonus' => 'decimal:2',
            'advance_deduction' => 'decimal:2', 'other_deduction' => 'decimal:2',
        ];
    }

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function gross(): float
    {
        return (float) $this->base_salary + (float) $this->allowance + (float) $this->bonus;
    }

    public function net(): float
    {
        return $this->gross() - (float) $this->advance_deduction - (float) $this->other_deduction;
    }
}
