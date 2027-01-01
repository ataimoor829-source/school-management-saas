<?php

namespace App\Support;

/**
 * Pakistani mobile numbers, stored in wa.me format: 923001234567.
 */
final class Phone
{
    /** Accepts 0300-1234567, 03001234567, +92 300 1234567, 923001234567, 3001234567. */
    public static function normalize(?string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $input);

        if ($digits === '') {
            return null;
        }

        return match (true) {
            str_starts_with($digits, '0092') => substr($digits, 2),
            str_starts_with($digits, '92') => $digits,
            str_starts_with($digits, '03') => '92'.substr($digits, 1),
            str_starts_with($digits, '3') && strlen($digits) === 10 => '92'.$digits,
            default => $digits,
        };
    }

    public static function isValidMobile(?string $normalized): bool
    {
        return (bool) preg_match('/^923\d{9}$/', (string) $normalized);
    }

    /** 923001234567 -> 0300-1234567 (how clerks read numbers). */
    public static function display(?string $normalized): string
    {
        if (! self::isValidMobile($normalized)) {
            return (string) $normalized;
        }

        return '0'.substr($normalized, 2, 3).'-'.substr($normalized, 5);
    }
}
