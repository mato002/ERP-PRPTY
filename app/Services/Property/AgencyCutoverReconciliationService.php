<?php

namespace App\Services\Property;

use App\Models\LeaseDepositLine;
use App\Models\PmLease;
use App\Models\PmLeaseDepositDeduction;
use App\Models\PmPayment;
use App\Models\PmPropertyTakeonBalance;
use App\Models\PmTenant;
use Illuminate\Support\Facades\Schema;

final class AgencyCutoverReconciliationService
{
    /** @return array<string, float|null> */
    public function totals(?string $cutoverDate = null): array
    {
        $leases = PmLease::query();
        if (Schema::hasColumn('pm_tenants', 'opening_arrears_amount')) {
            $tenantArrears = PmTenant::query()->where('opening_arrears_amount', '>', 0);
            if (Schema::hasColumn('pm_tenants', 'opening_arrears_status')) {
                $tenantArrears->where(function ($query): void { $query->whereNull('opening_arrears_status')->orWhereNotIn('opening_arrears_status', ['retired', 'superseded']); });
            }
            $arrears = (float) $tenantArrears->sum('opening_arrears_amount');
        } else {
            $arrears = (float) (clone $leases)->sum('opening_arrears_manual_total');
        }

        $deposits = null;
        if (Schema::hasTable('lease_deposit_lines')) {
            $lineLeaseIds = LeaseDepositLine::query()->whereHas('lease')->select('pm_lease_id')->distinct();
            $deposits = (float) LeaseDepositLine::query()->whereHas('lease')->sum('paid_amount');
            $fallbackLeases = (clone $leases)->whereNotIn('id', $lineLeaseIds);
            $deposits += (float) $fallbackLeases->sum('deposit_amount');
            if (Schema::hasTable('pm_lease_deposit_deductions')) {
                $deposits -= (float) PmLeaseDepositDeduction::query()->whereHas('lease')->whereIn('status', ['approved', 'posted'])->sum('amount');
            }
            $deposits = max(0, $deposits);
        }

        $landlordPayables = Schema::hasTable('pm_property_takeon_balances')
            ? (float) PmPropertyTakeonBalance::query()->sum('balance')
            : null;
        $paymentsInTransit = Schema::hasTable('pm_payments')
            ? (float) PmPayment::query()->where('status', PmPayment::STATUS_PENDING)
                ->when($cutoverDate, fn ($query) => $query->whereDate('created_at', '<=', $cutoverDate))->sum('amount')
            : null;

        return [
            'cutover_arrears_total' => round($arrears, 2),
            'cutover_deposits_total' => $deposits === null ? null : round($deposits, 2),
            'cutover_landlord_payables_total' => $landlordPayables === null ? null : round($landlordPayables, 2),
            'cutover_payments_in_transit_total' => $paymentsInTransit === null ? null : round($paymentsInTransit, 2),
        ];
    }
}
