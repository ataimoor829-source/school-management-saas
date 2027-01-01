<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FeePayment extends TenantModel
{
    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'amount' => 'integer',
            'allocated_amount' => 'integer',
            'unallocated_amount' => 'integer',
            'paid_on' => 'date:Y-m-d',
            'received_at' => 'datetime',
            'receipt_sent_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function scopeValid(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function cashEntry(): HasOne
    {
        return $this->hasOne(CashEntry::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }
}
