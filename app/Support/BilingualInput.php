<?php

namespace App\Support;

/** Keep omitted translations usable without changing authored non-empty English. */
final class BilingualInput
{
    public static function withArabicFallback(array $data, int $depth = 0): array
    {
        if ($depth > 12) {
            return $data;
        }
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::withArabicFallback($value, $depth + 1);
            }
            if (! is_string($key) || ! is_string($value) || trim($value) === '') {
                continue;
            }
            $english = $key === 'ar' ? 'en' : (str_ends_with($key, '_ar') ? substr($key, 0, -3).'_en' : null);
            if ($english !== null && (! array_key_exists($english, $data) || $data[$english] === null || (is_string($data[$english]) && trim($data[$english]) === ''))) {
                $data[$english] = $value;
            }
        }

        return $data;
    }
}
