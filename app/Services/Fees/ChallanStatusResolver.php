<?php

namespace App\Services\Fees;

use App\Enums\ChallanStatus;
use App\Models\FeeChallan;
use Carbon\CarbonInterface;

/**
 * Single source of truth for a challan's status from its amounts and due date.
 * Carried-forward and cancelled challans are terminal and never change here.
 */
final class ChallanStatusResolver
{
    public static function apply(FeeChallan $challan, ?CarbonInterface $today = null): FeeChallan
    {
        if (in_array($challan->status, [ChallanStatus::CarriedForward, ChallanStatus::Cancelled], true)) {
            return $challan;
        }

        $today = ($today ?? now())->copy()->startOfDay();
        $challan->balance = max(0, $challan->total_amount - $challan->paid_amount);

        if ($challan->balance === 0) {
            $challan->status = ChallanStatus::Paid;
            $challan->paid_at ??= now();

            return $challan;
        }

        $challan->paid_at = null;
        $challan->status = match (true) {
            $challan->due_date->lt($today) => ChallanStatus::Overdue,
            $challan->paid_amount > 0 => ChallanStatus::Partial,
            default => ChallanStatus::Unpaid,
        };

        return $challan;
    }
}
