<?php

namespace App\Support;

final class Money
{
    public static function units(string|int $value): int
    {
        if (! preg_match('/\A(-?)(\d+)(?:\.(\d{1,2}))?\z/', (string) $value, $m)) {
            throw new \InvalidArgumentException('Invalid decimal amount.');
        }
        $units = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '', 2, '0');

        return ($m[1] === '-' ? -1 : 1) * $units;
    }

    public static function decimal(int $units): string
    {
        $absolute = abs($units);

        return ($units < 0 ? '-' : '').intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
}
