<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\DepositDefinition;
use App\Models\ExpenseDefinition;
use App\Models\LeaseDepositLine;
use App\Models\PmFinanceAuditLog;
use App\Models\PmInvoice;
use App\Models\PmLease;
use App\Models\PmLeaseDocument;
use App\Models\PmLeaseAmendment;
use App\Models\PmLeaseRentTerm;
use App\Models\PmTenantMoveoutCase;
use App\Models\PmLeaseDepositDeduction;
use App\Models\PmActivityLog;
use App\Models\PmPayment;
use App\Models\PmTenant;
use App\Models\PmUnitUtilityCharge;
use App\Models\PmUnitMovement;
use App\Models\Property;
use App\Models\PropertyPortalSetting;
use App\Models\PropertyUnit;
use Illuminate\Database\Eloquent\Builder;
use App\Services\Property\CarryForwardConsolidationService;
use App\Services\Property\FinanceBalanceSnapshotService;
use App\Services\Property\FinanceFirebreakService;
use App\Services\Property\PropertyActivityLogger;
use App\Services\Property\PropertyDashboardCache;
use App\Services\Property\PropertyMoney;
use App\Services\Property\PropertyCommunicationService;
use App\Support\Property\PropertyFilterCascadeCatalog;
use App\Support\Property\PhoneLink;
use App\Support\Property\WorkspaceRowAlert;
use App\Support\TabularExport;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Http\Controllers\Property\Concerns\RespondsWithPropertyFormModal;
use Illuminate\View\View;

class PmLeaseWebController extends Controller
{
    use RespondsWithPropertyFormModal;

    private const AUTO_ARREARS_PREFIX = '[Lease Opening Arrears]';

    private const AUTO_UTILITY_PREFIX = '[Lease Utility Expense]';

    private const AUTO_DEPOSIT_PREFIX = '[Lease Deposit Charge]';

    /**
     * @return array{
     *   stats: array<int,array{label:string,value:string,hint:string,href?:string}>,
     *   columns: array<int,string>,
     *   tableRows: array<int,array<int,mixed>>,
     *   expiryFilterTexts: array<int,string>
     * }
     */
    /**
     * @return array<string, mixed>
     */
    private function leaseListFiltersFromRequest(Request $request): array
    {
        return [
            'q' => trim((string) $request->query('q', '')),
            'status' => strtolower(trim((string) $request->query('status', ''))),
            'window' => trim((string) $request->query('window', '')),
            'pm_tenant_id' => max(0, (int) $request->query('pm_tenant_id', 0)),
            'property_id' => max(0, (int) $request->query('property_id', 0)),
            'unit_id' => max(0, (int) $request->query('unit_id', 0)),
            'term' => trim((string) $request->query('term', '')),
            'expiring' => trim((string) $request->query('expiring', '')),
            'carry_forward' => trim((string) $request->query('carry_forward', '')),
            'from' => trim((string) $request->query('from', '')),
            'to' => trim((string) $request->query('to', '')),
            'sort' => trim((string) $request->query('sort', 'start_date')),
            'dir' => strtolower(trim((string) $request->query('dir', 'desc'))) === 'asc' ? 'asc' : 'desc',
            'per_page' => $request->query('per_page', '100'),
        ];
    }

    private function applyLeaseSearchFilter(Builder $query, string $search): void
    {
        if ($search === '') {
            return;
        }

        $query->where(function (Builder $builder) use ($search): void {
            if (ctype_digit($search)) {
                $builder->where('pm_leases.id', (int) $search);
            }
            $builder->orWhereHas('pmTenant', function (Builder $tenantQuery) use ($search): void {
                $tenantQuery->where('name', 'like', '%'.$search.'%')
                    ->orWhere('phone', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            })->orWhereHas('units', function (Builder $unitQuery) use ($search): void {
                $unitQuery->where('label', 'like', '%'.$search.'%')
                    ->orWhereHas('property', function (Builder $propertyQuery) use ($search): void {
                        $propertyQuery->where('name', 'like', '%'.$search.'%');
                    });
            });
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyLeaseListFilters(Builder $query, array $filters, bool $applyStatus = true, bool $filterEndDate = false): void
    {
        $this->applyLeaseSearchFilter($query, (string) ($filters['q'] ?? ''));

        if ($applyStatus && ($filters['status'] ?? '') === 'upcoming') {
            $query->where('pm_leases.status', PmLease::STATUS_ACTIVE)
                ->whereDate('pm_leases.start_date', '>', now()->toDateString());
        } elseif ($applyStatus && ($filters['status'] ?? '') === PmLease::STATUS_ACTIVE) {
            $query->where('pm_leases.status', PmLease::STATUS_ACTIVE)
                ->whereDate('pm_leases.start_date', '<=', now()->toDateString());
        } elseif ($applyStatus && ($filters['status'] ?? '') !== '' && in_array($filters['status'], [
            PmLease::STATUS_DRAFT,
            PmLease::STATUS_EXPIRED,
            PmLease::STATUS_TERMINATED,
        ], true)) {
            $query->where('pm_leases.status', $filters['status']);
        }

        if (($filters['pm_tenant_id'] ?? 0) > 0) {
            $query->where('pm_leases.pm_tenant_id', (int) $filters['pm_tenant_id']);
        }

        app(PropertyFilterCascadeCatalog::class)->applyToLeaseQuery($query, $filters);

        if (($filters['term'] ?? '') === 'open_ended') {
            $query->whereNull('pm_leases.end_date');
        } elseif (($filters['term'] ?? '') === 'fixed') {
            $query->whereNotNull('pm_leases.end_date');
        }

        $expiring = (string) ($filters['expiring'] ?? '');
        if (in_array($expiring, ['within30', 'within60', 'within90'], true)) {
            $days = match ($expiring) {
                'within30' => 30,
                'within60' => 60,
                default => 90,
            };
            $query->where('pm_leases.status', PmLease::STATUS_ACTIVE)
                ->whereNotNull('pm_leases.end_date')
                ->whereDate('pm_leases.end_date', '>=', now()->toDateString())
                ->whereDate('pm_leases.end_date', '<=', now()->addDays($days)->toDateString());
        }

        $dateColumn = $filterEndDate ? 'pm_leases.end_date' : 'pm_leases.start_date';
        if (($filters['from'] ?? '') !== '') {
            $query->whereDate($dateColumn, '>=', $filters['from']);
        }
        if (($filters['to'] ?? '') !== '') {
            $query->whereDate($dateColumn, '<=', $filters['to']);
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyLeaseListSort(Builder $query, array $filters): void
    {
        $dir = ($filters['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $sort = (string) ($filters['sort'] ?? 'start_date');

        match ($sort) {
            'end_date' => $query->orderByRaw('pm_leases.end_date IS NULL')
                ->orderBy('pm_leases.end_date', $dir),
            'rent' => $query->orderBy('pm_leases.monthly_rent', $dir),
            'lease' => $query->orderBy('pm_leases.id', $dir),
            'tenant' => $query->leftJoin('pm_tenants', 'pm_tenants.id', '=', 'pm_leases.pm_tenant_id')
                ->orderBy('pm_tenants.name', $dir)
                ->select('pm_leases.*'),
            default => $query->orderBy('pm_leases.start_date', $dir)->orderBy('pm_leases.id', $dir),
        };
    }

    /**
     * Carry-forward list filter uses opening_arrears JSON rows only (see leaseCarryForwardTotal()).
     *
     * @param  array<string, mixed>  $filters
     */
    private function applyLeaseCarryForwardFilter(Builder $query, array $filters): void
    {
        $carryForward = (string) ($filters['carry_forward'] ?? '');
        if (! in_array($carryForward, ['yes', 'no'], true)) {
            return;
        }

        if (! Schema::hasColumn('pm_leases', 'opening_arrears')) {
            if ($carryForward === 'yes') {
                $query->whereRaw('1 = 0');
            }

            return;
        }

        $hasPositiveOpeningArrears = $this->leaseHasPositiveOpeningArrearsSql();

        if ($carryForward === 'yes') {
            $query->whereRaw($hasPositiveOpeningArrears);
        } else {
            $query->whereRaw('NOT ('.$hasPositiveOpeningArrears.')');
        }
    }

    private function leaseHasPositiveOpeningArrearsSql(): string
    {
        static $sql = null;

        if (is_string($sql)) {
            return $sql;
        }

        $indexUnions = collect(range(0, 49))
            ->map(fn (int $index): string => 'SELECT '.$index.' AS idx')
            ->implode(' UNION ALL ');

        $sql = <<<SQL
EXISTS (
    SELECT 1
    FROM (
        {$indexUnions}
    ) AS opening_arrears_indices
    WHERE JSON_EXTRACT(pm_leases.opening_arrears, CONCAT('\$[', opening_arrears_indices.idx, '].amount')) IS NOT NULL
      AND CAST(
          JSON_UNQUOTE(JSON_EXTRACT(pm_leases.opening_arrears, CONCAT('\$[', opening_arrears_indices.idx, '].amount')))
          AS DECIMAL(14, 2)
      ) > 0
)
SQL;

        return $sql;
    }

    /**
     * @return array<int, array{label: string, value: string, hint: string}>
     */
    private function leaseListStatsFromQuery(Builder $query): array
    {
        $today = now()->toDateString();
        $endingBy = now()->addDays(60)->toDateString();

        $aggregates = $this->prepareLeaseListStatsQuery($query)
            ->selectRaw('COUNT(*) as total_count')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN pm_leases.status = ? AND DATE(pm_leases.start_date) <= ? THEN 1 ELSE 0 END), 0) as active_count',
                [PmLease::STATUS_ACTIVE, $today]
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN pm_leases.status = ? AND DATE(pm_leases.start_date) > ? THEN 1 ELSE 0 END), 0) as upcoming_count',
                [PmLease::STATUS_ACTIVE, $today]
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN pm_leases.status = ? AND DATE(pm_leases.start_date) <= ? AND pm_leases.end_date IS NOT NULL AND DATE(pm_leases.end_date) >= ? AND DATE(pm_leases.end_date) <= ? THEN 1 ELSE 0 END), 0) as ending_soon_count',
                [PmLease::STATUS_ACTIVE, $today, $today, $endingBy]
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN pm_leases.status = ? THEN 1 ELSE 0 END), 0) as draft_count',
                [PmLease::STATUS_DRAFT]
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN pm_leases.status = ? THEN 1 ELSE 0 END), 0) as expired_count',
                [PmLease::STATUS_EXPIRED]
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN pm_leases.status = ? THEN 1 ELSE 0 END), 0) as terminated_count',
                [PmLease::STATUS_TERMINATED]
            )
            ->first();

        return [
            ['label' => 'All leases', 'value' => (string) (int) ($aggregates->total_count ?? 0), 'hint' => ''],
            ['label' => 'Active', 'value' => (string) (int) ($aggregates->active_count ?? 0), 'hint' => ''],
            ['label' => 'Upcoming', 'value' => (string) (int) ($aggregates->upcoming_count ?? 0), 'hint' => ''],
            ['label' => 'Ending ≤60d', 'value' => (string) (int) ($aggregates->ending_soon_count ?? 0), 'hint' => ''],
            ['label' => 'Draft', 'value' => (string) (int) ($aggregates->draft_count ?? 0), 'hint' => ''],
            ['label' => 'Expired', 'value' => (string) (int) ($aggregates->expired_count ?? 0), 'hint' => ''],
            ['label' => 'Terminated', 'value' => (string) (int) ($aggregates->terminated_count ?? 0), 'hint' => ''],
        ];
    }

    private function prepareLeaseListStatsQuery(Builder $query): Builder
    {
        $statsQuery = clone $query;
        $statsQuery->setEagerLoads([]);
        $statsQuery->reorder();

        return $statsQuery;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function paginateLeaseList(Builder $query, array $filters, int $perPage = 50): LengthAwarePaginator
    {
        $this->applyLeaseCarryForwardFilter($query, $filters);
        $perPage = min(50, \App\Support\ListPageSize::resolve($filters['per_page'] ?? null, 100));

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Cached create-form static config only (arrays/scalars — no Eloquent collections).
     *
     * @return array{
     *   leaseTemplate: string,
     *   leaseFields: array<string, array{enabled: bool, required: bool}>,
     *   openingArrearsTypeOptions: array<string, string>
     * }
     */
    private function leaseFormStaticContext(): array
    {
        return Cache::remember(
            PropertyDashboardCache::leasesFormContextKey(),
            300,
            fn (): array => [
                'leaseTemplate' => (string) PropertyPortalSetting::getWorkspaceValue('template_lease_text', ''),
                'leaseFields' => $this->leaseFieldConfig(),
                'openingArrearsTypeOptions' => $this->openingArrearsTypeOptions(),
            ]
        );
    }

    /**
     * @return array<string, string>
     */
    private function leaseFormEndpointUrls(): array
    {
        return [
            'tenants' => route('property.leases.form_tenants', absolute: false),
            'vacantUnits' => route('property.leases.form_vacant_units', absolute: false),
            'propertyRules' => route('property.leases.form_property_rules', absolute: false),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function leaseFormPageContext(Request $request): array
    {
        $selectedUnitId = max(0, (int) $request->query('unit_id', 0));
        $selectedPropertyId = max(0, (int) $request->query('property_id', 0));
        if ($selectedPropertyId <= 0 && $selectedUnitId > 0) {
            $selectedPropertyId = (int) PropertyUnit::query()->whereKey($selectedUnitId)->value('property_id');
        }

        return array_merge($this->leaseFormStaticContext(), [
            'leaseFormEndpoints' => $this->leaseFormEndpointUrls(),
            'leaseFormSelectedTenantId' => max(0, (int) $request->query('pm_tenant_id', 0)),
            'leaseFormSelectedUnitId' => $selectedUnitId,
            'leaseFormSelectedPropertyId' => $selectedPropertyId,
        ]);
    }

    public function formTenants(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $selectedTenantId = max(0, (int) $request->query('selected', 0));
        $limit = min(250, max(1, (int) $request->query('limit', 100)));

        $query = $this->selectableTenantsQuery()
            ->orderBy('name')
            ->limit($limit);

        if ($search !== '') {
            $query->where('name', 'like', '%'.$search.'%');
        }

        $tenants = $query->get(['id', 'name']);

        if ($selectedTenantId > 0 && ! $tenants->contains('id', $selectedTenantId)) {
            $selectedTenant = PmTenant::query()->find($selectedTenantId, ['id', 'name']);
            if ($selectedTenant) {
                $tenants->prepend($selectedTenant);
            }
        }

        return response()->json([
            'items' => $tenants
                ->map(fn (PmTenant $tenant): array => [
                    'value' => (string) $tenant->id,
                    'label' => (string) $tenant->name,
                ])
                ->values()
                ->all(),
            'has_more' => $tenants->count() >= $limit,
        ]);
    }

    public function formVacantUnits(Request $request): JsonResponse
    {
        $propertyId = max(0, (int) $request->query('property_id', 0));
        $selectedUnitId = max(0, (int) $request->query('selected_unit_id', 0));
        $selectedUnitIds = array_values(array_unique(array_filter(array_map('intval', (array) $request->query('selected_unit_ids', [])))));
        if ($selectedUnitId > 0) {
            $selectedUnitIds[] = $selectedUnitId;
            $selectedUnitIds = array_values(array_unique($selectedUnitIds));
        }
        $limit = min(500, max(1, (int) $request->query('limit', 250)));

        $unitsQuery = $this->leaseFormVacantUnitsQuery($selectedUnitIds)
            ->with('property:id,name')
            ->orderBy('property_id')
            ->orderBy('label');

        if ($propertyId > 0) {
            $unitsQuery->where('property_units.property_id', $propertyId);
        }

        $units = $unitsQuery->limit($limit)->get(['property_units.id', 'property_units.property_id', 'property_units.label', 'property_units.rent_amount']);

        return response()->json([
            'properties' => $this->leaseFormVacantProperties(),
            'units' => $this->serializeLeaseFormUnits($units),
            'has_more' => $units->count() >= $limit,
        ]);
    }

    public function formPropertyRules(Request $request): JsonResponse
    {
        $propertyId = max(0, (int) $request->query('property_id', 0));
        if ($propertyId <= 0) {
            return response()->json([
                'utilityChargeTemplates' => [],
                'depositDefinitions' => [],
            ]);
        }

        $utilityByProperty = $this->utilityChargeTemplatesByPropertyMerged();
        $depositByProperty = $this->depositDefinitionsByProperty();

        return response()->json([
            'utilityChargeTemplates' => array_values($utilityByProperty[(string) $propertyId] ?? []),
            'depositDefinitions' => array_values($depositByProperty[(string) $propertyId] ?? []),
        ]);
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function leaseFormVacantProperties(): array
    {
        $propertyIds = $this->leaseFormVacantUnitsQuery()
            ->select('property_units.property_id')
            ->distinct()
            ->pluck('property_id')
            ->filter(fn ($id): bool => (int) $id > 0)
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

        if ($propertyIds === []) {
            return [];
        }

        return Property::query()
            ->whereIn('id', $propertyIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Property $property): array => [
                'id' => (int) $property->id,
                'name' => (string) $property->name,
            ])
            ->values()
            ->all();
    }

    private function leaseFormVacantUnitsQuery(array $selectedUnitIds = []): Builder
    {
        return PropertyUnit::query()
            ->where(function (Builder $query) use ($selectedUnitIds): void {
                $query->where(function (Builder $vacantQuery): void {
                    $vacantQuery->where('property_units.status', PropertyUnit::STATUS_VACANT)
                        ->whereDoesntHave('leases', fn (Builder $leaseQuery) => $leaseQuery->where('pm_leases.status', PmLease::STATUS_ACTIVE));
                });

                if ($selectedUnitIds !== []) {
                    $query->orWhereIn('property_units.id', $selectedUnitIds);
                }
            });
    }

    /**
     * @param  \Illuminate\Support\Collection<int, PropertyUnit>  $units
     * @return array<int, array{id: int, property_id: int, property_name: string, label: string, rent_amount: float}>
     */
    private function serializeLeaseFormUnits($units): array
    {
        return $units
            ->map(fn (PropertyUnit $unit): array => [
                'id' => (int) $unit->id,
                'property_id' => (int) $unit->property_id,
                'property_name' => (string) ($unit->property->name ?? ''),
                'label' => (string) $unit->label,
                'rent_amount' => (float) ($unit->rent_amount ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * @return Builder<PmTenant>
     */
    private function selectableTenantsQuery(?PmLease $lease = null): Builder
    {
        $busyTenantIds = PmLease::query()
            ->where('status', PmLease::STATUS_ACTIVE)
            ->pluck('pm_tenant_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        return PmTenant::query()
            ->when($busyTenantIds !== [], function (Builder $query) use ($busyTenantIds, $lease): void {
                $query->where(function (Builder $inner) use ($busyTenantIds, $lease): void {
                    $inner->whereNotIn('pm_tenants.id', $busyTenantIds);
                    if ($lease?->pm_tenant_id) {
                        $inner->orWhere('pm_tenants.id', $lease->pm_tenant_id);
                    }
                });
            });
    }

    /**
     * @return list<mixed>
     */
    private function mapLeaseListRow(PmLease $l, bool $isLeasesTab, ?float $outstandingBalance = null): array
    {
        $units = $l->units->map(fn ($u) => $u->property->name.'/'.$u->label)->implode(', ');
        $tenant = $l->pmTenant;
        $tenantName = $tenant?->name ?? '—';
        $tenantAccount = $tenant?->account_number ?? '—';
        $tenantPhone = PhoneLink::html($tenant?->phone, class: 'whitespace-nowrap');
        $tenantEmailValue = trim((string) ($tenant?->email ?? ''));
        $tenantEmail = $tenantEmailValue === ''
            ? '—'
            : new HtmlString('<span class="block w-full max-w-full truncate" title="'.e($tenantEmailValue).'">'.e($tenantEmailValue).'</span>');
        $balanceAmount = $outstandingBalance ?? (float) ($tenant?->opening_arrears_amount ?? 0);
        $tenantBalance = WorkspaceRowAlert::followUpAmount($balanceAmount, PropertyMoney::kes($balanceAmount));
        $variationType = $l->lease_variation_type ?? '—';

        $actions = new HtmlString(view('property.agent.partials.lease_row_actions', [
            'lease' => $l,
            'tenantName' => $tenantName,
        ])->render());

        $row = [
            $units !== '' ? $units : '—',
            $tenantAccount,
            $tenantName,
            $tenantPhone,
            $tenantEmail,
            number_format((float) $l->monthly_rent, 2),
            $tenantBalance,
            $l->start_date->format('Y-m-d'),
            $l->end_date?->format('Y-m-d') ?? 'Open-ended',
            $variationType,
            $l->status === PmLease::STATUS_ACTIVE && $l->start_date?->isFuture()
                ? 'Upcoming'
                : ucfirst($l->status),
            $actions,
        ];

        if ($isLeasesTab) {
            array_unshift(
                $row,
                new HtmlString(
                    '<label class="inline-flex items-center whitespace-nowrap" data-row-ignore-click><input type="checkbox" name="lease_ids[]" value="'.(int) $l->id.'" form="property-leases-bulk-form" aria-label="Select lease #'.(int) $l->id.'" class="property-bulk-row-checkbox h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"></label>'
                ),
                new HtmlString(
                    '<a href="'.route('property.leases.show', $l, false).'" data-turbo-frame="property-main" class="font-semibold text-indigo-700 hover:underline">#'.$l->id.'</a>'
                )
            );
        }

        return $row;
    }

    /**
     * @return list<string|int|float|null>
     */
    private function mapLeaseExportRow(PmLease $lease): array
    {
        $units = $lease->units
            ->map(fn ($unit) => ($unit->property->name ?? 'Property').'/'.($unit->label ?? $unit->id))
            ->implode(', ');

        return [
            (string) $lease->id,
            $units !== '' ? $units : '',
            (string) ($lease->pmTenant?->account_number ?? ''),
            (string) ($lease->pmTenant?->name ?? ''),
            (string) ($lease->pmTenant?->phone ?? ''),
            (string) ($lease->pmTenant?->email ?? ''),
            number_format((float) $lease->monthly_rent, 2, '.', ''),
            number_format((float) ($lease->pmTenant?->opening_arrears_amount ?? 0), 2, '.', ''),
            $lease->start_date?->format('Y-m-d') ?? '',
            $lease->end_date?->format('Y-m-d') ?? 'Open-ended',
            (string) ($lease->lease_variation_type ?? ''),
            ucfirst((string) $lease->status),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function leaseListExportResponse(string $activeTab, array $filters, string $export): StreamedResponse|RedirectResponse
    {
        $leaseQuery = PmLease::query()->with(['pmTenant', 'units.property']);

        if ($activeTab === 'expiry') {
            $leaseQuery
                ->where('pm_leases.status', PmLease::STATUS_ACTIVE)
                ->whereDate('pm_leases.end_date', '>=', now()->toDateString())
                ->whereDate('pm_leases.end_date', '<=', now()->addDays(90)->toDateString());
            $this->applyLeaseListFilters($leaseQuery, $filters, applyStatus: false, filterEndDate: true);
        } else {
            $this->applyLeaseListFilters($leaseQuery, $filters, applyStatus: true, filterEndDate: false);
        }

        $this->applyLeaseCarryForwardFilter($leaseQuery, $filters);
        $this->applyLeaseListSort($leaseQuery, $filters);

        $filename = $activeTab === 'expiry' ? 'lease-expiry' : 'leases';

        return TabularExport::stream(
            $filename.'-'.now()->format('Ymd_His'),
            ['Lease #', 'Unit(s)', 'Ac/No', 'Tenant', 'Phone', 'Email', 'Rent', 'A/c balance', 'Start', 'End', 'Variation', 'Status'],
            function () use ($leaseQuery): \Generator {
                foreach ($leaseQuery->with(['pmTenant', 'units.property'])->limit(5000)->cursor() as $lease) {
                    yield $this->mapLeaseExportRow($lease);
                }
            },
            $export,
            ['title' => $activeTab === 'expiry' ? 'Lease expiry' : 'Leases'],
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function expiryTablePayload(array $filters): array
    {
        $search = (string) ($filters['q'] ?? '');
        $window = (string) ($filters['window'] ?? '');

        $leaseQuery = PmLease::query()
            ->with(['pmTenant', 'units.property.landlords'])
            ->where('pm_leases.status', PmLease::STATUS_ACTIVE)
            ->whereDate('pm_leases.end_date', '>=', now()->toDateString())
            ->whereDate('pm_leases.end_date', '<=', now()->addDays(90)->toDateString());

        $this->applyLeaseListFilters($leaseQuery, $filters, applyStatus: false, filterEndDate: true);
        $this->applyLeaseCarryForwardFilter($leaseQuery, $filters);
        $this->applyLeaseListSort($leaseQuery, ['sort' => 'end_date', 'dir' => 'asc']);

        $leases = $leaseQuery->get();

        if ($window === 'within30') {
            $leases = $leases->filter(fn (PmLease $l) => $l->end_date->lte(now()->addDays(30)))->values();
        } elseif ($window === 'within60') {
            $leases = $leases->filter(fn (PmLease $l) => $l->end_date->lte(now()->addDays(60)))->values();
        } elseif ($window === 'within90') {
            $leases = $leases->filter(fn (PmLease $l) => $l->end_date->lte(now()->addDays(90)))->values();
        }

        $rentAtRisk = (float) $leases
            ->filter(fn (PmLease $l) => $l->end_date->lte(now()->addDays(90)))
            ->sum('monthly_rent');

        $in30 = $leases->filter(fn (PmLease $l) => $l->end_date->lte(now()->addDays(30)))->count();
        $in60 = $leases->filter(fn (PmLease $l) => $l->end_date->lte(now()->addDays(60)))->count();
        $in90 = $leases->count();

        $mapped = $leases->map(function (PmLease $l) {
            $units = $l->units->map(fn ($u) => $u->property->name.'/'.$u->label)->implode(', ') ?: '—';
            $daysLeft = $l->end_date->isBefore(today()) ? 0 : (int) today()->diffInDays($l->end_date);
            $tenantName = $l->pmTenant?->name ?? '—';

            $filterParts = [
                mb_strtolower($tenantName),
                mb_strtolower($units),
                (string) $daysLeft,
            ];
            if ($daysLeft <= 30) {
                $filterParts[] = 'within30';
            }
            if ($daysLeft <= 60) {
                $filterParts[] = 'within60';
            }
            if ($daysLeft <= 90) {
                $filterParts[] = 'within90';
            }

            return [
                'filter' => implode(' ', $filterParts),
                'cells' => [
                    new HtmlString('<input type="checkbox" name="lease_ids[]" form="renewal-email-form" value="'.(int) $l->id.'" aria-label="Select lease for renewal email" class="rounded border-slate-300">'),
                    $tenantName,
                    $units,
                    $l->end_date->format('Y-m-d'),
                    (string) max(0, $daysLeft),
                    PropertyMoney::kes((float) $l->monthly_rent),
                    $daysLeft <= 30 ? 'Urgent renewal call' : ($daysLeft <= 60 ? 'Send renewal offer' : 'Monitor'),
                    ucfirst($l->status),
                    new HtmlString(
                        '<a href="'.route('property.tenants.notices').'" class="text-indigo-600 hover:text-indigo-700 font-medium">Open notices</a>'
                    ),
                ],
            ];
        });

        return [
            'stats' => [
                ['label' => 'Expiring ≤30d', 'value' => (string) $in30, 'hint' => 'Urgent'],
                ['label' => 'Expiring ≤60d', 'value' => (string) $in60, 'hint' => 'Outreach'],
                ['label' => 'Expiring ≤90d', 'value' => (string) $in90, 'hint' => 'This list'],
                ['label' => 'Rent at risk (mo)', 'value' => PropertyMoney::kes($rentAtRisk), 'hint' => 'If not renewed'],
            ],
            'columns' => ['Select', 'Tenant', 'Unit', 'End date', 'Days left', 'Current rent', 'Renewal offer', 'Status', 'Owner'],
            'tableRows' => $mapped->map(fn (array $r) => $r['cells'])->values()->all(),
            'expiryFilterTexts' => $mapped->map(fn (array $r) => $r['filter'])->values()->all(),
        ];
    }

    /**
     * @param  array<int,array<string,mixed>>  $rows
     * @return array<int,array{label:string,amount:string}>
     */
    private function normalizeAdditionalDeposits(array $rows): array
    {
        $normalized = [];
        foreach ($rows as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            $amountRaw = $row['amount'] ?? null;

            if ($label === '' && ($amountRaw === null || $amountRaw === '')) {
                continue;
            }
            if ($label === '') {
                continue;
            }

            $amount = is_numeric($amountRaw) ? (float) $amountRaw : 0.0;
            $normalized[] = [
                'label' => $label,
                'amount' => number_format(max(0, $amount), 2, '.', ''),
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<int,array<string,mixed>>  $rows
     * @return array<int,array{charge_type:string,specific_charge:string,period:?string,amount:string}>
     */
    private function normalizeOpeningArrears(array $rows): array
    {
        $normalized = [];
        foreach ($rows as $row) {
            $chargeType = trim((string) ($row['charge_type'] ?? ''));
            $specificCharge = trim((string) ($row['specific_charge'] ?? ''));
            $period = trim((string) ($row['period'] ?? ''));
            $amountRaw = $row['amount'] ?? null;

            if ($chargeType === '' && $specificCharge === '' && $period === '' && ($amountRaw === null || $amountRaw === '')) {
                continue;
            }

            if (! is_numeric($amountRaw)) {
                continue;
            }

            $amount = max(0, (float) $amountRaw);
            if ($amount <= 0) {
                continue;
            }

            if ($chargeType === '') {
                $chargeType = 'other';
            }

            $normalized[] = [
                'charge_type' => mb_substr($chargeType, 0, 50),
                'specific_charge' => mb_substr($specificCharge, 0, 100),
                'period' => $period !== '' ? $period : null,
                'amount' => number_format($amount, 2, '.', ''),
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<int,array<string,mixed>>  $openingArrearsRows
     * @param  mixed  $rentArrearsRaw
     * @param  mixed  $rentArrearsPeriodRaw
     * @param  mixed  $rentArrearsDetailsRaw
     * @param  array<string,mixed>  $depositArrears
     * @param  array<int,int>  $unitIds
     * @return array<int,array<string,mixed>>
     */
    private function mergeOpeningArrearsWithDepositArrears(
        array $openingArrearsRows,
        mixed $rentArrearsRaw,
        mixed $rentArrearsPeriodRaw,
        mixed $rentArrearsDetailsRaw,
        array $depositArrears,
        array $unitIds
    ): array
    {
        $rentArrears = is_numeric($rentArrearsRaw) ? (float) $rentArrearsRaw : 0.0;
        if ($rentArrears > 0) {
            $rentPeriod = is_string($rentArrearsPeriodRaw) && preg_match('/^\d{4}-\d{2}$/', $rentArrearsPeriodRaw) === 1
                ? $rentArrearsPeriodRaw
                : null;
            $rentDetails = trim((string) ($rentArrearsDetailsRaw ?? ''));
            $openingArrearsRows[] = [
                'charge_type' => 'rent_arrears',
                'specific_charge' => $rentDetails !== '' ? mb_substr($rentDetails, 0, 100) : 'Rent arrears',
                'period' => $rentPeriod,
                'amount' => $rentArrears,
            ];
        }

        if ($depositArrears === []) {
            return $openingArrearsRows;
        }

        $definitions = collect();
        if ($unitIds !== []) {
            $unit = PropertyUnit::query()->select(['id', 'property_id'])->find((int) $unitIds[0]);
            if ($unit) {
                $definitions = $this->resolveDepositDefinitions((int) $unit->property_id, (int) $unit->id);
            }
        }

        $labelByKey = $definitions
            ->mapWithKeys(fn ($def) => [(string) $def->deposit_key => (string) ($def->label ?: $def->deposit_key)])
            ->all();

        foreach ($depositArrears as $key => $amountRaw) {
            $amount = is_numeric($amountRaw) ? (float) $amountRaw : 0.0;
            if ($amount <= 0) {
                continue;
            }
            $normalizedKey = $this->normalizeDepositKey((string) $key);
            if ($normalizedKey === '') {
                continue;
            }
            $label = $labelByKey[$normalizedKey] ?? ucwords(str_replace('_', ' ', $normalizedKey));
            $openingArrearsRows[] = [
                'charge_type' => 'deposit_arrears',
                'specific_charge' => $label.' arrears',
                'period' => null,
                'amount' => $amount,
            ];
        }

        return $openingArrearsRows;
    }

    private function utilityExpenseTypeLabel(?string $value): string
    {
        $type = trim((string) $value);
        if ($type === '') {
            return '';
        }

        return ucwords(str_replace('_', ' ', $type));
    }

    /**
     * @param  array<int,array<string,mixed>>  $rows
     * @return array<int,array{type:string,amount:string,fixed_charge:string,rate_per_unit:string,billing_mode:string}>
     */
    private function normalizeUtilityExpenses(array $rows): array
    {
        $normalized = [];
        foreach ($rows as $row) {
            $type = trim((string) ($row['type'] ?? ''));
            if ($type === '') {
                $type = 'other';
            }
            $rateRaw = $row['rate_per_unit'] ?? null;
            $fixedRaw = $row['fixed_charge'] ?? $row['fixed'] ?? null;
            $amountRaw = $row['amount'] ?? null;

            $rate = is_numeric($rateRaw) ? max(0.0, (float) $rateRaw) : 0.0;
            $fixed = is_numeric($fixedRaw) ? max(0.0, (float) $fixedRaw) : 0.0;

            $mode = strtolower(trim((string) ($row['billing_mode'] ?? $row['amount_mode'] ?? '')));
            $metered = in_array($mode, ['metered', 'variable', 'per_unit', 'rate_per_unit'], true)
                || ($rate > 0.009 && $fixed <= 0.009);
            $fixedAmount = $fixed > 0.009
                ? $fixed
                : (! $metered && is_numeric($amountRaw) ? max(0.0, (float) $amountRaw) : 0.0);
            if ($rate <= 0.009 && $metered && is_numeric($amountRaw)) {
                $rate = max(0.0, (float) $amountRaw);
            }

            if ($fixedAmount <= 0.009 && $rate <= 0.009) {
                continue;
            }

            $normalized[] = [
                'type' => mb_substr($type, 0, 50),
                'amount' => number_format($fixedAmount, 2, '.', ''),
                'fixed_charge' => number_format($fixedAmount, 2, '.', ''),
                'rate_per_unit' => number_format($rate, 2, '.', ''),
                'billing_mode' => $metered ? 'metered' : 'fixed',
            ];
        }

        return $normalized;
    }

    /**
     * @param  array<int,array{type:string,amount:string}>  $utilityExpenses
     * @param  array<int,int>  $unitIds
     */
    private function assertUtilityExpenseTypesAllowed(array $utilityExpenses, array $unitIds): void
    {
        $allowedTypes = $this->allowedUtilityTypesForUnit($unitIds);
        if ($allowedTypes === []) {
            return;
        }

        $invalid = collect($utilityExpenses)
            ->map(fn (array $row): string => $this->normalizeUtilityType((string) ($row['type'] ?? '')))
            ->filter(fn (string $type): bool => $type !== '' && ! in_array($type, $allowedTypes, true))
            ->unique()
            ->values()
            ->all();

        if ($invalid !== []) {
            throw ValidationException::withMessages([
                'utility_expenses' => 'Only configured utility types are allowed for the selected unit/property: '.implode(', ', $invalid),
            ]);
        }
    }

    /**
     * @param  array<int,int>  $unitIds
     * @return array<int,string>
     */
    private function allowedUtilityTypesForUnit(array $unitIds): array
    {
        $unitId = (int) ($unitIds[0] ?? 0);
        if ($unitId <= 0) {
            return [];
        }

        $unit = PropertyUnit::query()->select(['id', 'property_id'])->find($unitId);
        if (! $unit) {
            return [];
        }

        $raw = (string) PropertyPortalSetting::getValue('utility_property_charge_templates_json', '{}');
        $all = json_decode($raw, true);
        $all = is_array($all) ? $all : [];
        $rows = $all[(string) $unit->property_id] ?? [];
        if (! is_array($rows)) {
            return [];
        }

        $types = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $scopeUnitId = isset($row['property_unit_id']) && $row['property_unit_id'] !== '' ? (int) $row['property_unit_id'] : null;
            if ($scopeUnitId !== null && $scopeUnitId !== $unitId) {
                continue;
            }

            $type = $this->normalizeUtilityType((string) ($row['charge_type'] ?? ''));
            if ($type === '') {
                continue;
            }
            $types[$type] = $type;
        }

        if (Schema::hasTable('expense_definitions')) {
            foreach (ExpenseDefinition::query()
                ->where('is_active', true)
                ->where('property_id', $unit->property_id)
                ->orderBy('sort_order')
                ->orderBy('charge_key')
                ->get() as $def) {
                $scopeUnitId = $def->property_unit_id ? (int) $def->property_unit_id : null;
                if ($scopeUnitId !== null && $scopeUnitId !== $unitId) {
                    continue;
                }
                $type = $this->normalizeUtilityType((string) $def->charge_key);
                if ($type === '') {
                    continue;
                }
                $types[$type] = $type;
            }
        }

        return array_values($types);
    }

    /**
     * Merge legacy JSON templates with active ExpenseDefinition rows so lease UI stays aligned with Settings rules.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function utilityChargeTemplatesByPropertyMerged(): array
    {
        $raw = (string) PropertyPortalSetting::getValue('utility_property_charge_templates_json', '{}');
        $decoded = json_decode($raw, true);
        $byProperty = is_array($decoded) ? $decoded : [];

        if (! Schema::hasTable('expense_definitions')) {
            return $byProperty;
        }

        foreach (ExpenseDefinition::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('charge_key')
            ->get() as $def) {
            $pid = (int) $def->property_id;
            if ($pid <= 0) {
                continue;
            }
            $key = trim((string) $def->charge_key);
            if ($key === '') {
                continue;
            }
            $mode = (string) $def->amount_mode;
            $amount = is_numeric($def->amount_value) ? max(0.0, (float) $def->amount_value) : 0.0;
            $row = [
                'property_unit_id' => $def->property_unit_id ? (int) $def->property_unit_id : null,
                'charge_type' => $key,
                'label' => (string) ($def->label ?? $key),
                'amount_mode' => $mode,
                'rate_per_unit' => $mode === ExpenseDefinition::MODE_RATE_PER_UNIT ? round($amount, 2) : 0.0,
                'fixed_charge' => $mode === ExpenseDefinition::MODE_RATE_PER_UNIT ? 0.0 : round($amount, 2),
                'notes' => '',
                'is_required' => (bool) $def->is_required,
            ];

            $list = $byProperty[(string) $pid] ?? [];
            if (! is_array($list)) {
                $list = [];
            }
            $replaceIdx = null;
            foreach ($list as $i => $existing) {
                if (! is_array($existing)) {
                    continue;
                }
                $eType = $this->normalizeUtilityType((string) ($existing['charge_type'] ?? ''));
                $eUnit = isset($existing['property_unit_id']) && $existing['property_unit_id'] !== null && $existing['property_unit_id'] !== ''
                    ? (int) $existing['property_unit_id']
                    : null;
                $dUnit = $row['property_unit_id'];
                if ($eType === $this->normalizeUtilityType($key) && $eUnit === $dUnit) {
                    $replaceIdx = $i;
                    break;
                }
            }
            if ($replaceIdx !== null) {
                $list[$replaceIdx] = array_merge($list[$replaceIdx], $row);
            } else {
                $list[] = $row;
            }
            $byProperty[(string) $pid] = array_values($list);
        }

        return $byProperty;
    }

    private function normalizeUtilityType(string $type): string
    {
        return (string) Str::of($type)
            ->trim()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', '_')
            ->trim('_');
    }

    private function selectableTenants(?PmLease $lease = null)
    {
        return $this->selectableTenantsQuery($lease)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * @param  array<int,int|string>  $unitIds
     * @return array<int,int>
     */
    private function normalizeSingleUnitSelection(array $unitIds): array
    {
        $normalized = array_values(array_unique(array_filter(
            array_map('intval', $unitIds),
            fn (int $id): bool => $id > 0
        )));

        return array_slice($normalized, 0, 1);
    }

    /**
     * @param array<int, int|string> $unitIds
     * @return array<int, int>
     */
    private function normalizeUnitSelection(array $unitIds): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', $unitIds),
            fn (int $id): bool => $id > 0
        )));
    }

    private function leaseCarryForwardTotal(PmLease|array $source): float
    {
        $rows = $source instanceof PmLease
            ? (array) ($source->opening_arrears ?? [])
            : $source;

        return round(collect($rows)
            ->filter(fn ($row) => is_array($row) && (float) ($row['amount'] ?? 0) > 0)
            ->sum(fn ($row) => (float) ($row['amount'] ?? 0)), 2);
    }

    /**
     * @param  array<string,mixed>  $payload
     * @param  array<string,mixed>  $data
     */
    private function carryForwardWasPosted(Request $request): bool
    {
        if ($request->boolean('carry_forward_touched')) {
            return true;
        }

        if ($request->boolean('carry_forward_submitted')) {
            return true;
        }

        if (is_numeric($request->input('opening_rent_arrears')) && (float) $request->input('opening_rent_arrears') > 0) {
            return true;
        }

        if (filled($request->input('opening_arrears_note'))
            || filled($request->input('opening_arrears_as_of_date'))
            || is_numeric($request->input('opening_arrears_manual_total'))) {
            return true;
        }

        foreach ((array) $request->input('opening_arrears', []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (is_numeric($row['amount'] ?? null) && (float) $row['amount'] > 0) {
                return true;
            }
        }

        return false;
    }

    private function applyRentDueDayToPayload(array &$payload, array $data): void
    {
        if (! Schema::hasColumn('pm_leases', 'rent_due_day') || ! array_key_exists('rent_due_day', $data)) {
            return;
        }

        $raw = $data['rent_due_day'];
        $payload['rent_due_day'] = ($raw === null || $raw === '')
            ? null
            : \App\Services\Property\RentDueDayResolver::normalizeDueDay((int) $raw);
    }

    /**
     * @return array<string, mixed>
     */
    private function leaseRegisterFieldRules(): array
    {
        return [
            'lease_variation_type' => ['nullable', 'string', 'max:64'],
            'lease_period_days' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'days_to_expire' => ['prohibited'],
            'escalation_review_start' => ['nullable', 'date'],
            'escalation_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'max_occupants' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'max_adults' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'max_children' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'guarantor_name' => ['nullable', 'string', 'max:160'],
            'guarantor_phone' => ['nullable', 'string', 'max:64'],
            'witness_name' => ['nullable', 'string', 'max:160'],
            'witness_phone' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $data
     */
    private function applyLeaseRegisterFieldsToPayload(array &$payload, array $data): void
    {
        if (Schema::hasColumn('pm_leases', 'lease_variation_type')) {
            $variation = trim((string) ($data['lease_variation_type'] ?? ''));
            $payload['lease_variation_type'] = $variation !== '' ? $variation : null;
        }

        if (Schema::hasColumn('pm_leases', 'lease_period_days')) {
            $start = $data['start_date'] ?? ($payload['start_date'] ?? null);
            $end = $data['end_date'] ?? ($payload['end_date'] ?? null);
            $payload['lease_period_days'] = ($start && $end)
                ? max(0, (int) \Illuminate\Support\Carbon::parse($start)->diffInDays(\Illuminate\Support\Carbon::parse($end)))
                : null;
        }

        if (Schema::hasColumn('pm_leases', 'escalation_review_start')) {
            $review = $data['escalation_review_start'] ?? null;
            $payload['escalation_review_start'] = ($review === null || $review === '') ? null : $review;
        }

        foreach (['escalation_rate_percent', 'max_occupants', 'max_adults', 'max_children', 'guarantor_name', 'guarantor_phone', 'witness_name', 'witness_phone'] as $field) {
            if (Schema::hasColumn('pm_leases', $field)) {
                $payload[$field] = filled($data[$field] ?? null) ? $data[$field] : null;
            }
        }

        if (! Schema::hasColumn('pm_leases', 'days_to_expire')) {
            return;
        }

        $endDate = $data['end_date'] ?? ($payload['end_date'] ?? null);
        if ($endDate === null || $endDate === '') {
            $payload['days_to_expire'] = null;

            return;
        }

        try {
            $payload['days_to_expire'] = max(0, (int) now()->startOfDay()->diffInDays(\Illuminate\Support\Carbon::parse((string) $endDate), false));
        } catch (\Throwable) {
            $payload['days_to_expire'] = null;
        }
    }

    private function applyOpeningArrearsToPayload(array &$payload, Request $request, array $data, ?PmLease $lease, array $unitIds): void
    {
        if (! Schema::hasColumn('pm_leases', 'opening_arrears')) {
            return;
        }

        if ($lease !== null && ! $this->carryForwardWasPosted($request)) {
            return;
        }

        $payload['opening_arrears'] = $this->normalizeOpeningArrears(
            $this->mergeOpeningArrearsWithDepositArrears(
                (array) ($data['opening_arrears'] ?? []),
                $data['opening_rent_arrears'] ?? null,
                $data['opening_rent_arrears_period'] ?? null,
                $data['opening_rent_arrears_details'] ?? null,
                (array) ($data['opening_deposit_arrears'] ?? []),
                $unitIds
            )
        );

        if (Schema::hasColumn('pm_leases', 'opening_arrears_manual_total')) {
            $payload['opening_arrears_manual_total'] = isset($data['opening_arrears_manual_total'])
                ? (float) $data['opening_arrears_manual_total']
                : null;
        }
        if (Schema::hasColumn('pm_leases', 'opening_arrears_as_of_date')) {
            $payload['opening_arrears_as_of_date'] = $data['opening_arrears_as_of_date'] ?? null;
        }
        if (Schema::hasColumn('pm_leases', 'opening_arrears_note')) {
            $payload['opening_arrears_note'] = $data['opening_arrears_note'] ?? null;
        }
    }

    /**
     * @param array<int,int|string> $unitIds
     *
     * @throws ValidationException
     */
    private function assertActiveLeaseRules(int $tenantId, array $unitIds, ?int $excludeLeaseId = null): void
    {
        $unitIds = array_values(array_unique(array_map('intval', $unitIds)));

        $tenantHasActiveLease = PmLease::query()
            ->where('status', PmLease::STATUS_ACTIVE)
            ->where('pm_tenant_id', $tenantId)
            ->when($excludeLeaseId !== null, fn ($q) => $q->where('id', '!=', $excludeLeaseId))
            ->exists();
        if ($tenantHasActiveLease) {
            throw ValidationException::withMessages([
                'pm_tenant_id' => 'This tenant already has an active unit/lease. End the current lease first.',
            ]);
        }

        if ($unitIds === []) {
            return;
        }

        $busyUnits = PmLease::query()
            ->where('status', PmLease::STATUS_ACTIVE)
            ->when($excludeLeaseId !== null, fn ($q) => $q->where('id', '!=', $excludeLeaseId))
            ->whereHas('units', fn ($q) => $q->whereIn('property_units.id', $unitIds))
            ->with('units:id,label')
            ->get()
            ->flatMap(fn (PmLease $l) => $l->units->pluck('id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($busyUnits !== []) {
            throw ValidationException::withMessages([
                'property_unit_ids' => 'One or more selected units are already assigned to an active lease.',
            ]);
        }
    }

    /**
     * Units that are truly available: status vacant and not in any active lease.
     */
    private function trulyVacantUnits()
    {
        return PropertyUnit::query()
            ->where('status', PropertyUnit::STATUS_VACANT)
            ->whereDoesntHave('leases', fn ($q) => $q->where('pm_leases.status', PmLease::STATUS_ACTIVE))
            ->with('property')
            ->orderBy('property_id');
    }

    public function transferForm(PmLease $lease): View
    {
        $lease->load(['pmTenant', 'units.property']);
        abort_unless($lease->status === PmLease::STATUS_ACTIVE && $lease->pmTenant, 422, 'Only an active tenant lease can be transferred.');

        return property_view('property.agent.tenants.lease_transfer', [
            'lease' => $lease,
            'units' => $this->trulyVacantUnits()
                ->where(fn ($query) => $query->whereNull('available_from')->orWhereDate('available_from', '<=', now()->toDateString()))
                ->get(),
        ]);
    }

    public function transfer(Request $request, PmLease $lease): RedirectResponse|Response
    {
        $lease->load(['pmTenant', 'units.property']);
        abort_unless($lease->status === PmLease::STATUS_ACTIVE && $lease->pmTenant, 422, 'Only an active tenant lease can be transferred.');

        $data = $request->validate([
            'destination_unit_id' => ['required', 'integer', 'exists:property_units,id'],
            'transfer_date' => ['required', 'date', 'after:'.$lease->start_date->toDateString(), 'before_or_equal:today'],
            'monthly_rent' => ['required', 'numeric', 'min:0'],
            'end_date' => ['nullable', 'date', 'after_or_equal:transfer_date'],
            'rent_due_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'terms_summary' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        if ($lease->end_date && $data['transfer_date'] > $lease->end_date->toDateString()) {
            throw ValidationException::withMessages(['transfer_date' => 'The transfer date cannot be after the current lease end date.']);
        }

        $transferDate = \Illuminate\Support\Carbon::parse($data['transfer_date'])->startOfDay();
        $oldEndDate = $transferDate->copy()->subDay()->toDateString();
        $destinationUnitId = (int) $data['destination_unit_id'];
        $newLease = DB::transaction(function () use ($request, $lease, $data, $transferDate, $oldEndDate, $destinationUnitId) {
            $source = PmLease::query()->with(['pmTenant', 'units.property'])->lockForUpdate()->findOrFail($lease->id);
            if ($source->status !== PmLease::STATUS_ACTIVE || ! $source->pmTenant) {
                throw ValidationException::withMessages(['lease' => 'This lease is no longer active. Refresh and review the tenant’s current lease.']);
            }

            $sourceUnitIds = $source->units->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($sourceUnitIds === []) {
                throw ValidationException::withMessages(['lease' => 'The current lease has no linked unit, so it cannot be transferred.']);
            }

            $destination = PropertyUnit::query()->with('property')->lockForUpdate()->findOrFail($destinationUnitId);
            if (! $destination->property) {
                throw ValidationException::withMessages(['destination_unit_id' => 'The selected unit is not linked to a property.']);
            }
            if ((string) $destination->status !== PropertyUnit::STATUS_VACANT) {
                throw ValidationException::withMessages(['destination_unit_id' => 'Choose a vacant destination unit.']);
            }
            if ($destination->available_from && $destination->available_from->toDateString() > $transferDate->toDateString()) {
                throw ValidationException::withMessages(['transfer_date' => 'The destination unit is not available until '.$destination->available_from->toDateString().'.']);
            }

            $guard = app(\App\Services\Property\PropertyManagementGuardService::class);
            $guard->assertCanCreateLease($destination->property);

            $before = [
                'status' => (string) $source->status,
                'end_date' => $source->end_date?->toDateString(),
            ];
            $source->update([
                'status' => PmLease::STATUS_TERMINATED,
                'end_date' => $oldEndDate,
            ]);
            $this->vacateUnitsIfNotInAnotherActiveLease($sourceUnitIds, excludeLeaseId: $source->id, vacantSince: $transferDate->toDateString());

            $this->assertActiveLeaseRules((int) $source->pm_tenant_id, [$destinationUnitId], null);

            $payload = [
                'pm_tenant_id' => (int) $source->pm_tenant_id,
                'start_date' => $transferDate->toDateString(),
                'end_date' => $data['end_date'] ?? null,
                'monthly_rent' => round((float) $data['monthly_rent'], 2),
                'deposit_amount' => 0,
                'utility_expense_type' => $source->utility_expense_type,
                'utility_expense_amount' => $source->utility_expense_amount,
                'status' => PmLease::STATUS_ACTIVE,
                'terms_summary' => ($data['terms_summary'] ?? '') !== ''
                    ? $data['terms_summary']
                    : ($source->terms_summary ?: PropertyPortalSetting::getWorkspaceValue('template_lease_text', null)),
                'rent_due_day' => ($data['rent_due_day'] ?? '') !== '' ? (int) $data['rent_due_day'] : $source->rent_due_day,
                'penalty_grace_days' => $source->penalty_grace_days,
                'max_occupants' => $source->max_occupants,
                'max_adults' => $source->max_adults,
                'max_children' => $source->max_children,
                'guarantor_name' => $source->guarantor_name,
                'guarantor_phone' => $source->guarantor_phone,
                'witness_name' => $source->witness_name,
                'witness_phone' => $source->witness_phone,
            ];
            if (Schema::hasColumn('pm_leases', 'utility_expenses')) {
                $payload['utility_expenses'] = $source->utility_expenses ?? [];
            }
            if (Schema::hasColumn('pm_leases', 'additional_deposits')) {
                $payload['additional_deposits'] = [];
            }
            if (Schema::hasColumn('pm_leases', 'transfer_from_lease_id')) {
                $payload['transfer_from_lease_id'] = (int) $source->id;
            }
            $payload = array_filter($payload, fn ($value, $column) => Schema::hasColumn('pm_leases', (string) $column), ARRAY_FILTER_USE_BOTH);

            $successor = PmLease::query()->create($payload);
            $successor->units()->sync([$destinationUnitId]);
            PropertyUnit::query()->whereKey($destinationUnitId)->update([
                'status' => PropertyUnit::STATUS_OCCUPIED,
                'vacant_since' => null,
            ]);

            if (Schema::hasColumn('pm_leases', 'transfer_to_lease_id')) {
                $source->update(['transfer_to_lease_id' => (int) $successor->id]);
            }

            $this->ensureMovementLogged($source, $sourceUnitIds, 'move_out', $transferDate->toDateString(), $data['notes'] ?? null);
            $successor->load('pmTenant');
            $this->ensureMovementLogged($successor, [$destinationUnitId], 'move_in', $transferDate->toDateString(), $data['notes'] ?? null);
            app(\App\Services\Property\PropertyHrWorkflowService::class)->logLeaseCreated(
                (int) $successor->id,
                (int) $successor->pm_tenant_id,
                $request->user(),
            );

            $this->syncLeaseRevenuePostings($source->fresh(['units.property']) ?? $source);
            app(\App\Services\Property\LeaseBillingRentSync::class)->syncFromLeaseRent($source->fresh(['units']) ?? $source);
            $this->syncLeaseRevenuePostings($successor->fresh(['units.property']) ?? $successor);
            app(\App\Services\Property\LeaseBillingRentSync::class)->syncFromLeaseRent($successor->fresh(['units']) ?? $successor);
            $after = ['status' => (string) $source->status, 'end_date' => $source->end_date?->toDateString()];
            PropertyActivityLogger::leaseUpdated($source, [
                'status' => ['from' => $before['status'], 'to' => $after['status']],
                'end_date' => ['from' => $before['end_date'], 'to' => $after['end_date']],
                'transfer_to_lease_id' => ['from' => null, 'to' => (int) $successor->id],
            ], $request->user());

            return $successor;
        });

        return redirect()->route('property.leases.show', $newLease, absolute: false)
            ->with('success', 'Tenant transferred. The previous lease is closed through '.$oldEndDate.'. Tenant credit and existing invoices remain attached to the tenant and their original lease; review any invoices billed beyond the transfer date. The old deposit remains on the previous lease for separate closeout.');
    }

    private function leaseAssignableUnits(?PmLease $lease = null)
    {
        return PropertyUnit::query()
            ->where(function ($q) use ($lease) {
                $q->where(function ($vacant) {
                    $vacant->where('status', PropertyUnit::STATUS_VACANT)
                        ->whereDoesntHave('leases', fn ($lq) => $lq->where('pm_leases.status', PmLease::STATUS_ACTIVE));
                });

                if ($lease) {
                    $selectedIds = $lease->units->pluck('id')->all();
                    if ($selectedIds !== []) {
                        $q->orWhereIn('id', $selectedIds);
                    }
                }
            })
            ->with('property')
            ->orderBy('property_id')
            ->orderBy('label');
    }

    private function ensureMovementLogged(PmLease $lease, array $unitIds, string $movementType, ?string $date, ?string $extraNotes = null): void
    {
        $unitIds = array_values(array_unique(array_map('intval', $unitIds)));
        if ($unitIds === [] || !$date) {
            return;
        }

        $tenantName = $lease->pmTenant?->name ?? '—';
        $needle = 'Lease #'.$lease->id;
        $notes = 'Auto: '.$needle.' (Tenant: '.$tenantName.')'.(trim((string) $extraNotes) !== '' ? ' · Transfer: '.trim((string) $extraNotes) : '');

        foreach ($unitIds as $unitId) {
            $exists = PmUnitMovement::query()
                ->where('property_unit_id', $unitId)
                ->where('movement_type', $movementType)
                ->where('notes', 'like', '%'.$needle.'%')
                ->exists();
            if ($exists) {
                continue;
            }

            PmUnitMovement::query()->create([
                'property_unit_id' => $unitId,
                'movement_type' => $movementType,
                'status' => 'done',
                'scheduled_on' => $date,
                'completed_on' => $date,
                'notes' => $notes,
                'user_id' => null,
            ]);
        }
    }

    private function vacateUnitsIfNotInAnotherActiveLease(array $unitIds, ?int $excludeLeaseId = null, ?string $vacantSince = null): void
    {
        $unitIds = array_values(array_unique(array_map('intval', $unitIds)));
        if ($unitIds === []) {
            return;
        }

        // Only vacate units that are NOT linked to any other active lease.
        $stillOccupiedUnitIds = PmLease::query()
            ->where('status', PmLease::STATUS_ACTIVE)
            ->when($excludeLeaseId !== null, fn ($q) => $q->where('id', '!=', $excludeLeaseId))
            ->whereHas('units', fn ($q) => $q->whereIn('property_units.id', $unitIds))
            ->with('units:id')
            ->get()
            ->flatMap(fn (PmLease $l) => $l->units->pluck('id'))
            ->unique()
            ->values()
            ->all();

        $toVacate = array_values(array_diff($unitIds, $stillOccupiedUnitIds));
        if ($toVacate === []) {
            return;
        }

        PropertyUnit::query()->whereIn('id', $toVacate)->update([
            'status' => PropertyUnit::STATUS_VACANT,
            'vacant_since' => $vacantSince ?: now()->toDateString(),
        ]);
    }

    /**
     * @return array<int, float>
     */
    private function splitMoneyAcrossParts(float $total, int $parts): array
    {
        if ($parts <= 0) {
            return [];
        }

        $cents = (int) round($total * 100);
        $base = intdiv($cents, $parts);
        $rem = $cents - ($base * $parts);
        $out = [];
        for ($i = 0; $i < $parts; $i++) {
            $out[] = ($base + ($i < $rem ? 1 : 0)) / 100.0;
        }

        return $out;
    }

    /**
     * Mirror lease optional arrears/deposits into revenue modules.
     *
     * Utilities are usage-based recurring charges and should be posted from
     * utility billing runs (meter readings / periodic billing), not lease save.
     */
    private function syncLeaseRevenuePostings(PmLease $lease): void
    {
        $lease->loadMissing(['units.property']);
        $units = $lease->units;
        if ($units->isEmpty()) {
            return;
        }

        $tenantId = (int) $lease->pm_tenant_id;
        $billingMonth = ($lease->start_date?->format('Y-m')) ?: now()->format('Y-m');
        $unitCount = $units->count();

        $firebreak = app(FinanceFirebreakService::class);
        $consolidation = app(CarryForwardConsolidationService::class);

        foreach ($firebreak->carryForwardWarnings($lease) as $warning) {
            $firebreak->logCarryForwardWarning($warning);
        }

        $consolidation->syncLease($lease);

        foreach ($units as $u) {
            PmUnitUtilityCharge::query()
                ->where('property_unit_id', (int) $u->id)
                ->where('notes', 'like', self::AUTO_UTILITY_PREFIX.'%')
                ->delete();
        }

        PmInvoice::query()
            ->withoutGlobalScopes()
            ->where('pm_lease_id', $lease->id)
            ->where('description', 'like', self::AUTO_DEPOSIT_PREFIX.'%')
            ->delete();

        // Carry-forward invoices are delta-synced via CarryForwardConsolidationService (no delete/recreate).

        // Intentionally no auto-utility posting from lease save.

        if (Schema::hasTable('lease_deposit_lines')) {
            $depositLines = $lease->depositLines()
                ->where('expected_amount', '>', 0)
                ->get();
            foreach ($depositLines as $line) {
                $expected = (float) $line->expected_amount;
                if ($expected <= 0) {
                    continue;
                }
                $paidTotal = (float) $line->paid_amount;
                $expectedParts = $this->splitMoneyAcrossParts($expected, $unitCount);
                $paidParts = $this->splitMoneyAcrossParts($paidTotal, $unitCount);
                foreach ($units->values() as $idx => $unit) {
                    $partExpected = (float) ($expectedParts[$idx] ?? 0.0);
                    if ($partExpected <= 0) {
                        continue;
                    }
                    $partPaid = (float) ($paidParts[$idx] ?? 0.0);
                    $partBalance = $partExpected - $partPaid;
                    $agentUserId = optional($unit->property)->agent_user_id ?? auth()->id();
                    $invoice = PmInvoice::query()->create([
                        'pm_lease_id' => $lease->id,
                        'property_unit_id' => (int) $unit->id,
                        'pm_tenant_id' => $tenantId,
                        'agent_user_id' => $agentUserId,
                        'created_by_user_id' => auth()->id(),
                        'invoice_no' => PmInvoice::nextInvoiceNumber(),
                        'issue_date' => now()->toDateString(),
                        'due_date' => $lease->start_date?->toDateString() ?? now()->toDateString(),
                        'amount' => $partExpected,
                        'amount_paid' => $partPaid,
                        'status' => PmInvoice::STATUS_SENT,
                        'invoice_type' => PmInvoice::TYPE_MIXED,
                        'billing_period' => $billingMonth,
                        'description' => self::AUTO_DEPOSIT_PREFIX.' '.$line->label,
                    ]);
                    $invoice->syncAmountPaidFromAllocations();
                }
            }
        }
    }

    public function leases(Request $request): View|StreamedResponse
    {
        $activeTab = $request->string('tab')->toString() === 'expiry' ? 'expiry' : 'leases';
        $filters = $this->leaseListFiltersFromRequest($request);
        $cascade = app(PropertyFilterCascadeCatalog::class);
        $propertyId = (int) $filters['property_id'];
        $unitId = (int) $filters['unit_id'];
        $tenantId = (int) $filters['pm_tenant_id'];
        $cascadeViewData = [
            'properties' => $cascade->properties(),
            'units' => $cascade->unitsForProperty($propertyId, 250, $unitId),
            'tenantsForFilter' => $cascade->leaseTenantsForFilter($tenantId, $propertyId, $unitId, 250),
        ];

        $export = strtolower((string) $request->query('export', ''));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            return $this->leaseListExportResponse($activeTab, $filters, $export);
        }

        if ($activeTab === 'expiry') {
            $expiryPayload = $this->expiryTablePayload($filters);

            return property_view('property.agent.tenants.leases', array_merge([
                'activeTab' => $activeTab,
                'stats' => $expiryPayload['stats'],
                'columns' => $expiryPayload['columns'],
                'tableRows' => $expiryPayload['tableRows'],
                'expiryFilterTexts' => $expiryPayload['expiryFilterTexts'],
                'filters' => $filters,
            ], $cascadeViewData));
        }

        $leaseQuery = PmLease::query()->with([
            'pmTenant:id,name,phone,email,account_number,opening_arrears_amount',
            'units:id,label,property_id',
            'units.property:id,name',
        ]);
        $this->applyLeaseListFilters($leaseQuery, $filters, applyStatus: true, filterEndDate: false);

        $statsFilters = $filters;
        $statsFilters['status'] = '';
        $statsFilters['expiring'] = '';
        $statsQuery = PmLease::query();
        $this->applyLeaseListFilters($statsQuery, $statsFilters, applyStatus: false, filterEndDate: false);
        $stats = $this->leaseListStatsFromQuery($statsQuery);

        $summaryStates = [
            'All leases' => ['status' => '', 'expiring' => ''],
            'Active' => ['status' => PmLease::STATUS_ACTIVE, 'expiring' => ''],
            'Upcoming' => ['status' => 'upcoming', 'expiring' => ''],
            'Ending ≤60d' => ['status' => PmLease::STATUS_ACTIVE, 'expiring' => 'within60'],
            'Draft' => ['status' => PmLease::STATUS_DRAFT, 'expiring' => ''],
            'Expired' => ['status' => PmLease::STATUS_EXPIRED, 'expiring' => ''],
            'Terminated' => ['status' => PmLease::STATUS_TERMINATED, 'expiring' => ''],
        ];
        $baseSummaryQuery = $request->query();
        unset($baseSummaryQuery['page']);
        foreach ($stats as &$stat) {
            if (isset($summaryStates[$stat['label']])) {
                $stat['href'] = route(
                    'property.tenants.leases',
                    array_merge($baseSummaryQuery, $summaryStates[$stat['label']]),
                    false,
                );
            }
        }
        unset($stat);

        $this->applyLeaseListSort($leaseQuery, $filters);
        $leaseQuery->select([
            'pm_leases.id',
            'pm_leases.pm_tenant_id',
            'pm_leases.start_date',
            'pm_leases.end_date',
            'pm_leases.monthly_rent',
            'pm_leases.status',
            'pm_leases.lease_variation_type',
        ]);
        $leasePager = $this->paginateLeaseList($leaseQuery, $filters);
        $leaseTenantIds = $leasePager->getCollection()->pluck('pm_tenant_id')->filter()->unique()->values();
        $leaseBalances = $leaseTenantIds->isEmpty()
            ? []
            : app(FinanceBalanceSnapshotService::class)->billableArQuery()
                ->whereIn('pm_tenant_id', $leaseTenantIds->all())
                ->selectRaw('pm_tenant_id, COALESCE(SUM(balance_due), 0) as outstanding_balance')
                ->groupBy('pm_tenant_id')
                ->pluck('outstanding_balance', 'pm_tenant_id')
                ->all();
        $rows = $leasePager->getCollection()
            ->map(fn (PmLease $l) => $this->mapLeaseListRow($l, true, (float) ($leaseBalances[$l->pm_tenant_id] ?? 0)))
            ->all();

        return property_view('property.agent.tenants.leases', array_merge([
            'activeTab' => $activeTab,
            'stats' => $stats,
            'columns' => ['Pick', 'Lease #', 'Unit(s)', 'Ac/No', 'Tenant', 'Phone', 'Email', 'Rent', 'Outstanding', 'Start', 'End', 'Variation', 'Status', 'Actions'],
            'tableRows' => $rows,
            'expiryFilterTexts' => [],
            'filters' => $filters,
            'leasePager' => $leasePager,
            'openLeaseCreateModal' => $request->boolean('open_create'),
        ], $cascadeViewData, $this->leaseFormPageContext($request)));
    }

    public function createForm(Request $request): View
    {
        return property_view('property.agent.tenants.lease_create_form', $this->leaseCreateFormViewData());
    }

    /**
     * @return array<string, mixed>
     */
    private function leaseCreateFormViewData(?Request $request = null): array
    {
        $request ??= request();
        $selectedTenantId = max(0, (int) old('pm_tenant_id', $request->query('pm_tenant_id', 0)));
        $selectedUnitIds = $this->normalizeUnitSelection((array) old('property_unit_ids', []));
        $selectedUnitId = max(0, (int) ($selectedUnitIds[0] ?? 0));
        if ($selectedUnitId <= 0) {
            $selectedUnitId = max(0, (int) $request->query('unit_id', 0));
            if ($selectedUnitId > 0) {
                $selectedUnitIds = [$selectedUnitId];
            }
        }
        $selectedPropertyId = max(0, (int) old('property_id', $request->query('property_id', 0)));
        if ($selectedPropertyId <= 0 && $selectedUnitId > 0) {
            $selectedPropertyId = (int) PropertyUnit::query()->whereKey($selectedUnitId)->value('property_id');
        }

        return array_merge($this->leaseFormStaticContext(), [
            'tenants' => collect(),
            'vacantUnits' => collect(),
            'vacantProperties' => collect(),
            'utilityChargeTemplatesByProperty' => [],
            'depositDefinitionsByProperty' => [],
            'leaseFormEndpoints' => $this->leaseFormEndpointUrls(),
            'leaseFormSelectedTenantId' => $selectedTenantId,
            'leaseFormSelectedUnitId' => $selectedUnitId,
            'leaseFormSelectedUnitIds' => $selectedUnitIds,
            'leaseFormSelectedPropertyId' => $selectedPropertyId,
        ]);
    }

    private function renderLeaseCreateFormResponse(Request $request, int $status = 200, ?Validator $validator = null): Response
    {
        $view = property_view('property.agent.tenants.lease_create_form', $this->leaseCreateFormViewData($request))
            ->withInput($request->except('_token'));
        if ($validator !== null) {
            $view->withErrors($validator);
        }

        return response($view, $status);
    }

    private function renderLeaseCreateSuccessResponse(): Response
    {
        $returnTo = (string) request()->input('return_to', '');
        $tenantId = (int) request()->input('return_tenant_id', request()->input('pm_tenant_id', 0));
        $propertyId = (int) request()->input('return_property_id', request()->input('property_id', 0));
        $tab = (string) request()->input('return_tab', 'leases');

        $leasesUrl = route('property.tenants.leases', absolute: false);
        if ($returnTo === 'tenant_show' && $tenantId > 0) {
            $leasesUrl = route('property.tenants.show', [
                'tenant' => $tenantId,
                'tab' => \App\Support\Property\PropertyEntityHub::normalizeTab('tenant', $tab),
            ], false);
        } elseif ($returnTo === 'property_show' && $propertyId > 0) {
            $leasesUrl = route('property.properties.show', [
                'property' => $propertyId,
                'tab' => \App\Support\Property\PropertyEntityHub::normalizeTab('property', $tab !== '' ? $tab : 'occupancy'),
            ], false);
        }

        return response(property_view('property.agent.tenants.lease_create_success', [
            'leasesUrl' => $leasesUrl,
            'message' => 'Lease saved.',
        ]));
    }

    public function store(Request $request): RedirectResponse|Response|\Illuminate\Http\JsonResponse
    {
        // The shared lease modal is loaded into this Turbo frame. Keep the
        // legacy frame name accepted for any older cached page that still
        // submits from it.
        $fromCreateModal = in_array($request->header('Turbo-Frame'), [
            'lease-create-frame',
            'lease-create-modal',
        ], true);

        try {
            return $this->storeLease($request, $fromCreateModal);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'The lease could not be saved.',
                    'errors' => $e->errors(),
                ], 422);
            }

            if ($fromCreateModal) {
                return $this->renderLeaseCreateFormResponse($request, 422, $e->validator);
            }

            throw $e;
        }
    }

    private function storeLease(Request $request, bool $fromCreateModal): RedirectResponse|Response|\Illuminate\Http\JsonResponse
    {
        $cfg = $this->leaseFieldConfig();
        $data = $request->validate([
            'pm_tenant_id' => [Rule::requiredIf($this->isFieldRequired($cfg, 'tenant_id')), 'nullable', 'exists:pm_tenants,id'],
            'start_date' => [Rule::requiredIf($this->isFieldRequired($cfg, 'start_date')), 'nullable', 'date'],
            'rent_due_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'penalty_grace_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'monthly_rent' => [Rule::requiredIf($this->isFieldRequired($cfg, 'rent_amount')), 'nullable', 'numeric', 'min:0'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
            'deposits' => ['nullable', 'array', 'max:20'],
            'deposits.*.amount' => ['nullable', 'numeric', 'min:0'],
            'utility_expense_type' => ['nullable', 'string', 'max:50'],
            'utility_expense_rate' => ['nullable', 'numeric', 'min:0', 'required_with:utility_expense_type'],
            'utility_expenses' => ['nullable', 'array', 'max:20'],
            'utility_expenses.*.type' => ['nullable', 'string', 'max:50'],
            'utility_expenses.*.billing_mode' => ['nullable', 'in:fixed,metered'],
            'utility_expenses.*.amount' => ['nullable', 'numeric', 'min:0'],
            'utility_expenses.*.rate_per_unit' => ['nullable', 'numeric', 'min:0'],
            'utility_expenses.*.fixed_charge' => ['nullable', 'numeric', 'min:0'],
            'status' => [Rule::requiredIf($this->isFieldRequired($cfg, 'status')), 'nullable', 'in:draft,active,expired,terminated'],
            'terms_summary' => ['nullable', 'string', 'max:5000'],
            ...$this->leaseRegisterFieldRules(),
            'property_unit_ids' => [Rule::requiredIf($this->isFieldRequired($cfg, 'property_unit_id')), 'nullable', 'array', 'max:100'],
            'property_unit_ids.*' => ['integer', 'distinct', 'exists:property_units,id'],
            'additional_deposits' => ['nullable', 'array', 'max:20'],
            'additional_deposits.*.label' => ['nullable', 'string', 'max:100'],
            'additional_deposits.*.amount' => ['nullable', 'numeric', 'min:0'],
            'opening_arrears' => ['nullable', 'array', 'max:20'],
            'opening_arrears.*.charge_type' => ['nullable', 'string', 'max:50'],
            'opening_arrears.*.specific_charge' => ['nullable', 'string', 'max:100'],
            'opening_arrears.*.period' => ['nullable', 'date_format:Y-m'],
            'opening_arrears.*.amount' => ['nullable', 'numeric', 'min:0'],
            'opening_rent_arrears' => ['nullable', 'numeric', 'min:0'],
            'opening_rent_arrears_period' => ['nullable', 'date_format:Y-m'],
            'opening_rent_arrears_details' => ['nullable', 'string', 'max:120'],
            'opening_deposit_arrears' => ['nullable', 'array', 'max:20'],
            'opening_deposit_arrears.*' => ['nullable', 'numeric', 'min:0'],
            'opening_arrears_manual_total' => ['nullable', 'numeric', 'min:0'],
            'opening_arrears_as_of_date' => ['nullable', 'date'],
            'opening_arrears_note' => ['nullable', 'string', 'max:500'],
            'carry_forward_submitted' => ['sometimes', 'boolean'],
            'carry_forward_touched' => ['sometimes', 'boolean'],
            'document' => ['nullable', 'file', 'max:15360', 'mimes:pdf,doc,docx,jpg,jpeg,png'],
        ]);

        $data['status'] = (string) ($data['status'] ?? PmLease::STATUS_ACTIVE);
        $unitIds = $this->normalizeUnitSelection((array) ($data['property_unit_ids'] ?? []));
        $unitPropertyIds = PropertyUnit::query()->whereIn('id', $unitIds)->distinct()->pluck('property_id')->map(static fn ($id): int => (int) $id);
        if ($unitPropertyIds->count() > 1) {
            throw ValidationException::withMessages([
                'property_unit_ids' => 'Select units from one property for each lease. You can create another lease for a different property.',
            ]);
        }
        $property = app(\App\Services\Property\PropertyManagementGuardService::class)->propertyForUnitIds($unitIds);
        if ($property) {
            app(\App\Services\Property\PropertyManagementGuardService::class)->assertCanCreateLease($property);
        }
        $depositLines = $this->prepareLeaseDepositLines($data, $unitIds);
        $utilityExpenses = $this->normalizeUtilityExpenses((array) ($data['utility_expenses'] ?? []));
        $legacyType = trim((string) ($data['utility_expense_type'] ?? ''));
        $legacyAmountRaw = $data['utility_expense_rate'] ?? ($data['utility_expense_amount'] ?? null);
        if ($legacyType !== '' && is_numeric($legacyAmountRaw) && (float) $legacyAmountRaw > 0) {
            array_unshift($utilityExpenses, [
                'type' => mb_substr($legacyType, 0, 50),
                'amount' => number_format((float) $legacyAmountRaw, 2, '.', ''),
            ]);
        }
        $this->assertUtilityExpenseTypesAllowed($utilityExpenses, $unitIds);
        $firstUtility = $utilityExpenses[0] ?? null;

        $lease = DB::transaction(function () use ($request, $data, $utilityExpenses, $firstUtility, $unitIds, $depositLines) {
            if ($data['status'] === PmLease::STATUS_ACTIVE) {
                $this->assertActiveLeaseRules((int) $data['pm_tenant_id'], $unitIds, null);
            }

            $payload = [
                'pm_tenant_id' => $data['pm_tenant_id'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'] ?? null,
                'monthly_rent' => $data['monthly_rent'],
                'deposit_amount' => $data['deposit_amount'] ?? 0,
                'utility_expense_type' => $firstUtility['type'] ?? ($data['utility_expense_type'] ?? null),
                'utility_expense_amount' => isset($firstUtility['amount']) ? (float) $firstUtility['amount'] : ($data['utility_expense_rate'] ?? null),
                'status' => $data['status'],
                'terms_summary' => ($data['terms_summary'] ?? '') !== ''
                    ? $data['terms_summary']
                    : PropertyPortalSetting::getWorkspaceValue('template_lease_text', null),
            ];
            $this->applyRentDueDayToPayload($payload, $data);
            if (Schema::hasColumn('pm_leases', 'penalty_grace_days')) {
                $payload['penalty_grace_days'] = $data['penalty_grace_days'] ?? null;
            }
            $this->applyLeaseRegisterFieldsToPayload($payload, $data);

            if (Schema::hasColumn('pm_leases', 'additional_deposits')) {
                $payload['additional_deposits'] = $this->normalizeAdditionalDeposits((array) ($data['additional_deposits'] ?? []));
            }
            $this->applyOpeningArrearsToPayload($payload, $request, $data, null, $unitIds);
            if (Schema::hasColumn('pm_leases', 'utility_expenses')) {
                $payload['utility_expenses'] = $utilityExpenses;
            }

            $lease = PmLease::query()->create($payload);
            app(\App\Services\Property\PropertyHrWorkflowService::class)->logLeaseCreated(
                (int) $lease->id,
                (int) ($lease->pm_tenant_id ?? 0) ?: null,
                $request->user(),
            );

            $lease->load('pmTenant');
            if ($unitIds !== []) {
                $lease->units()->sync($unitIds);
                if ($data['status'] === PmLease::STATUS_ACTIVE) {
                    PropertyUnit::query()->whereIn('id', $unitIds)->update([
                        'status' => PropertyUnit::STATUS_OCCUPIED,
                        'vacant_since' => null,
                    ]);
                    $this->ensureMovementLogged($lease, $unitIds, 'move_in', $data['start_date'] ?? null);
                } elseif (in_array($data['status'], [PmLease::STATUS_EXPIRED, PmLease::STATUS_TERMINATED], true)) {
                    $this->vacateUnitsIfNotInAnotherActiveLease($unitIds, excludeLeaseId: $lease->id);
                    $this->ensureMovementLogged($lease, $unitIds, 'move_out', $data['end_date'] ?? null);
                }
            }
            $this->syncLeaseDepositLines($lease, $depositLines);

            $this->syncLeaseRevenuePostings($lease);
            app(\App\Services\Property\LeaseBillingRentSync::class)
                ->syncFromLeaseRent($lease->fresh(['units']) ?? $lease);

            return $lease;
        });

        if ($request->hasFile('document')) {
            $this->persistLeaseDocument($lease, $request->file('document'), $request->user()?->id);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Lease saved successfully.',
                'lease_id' => (int) $lease->id,
            ], 201);
        }

        if ($fromCreateModal) {
            return $this->renderLeaseCreateSuccessResponse();
        }

        $hubRedirect = \App\Support\Property\TenantHubRedirect::toShow(
            $request,
            (int) ($data['pm_tenant_id'] ?? 0),
            'leases',
            'Lease saved.'
        );
        if ($hubRedirect) {
            return $hubRedirect;
        }

        $propertyHubRedirect = \App\Support\Property\PropertyHubRedirect::toShow(
            $request,
            (int) $request->input('return_property_id', $request->input('property_id', 0)),
            'occupancy',
            'Lease saved.'
        );
        if ($propertyHubRedirect) {
            return $propertyHubRedirect;
        }

        return redirect()
            ->route('property.tenants.leases', absolute: false)
            ->with('success', 'Lease saved.');
    }

    /**
     * @return array<string,array{enabled:bool,required:bool}>
     */
    private function leaseFieldConfig(): array
    {
        $defaults = [
            'tenant_id' => ['enabled' => true, 'required' => true],
            'property_unit_id' => ['enabled' => true, 'required' => true],
            'start_date' => ['enabled' => true, 'required' => true],
            'end_date' => ['enabled' => true, 'required' => false],
            'rent_amount' => ['enabled' => true, 'required' => true],
            'deposit_amount' => ['enabled' => true, 'required' => false],
            'status' => ['enabled' => true, 'required' => true],
        ];
        $raw = PropertyPortalSetting::getWorkspaceValue('system_setup_lease_fields_json', '');
        if (! is_string($raw) || trim($raw) === '') {
            return $defaults;
        }
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return $defaults;
        }
        foreach ($decoded as $row) {
            if (! is_array($row)) {
                continue;
            }
            $key = trim((string) ($row['key'] ?? ''));
            if ($key === '' || ! array_key_exists($key, $defaults)) {
                continue;
            }
            $defaults[$key]['enabled'] = ! array_key_exists('enabled', $row) || (bool) $row['enabled'];
            $defaults[$key]['required'] = (bool) ($row['required'] ?? false);
        }

        return $defaults;
    }

    /**
     * @param  array<string,array{enabled:bool,required:bool}>  $config
     */
    private function isFieldRequired(array $config, string $field): bool
    {
        return (bool) (($config[$field]['enabled'] ?? false) && ($config[$field]['required'] ?? false));
    }

    /**
     * @return array<string,string>
     */
    private function openingArrearsTypeOptions(): array
    {
        return [
            'rent' => 'Rent',
            'water' => 'Water',
            'electricity' => 'Electricity',
            'service_charge' => 'Service charge',
            'garbage' => 'Garbage',
            'internet' => 'Internet',
            'parking' => 'Parking',
            'utility_other' => 'Other utility',
            'penalty' => 'Penalty',
            'other' => 'Other charge',
            'custom_charge' => 'Custom charge',
        ];
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    private function buildOpeningArrearsPayload(array $data): array
    {
        $items = collect((array) ($data['opening_arrears_items'] ?? []))
            ->filter(fn ($item): bool => is_array($item))
            ->map(function (array $item): array {
                return [
                    'type' => (string) ($item['type'] ?? ''),
                    'period' => (string) ($item['period'] ?? ''),
                    'amount' => round((float) ($item['amount'] ?? 0), 2),
                    'label' => trim((string) ($item['label'] ?? '')),
                    'reference' => trim((string) ($item['reference'] ?? '')),
                ];
            })
            ->filter(fn (array $item): bool => $item['type'] !== '' && $item['period'] !== '' && $item['amount'] > 0)
            ->values();

        $categories = [
            'opening_arrears_rent' => 0.0,
            'opening_arrears_utilities' => 0.0,
            'opening_arrears_penalties' => 0.0,
            'opening_arrears_other' => 0.0,
        ];
        $utilityTypes = ['water', 'electricity', 'service_charge', 'garbage', 'internet', 'parking', 'utility_other'];
        foreach ($items as $item) {
            $type = (string) $item['type'];
            $amount = (float) $item['amount'];
            if ($type === 'rent') {
                $categories['opening_arrears_rent'] += $amount;
            } elseif ($type === 'penalty') {
                $categories['opening_arrears_penalties'] += $amount;
            } elseif (in_array($type, $utilityTypes, true)) {
                $categories['opening_arrears_utilities'] += $amount;
            } else {
                $categories['opening_arrears_other'] += $amount;
            }
        }

        $computedTotal = array_sum($categories);
        $manualTotal = (float) ($data['opening_arrears_amount'] ?? 0);
        $total = $computedTotal > 0 ? $computedTotal : $manualTotal;
        $asOf = $total > 0 ? ($data['opening_arrears_as_of'] ?? now()->toDateString()) : null;

        return [
            'opening_arrears_rent' => (float) $categories['opening_arrears_rent'],
            'opening_arrears_utilities' => (float) $categories['opening_arrears_utilities'],
            'opening_arrears_penalties' => (float) $categories['opening_arrears_penalties'],
            'opening_arrears_other' => (float) $categories['opening_arrears_other'],
            'opening_arrears_amount' => $total,
            'opening_arrears_as_of' => $asOf,
            'opening_arrears_notes' => $data['opening_arrears_notes'] ?? null,
            'opening_arrears_items' => $items->all(),
        ];
    }

    public function show(PmLease $lease): View
    {
        $relations = ['pmTenant', 'units.property', 'documents'];
        if (Schema::hasTable('lease_deposit_lines')) {
            $relations[] = 'depositLines';
        }
        $lease->load($relations);

        if ($lease->status === PmLease::STATUS_ACTIVE) {
            foreach ($lease->units as $unit) {
                $unit->setRelation('leases', collect([$lease]));
            }
        }

        $units = $lease->units->map(fn ($u) => ($u->property->name ?? '—').' / '.$u->label)->implode(', ');
        $daysLeft = $lease->end_date
            ? ($lease->end_date->isBefore(today()) ? 0 : (int) today()->diffInDays($lease->end_date))
            : null;
        $isEndingSoon = $lease->status === PmLease::STATUS_ACTIVE
            && $lease->end_date
            && $lease->end_date->lte(now()->addDays(60));

        $carryForwardTotal = $this->leaseCarryForwardTotal($lease);
        $tenantId = (int) ($lease->pm_tenant_id ?? 0);
        $unitIds = $lease->units->pluck('id')->map(fn ($id) => (int) $id)->filter()->values();

        $rentChanges = collect();
        if (Schema::hasTable('pm_activity_logs')) {
            $rentChanges = PmActivityLog::query()
                ->with('actor:id,name')
                ->where('pm_lease_id', $lease->id)
                ->where('action', 'lease.updated')
                ->orderBy('occurred_at')
                ->orderBy('id')
                ->get()
                ->filter(fn (PmActivityLog $log) => data_get($log->payload, 'changes.monthly_rent') !== null)
                ->values();
        }
        $rentHistory = collect();
        if ($rentChanges->isNotEmpty()) {
            $firstRentChange = data_get($rentChanges->first()->payload, 'changes.monthly_rent');
            $rentHistory->push([
                'date' => $lease->start_date,
                'from' => null,
                'to' => (float) ($firstRentChange['from'] ?? $lease->monthly_rent),
                'actor' => null,
                'label' => 'Starting rent',
            ]);
            foreach ($rentChanges as $log) {
                $change = data_get($log->payload, 'changes.monthly_rent', []);
                $rentHistory->push([
                    'date' => $log->occurred_at,
                    'from' => isset($change['from']) ? (float) $change['from'] : null,
                    'to' => isset($change['to']) ? (float) $change['to'] : null,
                    'actor' => $log->actor?->name,
                    'label' => 'Rent changed',
                ]);
            }
        } else {
            $rentHistory->push([
                'date' => $lease->start_date,
                'from' => null,
                'to' => (float) $lease->monthly_rent,
                'actor' => null,
                'label' => 'Recorded rent',
            ]);
        }

        $outstanding = 0.0;
        if ($tenantId > 0) {
            $outstanding = app(FinanceBalanceSnapshotService::class)->tenantOutstanding($tenantId);
        }

        $recentInvoices = collect();
        if (Schema::hasTable('pm_invoices')) {
            $recentInvoices = PmInvoice::query()
                ->where(function ($query) use ($lease, $tenantId, $unitIds) {
                    $query->where('pm_lease_id', $lease->id);
                    if ($tenantId > 0) {
                        $query->orWhere(function ($inner) use ($tenantId, $unitIds) {
                            $inner->where('pm_tenant_id', $tenantId);
                            if ($unitIds->isNotEmpty()) {
                                $inner->whereIn('property_unit_id', $unitIds->all());
                            }
                        });
                    }
                })
                ->orderByDesc('issue_date')
                ->orderByDesc('id')
                ->limit(8)
                ->get();
        }

        $recentPayments = collect();
        if ($tenantId > 0 && Schema::hasTable('pm_payments')) {
            $recentPayments = PmPayment::query()
                ->where('pm_tenant_id', $tenantId)
                ->orderByDesc('paid_at')
                ->orderByDesc('id')
                ->limit(8)
                ->get();
        }

        $primaryUnit = $lease->units->first();
        $quickActions = [
            ['label' => 'Edit lease', 'route' => 'property.leases.edit', 'params' => ['lease' => $lease->id], 'icon' => 'fa-pen-to-square', 'tone' => 'primary'],
        ];
        if ($tenantId > 0) {
            $quickActions[] = ['label' => 'Tenant', 'route' => 'property.tenants.show', 'params' => ['tenant' => $tenantId], 'icon' => 'fa-user'];
            $quickActions[] = ['label' => 'Statement', 'route' => 'property.tenants.statement', 'params' => ['tenant' => $tenantId], 'icon' => 'fa-file-invoice'];
            $quickActions[] = ['label' => 'Notices', 'route' => 'property.tenants.notices', 'params' => ['tenant_id' => $tenantId], 'icon' => 'fa-bell'];
        }
        $quickActions[] = ['label' => 'Invoices', 'route' => 'property.revenue.invoices', 'params' => array_filter(['unit_id' => $primaryUnit?->id, 'tenant_id' => $tenantId ?: null]), 'icon' => 'fa-file-lines'];
        $quickActions[] = ['label' => 'Payments', 'route' => 'property.revenue.payments', 'params' => array_filter(['unit_id' => $primaryUnit?->id, 'tenant_id' => $tenantId ?: null]), 'icon' => 'fa-money-bill'];
        if ($primaryUnit) {
            $quickActions[] = ['label' => 'Maintenance', 'route' => 'property.maintenance.requests', 'params' => ['unit_id' => $primaryUnit->id], 'icon' => 'fa-screwdriver-wrench'];
            $quickActions[] = ['label' => 'Utilities', 'route' => 'property.revenue.utilities', 'params' => ['unit_id' => $primaryUnit->id], 'icon' => 'fa-droplet'];
            $quickActions[] = ['label' => 'Property', 'route' => 'property.properties.show', 'params' => ['property' => $primaryUnit->property_id, 'tab' => 'units'], 'icon' => 'fa-building'];
        }

        return property_view('property.agent.tenants.lease_show', [
            'lease' => $lease,
            'activeTab' => \App\Support\Property\PropertyEntityHub::activeTabFromRequest(request(), 'lease'),
            'unitsLabel' => $units !== '' ? $units : '—',
            'daysLeft' => $daysLeft,
            'isEndingSoon' => $isEndingSoon,
            'carryForwardTotal' => $carryForwardTotal,
            'outstanding' => $outstanding,
            'recentInvoices' => $recentInvoices,
            'recentPayments' => $recentPayments,
            'rentChanges' => $rentChanges,
            'rentHistory' => $rentHistory,
            'quickActions' => $quickActions,
        ]);
    }

    public function downloadAgreementPdf(PmLease $lease, \App\Services\Property\PropertyLegalDocumentPdfService $documents): Response
    {
        return response($documents->leaseAgreement($lease), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="tenancy-agreement-'.$lease->id.'.pdf"',
        ]);
    }

    public function previewAgreement(PmLease $lease, \App\Services\Property\PropertyLegalDocumentPdfService $documents): Response
    {
        return response($documents->leaseAgreementHtml($lease), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function storeDocument(Request $request, PmLease $lease): RedirectResponse
    {
        $data = $request->validate([
            'document' => ['required', 'file', 'max:15360', 'mimes:pdf,doc,docx,jpg,jpeg,png'],
        ]);
        $this->persistLeaseDocument($lease, $data['document'], $request->user()?->id);

        return back()->with('success', 'Lease document uploaded.');
    }

    private function persistLeaseDocument(PmLease $lease, \Illuminate\Http\UploadedFile $file, ?int $userId): void
    {
        $path = $file->store('property/leases/'.$lease->id, 'local');
        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages(['document' => 'The file could not be saved. Please try again.']);
        }

        try {
            $lease->documents()->create([
                'file_name' => mb_substr($file->getClientOriginalName() ?: 'lease-document', 0, 255),
                'disk' => 'local',
                'path' => $path,
                'mime_type' => $file->getMimeType(),
                'size_bytes' => (int) $file->getSize(),
                'uploaded_by' => $userId,
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    public function downloadDocument(PmLease $lease, PmLeaseDocument $document): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless(auth()->user()?->hasPmPermission('leases.manage'), 403);
        abort_unless((int) $document->pm_lease_id === (int) $lease->id, 404);
        abort_unless(Storage::disk($document->disk)->exists($document->path), 404);

        return Storage::disk($document->disk)->download($document->path, $document->file_name, [
            'Content-Type' => $document->mime_type ?: 'application/octet-stream',
        ]);
    }

    public function rentTerms(PmLease $lease): View
    {
        $lease->load(['pmTenant:id,name', 'units:id,label,property_id', 'units.property:id,name', 'rentTerms', 'amendments', 'parties.tenant:id,name,phone', 'moveoutCases.unit:id,label,property_id', 'moveoutCases.unit.property:id,name', 'moveoutCases.finalUtilityInvoice:id,invoice_no,amount,amount_paid,status', 'depositDeductions.depositLine', 'depositLines']);
        $moveoutInspections = PmUnitMovement::query()->whereIn('property_unit_id', $lease->units->pluck('id'))
            ->where('movement_type', 'move_out')->with('unit')->latest('completed_on')->get();
        $tenants = PmTenant::query()->orderBy('name')->get(['id', 'name', 'phone']);
        return view('property.agent.tenants.lease_rent_terms', compact('lease', 'tenants', 'moveoutInspections'));
    }

    public function moveoutSettlementPdf(PmLease $lease, PmTenantMoveoutCase $case): StreamedResponse
    {
        abort_unless((int) $case->pm_lease_id === (int) $lease->id, 404);
        $lease->load(['pmTenant', 'units.property', 'depositLines', 'depositDeductions.depositLine']);
        $held = round((float) $lease->depositLines->where('is_refundable', true)->sum('paid_amount'), 2);
        $deductions = $lease->depositDeductions->whereIn('status', ['approved', 'posted'])->values();
        $deducted = round((float) $deductions->sum('amount'), 2);
        $utilityBalance = round((float) ($case->finalUtilityInvoice?->balanceDue() ?? 0), 2);
        $pdf = app('dompdf.wrapper');
        $pdf->loadView('property.agent.tenants.moveout_settlement_statement', [
            'lease' => $lease, 'case' => $case->load('unit.property', 'finalUtilityInvoice'),
            'held' => $held, 'deductions' => $deductions, 'deducted' => $deducted, 'utilityBalance' => $utilityBalance,
            'netRefund' => max(0, round($held - $deducted - $utilityBalance, 2)), 'balanceOwed' => max(0, round($deducted + $utilityBalance - $held, 2)),
        ]);
        return response()->streamDownload(static fn () => print($pdf->output()), 'moveout-settlement-'.$case->id.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function storeRentTerm(Request $request, PmLease $lease): RedirectResponse
    {
        $data = $request->validate([
            'effective_from' => ['required', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'monthly_rent' => ['required', 'numeric', 'min:0'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'escalation_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'escalation_interval_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'label' => ['nullable', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $date = \Illuminate\Support\Carbon::parse($data['effective_from'])->toDateString();
        abort_if(PmLeaseRentTerm::query()->where('pm_lease_id', $lease->id)->whereDate('effective_from', $date)->exists(), 422, 'A rent term already starts on this date.');

        $term = DB::transaction(function () use ($lease, $data): PmLeaseRentTerm {
            $term = $lease->rentTerms()->create([
                'effective_from' => $data['effective_from'],
                'effective_to' => $data['effective_to'] ?? null,
                'monthly_rent' => round((float) $data['monthly_rent'], 2),
                'discount_amount' => round((float) ($data['discount_amount'] ?? 0), 2),
                'discount_percent' => round((float) ($data['discount_percent'] ?? 0), 3),
                'escalation_percent' => $data['escalation_percent'] ?? null,
                'escalation_interval_months' => $data['escalation_interval_months'] ?? null,
                'label' => $data['label'] ?? null,
                'notes' => $data['reason'],
                'created_by' => auth()->id(),
            ]);
            PmLeaseAmendment::query()->create([
                'pm_lease_id' => $lease->id,
                'rent_term_id' => $term->id,
                'effective_date' => $term->effective_from,
                'amendment_type' => (float) $term->discount_amount > 0 || (float) $term->discount_percent > 0 ? 'concession' : 'rent_revision',
                'before_data' => ['monthly_rent' => (float) $lease->monthly_rent],
                'after_data' => $term->only(['monthly_rent', 'discount_amount', 'discount_percent', 'effective_from', 'effective_to']),
                'reason' => $data['reason'],
                'created_by' => auth()->id(),
            ]);
            // A permanent base-rent increase creates a deposit top-up request
            // for percentage-of-rent deposit definitions, without rewriting the
            // original deposit line or its payment history.
            if (! $term->effective_to && (float) $term->discount_amount === 0.0 && (float) $term->discount_percent === 0.0
                && (float) $term->monthly_rent > (float) $lease->monthly_rent && Schema::hasTable('lease_deposit_lines')) {
                $lease->loadMissing(['units.property', 'depositLines.definition']);
                $propertyId = (int) ($lease->units->first()?->property_id ?? 0);
                $definitions = $propertyId > 0 ? DepositDefinition::query()->where('property_id', $propertyId)->where('is_active', true)->where('amount_mode', DepositDefinition::MODE_PERCENT_RENT)->get() : collect();
                foreach ($definitions as $definition) {
                    $required = round((float) $term->monthly_rent * (float) $definition->amount_value / 100, 2);
                    $existing = (float) $lease->depositLines->where('deposit_definition_id', $definition->id)->sum('expected_amount');
                    $topUp = round(max(0.0, $required - $existing), 2);
                    if ($topUp <= 0.009) continue;
                    $lease->depositLines()->create([
                        'deposit_definition_id' => $definition->id,
                        'deposit_key' => $definition->deposit_key,
                        'label' => 'Rent increase top-up · '.$definition->label,
                        'expected_amount' => $topUp,
                        'paid_amount' => 0,
                        'balance_amount' => $topUp,
                        'is_refundable' => $definition->is_refundable,
                        'refund_status' => 'not_refunded',
                        'meta' => ['source' => 'rent_increase_top_up', 'effective_from' => $term->effective_from->toDateString(), 'required_total' => $required],
                    ]);
                }
            }
            return $term;
        });

        return redirect()->route('property.leases.rent_terms', $lease)->with('success', 'Rent term saved. Issued invoices remain unchanged; use the rent supplement or credit note workflow to adjust billed periods. Percentage-based deposit top-ups are added as outstanding deposit requests.');
    }

    public function storeLeaseParty(Request $request, PmLease $lease): RedirectResponse
    {
        $data = $request->validate([
            'pm_tenant_id' => ['required', 'exists:pm_tenants,id'],
            'role' => ['required', 'in:tenant,roommate,corporate,guarantor'],
            'payment_share_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_primary_payer' => ['nullable', 'boolean'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);
        DB::transaction(function () use ($lease, $data): void {
            if (! $lease->parties()->exists()) {
                $lease->parties()->create([
                    'pm_tenant_id' => $lease->pm_tenant_id,
                    'role' => 'tenant',
                    'payment_share_percent' => 100,
                    'is_primary_payer' => true,
                    'effective_from' => $lease->start_date?->toDateString(),
                ]);
            }
            $primary = (bool) ($data['is_primary_payer'] ?? false);
            if ($primary) {
                $lease->parties()->update(['is_primary_payer' => false]);
            }
            $party = $lease->parties()->updateOrCreate(
                ['pm_tenant_id' => $data['pm_tenant_id']],
                [
                    'role' => $data['role'],
                    'payment_share_percent' => $data['payment_share_percent'],
                    'is_primary_payer' => $primary,
                    'effective_from' => $data['effective_from'] ?? null,
                    'effective_to' => $data['effective_to'] ?? null,
                ],
            );
            if ($primary) {
                $lease->update(['pm_tenant_id' => $party->pm_tenant_id]);
            }
        });
        return redirect()->route('property.leases.rent_terms', $lease)->with('success', 'Lease party saved. Payments from listed parties can now be applied to the lease invoices.');
    }

    public function storeMoveoutCase(Request $request, PmLease $lease): RedirectResponse
    {
        $data = $request->validate([
            'notice_received_on' => ['nullable', 'date'],
            'vacate_on' => ['required', 'date', 'after_or_equal:notice_received_on'],
            'property_unit_id' => ['nullable', 'integer'],
            'final_water_reading' => ['nullable', 'numeric', 'min:0'],
            'final_electricity_reading' => ['nullable', 'numeric', 'min:0'],
            'checkout_notes' => ['nullable', 'string', 'max:3000'],
        ]);
        $unitId = (int) ($data['property_unit_id'] ?? 0) ?: (int) $lease->units()->value('property_units.id');
        if ($unitId && ! $lease->units()->where('property_units.id', $unitId)->exists()) {
            throw ValidationException::withMessages(['property_unit_id' => 'The selected unit is not linked to this lease.']);
        }
        $case = DB::transaction(function () use ($request, $lease, $data, $unitId): PmTenantMoveoutCase {
            $case = PmTenantMoveoutCase::query()->create([
                'pm_lease_id' => $lease->id,
                'pm_tenant_id' => $lease->pm_tenant_id,
                'property_unit_id' => $unitId ?: null,
                'notice_received_on' => $data['notice_received_on'] ?? null,
                'vacate_on' => $data['vacate_on'],
                'status' => 'open',
                'checklist' => ['keys_returned' => false, 'inspection_complete' => false, 'utilities_finalized' => false, 'account_reconciled' => false],
                'final_meter_readings' => array_filter([
                    'water' => $data['final_water_reading'] ?? null,
                    'electricity' => $data['final_electricity_reading'] ?? null,
                    'notes' => $data['checkout_notes'] ?? null,
                ], fn ($value) => $value !== null && $value !== ''),
                'created_by' => $request->user()?->id,
            ]);
            if (! $lease->end_date || $lease->end_date->gt($case->vacate_on)) {
                $lease->update(['end_date' => $case->vacate_on]);
            }
            if ($unitId > 0) {
                PropertyUnit::query()->whereKey($unitId)->where('status', PropertyUnit::STATUS_OCCUPIED)
                    ->update(['status' => PropertyUnit::STATUS_NOTICE]);
            }
            return $case;
        });
        return redirect()->route('property.leases.rent_terms', $lease)->with('success', 'Move-out case opened. Rent billing is limited through the vacate date; complete checkout and deposit clearance separately.');
    }

    public function updateMoveoutChecklist(Request $request, PmLease $lease, PmTenantMoveoutCase $case): RedirectResponse
    {
        abort_unless((int) $case->pm_lease_id === (int) $lease->id, 404);
        abort_if($case->status === 'completed', 422, 'This move-out case is already complete.');
        $data = $request->validate([
            'keys_returned' => ['nullable', 'boolean'],
            'inspection_complete' => ['nullable', 'boolean'],
            'utilities_finalized' => ['nullable', 'boolean'],
            'account_reconciled' => ['nullable', 'boolean'],
        ]);
        $checklist = array_merge(
            ['keys_returned' => false, 'inspection_complete' => false, 'utilities_finalized' => false, 'account_reconciled' => false],
            (array) $case->checklist,
            array_map(fn ($value) => (bool) $value, $data),
        );
        $complete = ! in_array(false, $checklist, true);
        if (($checklist['utilities_finalized'] ?? false) === true) {
            app(\App\Services\Property\MoveoutUtilitySettlementService::class)->settle($case->fresh(), $request->user()?->id);
        }
        $case->update([
            'checklist' => $checklist,
            'status' => $complete ? 'ready_to_finalize' : 'checkout',
            'completed_at' => null,
        ]);
        return redirect()->route('property.leases.rent_terms', $lease)->with('success', $complete ? 'Move-out checklist complete. Review deductions and finalize the move-out to vacate the unit.' : 'Move-out checklist updated.');
    }

    public function finalizeMoveout(Request $request, PmLease $lease, PmTenantMoveoutCase $case): RedirectResponse
    {
        abort_unless((int) $case->pm_lease_id === (int) $lease->id, 404);
        $checklist = (array) $case->checklist;
        abort_if(in_array(false, array_map(fn ($key) => (bool) ($checklist[$key] ?? false), ['keys_returned', 'inspection_complete', 'utilities_finalized', 'account_reconciled']), true), 422, 'Complete all move-out checklist items before finalizing.');
        if (PmLeaseDepositDeduction::query()->where('pm_lease_id', $lease->id)->where('status', 'draft')->exists()) {
            return back()->withErrors(['moveout' => 'Approve or remove every draft deposit deduction before finalizing the move-out.']);
        }

        DB::transaction(function () use ($lease, $case, $request): void {
            $locked = PmTenantMoveoutCase::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();
            if (! $locked->final_utility_invoice_id && ! $locked->utilities_settled_at) {
                app(\App\Services\Property\MoveoutUtilitySettlementService::class)->settle($locked, $request->user()?->id);
                $locked->refresh();
            }
            PmLeaseDepositDeduction::query()->where('pm_lease_id', $lease->id)->where('status', 'approved')->update(['status' => 'posted']);
            $this->terminateLease($lease->fresh());
            $locked->update(['status' => 'completed', 'completed_at' => now()]);
        });

        return redirect()->route('property.leases.rent_terms', $lease)->with('success', 'Move-out finalized. The lease is terminated and units without another active lease are now vacant.');
    }

    public function storeDepositDeduction(Request $request, PmLease $lease): RedirectResponse
    {
        $data = $request->validate([
            'lease_deposit_line_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'category' => ['required', 'in:rent_arrears,utilities,damage,cleaning,other'],
            'description' => ['required', 'string', 'max:255'],
            'incurred_on' => ['nullable', 'date'],
        ]);
        $line = LeaseDepositLine::query()->where('pm_lease_id', $lease->id)->whereKey($data['lease_deposit_line_id'])->firstOrFail();
        $alreadyClaimed = (float) PmLeaseDepositDeduction::query()->where('lease_deposit_line_id', $line->id)->whereIn('status', ['draft', 'approved'])->sum('amount');
        if ((float) $data['amount'] + $alreadyClaimed > (float) $line->paid_amount + 0.009) {
            throw ValidationException::withMessages(['amount' => 'Deductions cannot exceed the paid amount for this deposit line.']);
        }
        PmLeaseDepositDeduction::query()->create([
            'lease_deposit_line_id' => $line->id,
            'pm_lease_id' => $lease->id,
            'amount' => round((float) $data['amount'], 2),
            'category' => $data['category'],
            'description' => $data['description'],
            'incurred_on' => $data['incurred_on'] ?? null,
            'status' => 'draft',
            'created_by' => $request->user()?->id,
        ]);
        return redirect()->route('property.leases.rent_terms', $lease)->with('success', 'Deposit deduction added as a draft for review.');
    }

    public function approveDepositDeduction(PmLease $lease, PmLeaseDepositDeduction $deduction): RedirectResponse
    {
        abort_unless((int) $deduction->pm_lease_id === (int) $lease->id, 404);
        abort_unless($deduction->status === 'draft', 422, 'Only draft deductions can be approved.');
        $deduction->update(['status' => 'approved']);
        return redirect()->route('property.leases.rent_terms', $lease)->with('success', 'Deposit deduction approved.');
    }

    public function edit(Request $request, PmLease $lease): View
    {
        $lease->load(['pmTenant', 'units.property', 'documents']);
        $utilityChargeTemplatesByProperty = $this->utilityChargeTemplatesByPropertyMerged();

        $carryForwardTotal = $this->leaseCarryForwardTotal($lease);

        return property_view('property.agent.tenants.lease_edit', array_merge([
            'lease' => $lease,
            'carryForwardTotal' => $carryForwardTotal,
            'tenants' => $this->selectableTenants($lease),
            'units' => $this->leaseAssignableUnits($lease)->get(),
            'vacantProperties' => $this->leaseAssignableUnits($lease)->get()
                ->pluck('property')
                ->filter()
                ->unique('id')
                ->sortBy('name')
                ->values(),
            'utilityChargeTemplatesByProperty' => $utilityChargeTemplatesByProperty,
            'depositDefinitionsByProperty' => $this->depositDefinitionsByProperty(),
            'leaseTemplate' => PropertyPortalSetting::getWorkspaceValue('template_lease_text', ''),
            'openingArrearsTypeOptions' => $this->openingArrearsTypeOptions(),
        ], $this->propertyFormModalViewData($request)));
    }

    public function update(Request $request, PmLease $lease): RedirectResponse|Response
    {
        $lease->load(['units:id', 'pmTenant']);

        $data = $request->validate([
            'pm_tenant_id' => ['required', 'exists:pm_tenants,id'],
            'start_date' => ['required', 'date'],
            'rent_due_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'penalty_grace_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'monthly_rent' => ['required', 'numeric', 'min:0'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
            'utility_expense_type' => ['nullable', 'string', 'max:50'],
            'utility_expense_rate' => ['nullable', 'numeric', 'min:0', 'required_with:utility_expense_type'],
            'utility_expenses' => ['nullable', 'array', 'max:20'],
            'utility_expenses.*.type' => ['nullable', 'string', 'max:50'],
            'utility_expenses.*.billing_mode' => ['nullable', 'in:fixed,metered'],
            'utility_expenses.*.amount' => ['nullable', 'numeric', 'min:0'],
            'utility_expenses.*.rate_per_unit' => ['nullable', 'numeric', 'min:0'],
            'utility_expenses.*.fixed_charge' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', 'in:draft,active,expired,terminated'],
            'terms_summary' => ['nullable', 'string', 'max:5000'],
            ...$this->leaseRegisterFieldRules(),
            'property_unit_ids' => ['nullable', 'array', 'max:1'],
            'property_unit_ids.*' => ['integer', 'exists:property_units,id'],
            'additional_deposits' => ['nullable', 'array', 'max:20'],
            'additional_deposits.*.label' => ['nullable', 'string', 'max:100'],
            'additional_deposits.*.amount' => ['nullable', 'numeric', 'min:0'],
            'opening_arrears' => ['nullable', 'array', 'max:20'],
            'opening_arrears.*.charge_type' => ['nullable', 'string', 'max:50'],
            'opening_arrears.*.specific_charge' => ['nullable', 'string', 'max:100'],
            'opening_arrears.*.period' => ['nullable', 'date_format:Y-m'],
            'opening_arrears.*.amount' => ['nullable', 'numeric', 'min:0'],
            'opening_rent_arrears' => ['nullable', 'numeric', 'min:0'],
            'opening_rent_arrears_period' => ['nullable', 'date_format:Y-m'],
            'opening_rent_arrears_details' => ['nullable', 'string', 'max:120'],
            'opening_deposit_arrears' => ['nullable', 'array', 'max:20'],
            'opening_deposit_arrears.*' => ['nullable', 'numeric', 'min:0'],
            'opening_arrears_manual_total' => ['nullable', 'numeric', 'min:0'],
            'opening_arrears_as_of_date' => ['nullable', 'date'],
            'opening_arrears_note' => ['nullable', 'string', 'max:500'],
            'carry_forward_submitted' => ['sometimes', 'boolean'],
            'carry_forward_touched' => ['sometimes', 'boolean'],
        ]);

        $unitIds = $this->normalizeSingleUnitSelection((array) ($data['property_unit_ids'] ?? []));
        $depositLines = $this->prepareLeaseDepositLines($data, $unitIds);
        $utilityExpenses = $this->normalizeUtilityExpenses((array) ($data['utility_expenses'] ?? []));
        $legacyType = trim((string) ($data['utility_expense_type'] ?? ''));
        $legacyAmountRaw = $data['utility_expense_rate'] ?? ($data['utility_expense_amount'] ?? null);
        if ($legacyType !== '' && is_numeric($legacyAmountRaw) && (float) $legacyAmountRaw > 0) {
            array_unshift($utilityExpenses, [
                'type' => mb_substr($legacyType, 0, 50),
                'amount' => number_format((float) $legacyAmountRaw, 2, '.', ''),
            ]);
        }
        $this->assertUtilityExpenseTypesAllowed($utilityExpenses, $unitIds);
        $firstUtility = $utilityExpenses[0] ?? null;

        $beforeSnapshot = [
            'monthly_rent' => round((float) $lease->monthly_rent, 2),
            'status' => (string) $lease->status,
            'start_date' => optional($lease->start_date)->toDateString(),
            'end_date' => optional($lease->end_date)->toDateString(),
            'pm_tenant_id' => (int) $lease->pm_tenant_id,
            'deposit_amount' => round((float) $lease->deposit_amount, 2),
            'rent_due_day' => (int) ($lease->rent_due_day ?? 0),
        ];

        DB::transaction(function () use ($request, $data, $lease, $utilityExpenses, $firstUtility, $unitIds, $depositLines) {
            $prevStatus = $lease->status;
            $prevUnitIds = $lease->units->pluck('id')->map(fn ($v) => (int) $v)->all();
            if ($data['status'] === PmLease::STATUS_ACTIVE) {
                $this->assertActiveLeaseRules((int) $data['pm_tenant_id'], $unitIds, (int) $lease->id);
            }

            $payload = [
                'pm_tenant_id' => $data['pm_tenant_id'],
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'] ?? null,
                'monthly_rent' => $data['monthly_rent'],
                'deposit_amount' => $data['deposit_amount'] ?? 0,
                'utility_expense_type' => $firstUtility['type'] ?? ($data['utility_expense_type'] ?? null),
                'utility_expense_amount' => isset($firstUtility['amount']) ? (float) $firstUtility['amount'] : ($data['utility_expense_rate'] ?? null),
                'status' => $data['status'],
                'terms_summary' => ($data['terms_summary'] ?? '') !== ''
                    ? $data['terms_summary']
                    : PropertyPortalSetting::getWorkspaceValue('template_lease_text', null),
            ];
            $this->applyRentDueDayToPayload($payload, $data);
            if (Schema::hasColumn('pm_leases', 'penalty_grace_days')) {
                $payload['penalty_grace_days'] = $data['penalty_grace_days'] ?? null;
            }
            $this->applyLeaseRegisterFieldsToPayload($payload, $data);
            if (Schema::hasColumn('pm_leases', 'additional_deposits')) {
                $payload['additional_deposits'] = $this->normalizeAdditionalDeposits((array) ($data['additional_deposits'] ?? []));
            }
            $this->applyOpeningArrearsToPayload($payload, $request, $data, $lease, $unitIds);
            if (Schema::hasColumn('pm_leases', 'utility_expenses')) {
                $payload['utility_expenses'] = $utilityExpenses;
            }

            $lease->update($payload);

            if ($unitIds !== []) {
                $lease->units()->sync($unitIds);
            }
            $lease->load('units.property');

            // If lease is active, mark linked units occupied.
            if ($data['status'] === PmLease::STATUS_ACTIVE && $unitIds !== []) {
                PropertyUnit::query()->whereIn('id', $unitIds)->update([
                    'status' => PropertyUnit::STATUS_OCCUPIED,
                    'vacant_since' => null,
                ]);
                // Log move-in if we just activated or attached units.
                $this->ensureMovementLogged($lease, $unitIds, 'move_in', $data['start_date'] ?? null);
            }

            // If lease is ended, vacate its units (unless another active lease also owns them).
            if (in_array($data['status'], [PmLease::STATUS_EXPIRED, PmLease::STATUS_TERMINATED], true) && $unitIds !== []) {
                $this->vacateUnitsIfNotInAnotherActiveLease($unitIds, excludeLeaseId: $lease->id);
                $this->ensureMovementLogged($lease, $unitIds, 'move_out', $data['end_date'] ?? null);
            }

            // If an active lease had units removed, vacate those removed units (unless another active lease owns them).
            if ($prevStatus === PmLease::STATUS_ACTIVE) {
                $removed = array_values(array_diff($prevUnitIds, array_map('intval', $unitIds)));
                if ($removed !== []) {
                    $this->vacateUnitsIfNotInAnotherActiveLease($removed, excludeLeaseId: $lease->id);
                    $this->ensureMovementLogged($lease, $removed, 'move_out', now()->toDateString());
                }
            }
            $this->syncLeaseDepositLines($lease, $depositLines);

            $this->syncLeaseRevenuePostings($lease->fresh(['units.property']));
            app(\App\Services\Property\LeaseBillingRentSync::class)
                ->syncFromLeaseRent($lease->fresh(['units']) ?? $lease);
        });

        $lease->refresh();
        $afterSnapshot = [
            'monthly_rent' => round((float) $lease->monthly_rent, 2),
            'status' => (string) $lease->status,
            'start_date' => optional($lease->start_date)->toDateString(),
            'end_date' => optional($lease->end_date)->toDateString(),
            'pm_tenant_id' => (int) $lease->pm_tenant_id,
            'deposit_amount' => round((float) $lease->deposit_amount, 2),
            'rent_due_day' => (int) ($lease->rent_due_day ?? 0),
        ];
        $leaseChanges = [];
        foreach ($beforeSnapshot as $field => $oldValue) {
            $newValue = $afterSnapshot[$field] ?? null;
            if ((string) $oldValue === (string) $newValue) {
                continue;
            }
            $leaseChanges[$field] = ['from' => $oldValue, 'to' => $newValue];
        }
        PropertyActivityLogger::leaseUpdated($lease, $leaseChanges, $request->user());

        $carryForwardTotal = $this->leaseCarryForwardTotal($lease);
        $message = 'Lease updated.';
        if (! Schema::hasColumn('pm_leases', 'opening_arrears')) {
            $message .= ' Warning: carry-forward columns are missing on this server — run database migrations.';
        } elseif ($this->carryForwardWasPosted($request)) {
            if ($carryForwardTotal > 0) {
                $message .= ' Carry-forward saved: '.PropertyMoney::kes($carryForwardTotal).'.';
            } else {
                $message .= ' Carry-forward cleared.';
            }
        }

        return $this->redirectOrPropertyFormModalSuccess(
            $request,
            redirect()
                ->route('property.leases.show', $lease, absolute: false)
                ->with('success', $message),
            $message,
        );
    }

    public function bulk(Request $request): RedirectResponse
    {
        $action = strtolower((string) $request->input('action', ''));

        if ($action === '' || ! in_array($action, ['activate', 'terminate', 'restore', 'delete'], true)) {
            return back()->withErrors(['bulk' => 'Choose a bulk action.']);
        }

        $ids = collect($request->input('lease_ids', []))->map(fn ($v) => (int) $v)->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return back()->withErrors(['bulk' => 'Select at least one lease.']);
        }

        $leases = PmLease::query()
            ->with(['units:id', 'pmTenant'])
            ->whereIn('id', $ids)
            ->get();

        $applied = 0;
        $skipped = 0;
        $messages = [];

        foreach ($leases as $lease) {
            try {
                match ($action) {
                    'activate' => $this->activateLease($lease),
                    'terminate' => $this->terminateLease($lease),
                    'restore' => $this->restoreLease($lease),
                    'delete' => $this->deleteLease($lease, draftOnly: true),
                };
                $applied++;
            } catch (ValidationException $e) {
                $skipped++;
                $first = collect($e->errors())->flatten()->first();
                $messages[] = 'Lease #'.$lease->id.': '.(is_string($first) ? $first : 'Could not apply action.');
            }
        }

        $label = match ($action) {
            'activate' => 'activated',
            'terminate' => 'terminated',
            'restore' => 'restored',
            'delete' => 'deleted',
        };

        $summary = ucfirst($label).' '.$applied.' lease(s)';
        if ($skipped > 0) {
            $summary .= ", skipped {$skipped}";
        }
        $summary .= '.';

        if ($messages !== []) {
            return back()
                ->with('warning', $summary)
                ->with('bulk_lease_errors', array_slice($messages, 0, 8));
        }

        return back()->with('success', $summary);
    }

    public function terminate(PmLease $lease): RedirectResponse
    {
        $this->terminateLease($lease);

        return back()->with('success', 'Lease terminated.');
    }

    public function restore(PmLease $lease): RedirectResponse
    {
        $this->restoreLease($lease);

        return back()->with('success', 'Lease restored to active.');
    }

    public function destroy(PmLease $lease): RedirectResponse
    {
        $this->deleteLease($lease, draftOnly: false);

        return back()->with('success', 'Lease deleted.');
    }

    private function activateLease(PmLease $lease): void
    {
        if ($lease->status === PmLease::STATUS_ACTIVE) {
            return;
        }

        $lease->loadMissing(['units:id', 'pmTenant']);
        $unitIds = $lease->units->pluck('id')->map(fn ($v) => (int) $v)->all();

        $property = app(\App\Services\Property\PropertyManagementGuardService::class)->propertyForUnitIds($unitIds);
        if ($property) {
            app(\App\Services\Property\PropertyManagementGuardService::class)->assertCanCreateLease($property);
        }

        DB::transaction(function () use ($lease, $unitIds): void {
            $this->assertActiveLeaseRules((int) $lease->pm_tenant_id, $unitIds, (int) $lease->id);

            $lease->update(['status' => PmLease::STATUS_ACTIVE]);

            if ($unitIds !== []) {
                PropertyUnit::query()->whereIn('id', $unitIds)->update([
                    'status' => PropertyUnit::STATUS_OCCUPIED,
                    'vacant_since' => null,
                ]);
                $this->ensureMovementLogged($lease, $unitIds, 'move_in', $lease->start_date?->toDateString());
            }

            $this->syncLeaseRevenuePostings($lease);
        });
    }

    private function terminateLease(PmLease $lease): void
    {
        if ($lease->status === PmLease::STATUS_TERMINATED) {
            return;
        }

        $lease->loadMissing(['units:id', 'pmTenant']);

        DB::transaction(function () use ($lease): void {
            $unitIds = $lease->units->pluck('id')->map(fn ($v) => (int) $v)->all();
            $today = now()->toDateString();

            $lease->update([
                'status' => PmLease::STATUS_TERMINATED,
                'end_date' => $lease->end_date ?? $today,
            ]);

            if ($unitIds !== []) {
                $this->vacateUnitsIfNotInAnotherActiveLease($unitIds, excludeLeaseId: $lease->id);
                $this->ensureMovementLogged($lease, $unitIds, 'move_out', $today);
            }

            $property = app(\App\Services\Property\PropertyManagementGuardService::class)->propertyForUnitIds($unitIds);
            if ($property && $property->isOffboarding()) {
                app(\App\Services\Property\PropertyOffboardingService::class)
                    ->logLeaseTerminatedDuringOffboarding($lease, $property);
            }
        });
    }

    private function restoreLease(PmLease $lease): void
    {
        if ($lease->status !== PmLease::STATUS_TERMINATED) {
            throw ValidationException::withMessages([
                'lease' => 'Only terminated leases can be restored.',
            ]);
        }

        $lease->loadMissing(['units:id', 'pmTenant']);
        $unitIds = $lease->units->pluck('id')->map(fn ($v) => (int) $v)->all();

        $property = app(\App\Services\Property\PropertyManagementGuardService::class)->propertyForUnitIds($unitIds);
        if ($property) {
            app(\App\Services\Property\PropertyManagementGuardService::class)->assertCanCreateLease($property);
        }

        DB::transaction(function () use ($lease, $unitIds): void {
            $this->assertActiveLeaseRules((int) $lease->pm_tenant_id, $unitIds, (int) $lease->id);

            $startDate = $lease->start_date?->toDateString() ?? now()->toDateString();

            $lease->update([
                'status' => PmLease::STATUS_ACTIVE,
                'end_date' => null,
            ]);

            if ($unitIds !== []) {
                PropertyUnit::query()->whereIn('id', $unitIds)->update([
                    'status' => PropertyUnit::STATUS_OCCUPIED,
                    'vacant_since' => null,
                ]);
                $this->ensureMovementLogged($lease, $unitIds, 'move_in', $startDate);
            }
        });
    }

    private function deleteLease(PmLease $lease, bool $draftOnly = false): void
    {
        if ($draftOnly && $lease->status !== PmLease::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'lease' => 'Only draft leases can be deleted in bulk. Terminate active leases instead.',
            ]);
        }

        $lease->loadMissing(['units:id', 'pmTenant']);

        DB::transaction(function () use ($lease): void {
            $unitIds = $lease->units->pluck('id')->map(fn ($v) => (int) $v)->all();

            if ($unitIds !== []) {
                $this->vacateUnitsIfNotInAnotherActiveLease($unitIds, excludeLeaseId: $lease->id);
            }

            app(CarryForwardConsolidationService::class)->purgeLeaseOnDelete($lease);

            $lease->delete();
        });
    }

    public function expiry(): RedirectResponse
    {
        return redirect()->route('property.tenants.leases', ['tab' => 'expiry']);
    }

    public function sendRenewalEmails(Request $request, PropertyCommunicationService $communications): RedirectResponse
    {
        $data = $request->validate([
            'lease_ids' => ['required', 'array', 'min:1', 'max:100'],
            'lease_ids.*' => ['required', 'integer', 'distinct'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
        ]);
        $leases = PmLease::query()
            ->with(['pmTenant:id,name,email', 'units:id,label,property_id', 'units.property:id,name'])
            ->whereIn('id', array_map('intval', $data['lease_ids']))
            ->where('status', PmLease::STATUS_ACTIVE)
            ->whereDate('end_date', '>=', today())
            ->whereDate('end_date', '<=', today()->addDays(90))
            ->get();
        if ($leases->count() !== count($data['lease_ids'])) {
            return back()->withErrors(['lease_ids' => 'One or more selected leases are no longer active or are outside the 90-day renewal window.']);
        }

        $sent = 0;
        $skipped = 0;
        foreach ($leases as $lease) {
            $tenant = $lease->pmTenant;
            $email = strtolower(trim((string) ($tenant?->email ?? '')));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $skipped++;
                continue;
            }
            $unitLabels = $lease->units->map(fn (PropertyUnit $unit) => trim((string) (($unit->property?->name ?? '').' / '.$unit->label), ' /'))->implode(', ');
            $tokens = [
                '{tenant_name}' => (string) ($tenant?->name ?? 'Tenant'),
                '{unit_name}' => $unitLabels !== '' ? $unitLabels : 'your unit',
                '{lease_end_date}' => optional($lease->end_date)->format('d M Y') ?? '',
            ];
            $body = strtr((string) $data['body'], $tokens);
            $propertyId = (int) ($lease->units->first()?->property_id ?? 0);
            $message = $communications->sendNow([
                'created_by_user_id' => (int) $request->user()->id,
                'channel' => 'email',
                'category' => 'general_notice',
                'purpose' => 'lease_renewal',
                'subject' => (string) $data['subject'],
                'body' => $body,
                'property_id' => $propertyId,
                'recipient_context_by_address' => [
                    $email => ['type' => 'tenant', 'ids' => [(int) $tenant->id]],
                ],
            ], [$email]);
            $recipient = $message->recipients->first();
            if ($recipient?->status === 'sent') {
                $sent++;
            } else {
                $skipped++;
            }
        }

        return back()->with($sent > 0 ? 'success' : 'warning', "Sent {$sent} renewal email(s).".($skipped > 0 ? " {$skipped} lease(s) were skipped because the tenant had no email or delivery was blocked." : ''));
    }

    /**
     * @param  array<string,mixed>  $data
     * @param  array<int,int>  $unitIds
     * @return array<int,array<string,mixed>>
     */
    private function prepareLeaseDepositLines(array $data, array $unitIds): array
    {
        if (! Schema::hasTable('lease_deposit_lines')) {
            return [];
        }

        $unit = null;
        if ($unitIds !== []) {
            $unit = PropertyUnit::query()->select(['id', 'property_id'])->find($unitIds[0]);
            if (! $unit) {
                throw ValidationException::withMessages([
                    'property_unit_ids' => ['Selected unit is invalid.'],
                ]);
            }
        }

        $monthlyRent = (float) ($data['monthly_rent'] ?? 0);
        $submitted = $this->submittedDepositPayload($data);
        if (! $unit) {
            return array_values($submitted);
        }

        $definitions = $this->resolveDepositDefinitions((int) $unit->property_id, (int) $unit->id);
        if ($definitions->isEmpty()) {
            return array_values($submitted);
        }

        $allowedKeys = $definitions->pluck('deposit_key')->map(fn ($v) => (string) $v)->all();
        $allowCustom = (bool) (auth()->user()?->is_super_admin)
            || PropertyPortalSetting::getValue('lease_deposit_allow_custom_types', '0') === '1';

        $unknownKeys = array_values(array_diff(array_keys($submitted), $allowedKeys));
        if ($unknownKeys !== [] && ! $allowCustom) {
            throw ValidationException::withMessages([
                'additional_deposits' => ['One or more deposit types are not allowed for the selected property/unit.'],
            ]);
        }

        $lines = [];
        foreach ($definitions as $definition) {
            $key = (string) $definition->deposit_key;
            $submittedLine = $submitted[$key] ?? null;
            $expected = $submittedLine['expected_amount'] ?? $this->definitionDefaultAmount($definition, $monthlyRent);

            if ((bool) $definition->is_required && $expected <= 0) {
                throw ValidationException::withMessages([
                    'deposit_amount' => ["Required deposit \"{$definition->label}\" is missing."],
                ]);
            }

            if ($expected <= 0 && ! $submittedLine) {
                continue;
            }

            $lines[] = [
                'deposit_definition_id' => (int) $definition->id,
                'deposit_key' => $key,
                'label' => (string) ($submittedLine['label'] ?? $definition->label),
                'expected_amount' => $expected,
                'paid_amount' => 0.0,
                'balance_amount' => $expected,
                'is_refundable' => (bool) $definition->is_refundable,
                'refund_status' => 'not_refunded',
                'meta' => [
                    'is_required' => (bool) $definition->is_required,
                    'ledger_account' => $definition->ledger_account,
                    'amount_mode' => $definition->amount_mode,
                    'amount_value' => (float) $definition->amount_value,
                ],
            ];
        }

        if ($allowCustom) {
            foreach ($unknownKeys as $key) {
                $line = $submitted[$key] ?? null;
                if (! $line) {
                    continue;
                }
                $lines[] = $line + [
                    'deposit_definition_id' => null,
                    'is_refundable' => true,
                    'refund_status' => 'not_refunded',
                    'meta' => ['custom' => true],
                ];
            }
        }

        return $lines;
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array<string,array<string,mixed>>
     */
    private function submittedDepositPayload(array $data): array
    {
        $lines = [];

        // Handle new deposits array format from dynamic form
        $newDeposits = (array) ($data['deposits'] ?? []);
        foreach ($newDeposits as $key => $depositData) {
            $key = (string) $key;
            $amount = (float) ($depositData['amount'] ?? 0);
            if ($key === '' || $amount <= 0) {
                continue;
            }

            $lines[$key] = [
                'deposit_definition_id' => (int) ($depositData['deposit_definition_id'] ?? 0) ?: null,
                'deposit_key' => $key,
                'label' => trim((string) ($depositData['label'] ?? $key)),
                'expected_amount' => $amount,
                'paid_amount' => 0.0,
                'balance_amount' => $amount,
                'is_refundable' => (bool) ($depositData['is_refundable'] ?? true),
                'refund_status' => 'not_refunded',
                'meta' => ['source' => 'deposits_array'],
            ];
        }

        // Handle legacy deposit_amount field for backward compatibility
        $rentDeposit = (float) ($data['deposit_amount'] ?? 0);
        if ($rentDeposit > 0 && !isset($lines['rent_deposit'])) {
            $lines['rent_deposit'] = [
                'deposit_definition_id' => null,
                'deposit_key' => 'rent_deposit',
                'label' => 'Rent deposit',
                'expected_amount' => $rentDeposit,
                'paid_amount' => 0.0,
                'balance_amount' => $rentDeposit,
                'is_refundable' => true,
                'refund_status' => 'not_refunded',
                'meta' => ['source' => 'rent_deposit_input'],
            ];
        }

        // Handle legacy additional_deposits for backward compatibility
        foreach ($this->normalizeAdditionalDeposits((array) ($data['additional_deposits'] ?? [])) as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            $amount = (float) ($row['amount'] ?? 0);
            if ($label === '' || $amount <= 0) {
                continue;
            }

            $key = $this->normalizeDepositKey($label);
            if ($key === '') {
                continue;
            }

            if (isset($lines[$key])) {
                $lines[$key]['expected_amount'] += $amount;
                $lines[$key]['balance_amount'] += $amount;
                continue;
            }

            $lines[$key] = [
                'deposit_definition_id' => null,
                'deposit_key' => $key,
                'label' => $label,
                'expected_amount' => $amount,
                'paid_amount' => 0.0,
                'balance_amount' => $amount,
                'is_refundable' => true,
                'refund_status' => 'not_refunded',
                'meta' => ['source' => 'additional_deposits'],
            ];
        }

        return $lines;
    }

    private function normalizeDepositKey(string $label): string
    {
        return (string) Str::of($label)->lower()->replaceMatches('/[^a-z0-9]+/i', '_')->trim('_');
    }

    /**
     * @return Collection<int,DepositDefinition>
     */
    private function resolveDepositDefinitions(int $propertyId, ?int $unitId = null): Collection
    {
        $query = DepositDefinition::query()
            ->where('property_id', $propertyId)
            ->where('is_active', true)
            ->where(function ($scope) use ($unitId): void {
                $scope->whereNull('property_unit_id');
                if ($unitId) {
                    $scope->orWhere('property_unit_id', $unitId);
                }
            })
            ->orderByRaw('case when property_unit_id is null then 0 else 1 end desc')
            ->orderBy('sort_order')
            ->orderBy('id');

        /** @var Collection<int,DepositDefinition> $rows */
        $rows = $query->get();

        return $rows
            ->groupBy(fn (DepositDefinition $definition) => (string) $definition->deposit_key)
            ->map(fn (Collection $bucket) => $bucket->first())
            ->values();
    }

    private function definitionDefaultAmount(DepositDefinition $definition, float $monthlyRent): float
    {
        $value = (float) $definition->amount_value;
        if ($value <= 0) {
            return 0.0;
        }

        if ($definition->amount_mode === DepositDefinition::MODE_PERCENT_RENT) {
            return round(($monthlyRent * $value) / 100, 2);
        }

        return round($value, 2);
    }

    /**
     * @return array<string,array<int,array<string,mixed>>>
     */
    private function depositDefinitionsByProperty(): array
    {
        if (! Schema::hasTable('deposit_definitions')) {
            return [];
        }

        $grouped = [];
        DepositDefinition::query()
            ->where('is_active', true)
            ->orderBy('property_id')
            ->orderByRaw('case when property_unit_id is null then 0 else 1 end desc')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->each(function (DepositDefinition $definition) use (&$grouped): void {
                $propertyId = (string) $definition->property_id;
                $grouped[$propertyId] ??= [];
                $grouped[$propertyId][] = [
                    'id' => (int) $definition->id,
                    'property_unit_id' => $definition->property_unit_id ? (int) $definition->property_unit_id : null,
                    'deposit_key' => (string) $definition->deposit_key,
                    'label' => (string) $definition->label,
                    'is_required' => (bool) $definition->is_required,
                    'amount_mode' => (string) $definition->amount_mode,
                    'amount_value' => (float) $definition->amount_value,
                    'is_refundable' => (bool) $definition->is_refundable,
                    'ledger_account' => $definition->ledger_account,
                    'sort_order' => (int) $definition->sort_order,
                ];
            });

        return $grouped;
    }

    /**
     * @param  array<int,array<string,mixed>>  $lines
     */
    private function syncLeaseDepositLines(PmLease $lease, array $lines): void
    {
        if (! Schema::hasTable('lease_deposit_lines')) {
            return;
        }

        LeaseDepositLine::query()->where('pm_lease_id', $lease->id)->delete();
        if ($lines === []) {
            return;
        }

        $now = now();
        $payload = array_map(function (array $line) use ($lease, $now): array {
            return [
                'pm_lease_id' => (int) $lease->id,
                'deposit_definition_id' => $line['deposit_definition_id'] ?? null,
                'deposit_key' => (string) ($line['deposit_key'] ?? ''),
                'label' => (string) ($line['label'] ?? 'Deposit'),
                'expected_amount' => (float) ($line['expected_amount'] ?? 0),
                'paid_amount' => (float) ($line['paid_amount'] ?? 0),
                'balance_amount' => (float) ($line['balance_amount'] ?? 0),
                'is_refundable' => (bool) ($line['is_refundable'] ?? true),
                'refund_status' => (string) ($line['refund_status'] ?? 'not_refunded'),
                // Query-builder inserts bypass the model's `meta` array cast.
                // Encode it explicitly so MySQL receives JSON instead of PHP array.
                'meta' => isset($line['meta'])
                    ? json_encode($line['meta'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
                    : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }, $lines);

        LeaseDepositLine::query()->insert($payload);
    }
}
