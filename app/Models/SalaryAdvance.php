<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalaryAdvance extends TenantModel
{
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'monthly_installment' => 'integer',
            'recovered_amount' => 'integer',
            'given_on' => 'date:Y-m-d',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function recoveries(): HasMany
    {
        return $this->hasMany(SalaryAdvanceRecovery::class);
    }

    public function outstanding(): int
    {
        return max(0, $this->amount - $this->recovered_amount);
    }
}
