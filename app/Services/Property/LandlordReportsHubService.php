<?php

namespace App\Services\Property;

use App\Http\Controllers\Property\Landlord\LandlordPortalController;
use App\Http\Controllers\Property\Landlord\LandlordPortalWorkspaceController;
use Illuminate\Http\Request;

final class LandlordReportsHubService
{
    public const DEFAULT_PANEL = 'owner_statement';

    /**
     * @return array<string, array{title: string, description?: string|null}>
     */
    public static function panels(): array
    {
        return [
            'owner_statement' => ['title' => 'Owner statement'],
            'leases' => ['title' => 'Lease register'],
            'rent_roll' => ['title' => 'Rent roll'],
            'arrears' => ['title' => 'Arrears aging'],
            'income' => ['title' => 'Income'],
            'expenses' => ['title' => 'Expenses'],
            'cash_flow' => ['title' => 'Cash flow'],
            'water' => ['title' => 'Water billing'],
            'statement' => ['title' => 'Ledger detail'],
            'documents' => ['title' => 'Documents'],
        ];
    }

    /**
     * @return array<string, array{label: string, default: string, panels: list<string>}>
     */
    public static function panelGroups(): array
    {
        return [
            'financial' => [
                'label' => 'Financial',
                'default' => 'owner_statement',
                'panels' => ['owner_statement', 'income', 'expenses', 'cash_flow', 'statement'],
            ],
            'tenancy' => [
                'label' => 'Tenancy',
                'default' => 'leases',
                'panels' => ['leases', 'rent_roll', 'arrears', 'water'],
            ],
            'documents' => [
                'label' => 'Documents',
                'default' => 'documents',
                'panels' => ['documents'],
            ],
        ];
    }

    public static function groupForPanel(string $panel): string
    {
        foreach (self::panelGroups() as $groupKey => $group) {
            if (in_array($panel, $group['panels'], true)) {
                return $groupKey;
            }
        }

        return 'financial';
    }

    /**
     * @return list<string>
     */
    public static function panelsInGroup(string $groupKey): array
    {
        return self::panelGroups()[$groupKey]['panels'] ?? [];
    }

    public static function resolvePanel(?string $panel): string
    {
        $panel = trim((string) $panel);

        return array_key_exists($panel, self::panels()) ? $panel : self::DEFAULT_PANEL;
    }

    /**
     * @return array<string, mixed>
     */
    public function dataFor(string $panel, Request $request): array
    {
        if ($panel === 'water') return $this->waterData($request);
        $view = match ($panel) {
            'owner_statement' => app(LandlordPortalWorkspaceController::class)->ownerStatement($request, true),
            'leases' => app(LandlordPortalWorkspaceController::class)->leases($request, true),
            'rent_roll' => app(LandlordPortalWorkspaceController::class)->rentRoll($request, true),
            'arrears' => app(LandlordPortalWorkspaceController::class)->arrears($request, true),
            'income' => app(LandlordPortalController::class)->reportIncome($request, true),
            'expenses' => app(LandlordPortalController::class)->reportExpenses($request, true),
            'cash_flow' => app(LandlordPortalController::class)->reportCashFlow($request, true),
            'statement' => app(LandlordPortalController::class)->statement($request, true),
            'documents' => app(LandlordPortalController::class)->documents($request, true),
            default => app(LandlordPortalWorkspaceController::class)->ownerStatement($request, true),
        };

        return $view->getData();
    }

    private function waterData(Request $request): array
    {
        $propertyIds = \Illuminate\Support\Facades\DB::table('property_landlord')->where('user_id', $request->user()->id)->pluck('property_id');
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? (string) $request->query('month') : now()->format('Y-m');
        $query = \Illuminate\Support\Facades\DB::table('pm_water_readings as wr')
            ->join('property_units as u', 'u.id', '=', 'wr.property_unit_id')
            ->join('properties as p', 'p.id', '=', 'u.property_id')
            ->whereIn('p.id', $propertyIds)->where('wr.billing_month', $month);
        if ($request->filled('property_id') && $propertyIds->contains((int) $request->query('property_id'))) $query->where('p.id', (int) $request->query('property_id'));
        return ['waterReadings' => $query->select(['p.name as property','u.label as unit','wr.previous_reading','wr.current_reading','wr.units_used','wr.rate_per_unit','wr.amount','wr.status','wr.is_estimated','wr.is_meter_reset'])->orderBy('p.name')->orderBy('u.label')->get(), 'waterMonth' => $month];
    }
}
