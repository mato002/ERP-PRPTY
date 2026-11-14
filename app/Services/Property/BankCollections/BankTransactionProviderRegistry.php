<?php

namespace App\Services\Property\BankCollections;

use App\Contracts\Property\BankTransactionProvider;
use RuntimeException;

final class BankTransactionProviderRegistry
{
    public function resolve(string $provider): BankTransactionProvider
    {
        $class = config('property_integrations.bank_transaction_providers.'.$provider);
        if (! is_string($class) || ! class_exists($class)) {
            throw new RuntimeException('No pull adapter is registered for bank provider ['.$provider.'].');
        }
        $adapter = app($class);
        if (! $adapter instanceof BankTransactionProvider || $adapter->key() !== $provider) {
            throw new RuntimeException('Bank adapter registration must implement the shared contract and match its provider key.');
        }

        return $adapter;
    }
}
