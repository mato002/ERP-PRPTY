<?php

namespace App\Services;

use App\Models\PmInvoice;
use App\Models\PmLease;
use App\Models\PmTenant;
use App\Models\PropertyUnit;
use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Support\Facades\Schema;

class PaymentMatchingService
{
    /**
     * @param  array<string,mixed>  $transaction
     * @return array{tenant_id:int|null, matched_by:string|null, reason:string|null}
     */
    public function match(array $transaction, ?int $agentUserId = null, ?int $propertyId = null): array
    {
        $hasAgentColumn = Schema::hasColumn('pm_tenants', 'agent_user_id');

        $scopeTenants = function ($query) use ($agentUserId, $hasAgentColumn, $propertyId) {
            if ($agentUserId !== null && $agentUserId > 0 && $hasAgentColumn) {
                // Match the same workspace ownership rules as tenant listings:
                // tenants may belong through their company id or through a
                // lease/property relationship, even when their own owner id is
                // null or was stamped with a legacy user id.
                AgentWorkspaceScope::constrainAgentTenantAlias($query, 'pm_tenants', $agentUserId);
            }
            if ($propertyId !== null && $propertyId > 0) {
                $query->whereHas('units', fn ($uq) => $uq->withoutGlobalScopes()->where('property_units.property_id', $propertyId));
            }
        };

        $account = $this->normalizeReference((string) ($transaction['account_number'] ?? ''));
        if ($account !== '') {
            $q = PmTenant::query()->whereRaw('UPPER(REPLACE(REPLACE(REPLACE(account_number, " ", ""), "-", ""), "_", "")) = ?', [$account]);
            $scopeTenants($q);
            $tenants = $q->get();
            if ($tenants->count() === 1) {
                return ['tenant_id' => (int) $tenants->first()->id, 'matched_by' => 'account_number', 'reason' => null];
            }
            if ($tenants->count() > 1) {
                return [
                    'tenant_id' => null,
                    'matched_by' => null,
                    'reason' => 'Multiple tenants share this account number; narrow with agent_user_id or fix data.',
                ];
            }

            $unitMatch = $this->matchByUnitOrHouseCode($account, $agentUserId, $propertyId);
            if ($unitMatch['tenant_id'] !== null || $unitMatch['reason'] !== null) {
                return $unitMatch;
            }
        }

        $payerName = trim((string) ($transaction['payer_name'] ?? $transaction['sender_name'] ?? ''));
        if ($payerName !== '' && ($transaction['prefer_payer_name'] ?? false) === true) {
            $nameMatch = $this->matchByExactTenantName($payerName, $agentUserId, $scopeTenants);
            if ($nameMatch['tenant_id'] !== null || $nameMatch['reason'] !== null) {
                return $nameMatch;
            }
        }

        $phone = $this->normalizePhone((string) ($transaction['phone'] ?? ''));
        if ($phone !== '') {
            $phoneCandidates = $this->phoneCandidates($phone);
            $q = PmTenant::query()
                ->where(function ($outer) use ($phoneCandidates) {
                    foreach ($phoneCandidates as $candidate) {
                        $outer->orWhereRaw('REPLACE(REPLACE(REPLACE(phone, " ", ""), "-", ""), "+", "") = ?', [$candidate]);
                    }
                });
            $scopeTenants($q);
            $tenants = $q->get();
            if ($tenants->count() === 1) {
                return ['tenant_id' => (int) $tenants->first()->id, 'matched_by' => 'phone', 'reason' => null];
            }
            if ($tenants->count() > 1) {
                return [
                    'tenant_id' => null,
                    'matched_by' => null,
                    'reason' => 'Multiple tenants share this phone; pass agent_user_id on ingest or fix data.',
                ];
            }
        }

        if ($payerName !== '') {
            $nameMatch = $this->matchByExactTenantName($payerName, $agentUserId, $scopeTenants);
            if ($nameMatch['tenant_id'] !== null || $nameMatch['reason'] !== null) {
                return $nameMatch;
            }
        }

        $reference = $this->normalizeReference((string) ($transaction['reference'] ?? ''));
        if ($reference !== '' && $reference !== $account) {
            $unitMatch = $this->matchByUnitOrHouseCode($reference, $agentUserId, $propertyId);
            if ($unitMatch['tenant_id'] !== null || $unitMatch['reason'] !== null) {
                return $unitMatch;
            }
        }

        if ($reference !== '') {
            $q = PmInvoice::query()
                ->withoutGlobalScope('agent_workspace')
                ->whereNull('deleted_at')
                ->whereRaw('UPPER(REPLACE(REPLACE(REPLACE(invoice_no, " ", ""), "-", ""), "_", "")) = ?', [$reference])
                ->whereNotNull('pm_tenant_id')
                ->with('tenant');

            if ($agentUserId !== null && $agentUserId > 0 && $hasAgentColumn) {
                $q->whereHas('tenant', fn ($tq) => $tq->where('agent_user_id', $agentUserId));
            }
            if ($propertyId !== null && $propertyId > 0) {
                $q->whereHas('tenant.units', fn ($uq) => $uq->withoutGlobalScopes()->where('property_units.property_id', $propertyId));
            }

            $invoices = $q->get();
            if ($invoices->count() === 1) {
                $tid = (int) $invoices->first()->pm_tenant_id;

                return ['tenant_id' => $tid > 0 ? $tid : null, 'matched_by' => 'reference', 'reason' => null];
            }
            if ($invoices->count() > 1) {
                return [
                    'tenant_id' => null,
                    'matched_by' => null,
                    'reason' => 'Multiple invoices share this reference; fix invoice numbers.',
                ];
            }
        }

        return ['tenant_id' => null, 'matched_by' => null, 'reason' => 'No tenant match by account number, unit/house code, phone, name, or reference'];
    }

    /**
     * Match by an exact normalized tenant name only when it is unique in the
     * agent's portfolio. Names are weaker than account/phone identifiers, so
     * fuzzy or ambiguous matches stay unmatched for review.
     *
     * @param  callable  $scopeTenants
     * @return array{tenant_id:int|null, matched_by:string|null, reason:string|null}
     */
    private function matchByExactTenantName(string $name, ?int $agentUserId, callable $scopeTenants): array
    {
        if (! Schema::hasColumn('pm_tenants', 'name')) {
            return ['tenant_id' => null, 'matched_by' => null, 'reason' => null];
        }

        $normalizedName = $this->normalizePersonName($name);
        if ($normalizedName === '') {
            return ['tenant_id' => null, 'matched_by' => null, 'reason' => null];
        }

        $query = PmTenant::query()->select(['id', 'name']);
        $scopeTenants($query);
        $tenants = $query->get();
        $matches = $tenants->filter(
            fn (PmTenant $tenant): bool => $this->normalizePersonName((string) $tenant->name) === $normalizedName
        )->values();

        if ($matches->count() === 1) {
            return ['tenant_id' => (int) $matches->first()->id, 'matched_by' => 'name', 'reason' => null];
        }

        if ($matches->count() > 1) {
            return [
                'tenant_id' => null,
                'matched_by' => null,
                'reason' => 'Multiple tenants have this payer name; leave unmatched for manual review.',
            ];
        }

        // SMS and tenant records can contain different numbers of name parts,
        // e.g. tenant "Thomas Amunga" vs SMS payer "Thomas Amunga Otieno".
        // Accept token containment only when at least two complete name tokens
        // overlap and the match identifies one tenant in the scoped workspace.
        $payerParts = array_values(array_unique(explode(' ', $normalizedName)));
        if (count($payerParts) >= 2) {
            $tokenMatches = $tenants->filter(function (PmTenant $tenant) use ($payerParts): bool {
                $tenantParts = array_values(array_unique(explode(
                    ' ',
                    $this->normalizePersonName((string) $tenant->name)
                )));
                $shorterCount = min(count($tenantParts), count($payerParts));

                return $shorterCount >= 2
                    && count(array_intersect($tenantParts, $payerParts)) === $shorterCount;
            })->values();

            if ($tokenMatches->count() === 1) {
                return ['tenant_id' => (int) $tokenMatches->first()->id, 'matched_by' => 'name_tokens', 'reason' => null];
            }

            if ($tokenMatches->count() > 1) {
                return [
                    'tenant_id' => null,
                    'matched_by' => null,
                    'reason' => 'Multiple tenants share the payer name tokens; leave unmatched for manual review.',
                ];
            }
        }

        return ['tenant_id' => null, 'matched_by' => null, 'reason' => null];
    }

    private function normalizePersonName(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[^\pL\pN]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return trim($value);
    }

    /**
     * Match BillRef patterns like HOUSE-A101, UNIT A14, A101, PROP/A101 against active lease units.
     *
     * @return array{tenant_id:int|null, matched_by:string|null, reason:string|null}
     */
    private function matchByUnitOrHouseCode(string $normalizedRef, ?int $agentUserId, ?int $propertyId = null): array
    {
        if ($normalizedRef === '' || ! Schema::hasTable('property_units') || ! Schema::hasTable('pm_lease_unit')) {
            return ['tenant_id' => null, 'matched_by' => null, 'reason' => null];
        }

        $candidates = $this->unitLabelCandidates($normalizedRef);
        if ($candidates === []) {
            return ['tenant_id' => null, 'matched_by' => null, 'reason' => null];
        }

        $hasAgentOnProperty = Schema::hasColumn('properties', 'agent_user_id');

        $unitQuery = PropertyUnit::query()
            ->withoutGlobalScopes()
            ->where(function ($q) use ($candidates) {
                foreach ($candidates as $candidate) {
                    $q->orWhereRaw(
                        'UPPER(REPLACE(REPLACE(REPLACE(label, " ", ""), "-", ""), "_", "")) = ?',
                        [$candidate]
                    );
                }
            });

        if ($agentUserId !== null && $agentUserId > 0 && $hasAgentOnProperty) {
            $unitQuery->whereHas('property', fn ($pq) => $pq->withoutGlobalScopes()->where('agent_user_id', $agentUserId));
        }
        if ($propertyId !== null && $propertyId > 0) {
            $unitQuery->where('property_id', $propertyId);
        }

        $units = $unitQuery->get(['id', 'label', 'property_id']);
        if ($units->isEmpty()) {
            return ['tenant_id' => null, 'matched_by' => null, 'reason' => null];
        }

        $tenantIds = [];
        foreach ($units as $unit) {
            $lease = PmLease::query()
                ->withoutGlobalScopes()
                ->where('status', PmLease::STATUS_ACTIVE)
                ->whereHas('units', fn ($uq) => $uq->withoutGlobalScopes()->where('property_units.id', $unit->id))
                ->orderByDesc('id')
                ->first(['id', 'pm_tenant_id']);

            if ($lease && (int) $lease->pm_tenant_id > 0) {
                $tenantIds[] = (int) $lease->pm_tenant_id;
            }
        }

        $tenantIds = array_values(array_unique($tenantIds));
        if (count($tenantIds) === 1) {
            return ['tenant_id' => $tenantIds[0], 'matched_by' => 'unit_label', 'reason' => null];
        }
        if (count($tenantIds) > 1) {
            return [
                'tenant_id' => null,
                'matched_by' => null,
                'reason' => 'Multiple active tenants match this house/unit code; use a unique account number.',
            ];
        }

        return ['tenant_id' => null, 'matched_by' => null, 'reason' => null];
    }

    /**
     * @return list<string>
     */
    private function unitLabelCandidates(string $normalizedRef): array
    {
        $ref = strtoupper($normalizedRef);
        $candidates = [$ref];

        // Strip common paybill prefixes: HOUSEA101, UNITA14, APTB4, FLAT12, ROOM3, TNT8890
        foreach (['HOUSE', 'UNIT', 'APT', 'APARTMENT', 'FLAT', 'ROOM', 'HSE', 'BLK', 'BLOCK'] as $prefix) {
            if (str_starts_with($ref, $prefix) && strlen($ref) > strlen($prefix)) {
                $candidates[] = substr($ref, strlen($prefix));
            }
        }

        // PROPNAME/A101 or PROPNAMEA101 trailing segment after last slash/dash already stripped
        if (preg_match('/([A-Z]*\d+[A-Z]*\d*)$/', $ref, $m)) {
            $candidates[] = $m[1];
        }

        return array_values(array_unique(array_filter($candidates, static fn (string $c): bool => strlen($c) >= 1)));
    }

    private function normalizePhone(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '0')) {
            return '254'.substr($digits, 1);
        }
        if (str_starts_with($digits, '7') || str_starts_with($digits, '1')) {
            return '254'.$digits;
        }

        return $digits;
    }

    /**
     * @return list<string>
     */
    private function phoneCandidates(string $normalized): array
    {
        $clean = preg_replace('/\D+/', '', $normalized) ?? '';
        if ($clean === '') {
            return [];
        }

        $candidates = [$clean];
        if (str_starts_with($clean, '254') && strlen($clean) >= 12) {
            $candidates[] = '0'.substr($clean, 3);
        } elseif (str_starts_with($clean, '0') && strlen($clean) >= 10) {
            $candidates[] = '254'.substr($clean, 1);
        }

        return array_values(array_unique(array_filter($candidates)));
    }

    private function normalizeReference(string $value): string
    {
        $clean = strtoupper(trim($value));

        return str_replace([' ', '-', '_'], '', $clean);
    }
}
