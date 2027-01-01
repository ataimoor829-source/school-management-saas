<?php

namespace App\Models;

use App\Enums\CashDirection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class CashEntry extends TenantModel
{
    protected function casts(): array
    {
        return [
            'entry_date' => 'date:Y-m-d',
            'direction' => CashDirection::class,
            'amount' => 'integer',
            'voided_at' => 'datetime',
        ];
    }

    public function scopeValid(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CashCategory::class, 'cash_category_id');
    }

    public function feePayment(): BelongsTo
    {
        return $this->belongsTo(FeePayment::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
