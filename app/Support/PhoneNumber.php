<?php

namespace App\Support;

final class PhoneNumber
{
    /** Canonical E.164 syntax, not proof of ownership or carrier allocation. */
    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value) || mb_strlen($value) > 48) {
            return null;
        }
        $value = strtr(trim($value), array_combine(
            preg_split('//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY),
            str_split('01234567890123456789'),
        ));
        if (! preg_match('/\A[+0-9\s().-]+\z/u', $value)) {
            return null;
        }
        $value = preg_replace('/[\s().-]/u', '', $value);
        if (str_starts_with($value, '00')) {
            $value = '+'.substr($value, 2);
        } elseif (! str_starts_with($value, '+')) {
            if (! preg_match('/\A01[0125][0-9]{8}\z/', $value)) {
                return null;
            }
            $value = '+20'.substr($value, 1);
        }
        if (! preg_match('/\A\+[1-9][0-9]{7,14}\z/', $value)) {
            return null;
        }
        if (str_starts_with($value, '+20') && ! preg_match('/\A\+201[0125][0-9]{8}\z/', $value)) {
            return null;
        }

        return $value;
    }
}
