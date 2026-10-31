<?php

namespace App\Services\Subscriptions;

use App\Models\SubscriptionPackage;

class HybridPricing
{
    /** @return array{units:int,included_units:int,extra_units:int,base_monthly:float,extra_monthly:float,monthly_total:float,annual_total:float,first_payment:float} */
    public function quote(SubscriptionPackage $package, int $units, string $billingTerm = 'monthly', bool $onboarding = false): array
    {
        $included = max(0, (int) ($package->included_units ?? $package->max_units ?? $units));
        $extraUnits = max(0, $units - $included);
        $base = (float) $package->monthly_price_ksh;
        $extra = $extraUnits * (float) ($package->extra_unit_price_ksh ?? 0);
        $monthly = $base + $extra;
        $annual = (float) ($package->annual_price_ksh ?? ($base * 10)) + ($extra * 10); // Two months free, including additional units.
        $periodTotal = $billingTerm === 'annual' ? $annual : $monthly;
        $setup = $onboarding ? 5000.0 : 0.0;

        return [
            'units' => $units,
            'included_units' => $included,
            'extra_units' => $extraUnits,
            'base_monthly' => $base,
            'extra_monthly' => $extra,
            'monthly_total' => $monthly,
            'annual_total' => $annual,
            'first_payment' => $periodTotal + $setup,
            'onboarding' => $setup,
        ];
    }
}
