<?php

return [
    'bank_transaction_providers' => [
        'equity' => App\Services\Property\BankCollections\EquityBankTransactionProvider::class,
        // Add a provider-specific class when KCB, Co-op or another bank supplies its API contract.
    ],
];
