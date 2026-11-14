<?php

return [
    // Keep disabled until the taxpayer/device is approved and the chosen adapter passes KRA certification.
    'provider' => env('PROPERTY_ETIMS_PROVIDER', 'disabled'),
    'environment' => env('PROPERTY_ETIMS_ENVIRONMENT', 'sandbox'),
    'providers' => [
        'disabled' => App\Services\Property\Integrations\DisabledEtimsProvider::class,
        'local_sandbox' => App\Services\Property\Integrations\LocalEtimsSandboxProvider::class,
        // Register the certified OSCU/VSCU adapter here after its transport and credentials are supplied.
    ],
    'timeouts' => [
        'connect' => (int) env('PROPERTY_ETIMS_CONNECT_TIMEOUT', 10),
        'request' => (int) env('PROPERTY_ETIMS_REQUEST_TIMEOUT', 45),
    ],
];
