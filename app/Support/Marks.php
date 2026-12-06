<?php

namespace App\Support;

/** Exact integer hundredths; no floating point arithmetic is used for grading. */
final class Marks
{
    public static function units(string|int $value): int
    {
        $parts = explode('.', (string) $value);

        return (int) $parts[0] * 100 + (int) str_pad($parts[1] ?? '', 2, '0');
    }

    public static function decimal(int $units): string
    {
        return intdiv($units, 100).'.'.str_pad((string) ($units % 100), 2, '0', STR_PAD_LEFT);
    }
}
