<?php

namespace App\Enums;

/** Line amounts are signed: charges positive, discounts negative. */
enum ChallanLineType: string
{
    case Charge = 'charge';
    case Discount = 'discount';
    case Arrears = 'arrears';
    case LateFee = 'late_fee';
    case Adjustment = 'adjustment';
}
