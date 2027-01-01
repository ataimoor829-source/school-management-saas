<?php

namespace App\Models;

use App\Enums\ChallanStatus;
use App\Enums\ChallanType;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Amount invariants (all whole PKR), maintained by FeeChallanService / PaymentService:
 *   total_amount = current_charges - discount_amount + arrears_amount + late_fee_amount
 *   open challan:     balance = total_amount - paid_amount
 *   carried forward:  balance = 0, carried_forward_amount = what moved to the next challan
 */
class FeeChallan extends TenantModel
{
    protected function casts(): array
    {
        return [
            'type' => ChallanType::class,
            'status' => ChallanStatus::class,
            'billing_month' => 'date:Y-m-d',
            'issue_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'valid_until' => 'date:Y-m-d',
            'current_charges' => 'integer',
            'discount_amount' => 'integer',
            'arrears_amount' => 'integer',
            'late_fee_amount' => 'integer',
            'total_amount' => 'integer',
            'paid_amount' => 'integer',
            'balance' => 'integer',
            'carried_forward_amount' => 'integer',
            'print_count' => 'integer',
            'paid_at' => 'datetime',
            'printed_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', ChallanStatus::open());
    }

    public function scopeForMonth(Builder $query, \DateTimeInterface $month): void
    {
        $query->whereDate('billing_month', $month->format('Y-m-01'));
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ChallanBatch::class, 'challan_batch_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(FeeChallanItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function payments(): BelongsToMany
    {
        return $this->belongsToMany(FeePayment::class, 'payment_allocations')
            ->withPivot('amount')
            ->withTimestamps();
    }

    public function carriedForwardTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'carried_forward_to_id');
    }

    /** Earlier challans whose balances were rolled into this one. */
    public function carriedFrom(): HasMany
    {
        return $this->hasMany(self::class, 'carried_forward_to_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }

    public function isOverdue(?\DateTimeInterface $asOf = null): bool
    {
        return $this->isOpen() && $this->balance > 0
            && $this->due_date->lt(($asOf ? Carbon::instance($asOf) : now())->startOfDay());
    }
}
