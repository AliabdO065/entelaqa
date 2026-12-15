<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class MeetingUrl implements ValidationRule
{
    public static function valid(mixed $value): bool
    {
        if (! is_string($value) || strlen($value) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $value) || ! filter_var($value, FILTER_VALIDATE_URL)) {
            return false;
        }
        $url = parse_url($value);
        $host = strtolower($url['host'] ?? '');

        return ($url['scheme'] ?? '') === 'https' && ! isset($url['user']) && ! isset($url['pass']) && ! isset($url['fragment']) && (! isset($url['port']) || $url['port'] === 443)
         && str_contains($host, '.') && ! filter_var($host, FILTER_VALIDATE_IP) && preg_match('/\A[a-z0-9]+(?:[a-z0-9.-]*[a-z0-9])?\z/', $host)
         && ! preg_match('/(?:^|\.)(localhost|local|internal|test|invalid)\z/', $host);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! self::valid($value)) {
            $fail(__('academic.meeting_invalid'));
        }
    }
}
