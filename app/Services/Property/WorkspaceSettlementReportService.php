<?php

namespace App\Services\Property;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class WorkspaceSettlementReportService
{
    /**
     * Calculate each row with the same settlement rules used by landlord payouts.
     * @param list<int>|null $agentWorkspaceIds
     * @param list<int>|null $allowedPropertyIds
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(array $definition, ?array $agentWorkspaceIds = null, ?array $allowedPropertyIds = null, ?int $landlordUserId = null): Collection
    {
        $month = now()->format('Y-m');
        $propertyFilter = null;
        $landlordFilter = $landlordUserId;
        foreach ($definition['filters'] as $filter) {
            if ($filter['field'] === 'period_month') {
                if ($filter['operator'] !== '=' || ! preg_match('/^\d{4}-\d{2}$/', $filter['value'])) throw \Illuminate\Validation\ValidationException::withMessages(['filters' => 'Settlement reports require an exact month in YYYY-MM format.']);
                $month = $filter['value'];
            }
            if ($filter['field'] === 'property_id' && $filter['operator'] === '=' && (int) $filter['value'] > 0) $propertyFilter = (int) $filter['value'];
            if ($landlordUserId === null && $filter['field'] === 'landlord_id' && $filter['operator'] === '=' && (int) $filter['value'] > 0) $landlordFilter = (int) $filter['value'];
        }
        $propertyIds = $allowedPropertyIds;
        if ($propertyIds === null) {
            $query = DB::table('properties')->whereIn('agent_user_id', $agentWorkspaceIds ?? []);
            $propertyIds = $query->pluck('id')->map(fn ($id) => (int) $id)->all();
        }
        if ($propertyFilter !== null) $propertyIds = array_values(array_intersect($propertyIds, [$propertyFilter]));
        if ($propertyIds === []) return collect();

        $links = DB::table('property_landlord as pl')->join('properties as p', 'p.id', '=', 'pl.property_id')->join('users as owner', 'owner.id', '=', 'pl.user_id')
            ->whereIn('pl.property_id', $propertyIds)->when($landlordFilter, fn ($q) => $q->where('pl.user_id', $landlordFilter))
            ->select(['pl.user_id as landlord_id', 'p.id as property_id', 'p.name as property', 'owner.name as landlord'])->orderBy('p.name')->orderBy('owner.name')->get();
        $periodStart = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();
        $settlements = app(LandlordSettlementService::class);
        $rows = $links->map(function ($link) use ($settlements, $periodStart, $periodEnd, $month): array {
            $result = $settlements->buildSettlement((int) $link->property_id, (int) $link->landlord_id, $periodStart->copy(), $periodEnd->copy());
            return [
                'period_month' => $month,
                'property_id' => (int) $link->property_id,
                'landlord_id' => (int) $link->landlord_id,
                'property' => (string) $link->property,
                'landlord' => (string) $link->landlord,
                'gross_collected' => (float) ($result['owner_collected']['total'] ?? 0),
                'security_deposit_received' => round(collect($result['additions'] ?? [])->sum('amount') * ((float) ($result['ownership_percent'] ?? 100) / 100), 2),
                'commission_deducted' => round((float) ($result['management_fee'] ?? 0) + (float) ($result['management_vat'] ?? 0), 2),
                'deductions' => (float) ($result['deductions_total'] ?? 0),
                'closing_balance' => (float) ($result['closing_balance'] ?? 0),
                'net_payout_due' => (float) ($result['net_amount_due'] ?? 0),
            ];
        });
        foreach ($definition['filters'] as $filter) {
            if ($filter['field'] === 'period_month' || ($filter['field'] === 'property_id' && $filter['operator'] === '=') || ($filter['field'] === 'landlord_id' && $landlordUserId === null && $filter['operator'] === '=')) continue;
            $rows = $rows->filter(function (array $row) use ($filter): bool {
                $actual = $row[$filter['field']] ?? null;
                $expected = $filter['value'];
                return match ($filter['operator']) {
                    'contains' => str_contains(mb_strtolower((string) $actual), mb_strtolower((string) $expected)),
                    '=' => (string) $actual === (string) $expected,
                    '!=' => (string) $actual !== (string) $expected,
                    '>' => (float) $actual > (float) $expected,
                    '>=' => (float) $actual >= (float) $expected,
                    '<' => (float) $actual < (float) $expected,
                    '<=' => (float) $actual <= (float) $expected,
                    default => true,
                };
            });
        }
        if ($definition['aggregate'] !== '') {
            $rows = $rows->groupBy(fn (array $row) => (string) ($row[$definition['group_by']] ?? ''))
                ->map(function (Collection $group, string $key) use ($definition): array {
                    $values = $definition['aggregate'] === 'count' ? [] : $group->pluck($definition['measure'])->map(fn ($value) => (float) $value)->all();
                    $value = match ($definition['aggregate']) {
                        'count' => $group->count(), 'sum' => array_sum($values), 'avg' => count($values) ? array_sum($values) / count($values) : 0,
                        'min' => count($values) ? min($values) : 0, 'max' => count($values) ? max($values) : 0,
                        default => 0,
                    };
                    return ['group_value' => $key, 'aggregate_value' => $value];
                })->values();
        }
        return $rows->values();
    }
}
