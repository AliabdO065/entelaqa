<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

class InquiryTokens
{
    public function issue(?int $tenant): string
    {
        return Crypt::encryptString(json_encode(['tenant' => $tenant, 'issued' => now()->timestamp], JSON_THROW_ON_ERROR));
    }

    public function validate(string $value, ?int $tenant): bool
    {
        try {
            $data = json_decode(Crypt::decryptString($value), true, 8, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            $data = [];
        }
        if (! is_array($data) || ! array_key_exists('tenant', $data) || $data['tenant'] !== $tenant || ! is_int($data['issued'] ?? null) || $data['issued'] < now()->subHours(2)->timestamp || $data['issued'] > now()->timestamp) {
            throw ValidationException::withMessages(['form_token' => __('inquiries.invalid')]);
        }

        return now()->timestamp - $data['issued'] >= 2;
    }
}
