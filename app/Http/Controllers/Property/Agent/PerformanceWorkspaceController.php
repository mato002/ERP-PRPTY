<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\PmMaintenanceJob;
use App\Models\PmInvoice;
use App\Models\PmTenant;
use App\Models\PropertyUnit;
use App\Models\PmLease;
use App\Models\Property;
use App\Services\Property\PropertyMoney;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Support\TabularExport;

class PerformanceWorkspaceController extends Controller
{
    public function collectionRate(Request $request): View
    {
        $filters = $this->filters($request);
        $unitIds = PropertyUnit::query()->when($filters['property_id'], fn ($query, $id) => $query->where('property_id', $id))->pluck('id')->map(fn ($id) => (int) $id)->all();
        $formulas = app(\App\Services\Property\FinancialReportingFormulaService::class);
        $trendStart = Carbon::parse($filters['date_from'] ?: now()->subMonths(5)->startOfMonth()->toDateString())->startOfMonth();
        $trendEnd = Carbon::parse($filters['date_to'] ?: today()->toDateString())->startOfMonth();
        if ($trendStart->gt($trendEnd)) [$trendStart, $trendEnd] = [$trendEnd, $trendStart];
        $trendStart = $trendEnd->copy()->subMonths(23)->max($trendStart);
        $trend = [];
        for ($month = $trendStart->copy(); $month->lte($trendEnd); $month->addMonth()) {
            $start = $month->copy()->startOfMonth(); $end = $month->copy()->endOfMonth();
            $billed = $unitIds === [] ? 0.0 : $formulas->billedForPeriod($start, $end, unitIds: $unitIds);
            $collected = $unitIds === [] ? 0.0 : $formulas->collectedOnIssuedBills($start, $end, unitIds: $unitIds);
            $trend[] = ['label' => $start->format('M y'), 'collected' => $collected, 'billed' => $billed, 'rate' => $billed > 0 ? round(100 * $collected / $billed, 1) : null];
        }
        $mtdStart = now()->startOfMonth(); $mtdEnd = now()->endOfMonth();
        $col = $unitIds === [] ? 0.0 : $formulas->collectedOnIssuedBills($mtdStart, $mtdEnd, unitIds: $unitIds);
        $billedMtd = $unitIds === [] ? 0.0 : $formulas->billedForPeriod($mtdStart, $mtdEnd, unitIds: $unitIds);
        $rateMtd = $billedMtd > 0 ? round(100 * $col / $billedMtd, 1) : null;
        $out = $unitIds === [] ? 0.0 : (float) PmInvoice::query()->whereIn('property_unit_id', $unitIds)->whereNotIn('status', [PmInvoice::STATUS_DRAFT, PmInvoice::STATUS_CANCELLED])->get()->sum(fn (PmInvoice $invoice) => $invoice->balanceDue());
        $filters['date_from'] = $trendStart->toDateString();
        $filters['date_to'] = today()->toDateString();

        return property_view('property.agent.performance.collection_rate', [
            'stats' => [
                ['label' => 'Target', 'value' => '95%', 'hint' => 'Agency benchmark'],
                ['label' => 'Actual', 'value' => $rateMtd !== null ? $rateMtd.'%' : '—', 'hint' => '% of billed'],
                ['label' => 'Collected MTD', 'value' => PropertyMoney::kes($col), 'hint' => 'Cash'],
                ['label' => 'Billed MTD', 'value' => PropertyMoney::kes($billedMtd), 'hint' => 'Invoices'],
                ['label' => 'Collection gap', 'value' => PropertyMoney::kes(max(0, $billedMtd - $col)), 'hint' => 'Billed − collected'],
                ['label' => 'Outstanding AR', 'value' => PropertyMoney::kes($out), 'hint' => 'Open'],
            ],
            'columns' => [],
            'tableRows' => [],
            'trend' => $trend,
        ] + $filters);
    }

    public function vacancy(Request $request): View|StreamedResponse
    {
        $filters = $this->filters($request, false);
        $vacantUnits = PropertyUnit::query()
            ->with(['property', 'leases'])
            ->where('status', PropertyUnit::STATUS_VACANT)
            ->whereDoesntHave('leases', fn ($query) => $query->where('pm_leases.status', PmLease::STATUS_ACTIVE))
            ->when($filters['property_id'], fn ($query, $id) => $query->where('property_id', $id));
        $export = strtolower((string) $request->query('export', $request->query('format', '')));
        $vacantRows = (clone $vacantUnits)->orderBy('property_id')->orderBy('label')->get()->map(function (PropertyUnit $unit): array {
            $lastLeaseEnd = $unit->leases->pluck('end_date')->filter()->map(fn ($date) => Carbon::parse($date))->sortDesc()->first();
            $since = $lastLeaseEnd ?: $unit->created_at;
            $days = $since ? max(0, (int) Carbon::parse($since)->startOfDay()->diffInDays(Carbon::today(), false)) : 0;
            return ['property' => (string) ($unit->property?->name ?? ''), 'unit' => (string) $unit->label, 'days' => $days, 'rent' => (float) ($unit->rent_amount ?? 0)];
        });
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            return TabularExport::stream('vacancy-register', ['Property', 'Unit', 'Days vacant (estimated)', 'Monthly rent exposure (KES)'], static function () use ($vacantRows): iterable {
                foreach ($vacantRows as $row) {
                    yield [$row['property'], $row['unit'], $row['days'], $row['rent']];
                }
            }, $export);
        }
        $total = PropertyUnit::query()->when($filters['property_id'], fn ($query, $id) => $query->where('property_id', $id))->count();
        $vac = (clone $vacantUnits)->count();
        $rate = $total > 0 ? round(100 * ($total - $vac) / $total, 1) : null;
        $vacantRent = (float) $vacantRows->sum('rent');
        $avgVacantDays = $vacantRows->isEmpty() ? 0 : (int) round($vacantRows->avg('days'));

        $byProperty = (clone $vacantUnits)
            ->get()
            ->groupBy('property_id')
            ->map(fn ($g) => [
                'label' => $g->first()->property->name ?? '—',
                'value' => (float) $g->count(),
            ])
            ->values()
            ->sortByDesc('value')
            ->take(12)
            ->values()
            ->all();

        return property_view('property.agent.performance.vacancy', [
            'stats' => [
                ['label' => 'Occupancy', 'value' => $rate !== null ? $rate.'%' : '—', 'hint' => 'All units'],
                ['label' => 'Vacant units', 'value' => (string) $vac, 'hint' => 'Now'],
                ['label' => 'Total units', 'value' => (string) $total, 'hint' => ''],
                ['label' => 'Vacant rent exposure', 'value' => PropertyMoney::kes($vacantRent), 'hint' => 'Sum of asking rent'],
                ['label' => 'Average vacancy age', 'value' => $avgVacantDays.' days', 'hint' => 'Estimated from last lease end / unit creation'],
            ],
            'vacancyByProperty' => $byProperty,
            'vacancyAging' => collect([['label' => '0–30 days', 'value' => $vacantRows->where('days', '<=', 30)->count()], ['label' => '31–60 days', 'value' => $vacantRows->whereBetween('days', [31, 60])->count()], ['label' => '61–90 days', 'value' => $vacantRows->whereBetween('days', [61, 90])->count()], ['label' => '90+ days', 'value' => $vacantRows->where('days', '>', 90)->count()]])->all(),
            'columns' => ['Property', 'Unit', 'Estimated days vacant', 'Monthly rent exposure'],
            'tableRows' => $vacantRows->map(fn ($row) => [$row['property'], $row['unit'], (string) $row['days'], PropertyMoney::kes($row['rent'])])->all(),
        ] + $filters);
    }

    public function arrearsTrends(Request $request): View
    {
        $filters = $this->filters($request);
        $today = Carbon::today();
        $overdueInvoices = PmInvoice::query()
            ->whereNotIn('status', [PmInvoice::STATUS_DRAFT, PmInvoice::STATUS_CANCELLED])
            ->whereDate('due_date', '<', $today)
            ->when($filters['property_id'], fn ($query, $id) => $query->whereHas('unit', fn ($unit) => $unit->where('property_id', $id)))
            ->when($filters['date_from'], fn ($query, $date) => $query->whereDate('due_date', '>=', $date))
            ->when($filters['date_to'], fn ($query, $date) => $query->whereDate('due_date', '<=', $date))
            ->with('tenant:id,name')
            ->get()
            ->filter(fn (PmInvoice $invoice) => $invoice->balanceDue() > 0.009);
        $cohorts = collect([
            '1–6 days' => [1, 6],
            '7–13 days' => [7, 13],
            '14–29 days' => [14, 29],
            '30+ days' => [30, null],
        ]);
        $cohortRows = $cohorts->map(function (array $range, string $label) use ($overdueInvoices, $today): array {
            $items = $overdueInvoices->filter(function (PmInvoice $invoice) use ($range, $today): bool {
                $days = (int) $invoice->due_date->diffInDays($today);
                return $days >= $range[0] && ($range[1] === null || $days <= $range[1]);
            });
            $outstanding = (float) $items->sum(fn (PmInvoice $invoice) => $invoice->balanceDue());
            $paid = (float) $items->sum(fn (PmInvoice $invoice) => (float) $invoice->amount_paid);
            $original = $outstanding + $paid;
            return [$label, (string) $items->count(), (string) $items->pluck('pm_tenant_id')->unique()->count(), PropertyMoney::kes($paid), PropertyMoney::kes($outstanding), $original > 0 ? round(100 * $paid / $original, 1).'%' : '—'];
        })->values()->all();
        $b7 = (float) $overdueInvoices->filter(fn (PmInvoice $invoice) => $invoice->due_date->diffInDays($today) >= 7 && $invoice->due_date->diffInDays($today) <= 13)->sum(fn (PmInvoice $invoice) => $invoice->balanceDue());
        $b14 = (float) $overdueInvoices->filter(fn (PmInvoice $invoice) => $invoice->due_date->diffInDays($today) >= 14 && $invoice->due_date->diffInDays($today) <= 29)->sum(fn (PmInvoice $invoice) => $invoice->balanceDue());
        $b30 = (float) $overdueInvoices->filter(fn (PmInvoice $invoice) => $invoice->due_date->diffInDays($today) >= 30)->sum(fn (PmInvoice $invoice) => $invoice->balanceDue());
        $total = (float) $overdueInvoices->sum(fn (PmInvoice $invoice) => $invoice->balanceDue());

        return property_view('property.agent.performance.arrears_trends', [
            'stats' => [
                ['label' => '7–14d past due', 'value' => PropertyMoney::kes($b7), 'hint' => 'Balance due'],
                ['label' => '14–30d past due', 'value' => PropertyMoney::kes($b14), 'hint' => 'Balance due'],
                ['label' => '30d+ past due', 'value' => PropertyMoney::kes($b30), 'hint' => 'Balance due'],
                ['label' => 'Aging total', 'value' => PropertyMoney::kes($total), 'hint' => 'Open invoices'],
            ],
            'columns' => ['Overdue age', 'Open invoices', 'Tenants', 'Paid on these invoices', 'Outstanding balance', 'Paid share'],
            'tableRows' => $cohortRows,
            'agingBars' => [
                ['label' => '7–14d', 'value' => $b7],
                ['label' => '14–30d', 'value' => $b14],
                ['label' => '30d+', 'value' => $b30],
            ],
        ] + $filters);
    }

    public function maintenanceTrends(Request $request): View
    {
        $filters = $this->filters($request);
        $series = [];
        $costPerUnitSeries = [];
        $from = Carbon::parse($filters['date_from'] ?: now()->subMonths(5)->startOfMonth()->toDateString())->startOfMonth();
        $to = Carbon::parse($filters['date_to'] ?: today()->toDateString())->startOfMonth();
        if ($from->gt($to)) [$from, $to] = [$to, $from];
        $from = $to->copy()->subMonths(23)->max($from);
        for ($start = $from->copy(); $start->lte($to); $start->addMonth()) {
            $end = $start->copy()->endOfMonth();
            $spend = (float) PmMaintenanceJob::query()
                ->whereNotNull('completed_at')
                ->whereBetween('completed_at', [$start, $end])
                ->when($filters['property_id'], fn ($query, $id) => $query->whereHas('request.unit', fn ($unit) => $unit->where('property_id', $id)))
                ->sum('actual_amount');
            $doors = PropertyUnit::query()->when($filters['property_id'], fn ($query, $id) => $query->where('property_id', $id))->count();
            $series[] = ['label' => $start->format('M y'), 'value' => $spend, 'cost_per_unit' => $doors > 0 ? round($spend / $doors, 2) : 0.0];
            $costPerUnitSeries[] = ['label' => $start->format('M y'), 'value' => $doors > 0 ? round($spend / $doors, 2) : 0.0];
        }
        $rangeStart = $from->copy()->startOfMonth();
        $rangeEnd = $to->copy()->endOfMonth();
        $categoryCosts = PmMaintenanceJob::query()->with('request:id,category')->whereNotNull('completed_at')->whereBetween('completed_at', [$rangeStart, $rangeEnd])
            ->when($filters['property_id'], fn ($query, $id) => $query->whereHas('request.unit', fn ($unit) => $unit->where('property_id', $id)))
            ->get()->groupBy(fn (PmMaintenanceJob $job) => $job->request?->category ?: 'Uncategorised')
            ->map(fn ($jobs, $category) => ['label' => (string) $category, 'value' => (float) $jobs->sum('actual_amount')])->sortByDesc('value')->take(12)->values()->all();
        $periodMonths = min(24, max(1, $rangeStart->diffInMonths($rangeEnd) + 1));
        $previousStart = $rangeStart->copy()->subMonths($periodMonths);
        $previousEnd = $rangeStart->copy()->subSecond();
        $previousSpend = (float) PmMaintenanceJob::query()->whereNotNull('completed_at')->whereBetween('completed_at', [$previousStart, $previousEnd])
            ->when($filters['property_id'], fn ($query, $id) => $query->whereHas('request.unit', fn ($unit) => $unit->where('property_id', $id)))->sum('actual_amount');
        $rangeSpend = (float) array_sum(array_column($series, 'value'));
        $spendChange = $previousSpend > 0 ? round((100 * ($rangeSpend - $previousSpend)) / $previousSpend, 1) : null;
        $filters['date_from'] = $rangeStart->toDateString();
        $filters['date_to'] = $filters['date_to'] ?: today()->toDateString();

        return property_view('property.agent.performance.maintenance_trends', [
            'stats' => [
                ['label' => 'Period total', 'value' => PropertyMoney::kes(array_sum(array_column($series, 'value'))), 'hint' => 'Actual completed-job costs'],
                ['label' => 'Latest cost / unit', 'value' => PropertyMoney::kes((float) (end($series)['cost_per_unit'] ?? 0)), 'hint' => 'Latest month / current doors'],
                ['label' => 'Change vs previous period', 'value' => $spendChange === null ? '—' : $spendChange.'%', 'hint' => PropertyMoney::kes($previousSpend).' prior period'],
            ],
            'columns' => ['Month', 'Reactive', 'Preventive', 'Capex', 'Total', 'vs prior'],
            'tableRows' => [],
            'maintBars' => $series,
            'maintenanceByCategory' => $categoryCosts,
            'costPerUnitSeries' => $costPerUnitSeries,
            'property_options' => $filters['property_options'], 'property_id' => $filters['property_id'], 'date_from' => $filters['date_from'], 'date_to' => $filters['date_to'],
        ]);
    }

    /** Validate filters against the authenticated agency portfolio. */
    private function filters(Request $request, bool $dates = true): array
    {
        $properties = Property::query()->orderBy('name')->get(['id', 'name']);
        $allowed = $properties->pluck('id')->map(fn ($id) => (int) $id)->all();
        $rules = ['property_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::in($allowed)]];
        if ($dates) {
            $rules['date_from'] = ['nullable', 'date_format:Y-m-d'];
            $rules['date_to'] = ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'];
        }
        $data = $request->validate($rules);
        return ['property_options' => $properties, 'property_id' => isset($data['property_id']) ? (int) $data['property_id'] : null,
            'date_from' => $data['date_from'] ?? null, 'date_to' => $data['date_to'] ?? null];
    }

    public function tenantReliability(Request $request): View
    {
        $filters = $this->filters($request);
        $tenantQuery = PmTenant::query()->orderBy('name');
        $propertyUnitIds = null;
        if ($filters['property_id']) {
            $propertyUnitIds = PropertyUnit::query()->where('property_id', $filters['property_id'])->pluck('id');
            $tenantIds = DB::table('pm_leases as l')->join('pm_lease_unit as lu', 'lu.pm_lease_id', '=', 'l.id')->whereIn('lu.property_unit_id', $propertyUnitIds)->distinct()->pluck('l.pm_tenant_id');
            $tenantQuery->whereIn('id', $tenantIds);
        }
        $tenants = $tenantQuery->limit(200)->get();
        $elevated = $tenants->where('risk_level', '!=', 'normal')->count();
        $invoiceGroups = PmInvoice::query()
            ->whereIn('pm_tenant_id', $tenants->pluck('id'))
            ->when($propertyUnitIds !== null, fn ($query) => $query->whereIn('property_unit_id', $propertyUnitIds))
            ->whereNotIn('status', [PmInvoice::STATUS_DRAFT, PmInvoice::STATUS_CANCELLED])
            ->when($filters['date_from'], fn ($query, $date) => $query->whereDate('due_date', '>=', $date))
            ->when($filters['date_to'], fn ($query, $date) => $query->whereDate('due_date', '<=', $date))
            ->with(['allocations' => fn ($query) => $query->where('is_reversed', false)->with('payment:id,status,paid_at')])
            ->get()
            ->groupBy('pm_tenant_id');
        $rows = $tenants->map(function (PmTenant $tenant) use ($invoiceGroups): array {
            $invoices = $invoiceGroups->get($tenant->id, collect());
            $dueInvoices = $invoices->filter(fn (PmInvoice $invoice) => $invoice->due_date && $invoice->due_date->lte(Carbon::today()));
            $paidOnTime = $dueInvoices->filter(function (PmInvoice $invoice): bool {
                $paid = (float) $invoice->allocations
                    ->filter(fn ($allocation) => $allocation->payment?->status === 'completed'
                        && $allocation->payment?->paid_at
                        && $allocation->payment->paid_at->toDateString() <= $invoice->due_date->toDateString())
                    ->sum('amount');
                return $paid + 0.009 >= (float) $invoice->amount;
            })->count();
            $overdue = $invoices->filter(fn (PmInvoice $invoice) => $invoice->due_date && $invoice->due_date->lt(Carbon::today()) && $invoice->balanceDue() > 0.009);
            $rate = $dueInvoices->isEmpty() ? null : round(100 * $paidOnTime / $dueInvoices->count(), 1);
            return [
                $tenant->name,
                $rate === null ? 'No due invoices' : $rate.'%',
                $tenant->risk_level ?: 'normal',
                (string) $overdue->count(),
                PropertyMoney::kes((float) $overdue->sum(fn (PmInvoice $invoice) => $invoice->balanceDue())),
                'As of '.Carbon::today()->toDateString(),
            ];
        })->all();

        return property_view('property.agent.performance.tenant_reliability', [
            'stats' => [
                ['label' => 'Tenants on file', 'value' => (string) $tenants->count(), 'hint' => ''],
                ['label' => 'Elevated risk flag', 'value' => (string) $elevated, 'hint' => 'Existing profile flag'],
                ['label' => 'Reliability measure', 'value' => 'Paid by due date', 'hint' => 'Invoice-based indicator'],
            ],
            'columns' => ['Tenant', 'On-time rate', 'Profile risk flag', 'Overdue invoices', 'Overdue balance', 'Calculated'],
            'tableRows' => $rows,
        ] + $filters);
    }
}
