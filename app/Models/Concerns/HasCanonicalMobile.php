<?php

namespace App\Models\Concerns;

use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Casts\Attribute;
use InvalidArgumentException;

trait HasCanonicalMobile
{
    protected function mobile(): Attribute
    {
        return Attribute::make(set: function ($value) {
            // Tenant accounts may omit a mobile (they sign in by username); platform admins may not.
            if (($value === null || $value === '') && $this->mobileIsOptional()) {
                return null;
            }

            return PhoneNumber::normalize($value) ?? throw new InvalidArgumentException('A valid canonical mobile number is required.');
        });
    }

    protected function mobileIsOptional(): bool
    {
        return false;
    }
}
