<?php

namespace App\Services\Property;

final class PhoneNumberNormalizer
{
    /**
     * Normalize Kenyan phone input to digits and use the 254 country prefix
     * when a local mobile number is supplied. Shared by onboarding and login
     * so equivalent local and international formats resolve consistently.
     */
    public function normalize(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '254')) {
            return $digits;
        }

        if (str_starts_with($digits, '0') && strlen($digits) >= 10) {
            return '254'.substr($digits, 1);
        }

        if (strlen($digits) === 9 && str_starts_with($digits, '7')) {
            return '254'.$digits;
        }

        return $digits;
    }
}
