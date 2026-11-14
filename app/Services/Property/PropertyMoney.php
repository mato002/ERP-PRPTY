<?php

namespace App\Services\Property;

final class PropertyMoney
{
    public static function kes(float|int|string|null $amount): string
    {
        return \App\Support\Property\OperatingRegion::formatMoney($amount);
    }

    public static function format(float|int|string|null $amount, ?string $currency = null): string
    {
        return \App\Support\Property\OperatingRegion::formatMoney($amount, $currency);
    }
}
