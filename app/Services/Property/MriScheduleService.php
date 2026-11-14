<?php

namespace App\Services\Property;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class MriScheduleService
{
    public const RATE = 7.5;
    public const ANNUAL_MINIMUM = 288000.00;
    public const ANNUAL_MAXIMUM = 15000000.00;

    /** @return list<array{landlord_id:int,landlord:string,landlord_kra_pin:?string,property_id:int,property:string,property_type:string,month:int,gross_rent:float,annual_gross:float,mri_estimate:float,eligibility:string}> */
    public function build(int $year, array $agentUserIds): array
    {
        foreach (['pm_payments', 'pm_payment_allocations', 'pm_invoices', 'property_units', 'properties', 'property_landlord', 'users'] as $table) {
            if (! Schema::hasTable($table)) {
                return [];
            }
        }

        if (! Schema::hasColumn('properties', 'agent_user_id')
            || ! Schema::hasColumn('pm_payment_allocations', 'is_reversed')) {
            return [];
        }

        $query = DB::table('pm_payment_allocations as a')
            ->join('pm_payments as pay', 'pay.id', '=', 'a.pm_payment_id')
            ->join('pm_invoices as i', 'i.id', '=', 'a.pm_invoice_id')
            ->join('property_units as u', 'u.id', '=', 'i.property_unit_id')
            ->join('properties as p', 'p.id', '=', 'u.property_id')
            ->join('property_landlord as pl', 'pl.property_id', '=', 'p.id')
            ->join('users as landlord', 'landlord.id', '=', 'pl.user_id')
            ->where('pay.status', 'completed')
            ->where('i.invoice_type', 'rent')
            ->whereYear('pay.paid_at', $year)
            ->whereIn('p.agent_user_id', $agentUserIds)
            ->where(function ($query): void {
                $query->whereNull('a.is_reversed')->orWhere('a.is_reversed', false);
            });

        $groupBy = ['landlord.id', 'landlord.name'];
        if (Schema::hasTable('pm_landlord_portal_profiles') && Schema::hasColumn('pm_landlord_portal_profiles', 'kra_pin')) {
            $query->leftJoin('pm_landlord_portal_profiles as landlord_profile', 'landlord_profile.user_id', '=', 'landlord.id')
                ->selectRaw('landlord_profile.kra_pin as landlord_kra_pin');
            $groupBy[] = 'landlord_profile.kra_pin';
        } else {
            $query->selectRaw('NULL as landlord_kra_pin');
        }

        $monthly = $query
            ->selectRaw('landlord.id as landlord_id, landlord.name as landlord, p.id as property_id, p.name as property, COALESCE(p.property_type, p.category, "") as property_type, MONTH(pay.paid_at) as month')
            ->selectRaw('SUM(a.amount * pl.ownership_percent / 100) as gross_rent')
            ->groupBy([...$groupBy, 'p.id', 'p.name', 'p.property_type', 'p.category', 'month'])
            ->orderBy('landlord.name')
            ->orderBy('p.name')
            ->orderBy('month')
            ->get();

        $monthly = $monthly->map(function ($row): object {
            $row->is_residential = self::isResidentialProperty((string) ($row->property_type ?? ''));

            return $row;
        });
        $annualTotals = $monthly->filter(fn ($row) => $row->is_residential)->groupBy('landlord_id')
            ->map(fn ($rows): float => round((float) $rows->sum('gross_rent'), 2));
        $isCurrentYear = $year === (int) now()->format('Y');

        return $monthly->map(function ($row) use ($annualTotals, $isCurrentYear): array {
            $annualGross = (float) ($annualTotals[$row->landlord_id] ?? 0);
            $withinBand = $annualGross > self::ANNUAL_MINIMUM && $annualGross <= self::ANNUAL_MAXIMUM;
            $aboveBand = $annualGross > self::ANNUAL_MAXIMUM;
            $eligibility = ! $row->is_residential
                ? 'Property type is not marked residential — verify before MRI use'
                : ($aboveBand
                ? 'Above annual MRI band — verify annual tax treatment'
                : ($isCurrentYear
                    ? 'Year-to-date — verify annual eligibility and taxpayer election'
                    : ($withinBand ? 'Within annual MRI band' : 'Below annual MRI band')));

            return [
                'landlord_id' => (int) $row->landlord_id,
                'landlord' => (string) $row->landlord,
                'landlord_kra_pin' => trim((string) ($row->landlord_kra_pin ?? '')) ?: null,
                'property_id' => (int) $row->property_id,
                'property' => (string) $row->property,
                'property_type' => (string) $row->property_type,
                'month' => (int) $row->month,
                'gross_rent' => round((float) $row->gross_rent, 2),
                'annual_gross' => $annualGross,
                'mri_estimate' => $row->is_residential && ($withinBand || $isCurrentYear) && ! $aboveBand
                    ? round((float) $row->gross_rent * self::RATE / 100, 2)
                    : 0.0,
                'eligibility' => $eligibility,
            ];
        })->all();
    }

    private static function isResidentialProperty(string $propertyType): bool
    {
        $type = strtolower(trim($propertyType));
        foreach (['residential', 'apartment', 'flat', 'house', 'maisonette', 'bungalow', 'bedsitter', 'studio'] as $residentialTerm) {
            if ($type !== '' && str_contains($type, $residentialTerm)) {
                return true;
            }
        }

        return false;
    }
}
