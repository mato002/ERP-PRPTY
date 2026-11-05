<?php

/**
 * Integrated collection banks for the property portal.
 *
 * Agents pick their bank in Settings → Bank sync. Only providers listed here
 * appear in the UI. `sync_driver` indicates which backend pulls transactions;
 * others rely on webhooks / manual matching until a driver is added.
 */
return [
    'providers' => [
        'equity' => [
            'label' => 'Equity Bank',
            'auth_type' => 'oauth',
            'sync_driver' => 'equity',
            'setup_stage' => 'adapter_available',
            'connection_model' => 'OAuth / bank API onboarding',
            'onboarding_note' => 'Requires Equity-issued API credentials, endpoint details, and sandbox or production approval.',
            'supports_webhook' => true,
            'default_endpoints' => [
                'auth' => '/oauth/token',
                'transactions' => '/paybill/transactions',
                'balance' => '/accounts/balance',
            ],
        ],
        'kcb' => [
            'label' => 'KCB Bank',
            'auth_type' => 'api_key',
            'sync_driver' => null,
            'setup_stage' => 'onboarding_required',
            'connection_model' => 'Host-to-host / API onboarding',
            'onboarding_note' => 'Requires KCB-issued integration specifications, credentials, and connectivity approval.',
            'supports_webhook' => true,
            'default_endpoints' => [],
        ],
        'coop' => [
            'label' => 'Co-operative Bank',
            'auth_type' => 'api_key',
            'sync_driver' => null,
            'setup_stage' => 'onboarding_required',
            'connection_model' => 'COOP Connect / IPN onboarding',
            'onboarding_note' => 'Requires the bank API or IPN specification, credentials, and approved callback details.',
            'supports_webhook' => true,
            'default_endpoints' => [],
            'match_mode' => 'account_phone_name_with_phone',
            'notes' => 'One collection Till for the agency. Co-op IPN pushes each credit to /webhooks/property/payments/coop/ipn. Match by existing Ac/No first, then unique phone. Name is used only together with phone — never name alone.',
            // Empty until Co-op shares the source addresses that will call the IPN URL.
            'ipn_allowed_ips' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) env('COOP_IPN_ALLOWED_IPS', ''))
            ))),
        ],
        'im' => [
            'label' => 'I&M Bank',
            'auth_type' => 'api_key',
            'sync_driver' => null,
            'setup_stage' => 'onboarding_required',
            'connection_model' => 'Payment API gateway / host-to-host',
            'onboarding_note' => 'Requires bank-issued API details and the agreed secure connectivity setup.',
            'supports_webhook' => true,
            'default_endpoints' => [],
        ],
        'ncba' => [
            'label' => 'NCBA Bank',
            'auth_type' => 'api_key',
            'sync_driver' => null,
            'setup_stage' => 'onboarding_required',
            'connection_model' => 'Host-to-host / Instant Payment API',
            'onboarding_note' => 'Requires NCBA API specifications, credentials, and callback or connectivity approval.',
            'supports_webhook' => true,
            'default_endpoints' => [],
        ],
        'dtb' => [
            'label' => 'Diamond Trust Bank (DTB)',
            'auth_type' => 'api_key',
            'sync_driver' => null,
            'setup_stage' => 'onboarding_required',
            'connection_model' => 'API banking / collections',
            'onboarding_note' => 'Requires DTB API product selection, sandbox access, credentials, and callback specifications.',
            'supports_webhook' => true,
            'default_endpoints' => [],
        ],
        'stanbic' => [
            'label' => 'Stanbic Bank Kenya',
            'auth_type' => 'api_key',
            'sync_driver' => null,
            'setup_stage' => 'onboarding_required',
            'connection_model' => 'API developer portal / host-to-host',
            'onboarding_note' => 'Requires selected API product, sandbox credentials, and bank approval for production.',
            'supports_webhook' => true,
            'default_endpoints' => [],
        ],
        'absa' => [
            'label' => 'Absa Bank Kenya',
            'auth_type' => 'api_key',
            'sync_driver' => null,
            'setup_stage' => 'onboarding_required',
            'connection_model' => 'OAuth 2.0 / mutual TLS API',
            'onboarding_note' => 'Requires Absa developer registration, OAuth client details, and mutual TLS certificates.',
            'supports_webhook' => true,
            'default_endpoints' => [],
        ],
    ],
];
