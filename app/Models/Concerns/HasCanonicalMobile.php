<?php

namespace App\Models\Concerns;

use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Casts\Attribute;
use InvalidArgumentException;

trait HasCanonicalMobile
{
    protected function mobile(): Attribute
    {
        return Attribute::make(set: fn ($value) => PhoneNumber::normalize($value)
            ?? throw new InvalidArgumentException('A valid canonical mobile number is required.'));
    }
}
