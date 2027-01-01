<?php

namespace App\Support;

use DateTimeInterface;

/** Display formats used in print views and WhatsApp messages. */
final class Fmt
{
    private const URDU_MONTHS = [1 => 'جنوری', 'فروری', 'مارچ', 'اپریل', 'مئی', 'جون', 'جولائی', 'اگست', 'ستمبر', 'اکتوبر', 'نومبر', 'دسمبر'];

    /** 10/12/2026 */
    public static function date(?DateTimeInterface $date): string
    {
        return $date?->format('d/m/Y') ?? '';
    }

    /** 10/12/2026 02:35 PM */
    public static function dateTime(?DateTimeInterface $date): string
    {
        return $date?->format('d/m/Y h:i A') ?? '';
    }

    /** "December 2026" / "دسمبر 2026" */
    public static function month(?DateTimeInterface $date, string $locale = 'en'): string
    {
        if ($date === null) {
            return '';
        }

        return $locale === 'ur'
            ? self::URDU_MONTHS[(int) $date->format('n')].' '.$date->format('Y')
            : $date->format('F Y');
    }

    public static function cnic(?string $digits): string
    {
        return $digits && strlen($digits) === 13
            ? substr($digits, 0, 5).'-'.substr($digits, 5, 7).'-'.substr($digits, 12)
            : (string) $digits;
    }
}
