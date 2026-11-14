<?php

namespace App\Contracts\Property;

use App\DataTransferObjects\Property\NormalizedBankTransaction;
use App\DataTransferObjects\Property\BankProviderContext;

/** Provider adapters translate bank-specific APIs into the shared collections format. */
interface BankTransactionProvider
{
    public function key(): string;

    public function supportsPull(): bool;

    /** @return list<NormalizedBankTransaction> */
    public function fetchTransactions(?string $since, BankProviderContext $context): array;
}
