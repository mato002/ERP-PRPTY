<?php

namespace App\Services\Property\BankCollections;

use App\Contracts\Property\BankTransactionProvider;
use App\DataTransferObjects\Property\NormalizedBankTransaction;
use App\DataTransferObjects\Property\BankProviderContext;
use App\Services\EquityBankService;
use Carbon\CarbonImmutable;
use RuntimeException;

final class EquityBankTransactionProvider implements BankTransactionProvider
{
    public function __construct(private readonly EquityBankService $equity) {}

    public function key(): string
    {
        return 'equity';
    }

    public function supportsPull(): bool
    {
        return true;
    }

    public function fetchTransactions(?string $since, BankProviderContext $context): array
    {
        $result = $context->connectionId && $context->credentials !== []
            ? $this->equity->fetchTransactionsForConnection($context->credentials, $since)
            : $this->equity->fetchTransactions($since);
        if (! ($result['ok'] ?? false)) {
            throw new RuntimeException((string) ($result['message'] ?? 'Equity transaction fetch failed.'));
        }

        return array_values(array_map(static function (array $row): NormalizedBankTransaction {
            $date = $row['transaction_date'] ?? now();

            return new NormalizedBankTransaction(
                provider: 'equity',
                transactionId: (string) ($row['transaction_id'] ?? ''),
                amount: (float) ($row['amount'] ?? 0),
                currency: strtoupper((string) ($row['currency'] ?? 'KES')),
                accountNumber: isset($row['account_number']) ? (string) $row['account_number'] : null,
                payerName: isset($row['payer_name']) ? (string) $row['payer_name'] : null,
                payerPhone: isset($row['phone']) ? (string) $row['phone'] : null,
                reference: isset($row['reference']) ? (string) $row['reference'] : null,
                occurredAt: CarbonImmutable::parse($date),
                raw: is_array($row['raw_payload'] ?? null) ? $row['raw_payload'] : $row,
            );
        }, (array) ($result['transactions'] ?? [])));
    }
}
