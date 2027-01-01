<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollItem extends TenantModel
{
    protected function casts(): array
    {
        return [
            'base_salary' => 'integer',
            'working_days' => 'integer',
            'unpaid_leave_days' => 'decimal:1',
            'leave_deduction' => 'integer',
            'advance_deduction' => 'integer',
            'allowances' => 'integer',
            'other_deductions' => 'integer',
            'net_salary' => 'integer',
            'paid_on' => 'date:Y-m-d',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function advanceRecoveries(): HasMany
    {
        return $this->hasMany(SalaryAdvanceRecovery::class);
    }
}
