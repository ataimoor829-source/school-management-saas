<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeConcession extends TenantModel
{
    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'valid_from' => 'date:Y-m-d',
            'valid_until' => 'date:Y-m-d',
            'replaces_sibling_discount' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActiveInMonth(Builder $query, CarbonInterface $month): void
    {
        $query->where('is_active', true)
            ->whereDate('valid_from', '<=', $month->copy()->endOfMonth())
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $month->copy()->startOfMonth()));
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function feeHead(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
