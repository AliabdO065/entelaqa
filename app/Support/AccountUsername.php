<?php

namespace App\Support;

final class AccountUsername
{
    public const PATTERN = '/\A[a-z][a-z0-9._-]{2,31}\z/';

    public static function normalize(string $value): string
    {
        return strtolower(trim($value));
    }

    public static function generate(string $role): string
    {
        return ($role === 'owner' ? 'teacher-' : 'student-').bin2hex(random_bytes(8));
    }
}
