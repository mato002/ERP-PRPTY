<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\PmMaintenanceJob;
use App\Models\PmInvoice;
use App\Models\PmTenant;
use App\Models\PropertyUnit;
use App\Models\PmLease;
use App\Services\Property\PropertyChartSeries;
use App\Services\Property\PropertyDashboardStats;
use App\Services\Property\PropertyMoney;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Support\TabularExport;

class PerformanceWorkspaceController extends Controller
{
    public function collectionRate(): View
    {
        $out = PropertyDashboardStats::outstandingBalance();
        $col = PropertyDashboardStats::mtdCollected();
        $bundle = PropertyDashboardStats::collectionRateMtd();
        $trend = PropertyChartSeries::monthlyCollectionTrend(6);

        return property_view('property.agent.performance.collection_rate', [
            'stats' => [
                ['label' => 'Target', 'value' => $bundle['target'].'%', 'hint' => 'This month'],
                ['label' => 'Actual', 'value' => $bundle['actual'] !== null ? $bundle['actual'].'%' : '—', 'hint' => '% of billed'],
                ['label' => 'Collected MTD', 'value' => PropertyMoney::kes($col), 'hint' => 'Cash'],
                ['label' => 'Billed MTD', 'value' => PropertyMoney::kes(PropertyDashboardStats::mtdBilled()), 'hint' => 'Invoices'],
                ['label' => 'Collection gap', 'value' => PropertyMoney::kes($bundle['gap_kes']), 'hint' => 'Billed − collected'],
                ['label' => 'Outstanding AR', 'value' => PropertyMoney::kes($out), 'hint' => 'Open'],
            ],
            'columns' => [],
            'tableRows' => [],
            'trend' => $trend,
        ]);
    }

    public function vacancy(Request $request): View|StreamedResponse
    {
        $vacantUnits = PropertyUnit::query()
            ->with('property')
            ->where('status', PropertyUnit::STATUS_VACANT)
            ->whereDoesntHave('leases', fn ($query) => $query->where('pm_leases.status', PmLease::STATUS_ACTIVE));
        $export = strtolower((string) $request->query('export', $request->query('format', '')));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            $units = (clone $vacantUnits)->orderBy('property_id')->orderBy('label')->get();
            return TabularExport::stream('vacancy-register', ['Property', 'Unit', 'Status', 'Asking rent (KES)'], static function () use ($units): iterable {
                foreach ($units as $unit) {
                    yield [(string) ($unit->property?->name ?? ''), (string) $unit->label, (string) $unit->status, (string) ($unit->rent_amount ?? 0)];
                }
            }, $export);
        }
        $rate = PropertyDashboardStats::occupancyRate();
        $total = PropertyUnit::query()->count();
        $vac = (clone $vacantUnits)->count();
        $vacantRent = (float) (clone $vacantUnits)->sum('rent_amount');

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
            ],
            'columns' => [],
            'tableRows' => [],
            'vacancyByProperty' => $byProperty,
        ]);
    }

    public function arrearsTrends(): View
    {
        $b7 = PropertyDashboardStats::arrearsBucket(7, 14);
        $b14 = PropertyDashboardStats::arrearsBucket(14, 30);
        $b30 = PropertyDashboardStats::arrearsBucket(30);
        $total = $b7 + $b14 + $b30;
        $today = Carbon::today();
        $overdueInvoices = PmInvoice::query()
            ->whereNotIn('status', [PmInvoice::STATUS_DRAFT, PmInvoice::STATUS_CANCELLED])
            ->whereDate('due_date', '<', $today)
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
            return [$label, (string) $items->count(), (string) $items->pluck('pm_tenant_id')->unique()->count(), PropertyMoney::kes((float) $items->sum(fn (PmInvoice $invoice) => $invoice->balanceDue()))];
        })->values()->all();

        return property_view('property.agent.performance.arrears_trends', [
            'stats' => [
                ['label' => '7–14d past due', 'value' => PropertyMoney::kes($b7), 'hint' => 'Balance due'],
                ['label' => '14–30d past due', 'value' => PropertyMoney::kes($b14), 'hint' => 'Balance due'],
                ['label' => '30d+ past due', 'value' => PropertyMoney::kes($b30), 'hint' => 'Balance due'],
                ['label' => 'Aging total', 'value' => PropertyMoney::kes($total), 'hint' => 'Open invoices'],
            ],
            'columns' => ['Overdue age', 'Open invoices', 'Tenants', 'Outstanding balance'],
            'tableRows' => $cohortRows,
            'agingBars' => [
                ['label' => '7–14d', 'value' => $b7],
                ['label' => '14–30d', 'value' => $b14],
                ['label' => '30d+', 'value' => $b30],
            ],
        ]);
    }

    public function maintenanceTrends(): View
    {
        $series = [];
        for ($i = 5; $i >= 0; $i--) {
            $start = Carbon::now()->subMonths($i)->startOfMonth();
            $end = Carbon::now()->subMonths($i)->endOfMonth();
            $spend = (float) PmMaintenanceJob::query()
                ->whereNotNull('completed_at')
                ->whereBetween('completed_at', [$start, $end])
                ->sum('actual_amount');
            $series[] = ['label' => $start->format('M y'), 'value' => $spend];
        }

        return property_view('property.agent.performance.maintenance_trends', [
            'stats' => [
                ['label' => 'Spend (MTD)', 'value' => PropertyMoney::kes(PropertyDashboardStats::maintenanceSpendMtd()), 'hint' => 'Completed jobs'],
                ['label' => '6-mo total', 'value' => PropertyMoney::kes(array_sum(array_column($series, 'value'))), 'hint' => 'Actual completed-job costs'],
            ],
            'columns' => ['Month', 'Reactive', 'Preventive', 'Capex', 'Total', 'vs prior'],
            'tableRows' => [],
            'maintBars' => $series,
        ]);
    }

    public function tenantReliability(): View
    {
        $tenants = PmTenant::query()->orderBy('name')->limit(200)->get();
        $elevated = $tenants->where('risk_level', '!=', 'normal')->count();
        $invoiceGroups = PmInvoice::query()
            ->whereIn('pm_tenant_id', $tenants->pluck('id'))
            ->whereNotIn('status', [PmInvoice::STATUS_DRAFT, PmInvoice::STATUS_CANCELLED])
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
        ]);
    }
}
