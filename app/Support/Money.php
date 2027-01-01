<?php

namespace App\Support;

/**
 * All amounts are whole Pakistani rupees stored as integers.
 */
final class Money
{
    /** 3500 -> "PKR 3,500"; -350 -> "-PKR 350" */
    public static function pkr(int $amount): string
    {
        return ($amount < 0 ? '-' : '').'PKR '.number_format(abs($amount));
    }

    /** Percentage of an amount, rounded to the nearest rupee (half up). */
    public static function percent(int $amount, int|float $percent): int
    {
        return (int) round($amount * $percent / 100, 0, PHP_ROUND_HALF_UP);
    }
}
