<?php

namespace App\Enums;

enum ChallanStatus: string
{
    case Unpaid = 'unpaid';
    case Partial = 'partial';
    case Paid = 'paid';
    case Overdue = 'overdue';
    /** Balance was rolled into a later challan as arrears; closed. */
    case CarriedForward = 'carried_forward';
    case Cancelled = 'cancelled';

    /** Statuses whose balance is still collectable on this challan. */
    public static function open(): array
    {
        return [self::Unpaid, self::Partial, self::Overdue];
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }
}
