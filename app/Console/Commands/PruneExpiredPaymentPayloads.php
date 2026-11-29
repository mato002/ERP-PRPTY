<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

final class PruneExpiredPaymentPayloads extends Command
{
    protected $signature = 'payments:prune-expired-payloads';

    protected $description = 'Remove expired raw payment-import payloads while preserving normalized finance records';

    public function handle(): int
    {
        $owners = collect();
        $hasUnscopedRows = false;
        foreach ([['payments', 'agent_user_id'], ['pm_sms_ingests', 'agent_user_id']] as [$table, $column]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                $owners = $owners->merge(DB::table($table)->whereNotNull($column)->distinct()->pluck($column));
                $hasUnscopedRows = $hasUnscopedRows || DB::table($table)->whereNull($column)->exists();
            }
        }
        $owners = $owners->filter()->unique()->values();
        if ($hasUnscopedRows) {
            $owners->push(null);
        }
        $removed = ['bank_import_payloads' => 0, 'sms_payloads' => 0];

        foreach ($owners as $ownerId) {
            $rawProfile = null;
            if (Schema::hasTable('property_portal_settings') && Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
                $settingsQuery = DB::table('property_portal_settings')->where('key', 'agency_onboarding_profile_json');
                $rawProfile = $ownerId === null
                    ? $settingsQuery->whereNull('agent_user_id')->value('value')
                    : $settingsQuery->where('agent_user_id', (int) $ownerId)->value('value');
            }
            $profile = is_string($rawProfile) ? json_decode($rawProfile, true) : [];
            $months = max(1, min(120, (int) ($profile['retention_months'] ?? 84)));
            $cutoff = now()->subMonths($months);

            if (Schema::hasTable('payments') && Schema::hasColumn('payments', 'raw_payload')) {
                $query = DB::table('payments')->where('created_at', '<=', $cutoff);
                $query = $ownerId === null ? $query->whereNull('agent_user_id') : $query->where('agent_user_id', (int) $ownerId);
                $removed['bank_import_payloads'] += $query->whereNotNull('raw_payload')->update(['raw_payload' => null]);
            }
            if (Schema::hasTable('pm_sms_ingests') && Schema::hasColumn('pm_sms_ingests', 'payload')) {
                $query = DB::table('pm_sms_ingests')->where('created_at', '<=', $cutoff);
                $query = $ownerId === null ? $query->whereNull('agent_user_id') : $query->where('agent_user_id', (int) $ownerId);
                $hasRawMessage = Schema::hasColumn('pm_sms_ingests', 'raw_message');
                $hasSourceDevice = Schema::hasColumn('pm_sms_ingests', 'source_device');
                $changes = ['payload' => null];
                if ($hasRawMessage) $changes['raw_message'] = null;
                if ($hasSourceDevice) $changes['source_device'] = null;
                $removed['sms_payloads'] += (clone $query)->where(function ($where) use ($hasRawMessage, $hasSourceDevice): void {
                    $where->whereNotNull('payload');
                    if ($hasRawMessage) $where->orWhereNotNull('raw_message');
                    if ($hasSourceDevice) $where->orWhereNotNull('source_device');
                })->update($changes);
            }
        }

        Log::info('Expired raw payment payload retention completed', $removed + ['workspaces_processed' => $owners->count()]);
        $this->info('Removed '.$removed['bank_import_payloads'].' expired bank payload(s) and '.$removed['sms_payloads'].' expired SMS payload(s). Normalized transaction and ledger records were retained.');

        return self::SUCCESS;
    }
}
