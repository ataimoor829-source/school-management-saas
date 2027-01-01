<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashRegisterDay extends TenantModel
{
    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'opening_balance' => 'integer',
            'total_in' => 'integer',
            'total_out' => 'integer',
            'expected_closing' => 'integer',
            'counted_cash' => 'integer',
            'variance' => 'integer',
            'handed_to_owner' => 'integer',
            'closing_balance' => 'integer',
            'closed_at' => 'datetime',
        ];
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
