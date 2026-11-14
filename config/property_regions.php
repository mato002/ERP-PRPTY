<?php

/** EAC operating defaults; tax rules and payment integrations are configured separately. */
return [
    'countries' => [
        'BI' => ['name' => 'Burundi', 'currency' => 'BIF', 'timezone' => 'Africa/Bujumbura', 'locale' => 'fr-BI', 'calling_code' => '+257', 'fraction_digits' => 0],
        'CD' => ['name' => 'Democratic Republic of the Congo', 'currency' => 'CDF', 'timezone' => 'Africa/Kinshasa', 'locale' => 'fr-CD', 'calling_code' => '+243', 'fraction_digits' => 2],
        'KE' => ['name' => 'Kenya', 'currency' => 'KES', 'timezone' => 'Africa/Nairobi', 'locale' => 'en-KE', 'calling_code' => '+254', 'fraction_digits' => 2],
        'RW' => ['name' => 'Rwanda', 'currency' => 'RWF', 'timezone' => 'Africa/Kigali', 'locale' => 'rw-RW', 'calling_code' => '+250', 'fraction_digits' => 0],
        'SO' => ['name' => 'Somalia', 'currency' => 'SOS', 'timezone' => 'Africa/Mogadishu', 'locale' => 'so-SO', 'calling_code' => '+252', 'fraction_digits' => 2],
        'SS' => ['name' => 'South Sudan', 'currency' => 'SSP', 'timezone' => 'Africa/Juba', 'locale' => 'en-SS', 'calling_code' => '+211', 'fraction_digits' => 2],
        'TZ' => ['name' => 'Tanzania', 'currency' => 'TZS', 'timezone' => 'Africa/Dar_es_Salaam', 'locale' => 'sw-TZ', 'calling_code' => '+255', 'fraction_digits' => 2],
        'UG' => ['name' => 'Uganda', 'currency' => 'UGX', 'timezone' => 'Africa/Kampala', 'locale' => 'en-UG', 'calling_code' => '+256', 'fraction_digits' => 0],
    ],
    'default_country' => env('PROPERTY_DEFAULT_COUNTRY', 'KE'),
];
