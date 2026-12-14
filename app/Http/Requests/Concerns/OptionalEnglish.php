<?php

namespace App\Http\Requests\Concerns;

use App\Support\BilingualInput;

trait OptionalEnglish
{
    public function validationData(): array
    {
        return BilingualInput::withArabicFallback(parent::validationData());
    }
}
