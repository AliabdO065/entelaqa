<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

final class AccountPasswords
{
    public static function rule(): Password
    {
        return Password::min(12)->mixedCase()->numbers();
    }

    public static function generate(): string
    {
        return 'Aa9!'.bin2hex(random_bytes(12));
    }
}
