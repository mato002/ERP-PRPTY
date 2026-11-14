<?php

namespace App\Services\Property\BankCollections;

use App\Services\Property\PropertyBankTransactionIngestService;
use App\DataTransferObjects\Property\BankProviderContext;
use App\Models\PmBankApiConnection;
use RuntimeException;

final class BankTransactionSyncService
{
    public function __construct(
        private readonly BankTransactionProviderRegistry $providers,
        private readonly PropertyBankTransactionIngestService $ingest,
    ) {}

    /** @return array{provider:string,fetched:int,matched:int,unmatched:int,duplicates:int,failed:int,errors:list<string>} */
    public function sync(string $provider, ?string $since = null, ?int $agentUserId = null): array
    {
        $adapter = $this->providers->resolve($provider);
        if (! $adapter->supportsPull()) {
            throw new RuntimeException('The selected bank adapter does not support transaction pulls.');
        }
        $connection = $agentUserId !== null
            ? PmBankApiConnection::query()->where('agent_user_id', $agentUserId)->where('provider', $provider)->first()
            : null;
        if ($connection && $connection->status !== 'active') {
            throw new RuntimeException('This workspace bank connection is not active.');
        }
        if ($provider !== 'equity' && ! $connection) {
            throw new RuntimeException('Configure this bank provider for the workspace before running a sync.');
        }
        $context = new BankProviderContext(
            provider: $provider,
            agentUserId: $agentUserId,
            environment: (string) ($connection?->environment ?? 'sandbox'),
            credentials: (array) ($connection?->connection_config ?? []),
            settings: [],
            connectionId: $connection?->id ? (int) $connection->id : null,
        );
        $transactions = $adapter->fetchTransactions($since, $context);
        $stats = ['provider' => $provider, 'fetched' => count($transactions), 'matched' => 0, 'unmatched' => 0, 'duplicates' => 0, 'failed' => 0, 'errors' => []];

        foreach ($transactions as $transaction) {
            try {
                $result = $this->ingest->ingestNormalized($transaction, $agentUserId);
                if (! ($result['ok'] ?? false)) {
                    $stats['failed']++;
                    $stats['errors'][] = (string) ($result['message'] ?? 'Transaction ingest failed.');
                } elseif ($result['duplicate'] ?? false) {
                    $stats['duplicates']++;
                } elseif ($result['matched'] ?? false) {
                    $stats['matched']++;
                } else {
                    $stats['unmatched']++;
                }
            } catch (\Throwable $exception) {
                $stats['failed']++;
                $stats['errors'][] = $exception->getMessage();
            }
        }

        return $stats;
    }
}
