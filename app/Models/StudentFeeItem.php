<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentFeeItem extends TenantModel
{
    protected function casts(): array
    {
        return ['amount' => 'integer', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];
    }

    /** Active for a billing month (compared at month granularity). */
    public function scopeActiveInMonth(Builder $query, CarbonInterface $month): void
    {
        $query->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $month->copy()->endOfMonth()))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $month->copy()->startOfMonth()));
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function feeHead(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class);
    }
}
