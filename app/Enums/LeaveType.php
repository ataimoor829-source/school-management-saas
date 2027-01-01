<?php

namespace App\Enums;

enum LeaveType: string
{
    case Casual = 'casual';
    case Sick = 'sick';
    case Paid = 'paid';
    case Unpaid = 'unpaid';   // deducted in payroll

    public function isDeductible(): bool
    {
        return $this === self::Unpaid;
    }
}
