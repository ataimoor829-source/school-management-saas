<?php

namespace App\Services\Fees;

use App\Enums\CashDirection;
use App\Enums\ChallanLineType;
use App\Enums\ChallanStatus;
use App\Enums\PaymentMethod;
use App\Models\CashCategory;
use App\Models\CashEntry;
use App\Models\Family;
use App\Models\FeeChallan;
use App\Models\FeePayment;
use App\Models\PaymentAllocation;
use App\Services\ActivityLogger;
use App\Services\Cash\CashBookService;
use App\Services\NumberSequence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Fee collection: partial payments, allocation across challans, advances, voids.
 *
 * A payment is allocated to the family's open challans (the chosen challan first,
 * then oldest due date first). Whatever is left stays on the receipt as
 * `unallocated_amount` (advance) and is applied automatically to the next challan.
 * Cash payments also post to the daily cash register.
 */
class PaymentService
{
    public function __construct(
        private readonly NumberSequence $numbers,
        private readonly ActivityLogger $activity,
        private readonly CashBookService $cashBook,
    ) {}

    /**
     * @param  array{paid_on?: \DateTimeInterface|string, challan_id?: int|null, reference_no?: string|null,
     *               payer_name?: string|null, notes?: string|null, client_uuid?: string|null,
     *               received_by?: int|null, received_at?: \DateTimeInterface|null}  $attributes
     */
    public function collect(Family $family, int $amount, PaymentMethod $method = PaymentMethod::Cash, array $attributes = []): FeePayment
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Amount must be more than zero.']);
        }

        $uuid = $attributes['client_uuid'] ?? null;

        // Offline sync may deliver the same collection twice: return the original receipt.
        if ($uuid && ($existing = FeePayment::query()->where('client_uuid', $uuid)->first())) {
            return $existing;
        }

        return DB::transaction(function () use ($family, $amount, $method, $attributes, $uuid) {
            $family = Family::query()->whereKey($family->id)->lockForUpdate()->firstOrFail();

            if ($uuid && ($existing = FeePayment::query()->where('client_uuid', $uuid)->first())) {
                return $existing;
            }

            $paidOn = CarbonImmutable::parse($attributes['paid_on'] ?? now())->startOfDay();
            $receivedBy = $attributes['received_by'] ?? auth()->id();

            $payment = FeePayment::create([
                'family_id' => $family->id,
                'receipt_no' => $this->numbers->receiptNo($paidOn),
                'amount' => $amount,
                'allocated_amount' => 0,
                'unallocated_amount' => $amount,
                'method' => $method,
                'reference_no' => $attributes['reference_no'] ?? null,
                'paid_on' => $paidOn,
                'received_at' => $attributes['received_at'] ?? now(),
                'received_by' => $receivedBy,
                'payer_name' => $attributes['payer_name'] ?? null,
                'notes' => $attributes['notes'] ?? null,
                'client_uuid' => $uuid,
            ]);

            $challans = $this->openChallansForAllocation($family, $attributes['challan_id'] ?? null);
            $this->allocate($payment, $challans);

            if ($method->affectsCashInHand()) {
                // A receipt backdated to a day whose register is closed goes into today's cash.
                CashEntry::create([
                    'entry_date' => $this->cashBook->postingDate($paidOn),
                    'direction' => CashDirection::In,
                    'cash_category_id' => CashCategory::system(CashCategory::FEE_COLLECTION)->id,
                    'amount' => $amount,
                    'description' => "Fee {$payment->receipt_no} - {$family->family_code} {$family->father_name}",
                    'party_name' => $family->father_name,
                    'reference_no' => $payment->receipt_no,
                    'fee_payment_id' => $payment->id,
                    'recorded_by' => $receivedBy,
                ]);
            }

            return $payment->refresh();
        });
    }

    /**
     * Apply a family's unused advances to a challan (called after generation).
     * Caller must hold the family lock (inside its transaction).
     */
    public function applyAdvances(Family $family, FeeChallan $challan): void
    {
        $payments = FeePayment::query()
            ->where('family_id', $family->id)
            ->valid()
            ->where('unallocated_amount', '>', 0)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($payments as $payment) {
            if ($challan->balance <= 0) {
                break;
            }

            $this->allocate($payment, collect([$challan]));
        }
    }

    /**
     * Void a receipt. Its allocations are reversed on the challans they paid; if such
     * a challan has since been carried forward, the reversed amount is added to the
     * family's current challan as an adjustment so the balance stays correct.
     */
    public function void(FeePayment $payment, string $reason, ?int $userId = null): FeePayment
    {
        return DB::transaction(function () use ($payment, $reason, $userId) {
            Family::query()->whereKey($payment->family_id)->lockForUpdate()->first();
            $payment = FeePayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->isVoided()) {
                throw new RuntimeException("Receipt {$payment->receipt_no} is already void.");
            }

            foreach ($payment->allocations()->with('challan')->get() as $allocation) {
                $this->reverseAllocation($payment, $allocation);
            }

            $payment->forceFill([
                'unallocated_amount' => 0,
                'voided_at' => now(),
                'voided_by' => $userId ?? auth()->id(),
                'void_reason' => $reason,
            ])->save();

            $this->reverseCash($payment, $reason, $userId ?? auth()->id());

            $this->activity->log('payment.voided', $payment, [
                'receipt_no' => $payment->receipt_no,
                'amount' => $payment->amount,
                'reason' => $reason,
            ], $userId);

            return $payment;
        });
    }

    // ------------------------------------------------------------------ helpers

    /** @return Collection<int, FeeChallan> */
    private function openChallansForAllocation(Family $family, ?int $preferredChallanId): Collection
    {
        return FeeChallan::query()
            ->where('family_id', $family->id)
            ->open()
            ->where('balance', '>', 0)
            ->lockForUpdate()
            ->get()
            ->sortBy(fn (FeeChallan $c) => [$c->id === $preferredChallanId ? 0 : 1, $c->due_date->timestamp, $c->id])
            ->values();
    }

    /** Allocate the payment's unallocated amount across the given challans, in order. */
    private function allocate(FeePayment $payment, Collection $challans): void
    {
        $remaining = $payment->unallocated_amount;

        foreach ($challans as $challan) {
            if ($remaining <= 0) {
                break;
            }

            $take = min($remaining, $challan->balance);

            if ($take <= 0) {
                continue;
            }

            $allocation = PaymentAllocation::query()->firstOrNew([
                'fee_payment_id' => $payment->id,
                'fee_challan_id' => $challan->id,
            ]);
            $allocation->amount = ($allocation->amount ?? 0) + $take;
            $allocation->save();

            $challan->paid_amount += $take;
            ChallanStatusResolver::apply($challan)->save();

            $remaining -= $take;
        }

        $payment->forceFill([
            'allocated_amount' => $payment->amount - $remaining,
            'unallocated_amount' => $remaining,
        ])->save();
    }

    private function reverseAllocation(FeePayment $payment, PaymentAllocation $allocation): void
    {
        $challan = FeeChallan::query()->whereKey($allocation->fee_challan_id)->lockForUpdate()->firstOrFail();
        $amount = $allocation->amount;

        $challan->paid_amount = max(0, $challan->paid_amount - $amount);

        if ($challan->status !== ChallanStatus::CarriedForward) {
            ChallanStatusResolver::apply($challan)->save();

            return;
        }

        // The balance this payment covered was never carried forward; carry it now
        // into the live end of the chain.
        $challan->carried_forward_amount += $amount;
        $challan->save();

        $target = $challan;
        $guard = 0;

        while ($target->status === ChallanStatus::CarriedForward && $target->carried_forward_to_id && $guard++ < 100) {
            $target = FeeChallan::query()->whereKey($target->carried_forward_to_id)->lockForUpdate()->firstOrFail();

            if ($target->status === ChallanStatus::CarriedForward) {
                $target->carried_forward_amount += $amount;
                $target->save();
            }
        }

        $target->items()->create([
            'line_type' => ChallanLineType::Adjustment,
            'description' => "Reversal of receipt {$payment->receipt_no} (on {$challan->challan_no})",
            'description_ur' => 'رسید منسوخ',
            'amount' => $amount,
            'sort_order' => 250,
        ]);

        $target->arrears_amount += $amount;
        $target->total_amount += $amount;
        ChallanStatusResolver::apply($target)->save();
    }

    /**
     * Take a voided receipt's cash out of the register. If its day is still open
     * the entry is simply voided; if that day is closed, the closed totals stay
     * untouched and a reversing cash-out entry is posted to today instead.
     */
    private function reverseCash(FeePayment $payment, string $reason, ?int $userId): void
    {
        $entry = CashEntry::query()->where('fee_payment_id', $payment->id)->whereNull('voided_at')->first();

        if (! $entry) {
            return;
        }

        if (! $this->cashBook->isClosed($entry->entry_date->toImmutable())) {
            $entry->forceFill(['voided_at' => now(), 'voided_by' => $userId, 'void_reason' => "Receipt {$payment->receipt_no} voided: {$reason}"])->save();

            return;
        }

        CashEntry::create([
            'entry_date' => $this->cashBook->postingDate(CarbonImmutable::today()),
            'direction' => CashDirection::Out,
            'cash_category_id' => CashCategory::system(CashCategory::FEE_REVERSAL)->id,
            'amount' => $entry->amount,
            'description' => "Receipt {$payment->receipt_no} voided: {$reason}",
            'party_name' => $entry->party_name,
            'reference_no' => $payment->receipt_no,
            'source_type' => $payment->getMorphClass(),
            'source_id' => $payment->id,
            'recorded_by' => $userId,
        ]);
    }
}
