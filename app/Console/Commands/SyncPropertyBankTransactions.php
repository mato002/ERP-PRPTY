<?php

namespace App\Console\Commands;

use App\Services\Property\BankCollections\BankTransactionSyncService;
use Illuminate\Console\Command;

class SyncPropertyBankTransactions extends Command
{
    protected $signature = 'property:sync-bank-transactions {provider} {--agent=} {--since=}';

    protected $description = 'Pull bank collection transactions through a registered provider adapter and reconcile them.';

    public function handle(BankTransactionSyncService $sync): int
    {
        $provider = strtolower(trim((string) $this->argument('provider')));
        $since = $this->option('since') ? (string) $this->option('since') : null;
        $agentUserId = $this->option('agent') ? (int) $this->option('agent') : null;

        try {
            $stats = $sync->sync($provider, $since, $agentUserId);
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(['Provider', 'Fetched', 'Matched', 'Unmatched', 'Duplicates', 'Failed'], [[
            $stats['provider'], $stats['fetched'], $stats['matched'], $stats['unmatched'], $stats['duplicates'], $stats['failed'],
        ]]);
        foreach (array_slice($stats['errors'], 0, 10) as $error) {
            $this->warn($error);
        }

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
