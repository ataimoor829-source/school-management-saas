<?php

namespace App\Support;

/**
 * Amount in words for challans/receipts, Pakistani style (lakh, crore):
 * 125000 -> "One Lakh Twenty Five Thousand".
 */
final class NumberToWords
{
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    public static function convert(int $number): string
    {
        if ($number === 0) {
            return 'Zero';
        }

        if ($number < 0) {
            return 'Minus '.self::convert(-$number);
        }

        $parts = [];

        foreach ([10_000_000 => 'Crore', 100_000 => 'Lakh', 1000 => 'Thousand', 100 => 'Hundred'] as $unit => $name) {
            if ($number >= $unit) {
                $parts[] = self::convert(intdiv($number, $unit)).' '.$name;
                $number %= $unit;
            }
        }

        if ($number > 0) {
            $parts[] = $number < 20
                ? self::ONES[$number]
                : trim(self::TENS[intdiv($number, 10)].' '.self::ONES[$number % 10]);
        }

        return implode(' ', $parts);
    }

    /** "Rupees Four Thousand Eight Hundred Only" */
    public static function rupees(int $amount): string
    {
        return 'Rupees '.self::convert($amount).' Only';
    }
}
