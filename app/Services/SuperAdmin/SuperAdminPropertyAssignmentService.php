<?php

namespace App\Services\SuperAdmin;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class SuperAdminPropertyAssignmentService
{
    /** @return Collection<int, object> */
    public function propertiesAvailableForAssignment(int $adminId): Collection
    {
        if (! Schema::hasTable('properties') || ! Schema::hasColumn('properties', 'agent_user_id')) {
            return collect();
        }

        return DB::table('properties as p')
            ->leftJoin('users as owner', 'owner.id', '=', 'p.agent_user_id')
            ->where(function ($query) use ($adminId): void {
                $query->where('p.agent_user_id', $adminId)->orWhere('owner.property_portal_role', 'agent');
            })
            ->orderBy('p.name')
            ->get(['p.id', 'p.name', 'p.code', 'p.city', 'owner.name as managing_agent_name']);
    }

    /** @return array{property:string, units:int, tenants:int, invoices:int, payments:int, related_records:int} */
    public function assign(int $propertyId, int $adminId, int $agentId): array
    {
        $property = DB::table('properties')->where('id', $propertyId)->first();
        $fromAgentId = (int) ($property->agent_user_id ?? 0);
        $sourceIsAvailable = $fromAgentId === $adminId || User::query()->whereKey($fromAgentId)->where('property_portal_role', 'agent')->exists();
        abort_unless($property && $fromAgentId > 0 && $sourceIsAvailable, 404);

        $agent = User::query()
            ->whereKey($agentId)
            ->where('property_portal_role', 'agent')
            ->firstOrFail();

        if ((int) $agent->id === $fromAgentId) {
            throw ValidationException::withMessages(['agent_id' => 'This property is already assigned to that agent.']);
        }

        $unitIds = Schema::hasTable('property_units') && Schema::hasColumn('property_units', 'property_id')
            ? DB::table('property_units')->where('property_id', $propertyId)->pluck('id')->map(fn ($id): int => (int) $id)->all()
            : [];
        $tenantIds = $this->tenantIdsFor($propertyId, $unitIds);
        $invoiceIds = $this->invoiceIdsFor($propertyId, $unitIds);
        $paymentIds = $this->paymentIdsFor($invoiceIds, $tenantIds);

        $this->assertTenantsBelongOnlyToProperty($tenantIds, $unitIds);
        $tenantMerges = $this->tenantMergeMap($tenantIds, $fromAgentId, $agentId);
        $this->assertImportedRecordsAvailable($propertyId, $agentId);

        $counts = [
            'property' => (string) $property->name,
            'units' => count($unitIds),
            'tenants' => 0,
            'invoices' => 0,
            'payments' => 0,
            'related_records' => 0,
        ];

        DB::transaction(function () use ($propertyId, $fromAgentId, $agent, $unitIds, $tenantIds, $tenantMerges, $invoiceIds, $paymentIds, &$counts): void {
            $propertyMoved = DB::table('properties')
                ->where('id', $propertyId)
                ->where('agent_user_id', $fromAgentId)
                ->update(['agent_user_id' => (int) $agent->id]);
            if ($propertyMoved !== 1) {
                throw ValidationException::withMessages(['property_id' => 'The property assignment changed while you were confirming. Refresh the page and try again.']);
            }
            $counts['related_records'] += $propertyMoved;

            $counts['tenants'] += $this->moveTenantRecords($tenantIds, $tenantMerges, $fromAgentId, (int) $agent->id);
            $counts['invoices'] += $this->moveByForeignIds('pm_invoices', 'property_unit_id', $unitIds, $fromAgentId, (int) $agent->id);
            $counts['invoices'] += $this->moveByForeignIds('pm_invoices', 'property_id', [$propertyId], $fromAgentId, (int) $agent->id);
            $counts['payments'] += $this->moveIds('pm_payments', $paymentIds, $fromAgentId, (int) $agent->id);

            $counts['related_records'] += $this->moveWorkspaceRowsReferencing('properties', [$propertyId], $fromAgentId, (int) $agent->id);
            $counts['related_records'] += $this->moveWorkspaceRowsReferencing('property_units', $unitIds, $fromAgentId, (int) $agent->id);

            if (Schema::hasTable('property_workspace_custom_field_values')) {
                $counts['related_records'] += DB::table('property_workspace_custom_field_values')
                    ->where('agent_user_id', $fromAgentId)
                    ->where('module', 'portfolio')
                    ->where('record_type', 'property')
                    ->where('record_id', $propertyId)
                    ->update(['agent_user_id' => (int) $agent->id]);

                if ($unitIds !== []) {
                    $counts['related_records'] += DB::table('property_workspace_custom_field_values')
                        ->where('agent_user_id', $fromAgentId)
                        ->whereIn('record_id', $unitIds)
                        ->where('record_type', 'App\\Models\\PropertyUnit')
                        ->update(['agent_user_id' => (int) $agent->id]);
                }
            }

            $counts['related_records'] += $this->movePropertyJournalBatches($propertyId, $fromAgentId, (int) $agent->id);
        });

        return $counts;
    }

    /** @param list<int> $unitIds @return list<int> */
    private function tenantIdsFor(int $propertyId, array $unitIds): array
    {
        $ids = [];
        if (Schema::hasTable('pm_tenants') && Schema::hasColumn('pm_tenants', 'property_id')) {
            $ids = DB::table('pm_tenants')->where('property_id', $propertyId)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        }

        if ($unitIds !== [] && Schema::hasTable('pm_leases') && Schema::hasTable('pm_lease_unit')) {
            $ids = array_merge($ids, DB::table('pm_leases as l')
                ->join('pm_lease_unit as lu', 'lu.pm_lease_id', '=', 'l.id')
                ->whereIn('lu.property_unit_id', $unitIds)
                ->pluck('l.pm_tenant_id')->map(fn ($id): int => (int) $id)->all());
        }

        if ($unitIds !== [] && Schema::hasTable('pm_invoices') && Schema::hasColumn('pm_invoices', 'property_unit_id')
            && Schema::hasColumn('pm_invoices', 'pm_tenant_id')) {
            $ids = array_merge($ids, DB::table('pm_invoices')->whereIn('property_unit_id', $unitIds)->pluck('pm_tenant_id')->map(fn ($id): int => (int) $id)->all());
        }

        return array_values(array_unique(array_filter($ids)));
    }

    /** @param list<int> $unitIds @return list<int> */
    private function invoiceIdsFor(int $propertyId, array $unitIds): array
    {
        if (! Schema::hasTable('pm_invoices')) {
            return [];
        }

        $query = DB::table('pm_invoices');
        $hasFilter = false;
        if (Schema::hasColumn('pm_invoices', 'property_id')) {
            $query->where('property_id', $propertyId);
            $hasFilter = true;
        }
        if ($unitIds !== [] && Schema::hasColumn('pm_invoices', 'property_unit_id')) {
            $method = $hasFilter ? 'orWhereIn' : 'whereIn';
            $query->{$method}('property_unit_id', $unitIds);
            $hasFilter = true;
        }

        return $hasFilter ? $query->pluck('id')->map(fn ($id): int => (int) $id)->unique()->values()->all() : [];
    }

    /** @param list<int> $invoiceIds @param list<int> $tenantIds @return list<int> */
    private function paymentIdsFor(array $invoiceIds, array $tenantIds): array
    {
        if (! Schema::hasTable('pm_payments')) {
            return [];
        }

        $ids = [];
        if ($invoiceIds !== [] && Schema::hasTable('pm_payment_allocations')
            && Schema::hasColumn('pm_payment_allocations', 'pm_invoice_id')
            && Schema::hasColumn('pm_payment_allocations', 'pm_payment_id')) {
            $ids = DB::table('pm_payment_allocations')->whereIn('pm_invoice_id', $invoiceIds)
                ->pluck('pm_payment_id')->map(fn ($id): int => (int) $id)->all();
        }
        if ($tenantIds !== [] && Schema::hasColumn('pm_payments', 'pm_tenant_id')) {
            $ids = array_merge($ids, DB::table('pm_payments')->whereIn('pm_tenant_id', $tenantIds)
                ->pluck('id')->map(fn ($id): int => (int) $id)->all());
        }

        return array_values(array_unique($ids));
    }

    /** @param list<int> $tenantIds @return array<int, int> source tenant id => existing agent tenant id */
    private function tenantMergeMap(array $tenantIds, int $fromId, int $agentId): array
    {
        if ($tenantIds === [] || ! Schema::hasTable('pm_tenants') || ! Schema::hasColumn('pm_tenants', 'agent_user_id')) {
            return [];
        }

        $identityColumns = array_values(array_filter(
            ['phone', 'email', 'national_id', 'account_number'],
            fn (string $column): bool => Schema::hasColumn('pm_tenants', $column),
        ));
        $mergeMap = [];

        foreach (DB::table('pm_tenants')->whereIn('id', $tenantIds)->get() as $sourceTenant) {
            $query = DB::table('pm_tenants')->where('agent_user_id', $agentId);
            $identities = [];
            foreach ($identityColumns as $column) {
                $value = trim((string) ($sourceTenant->{$column} ?? ''));
                if ($value === '') {
                    continue;
                }
                $identities[$column] = $value;
            }
            if ($identities === []) {
                continue;
            }
            $query->where(function ($identityQuery) use ($identities): void {
                $first = true;
                foreach ($identities as $column => $value) {
                    $method = $first ? 'where' : 'orWhere';
                    $identityQuery->{$method}($column, $value);
                    $first = false;
                }
            });

            $matches = $query->get();
            $matchIds = $matches->pluck('id')->map(fn ($id): int => (int) $id)->unique()->values();
            if ($matchIds->count() > 1) {
                throw ValidationException::withMessages([
                    'property_id' => 'A tenant matches more than one existing tenant in the selected agent workspace. Combine those tenant records first, then retry.',
                ]);
            }
            if ($matchIds->isEmpty()) {
                continue;
            }

            $targetTenant = $matches->first();
            $sourceUserId = (int) ($sourceTenant->user_id ?? 0);
            $targetUserId = (int) ($targetTenant->user_id ?? 0);
            if ($sourceUserId > 0 && $targetUserId > 0 && $sourceUserId !== $targetUserId) {
                throw ValidationException::withMessages([
                    'property_id' => 'The matching tenant has a different portal login. Resolve the two tenant logins before moving this property.',
                ]);
            }

            $mergeMap[(int) $sourceTenant->id] = (int) $targetTenant->id;
        }

        return $mergeMap;
    }

    /** @param list<int> $tenantIds @param array<int, int> $mergeMap */
    private function moveTenantRecords(array $tenantIds, array $mergeMap, int $fromId, int $toId): int
    {
        if ($tenantIds === [] || ! Schema::hasTable('pm_tenants') || ! Schema::hasColumn('pm_tenants', 'agent_user_id')) {
            return 0;
        }

        $moved = 0;
        foreach ($mergeMap as $sourceId => $targetId) {
            $source = DB::table('pm_tenants')->where('id', $sourceId)->first();
            $target = DB::table('pm_tenants')->where('id', $targetId)->first();
            if (! $source || ! $target) {
                continue;
            }

            if (Schema::hasColumn('pm_tenants', 'user_id') && empty($target->user_id) && ! empty($source->user_id)) {
                DB::table('pm_tenants')->where('id', $targetId)->update(['user_id' => $source->user_id]);
            }
            if (Schema::hasColumn('pm_tenants', 'notes')) {
                $notes = collect([(string) ($target->notes ?? ''), (string) ($source->notes ?? '')])->filter()->unique()->implode("\n\n");
                DB::table('pm_tenants')->where('id', $targetId)->update(['notes' => $notes !== '' ? $notes : null]);
            }

            $this->repointTenantReferences((int) $sourceId, (int) $targetId, $fromId, $toId);
            DB::table('pm_tenants')->where('id', $sourceId)->delete();
            $moved++;
        }

        $remainingIds = array_values(array_diff($tenantIds, array_map('intval', array_keys($mergeMap))));
        $moved += $this->moveIds('pm_tenants', $remainingIds, $fromId, $toId);

        return $moved;
    }

    private function repointTenantReferences(int $sourceId, int $targetId, int $fromId, int $toId): void
    {
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if ($table === 'pm_tenants' || ! Schema::hasTable($table)) {
                continue;
            }

            foreach (Schema::getForeignKeys($table) as $foreignKey) {
                if (($foreignKey['foreign_table'] ?? null) !== 'pm_tenants'
                    || ($foreignKey['foreign_columns'] ?? []) !== ['id']) {
                    continue;
                }
                foreach ($foreignKey['columns'] as $column) {
                    if (! Schema::hasColumn($table, $column)) {
                        continue;
                    }

                    if ($table === 'pm_tenant_credit_balances' && $column === 'pm_tenant_id') {
                        $targetBalance = DB::table($table)->where($column, $targetId)->first();
                        if (! $targetBalance) {
                            DB::table($table)->where($column, $sourceId)->update([$column => $targetId]);
                        } elseif (Schema::hasColumn($table, 'balance')) {
                            $sourceBalance = (float) (DB::table($table)->where($column, $sourceId)->value('balance') ?? 0);
                            if ($sourceBalance != 0.0) {
                                DB::table($table)->where($column, $targetId)->increment('balance', $sourceBalance);
                            }
                            DB::table($table)->where($column, $sourceId)->delete();
                        } else {
                            DB::table($table)->where($column, $sourceId)->delete();
                        }
                        continue;
                    }

                    $query = DB::table($table)->where($column, $sourceId);
                    if (Schema::hasColumn($table, 'agent_user_id')) {
                        $query->where(function ($scope) use ($fromId): void {
                            $scope->where('agent_user_id', $fromId)->orWhereNull('agent_user_id');
                        });
                        $query->update([$column => $targetId, 'agent_user_id' => $toId]);
                    } else {
                        $query->update([$column => $targetId]);
                    }
                }
            }
        }
    }

    /** @param list<int> $recordIds */
    private function moveWorkspaceRowsReferencing(string $parentTable, array $recordIds, int $fromId, int $toId): int
    {
        if ($recordIds === []) {
            return 0;
        }

        $moved = 0;
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if ($table === $parentTable || ! Schema::hasColumn($table, 'agent_user_id')) {
                continue;
            }

            foreach (Schema::getForeignKeys($table) as $foreignKey) {
                if (($foreignKey['foreign_table'] ?? null) !== $parentTable
                    || ($foreignKey['foreign_columns'] ?? []) !== ['id']) {
                    continue;
                }
                foreach ($foreignKey['columns'] as $column) {
                    $moved += (int) DB::table($table)
                        ->whereIn($column, $recordIds)
                        ->where(function ($scope) use ($fromId): void {
                            $scope->where('agent_user_id', $fromId)->orWhereNull('agent_user_id');
                        })
                        ->update(['agent_user_id' => $toId]);
                }
            }
        }

        return $moved;
    }

    /** @param list<int> $tenantIds @param list<int> $unitIds */
    private function assertTenantsBelongOnlyToProperty(array $tenantIds, array $unitIds): void
    {
        if ($tenantIds === []) {
            return;
        }

        $hasOtherPropertyLease = $unitIds !== []
            && Schema::hasTable('pm_leases')
            && Schema::hasTable('pm_lease_unit')
            && Schema::hasTable('property_units')
            && DB::table('pm_leases as l')
                ->join('pm_lease_unit as lu', 'lu.pm_lease_id', '=', 'l.id')
                ->join('property_units as pu', 'pu.id', '=', 'lu.property_unit_id')
                ->whereIn('l.pm_tenant_id', $tenantIds)
                ->whereNotIn('pu.id', $unitIds)
                ->exists();

        $hasOtherPropertyInvoice = Schema::hasTable('pm_invoices')
            && Schema::hasTable('property_units')
            && Schema::hasColumn('pm_invoices', 'property_unit_id')
            && Schema::hasColumn('pm_invoices', 'pm_tenant_id')
            && DB::table('pm_invoices as i')
                ->join('property_units as pu', 'pu.id', '=', 'i.property_unit_id')
                ->whereIn('i.pm_tenant_id', $tenantIds)
                ->whereNotIn('pu.id', $unitIds ?: [-1])
                ->exists();

        if ($hasOtherPropertyLease || $hasOtherPropertyInvoice) {
            throw ValidationException::withMessages([
                'property_id' => 'At least one tenant is also linked to another property. Move or separate that tenant record first, then assign this property.',
            ]);
        }
    }

    private function assertImportedRecordsAvailable(int $propertyId, int $agentId): void
    {
        foreach ([
            'pm_ezen_bills' => 'source_key',
            'pm_ezen_landlord_invoices' => 'source_key',
            'pm_ezen_payment_vouchers' => 'ezen_voucher_no',
        ] as $table => $keyColumn) {
            if (! Schema::hasTable($table)
                || ! Schema::hasColumn($table, 'property_id')
                || ! Schema::hasColumn($table, 'agent_user_id')
                || ! Schema::hasColumn($table, $keyColumn)) {
                continue;
            }

            $keys = DB::table($table)->where('property_id', $propertyId)
                ->whereNotNull($keyColumn)->where($keyColumn, '<>', '')
                ->pluck($keyColumn)->unique()->values()->all();
            if ($keys !== [] && DB::table($table)->where('agent_user_id', $agentId)->whereIn($keyColumn, $keys)->exists()) {
                throw ValidationException::withMessages([
                    'property_id' => 'An imported bill or voucher number is already used in the selected agent workspace. Resolve the duplicate before moving this property.',
                ]);
            }
        }
    }

    /** @param list<int> $ids */
    private function moveIds(string $table, array $ids, int $fromId, int $toId): int
    {
        if ($ids === [] || ! Schema::hasTable($table) || ! Schema::hasColumn($table, 'agent_user_id')) {
            return 0;
        }

        return (int) DB::table($table)
            ->whereIn('id', $ids)
            ->where(function ($query) use ($fromId): void {
                $query->where('agent_user_id', $fromId)->orWhereNull('agent_user_id');
            })
            ->update(['agent_user_id' => $toId]);
    }

    /** @param list<int> $ids */
    private function moveByForeignIds(string $table, string $column, array $ids, int $fromId, int $toId): int
    {
        if ($ids === [] || ! Schema::hasTable($table) || ! Schema::hasColumn($table, 'agent_user_id') || ! Schema::hasColumn($table, $column)) {
            return 0;
        }

        return (int) DB::table($table)
            ->whereIn($column, $ids)
            ->where(function ($query) use ($fromId): void {
                $query->where('agent_user_id', $fromId)->orWhereNull('agent_user_id');
            })
            ->update(['agent_user_id' => $toId]);
    }

    private function movePropertyJournalBatches(int $propertyId, int $fromId, int $toId): int
    {
        if (! Schema::hasTable('accounting_journal_lines') || ! Schema::hasTable('accounting_journal_batches')
            || ! Schema::hasColumn('accounting_journal_lines', 'property_id')
            || ! Schema::hasColumn('accounting_journal_lines', 'batch_id')
            || ! Schema::hasColumn('accounting_journal_lines', 'agent_user_id')
            || ! Schema::hasColumn('accounting_journal_batches', 'agent_user_id')) {
            return 0;
        }

        $batchIds = DB::table('accounting_journal_lines')
            ->where('property_id', $propertyId)
            ->distinct()
            ->pluck('batch_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        if ($batchIds === []) {
            return 0;
        }

        $unsafeBatchIds = DB::table('accounting_journal_lines')
            ->whereIn('batch_id', $batchIds)
            ->where(function ($query) use ($propertyId): void {
                $query->whereNull('property_id')->orWhere('property_id', '<>', $propertyId);
            })
            ->distinct()
            ->pluck('batch_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        $batchIds = array_values(array_diff($batchIds, $unsafeBatchIds));

        if ($batchIds === []) {
            return 0;
        }

        $movedLines = (int) DB::table('accounting_journal_lines')
            ->whereIn('batch_id', $batchIds)
            ->where('property_id', $propertyId)
            ->where('agent_user_id', $fromId)
            ->update(['agent_user_id' => $toId]);

        return $movedLines + $this->moveIds('accounting_journal_batches', $batchIds, $fromId, $toId);
    }
}
