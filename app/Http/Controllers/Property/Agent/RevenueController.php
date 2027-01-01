<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\PmEzenReceiptRegister;
use App\Models\PmInvoice;
use App\Models\PmInvoicePenaltyApplication;
use App\Models\PmMessageLog;
use App\Models\PmPayment;
use App\Models\PmPenaltyRule;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\PmTenant;
use App\Models\PmTenantCollectionContact;
use App\Models\PmTenantNotice;
use App\Services\BulkSmsService;
use App\Services\Property\FinanceBalanceSnapshotService;
use App\Services\Property\PenaltyEngineService;
use App\Services\Property\FinancialReportingFormulaService;
use App\Services\Property\PropertyAgentContactResolver;
use App\Services\Property\PropertyCommunicationTemplateService;
use App\Services\Property\PropertyCommunicationExemptionService;
use App\Services\Property\PropertyDashboardStats;
use App\Services\Property\PropertyMoney;
use App\Services\Property\RentReminderEligibilityService;
use App\Services\Property\RentInvoiceGenerator;
use App\Services\Property\RentRollQuery;
use App\Services\Property\TenantCommunicationStageService;
use App\Services\Property\TenantCollectionPromiseService;
use App\Services\Property\TenantStatementLedgerService;
use App\Models\PropertyPortalSetting;
use App\Support\Property\PropertyFilterCascadeCatalog;
use App\Support\Property\WorkspaceRowAlert;
use App\Support\TabularExport;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\HtmlString;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RevenueController extends Controller
{
    public function collectionsOverview(Request $request): View|StreamedResponse
    {
        $from = $request->date('from')?->toDateString() ?? now()->startOfMonth()->toDateString();
        $to = $request->date('to')?->toDateString() ?? now()->toDateString();
        abort_if($from > $to, 422, 'The start date must be before the end date.');
        $propertyId = max(0, (int) $request->query('property_id', 0));
        $overview = app(FinancialReportingFormulaService::class)->collectionsOverviewByChargeType(Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay());
        $totals = $overview['totals'];

        $categories = ['Rent', 'Water', 'Garbage', 'Deposit', 'Penalties'];
        $matrix = [];
        $allocations = DB::table('pm_payment_allocations as a')
            ->leftJoin('pm_invoices as i', 'i.id', '=', 'a.pm_invoice_id')
            ->leftJoin('pm_lease_deposit_lines as dl', 'dl.id', '=', 'a.lease_deposit_line_id')
            ->leftJoin('pm_leases as dep_lease', 'dep_lease.id', '=', 'dl.pm_lease_id')
            ->join('pm_payments as pay', 'pay.id', '=', 'a.pm_payment_id')
            ->leftJoin('property_units as iu', 'iu.id', '=', 'i.property_unit_id')
            ->leftJoin('property_units as du', 'du.id', '=', 'dep_lease.property_unit_id')
            ->where('pay.status', PmPayment::STATUS_COMPLETED)->whereBetween('pay.paid_at', [$from, $to])
            ->when($propertyId > 0, fn ($query) => $query->whereRaw('COALESCE(iu.property_id, du.property_id) = ?', [$propertyId]))
            ->when(Schema::hasColumn('pm_payment_allocations', 'is_reversed'), fn ($query) => $query->where(fn ($active) => $active->whereNull('a.is_reversed')->orWhere('a.is_reversed', false)))
            ->selectRaw('pay.channel, COALESCE(i.invoice_type, CASE WHEN a.lease_deposit_line_id IS NOT NULL THEN "deposit" ELSE "other" END) as category, SUM(a.amount) as amount')
            ->groupBy('pay.channel', 'category')->get();
        $channelLabel = static function (?string $channel): string {
            $value = strtolower((string) $channel);
            return match (true) {
                str_contains($value, 'mpesa'), str_contains($value, 'daraja') => 'M-Pesa',
                str_contains($value, 'equity') => 'Equity',
                str_contains($value, 'kcb') => 'KCB',
                str_contains($value, 'coop') => 'Co-op',
                str_contains($value, 'cash') => 'Cash',
                str_contains($value, 'cheque') => 'Cheque',
                str_contains($value, 'bank') => 'Bank',
                default => ucfirst(str_replace('_', ' ', $value ?: 'Other')),
            };
        };
        foreach ($allocations as $allocation) {
            $channel = $channelLabel($allocation->channel);
            $type = strtolower((string) $allocation->category);
            $category = match (true) {
                $type === 'deposit' => 'Deposit',
                in_array($type, ['water', 'electricity'], true) => 'Water',
                $type === 'garbage' => 'Garbage',
                in_array($type, ['late_payment', 'penalty'], true) => 'Penalties',
                $type === 'rent' => 'Rent',
                default => null,
            };
            if ($category === null) continue;
            $matrix[$channel] ??= array_fill_keys([...$categories, 'Total'], 0.0);
            $matrix[$channel][$category] += (float) $allocation->amount;
            $matrix[$channel]['Total'] += (float) $allocation->amount;
        }
        ksort($matrix);
        $matrixRows = [];
        foreach ($matrix as $channel => $amounts) $matrixRows[] = [$channel, ...array_map(static fn ($key) => round((float) $amounts[$key], 2), [...$categories, 'Total'])];
        $export = strtolower((string) $request->query('export', $request->query('format', '')));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            return TabularExport::stream('collections-channel-category', ['Payment channel', ...$categories, 'Total'], static function () use ($matrixRows): iterable { yield from $matrixRows; }, $export);
        }

        $stats = [
            [
                'label' => 'Billed ('.$overview['period_label'].')',
                'value' => PropertyMoney::kes($totals['billed']),
                'hint' => 'Revenue invoices issued; refundable deposits excluded',
            ],
            [
                'label' => 'Collected ('.$overview['period_label'].')',
                'value' => PropertyMoney::kes($totals['applied']),
                'hint' => 'Payments applied to revenue invoices',
            ],
            [
                'label' => 'Still due this month',
                'value' => PropertyMoney::kes($totals['due_this_month'] ?? max(0.0, $totals['billed'] - $totals['applied'])),
                'hint' => 'Revenue billed minus collected this month',
            ],
            [
                'label' => 'Outstanding',
                'value' => PropertyMoney::kes($totals['outstanding']),
                'hint' => 'All open balances, including deposits and older months',
            ],
            [
                'label' => 'Collection rate',
                'value' => $totals['applied'] > 0.009 && $totals['billed'] > 0.009
                    ? number_format(round(100.0 * $totals['applied'] / $totals['billed'], 1), 1).'%'
                    : ($totals['billed'] > 0.009 ? '0.0%' : '—'),
                'hint' => 'Paid vs billed on this month’s revenue invoices',
            ],
        ];

        return property_view('property.agent.revenue.collections_overview', [
            'stats' => $stats,
            'chargeSummaries' => $overview['types'],
            'periodLabel' => $overview['period_label'],
            'matrixRows' => $matrixRows,
            'matrixCategories' => $categories,
            'from' => $from,
            'to' => $to,
            'propertyId' => $propertyId,
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function moneyInSummary(): JsonResponse
    {
        $start = now()->startOfMonth();
        $overview = app(FinancialReportingFormulaService::class)->collectionsOverviewByChargeType($start, now()->endOfMonth());
        $paymentsQuery = PmPayment::query()
            ->where('status', PmPayment::STATUS_COMPLETED)
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$start, now()->endOfDay()])
            ->where(function ($query): void {
                $query->whereNull('channel')->orWhere('channel', '!=', 'tenant_credit');
            });
        if (Schema::hasColumn('pm_payments', 'reversal_status')) {
            $paymentsQuery->where(function ($query): void {
                $query->whereNull('reversal_status')->orWhere('reversal_status', '!=', PmPayment::REVERSAL_STATUS_REVERSED);
            });
        }

        $received = (float) (clone $paymentsQuery)->sum('amount');
        $todayCount = (clone $paymentsQuery)->whereDate('paid_at', today())->count();
        $paymentColumns = ['id', 'pm_tenant_id', 'amount', 'paid_at', 'channel'];
        if (Schema::hasColumn('pm_payments', 'currency')) {
            $paymentColumns[] = 'currency';
        }
        $recentPayments = (clone $paymentsQuery)
            ->with(['tenant:id,name'])
            ->latest('paid_at')
            ->limit(5)
            ->get($paymentColumns)
            ->map(static fn (PmPayment $payment): array => [
                'tenant' => (string) ($payment->tenant?->name ?: 'Tenant payment'),
                'amount' => PropertyMoney::format((float) $payment->amount, (string) $payment->currency),
                'paid_at' => $payment->paid_at?->format('j M, g:i a'),
            ])
            ->values();

        return response()->json([
            'period' => $overview['period_label'],
            'received' => PropertyMoney::format($received),
            'due' => PropertyMoney::kes((float) ($overview['totals']['due_this_month'] ?? 0)),
            'outstanding' => PropertyMoney::kes((float) $overview['totals']['outstanding']),
            'today_count' => $todayCount,
            'recent' => $recentPayments,
        ]);
    }

    /**
     * @param  array{target: float, actual: float|null, gap_kes: float}  $rate
     */
    private function formatCollectionRateLabel(array $rate): string
    {
        $actual = $rate['actual'];
        if ($actual === null) {
            return '—';
        }

        return number_format($actual, 1).'%';
    }

    public function rentRoll(Request $request): View|StreamedResponse
    {
        $cascade = app(PropertyFilterCascadeCatalog::class);
        $month = RentRollQuery::normalizeMonth((string) $request->query('month', ''));
        $filters = [
            'month' => $month,
            'q' => trim((string) $request->query('q', '')),
            'property_id' => max(0, (int) $request->query('property_id', 0)),
            'unit_id' => max(0, (int) $request->query('unit_id', 0)),
            'tenant_id' => max(0, (int) $request->query('tenant_id', 0)),
            'sort' => strtolower(trim((string) $request->query('sort', 'unit'))),
            'dir' => strtolower(trim((string) $request->query('dir', 'asc'))),
            'per_page' => (string) \App\Support\ListPageSize::resolve($request->query('per_page'), 30),
        ];
        $sort = (string) $filters['sort'];
        $dir = (string) $filters['dir'];
        $perPage = (int) $filters['per_page'];

        $records = RentRollQuery::rowRecords($month);
        $records = array_values(array_filter(
            $records,
            static fn (array $row) => $cascade->matchesLeaseScope($row, $filters)
        ));

        $q = (string) $filters['q'];

        if ($q !== '') {
            $needle = mb_strtolower($q);
            $records = array_values(array_filter($records, static function (array $row) use ($needle): bool {
                $text = mb_strtolower(implode(' ', array_map(static fn ($c) => (string) $c, $row['cells'])));

                return str_contains($text, $needle);
            }));
        }

        $rows = array_map(static fn (array $row) => $row['cells'], $records);
        $sortMap = ['unit' => 0, 'tenant' => 1, 'period' => 2, 'due' => 3, 'paid' => 5, 'balance' => 6, 'status' => 7];
        $sortIndex = $sortMap[$sort] ?? 0;
        usort($rows, static function (array $a, array $b) use ($sortIndex, $dir): int {
            $va = (string) ($a[$sortIndex] ?? '');
            $vb = (string) ($b[$sortIndex] ?? '');
            if (in_array($sortIndex, [3, 5, 6], true)) {
                $na = (float) preg_replace('/[^0-9.\-]/', '', $va);
                $nb = (float) preg_replace('/[^0-9.\-]/', '', $vb);

                return $dir === 'desc' ? ($nb <=> $na) : ($na <=> $nb);
            }

            return $dir === 'desc' ? strcasecmp($vb, $va) : strcasecmp($va, $vb);
        });

        $export = strtolower((string) $request->query('export', ''));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            return TabularExport::stream(
                'rent-roll-'.$month.'-'.now()->format('Ymd_His'),
                ['Unit', 'Tenant', 'Period', 'Rent due', 'Other charges', 'Collected', 'Balance', 'Status', 'Lease end date', 'Vacancy loss'],
                function () use ($rows) {
                    foreach ($rows as $row) {
                        yield $row;
                    }
                },
                $export
            );
        }
        $paginator = $this->paginateRows($rows, $perPage, $request);
        $pageRows = $paginator->getCollection()->all();

        $periodStart = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();
        $monthLabel = $periodStart->format('M Y');
        $scoped = $filters['property_id'] > 0 || $filters['unit_id'] > 0 || $filters['tenant_id'] > 0 || $q !== '';
        $unitIds = $scoped
            ? array_values(array_unique(array_map(static fn (array $row): int => (int) $row['unit_id'], $records)))
            : [];
        $formula = app(FinancialReportingFormulaService::class);
        $stats = [
            ['label' => 'Billed ('.$monthLabel.')', 'value' => PropertyMoney::kes($formula->billedForPeriod($periodStart, $periodEnd, null, $unitIds)), 'hint' => 'Invoices issued'],
            ['label' => 'Collected ('.$monthLabel.')', 'value' => PropertyMoney::kes($formula->collectedOnIssuedBills($periodStart, $periodEnd, null, $unitIds)), 'hint' => 'Paid on those invoices'],
            ['label' => 'Tenant arrears', 'value' => PropertyMoney::kes(PropertyDashboardStats::outstandingBalance()), 'hint' => 'Billable open balances'],
            ['label' => 'Units on roll', 'value' => (string) count($rows), 'hint' => 'Filtered total'],
            ['label' => 'Vacancy loss', 'value' => PropertyMoney::kes((float) array_sum(array_map(static fn (array $row): float => (float) preg_replace('/[^0-9.\\-]/', '', $row[9] ?? '0'), $rows))), 'hint' => 'Contractual monthly rent on vacant units'],
        ];

        $propertyId = (int) $filters['property_id'];
        $unitId = (int) $filters['unit_id'];
        $tenantId = (int) $filters['tenant_id'];

        return property_view('property.agent.revenue.rent_roll', [
            'stats' => $stats,
            'columns' => ['Unit', 'Tenant', 'Period', 'Rent due', 'Other charges', 'Collected', 'Balance', 'Status', 'Lease end date', 'Vacancy loss'],
            'tableRows' => $pageRows,
            'paginator' => $paginator,
            'filters' => $filters,
            'properties' => $cascade->properties(),
            'units' => $cascade->unitsForProperty($propertyId),
            'tenantsForFilter' => $cascade->leaseTenantsForFilter($tenantId, $propertyId, $unitId),
        ]);
    }

    public function uninvoicedLeases(Request $request): View|StreamedResponse
    {
        $cascade = app(PropertyFilterCascadeCatalog::class);
        $generator = app(RentInvoiceGenerator::class);
        $month = trim((string) $request->query('month', now()->format('Y-m')));
        $filter = strtolower(trim((string) $request->query('filter', 'missing')));
        if (! in_array($filter, ['missing', 'all', 'blocked', 'invoiced', 'underbilled', 'overbilled'], true)) {
            $filter = 'missing';
        }
        $filters = [
            'month' => $month,
            'filter' => $filter,
            'q' => trim((string) $request->query('q', '')),
            'property_id' => max(0, (int) $request->query('property_id', 0)),
            'unit_id' => max(0, (int) $request->query('unit_id', 0)),
            'tenant_id' => max(0, (int) $request->query('tenant_id', 0)),
            'per_page' => (string) \App\Support\ListPageSize::resolve($request->query('per_page'), 30),
        ];
        $q = (string) $filters['q'];
        $perPage = (int) $filters['per_page'];

        $allRows = $generator->reportRows($month);
        $counts = [
            'missing' => 0,
            'already' => 0,
            'underbilled' => 0,
            'overbilled' => 0,
            'no_unit' => 0,
            'zero_rent' => 0,
        ];
        foreach ($allRows as $row) {
            match ($row['reason']) {
                RentInvoiceGenerator::REASON_MISSING => $counts['missing']++,
                RentInvoiceGenerator::REASON_ALREADY => $counts['already']++,
                RentInvoiceGenerator::REASON_UNDERBILLED => $counts['underbilled']++,
                RentInvoiceGenerator::REASON_OVERBILLED => $counts['overbilled']++,
                RentInvoiceGenerator::REASON_NO_UNIT => $counts['no_unit']++,
                RentInvoiceGenerator::REASON_ZERO_RENT => $counts['zero_rent']++,
                default => null,
            };
        }

        $rows = collect($allRows)->filter(function (array $row) use ($filter) {
            return match ($filter) {
                'missing' => $row['reason'] === RentInvoiceGenerator::REASON_MISSING,
                'underbilled' => $row['reason'] === RentInvoiceGenerator::REASON_UNDERBILLED,
                'overbilled' => $row['reason'] === RentInvoiceGenerator::REASON_OVERBILLED,
                'blocked' => in_array($row['reason'], [
                    RentInvoiceGenerator::REASON_NO_UNIT,
                    RentInvoiceGenerator::REASON_ZERO_RENT,
                ], true),
                'invoiced' => $row['reason'] === RentInvoiceGenerator::REASON_ALREADY,
                default => true,
            };
        })->filter(fn (array $row) => $cascade->matchesLeaseScope($row, $filters));

        if ($q !== '') {
            $needle = mb_strtolower($q);
            $rows = $rows->filter(function (array $row) use ($needle) {
                $hay = mb_strtolower(implode(' ', [
                    $row['tenant_name'],
                    $row['property_name'],
                    $row['unit_label'],
                    $row['reason_label'],
                ]));

                return str_contains($hay, $needle);
            });
        }

        $rows = $rows->values();
        $export = strtolower((string) $request->query('export', ''));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            return TabularExport::stream(
                'uninvoiced-leases-'.$month.'-'.now()->format('Ymd_His'),
                ['Tenant', 'Property', 'Unit', 'Lease rent (unit share)', 'Invoiced', 'To bill', 'Due date', 'Status', 'Lease'],
                function () use ($rows) {
                    foreach ($rows as $row) {
                        yield [
                            $row['tenant_name'],
                            $row['property_name'],
                            $row['unit_label'],
                            number_format((float) ($row['expected_amount'] ?? $row['bill_amount']), 2, '.', ''),
                            number_format((float) ($row['invoiced_amount'] ?? 0), 2, '.', ''),
                            number_format((float) $row['bill_amount'], 2, '.', ''),
                            $row['due_date'],
                            $row['reason_label'],
                            '#'.$row['lease_id'],
                        ];
                    }
                },
                $export
            );
        }

        $paginator = $this->paginateRows($rows->all(), $perPage, $request);
        $canGenerate = (bool) auth()->user()?->hasPmPermission('invoices.manage');

        $tableRows = $paginator->getCollection()->map(function (array $row) use ($month, $canGenerate) {
            $tenantCell = new HtmlString(
                '<a href="'.route('property.leases.edit', $row['lease_id'], false).'" data-turbo-frame="property-main" class="font-semibold text-indigo-700 hover:underline">'
                .e($row['tenant_name']).'</a>'
            );

            $reasonClass = match ($row['reason']) {
                RentInvoiceGenerator::REASON_MISSING => 'bg-amber-100 text-amber-800',
                RentInvoiceGenerator::REASON_UNDERBILLED => 'bg-violet-100 text-violet-900',
                RentInvoiceGenerator::REASON_OVERBILLED => 'bg-rose-100 text-rose-900',
                RentInvoiceGenerator::REASON_ALREADY => 'bg-emerald-100 text-emerald-800',
                RentInvoiceGenerator::REASON_NO_UNIT, RentInvoiceGenerator::REASON_ZERO_RENT => 'bg-slate-100 text-slate-700',
                default => 'bg-slate-100 text-slate-700',
            };
            $statusCell = new HtmlString(
                '<span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold '.$reasonClass.'">'.e($row['reason_label']).'</span>'
            );

            $actionCell = '—';
            if ($row['can_generate'] && $canGenerate) {
                $actionCell = new HtmlString(
                    '<form method="post" action="'.route('property.revenue.uninvoiced_leases.generate', absolute: false).'" data-turbo-frame="property-main" class="inline">'
                    .csrf_field()
                    .'<input type="hidden" name="month" value="'.e($month).'" />'
                    .'<input type="hidden" name="keys[]" value="'.e($row['key']).'" />'
                    .'<button type="submit" class="rounded-lg bg-emerald-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-emerald-700">Generate</button>'
                    .'</form>'
                );
            } elseif (($row['can_generate_supplement'] ?? false) && $canGenerate) {
                $actionCell = new HtmlString(
                    '<form method="post" action="'.route('property.revenue.uninvoiced_leases.generate_supplements', absolute: false).'" data-turbo-frame="property-main" class="inline">'
                    .csrf_field()
                    .'<input type="hidden" name="month" value="'.e($month).'" />'
                    .'<input type="hidden" name="keys[]" value="'.e($row['key']).'" />'
                    .'<button type="submit" class="rounded-lg bg-violet-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-violet-700">Bill increase</button>'
                    .'</form>'
                );
            } elseif (($row['can_generate_credit'] ?? false) && $canGenerate) {
                $actionCell = new HtmlString(
                    '<form method="post" action="'.route('property.revenue.uninvoiced_leases.generate_credits', absolute: false).'" data-turbo-frame="property-main" class="inline">'
                    .csrf_field()
                    .'<input type="hidden" name="month" value="'.e($month).'" />'
                    .'<input type="hidden" name="keys[]" value="'.e($row['key']).'" />'
                    .'<button type="submit" class="rounded-lg bg-rose-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-rose-700">Issue rent credit</button>'
                    .'</form>'
                );
            } elseif ($row['reason'] === RentInvoiceGenerator::REASON_NO_UNIT) {
                $actionCell = new HtmlString(
                    '<a href="'.route('property.leases.edit', $row['lease_id'], false).'" data-turbo-frame="property-main" class="text-xs font-medium text-indigo-700 hover:underline">Fix lease</a>'
                );
            }

            $selectCell = ($row['can_generate'] || ($row['can_generate_supplement'] ?? false) || ($row['can_generate_credit'] ?? false))
                ? new HtmlString(
                    '<input type="checkbox" name="keys[]" value="'.e($row['key']).'" form="uninvoiced-selected-form" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500" />'
                )
                : '';

            $invoicedCell = PropertyMoney::kes((float) ($row['invoiced_amount'] ?? 0));
            $expectedCell = PropertyMoney::kes((float) ($row['expected_amount'] ?? $row['bill_amount']));

            return [
                $selectCell,
                $tenantCell,
                e($row['property_name']),
                e($row['unit_label']),
                $expectedCell,
                $invoicedCell,
                PropertyMoney::kes((float) $row['bill_amount']),
                $row['due_date'],
                $statusCell,
                $actionCell,
            ];
        })->all();

        $paginator->setCollection(collect($tableRows));

        $automationOn = PropertyPortalSetting::isRentInvoiceAutomationEnabled();
        $propertyId = (int) $filters['property_id'];
        $unitId = (int) $filters['unit_id'];
        $tenantId = (int) $filters['tenant_id'];

        return property_view('property.agent.revenue.uninvoiced_leases', [
            'stats' => [
                ['label' => 'Not invoiced', 'value' => (string) $counts['missing'], 'hint' => $month],
                ['label' => 'Rent increase due', 'value' => (string) $counts['underbilled'], 'hint' => 'Bill supplement'],
                ['label' => 'Rent credit due', 'value' => (string) $counts['overbilled'], 'hint' => 'Issue adjustment credit'],
                ['label' => 'Already invoiced', 'value' => (string) $counts['already'], 'hint' => 'This month'],
                ['label' => 'No unit', 'value' => (string) $counts['no_unit'], 'hint' => 'Fix lease'],
                ['label' => 'Zero rent', 'value' => (string) $counts['zero_rent'], 'hint' => 'Cannot bill'],
            ],
            'columns' => ['', 'Tenant', 'Property', 'Unit', 'Lease rent', 'Invoiced', 'To bill', 'Due date', 'Status', 'Action'],
            'tableRows' => $tableRows,
            'paginator' => $paginator,
            'month' => $month,
            'automationOn' => $automationOn,
            'canGenerate' => $canGenerate,
            'filters' => $filters,
            'properties' => $cascade->properties(),
            'units' => $cascade->unitsForProperty($propertyId),
            'tenantsForFilter' => $cascade->leaseTenantsForFilter($tenantId, $propertyId, $unitId),
            'missingCount' => $counts['missing'],
            'underbilledCount' => $counts['underbilled'],
            'overbilledCount' => $counts['overbilled'],
        ]);
    }

    public function generateRentSupplements(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'keys' => ['nullable', 'array'],
            'keys.*' => ['string', 'max:64'],
            'generate_all' => ['nullable', 'boolean'],
        ]);

        $month = $data['month'];
        $generateAll = $request->boolean('generate_all');
        $keys = $generateAll
            ? null
            : collect($data['keys'] ?? [])->filter()->values()->all();

        if (! $generateAll && $keys === []) {
            return back()->withErrors(['keys' => 'Select at least one row, or use Bill all increases.'])->withInput();
        }

        $result = app(RentInvoiceGenerator::class)->generateRentSupplements(
            $month,
            $keys,
            $request->user(),
        );

        $message = "Issued {$result['created']} rent supplement invoice(s) for {$month}.";
        if ($result['skipped'] > 0) {
            $message .= " Skipped {$result['skipped']}.";
        }
        if ($result['errors'] !== []) {
            $firstError = (string) ($result['errors'][0] ?? '');
            if ($firstError !== '') {
                $message .= ' '.$firstError;
            }

            return back()
                ->with('warning', $message)
                ->with('bulk_invoice_errors', array_slice($result['errors'], 0, 8));
        }

        if ($result['created'] === 0) {
            return back()
                ->with('warning', $message.' No rent increase rows matched the selection.');
        }

        return redirect()
            ->route('property.revenue.uninvoiced_leases', ['month' => $month, 'filter' => 'underbilled'])
            ->with('success', $message);
    }

    public function generateRentCredits(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'keys' => ['nullable', 'array'],
            'keys.*' => ['string', 'max:64'],
            'generate_all' => ['nullable', 'boolean'],
        ]);
        $month = $data['month'];
        $generateAll = $request->boolean('generate_all');
        $keys = $generateAll ? null : collect($data['keys'] ?? [])->filter()->values()->all();
        if (! $generateAll && $keys === []) {
            return back()->withErrors(['keys' => 'Select at least one rent credit row.'])->withInput();
        }
        $result = app(RentInvoiceGenerator::class)->generateRentCredits($month, $keys, $request->user());
        $message = "Issued {$result['created']} rent credit note(s) for {$month}.";
        if ($result['skipped'] > 0) $message .= " Skipped {$result['skipped']}.";
        if ($result['errors'] !== []) return back()->with('warning', $message.' '.($result['errors'][0] ?? ''));
        return redirect()->route('property.revenue.uninvoiced_leases', ['month' => $month, 'filter' => 'overbilled'])->with('success', $message);
    }

    public function generateUninvoicedInvoices(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'keys' => ['nullable', 'array'],
            'keys.*' => ['string', 'max:64'],
            'generate_all' => ['nullable', 'boolean'],
        ]);

        $month = $data['month'];
        $generateAll = $request->boolean('generate_all');
        $keys = $generateAll
            ? null
            : collect($data['keys'] ?? [])->filter()->values()->all();

        if (! $generateAll && $keys === []) {
            return back()->withErrors(['keys' => 'Select at least one row, or use Generate all missing.'])->withInput();
        }

        $result = app(RentInvoiceGenerator::class)->generateMissing(
            $month,
            $keys,
            $request->user(),
        );

        $message = "Generated {$result['created']} rent invoice(s) for {$month}.";
        if ($result['skipped'] > 0) {
            $message .= " Skipped {$result['skipped']}.";
        }
        if ($result['errors'] !== []) {
            $firstError = (string) ($result['errors'][0] ?? '');
            if ($firstError !== '') {
                $message .= ' '.$firstError;
            }

            return back()
                ->with('warning', $message)
                ->with('bulk_invoice_errors', array_slice($result['errors'], 0, 8));
        }

        return redirect()
            ->route('property.revenue.uninvoiced_leases', ['month' => $month, 'filter' => 'missing'])
            ->with('success', $message);
    }

    public function invoicesBulk(Request $request): RedirectResponse
    {
        $action = strtolower((string) $request->input('action', ''));
        $ids = collect($request->input('ids', []))->map(fn ($v) => (int) $v)->filter()->values();
        if ($ids->isEmpty()) {
            return back()->withErrors(['bulk' => 'Select at least one invoice.']);
        }
        if ($action === 'consolidate') {
            $group = app(\App\Services\Property\InvoiceConsolidationService::class)->create($ids->all(), $request->user());
            return redirect()->route('property.revenue.invoice_groups.show', $group)
                ->with('success', 'Consolidated bill '.$group->group_no.' created. Invoice records and unit balances remain separate.');
        }
        if ($action === 'cancel') {
            $cancelled = 0;
            $skipped = 0;
            $invoices = PmInvoice::query()
                ->whereIn('id', $ids)
                ->whereNotIn('status', [PmInvoice::STATUS_PAID, PmInvoice::STATUS_CANCELLED])
                ->where('amount_paid', 0)
                ->get();
            foreach ($invoices as $invoice) {
                $invoice->update([
                    'status' => PmInvoice::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'cancelled_by_user_id' => $request->user()?->id,
                    'cancelled_reason' => 'Bulk cancel',
                ]);
                \App\Services\Property\PropertyAccountingPostingService::reverseInvoiceIssued($invoice, $request->user(), 'Bulk cancel');
                \App\Models\PmInvoiceEvent::record((int) $invoice->id, \App\Models\PmInvoiceEvent::EVENT_CANCELLED, $request->user()?->id, 'Bulk cancel');
                $cancelled++;
            }
            $skipped = count($ids) - $cancelled;

            return back()->with('status', "Cancelled {$cancelled} invoice(s)" . ($skipped > 0 ? ", skipped {$skipped} (paid or already cancelled)." : '.'));
        }

        if ($action === 'mark_sent') {
            $count = 0;
            $invoices = PmInvoice::query()
                ->whereIn('id', $ids)
                ->where('status', PmInvoice::STATUS_DRAFT)
                ->get();
            foreach ($invoices as $invoice) {
                $invoice->update([
                    'status' => PmInvoice::STATUS_SENT,
                    'sent_at' => now(),
                    'sent_by_user_id' => $request->user()?->id,
                ]);
                \App\Services\Property\PropertyAccountingPostingService::postInvoiceIssued($invoice, $request->user());
                \App\Models\PmInvoiceEvent::record((int) $invoice->id, \App\Models\PmInvoiceEvent::EVENT_SENT, $request->user()?->id);
                $count++;
            }
            return back()->with('status', "Marked {$count} invoice(s) as sent.");
        }

        return back()->withErrors(['bulk' => 'Unsupported bulk action.']);
    }

    public function paymentsBulk(Request $request): RedirectResponse
    {
        $action = strtolower((string) $request->input('action', ''));
        $ids = collect($request->input('ids', []))->map(fn ($v) => (int) $v)->filter()->values();
        if ($ids->isEmpty()) {
            return back()->withErrors(['bulk' => 'Select at least one payment.']);
        }
        // For now only allow deleting pending/failed; completed records are ledgered
        if ($action === 'delete') {
            PmPayment::query()
                ->whereIn('id', $ids)
                ->whereIn('status', ['pending', 'failed'])
                ->delete();

            return back()->with('status', 'Selected pending/failed payments removed.');
        }

        return back()->withErrors(['bulk' => 'Unsupported bulk action.']);
    }

    /**
     * Tenant-rolled-up arrears index. One row per tenant; drill-down to
     * the per-invoice view via `arrearsTenant()`.
     */
    public function arrears(Request $request): View|StreamedResponse
    {
        [$rangeMonths, $rangeEndYm, $rangeFrom, $rangeTo, $dueRangeLabel] = $this->resolveArrearsDueRange($request);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'property_id' => max(0, (int) $request->query('property_id', 0)),
            'unit_id' => max(0, (int) $request->query('unit_id', 0)),
            'tenant_id' => max(0, (int) $request->query('tenant_id', 0)),
            'aging' => strtolower(trim((string) $request->query('aging', ''))),
            'workflow' => strtolower(trim((string) $request->query('workflow', ''))),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
            'range_months' => (string) $rangeMonths,
            'range_end' => $rangeEndYm,
            'sort' => strtolower(trim((string) $request->query('sort', 'oldest_due'))),
            'dir' => strtolower(trim((string) $request->query('dir', 'asc'))),
        ];
        if ($rangeMonths > 0 && ($filters['from'] === '' || $filters['to'] === '')) {
            $filters['from'] = $rangeFrom->toDateString();
            $filters['to'] = $rangeTo->toDateString();
        }
        $perPage = \App\Support\ListPageSize::resolve($request->query('per_page'), 30);

        $today = now()->startOfDay();
        $todayStr = $today->toDateString();
        $baseFilters = array_merge($filters, ['aging' => '', 'workflow' => '']);
        $summaryQuery = $this->buildArrearsInvoices($baseFilters);
        $tableQuery = $this->buildArrearsInvoices($filters);

        $summaryRow = (clone $summaryQuery)->reorder()->toBase()->selectRaw(
            'COUNT(*) as invoice_count,
            COUNT(DISTINCT pm_tenant_id) as tenant_count,
            COALESCE(SUM(balance_due), 0) as total_balance,
            COALESCE(SUM(amount_paid), 0) as total_collected,
            COALESCE(SUM(CASE WHEN due_date IS NULL OR due_date >= ? THEN balance_due ELSE 0 END), 0) as not_due,
            COALESCE(SUM(CASE WHEN due_date < ? AND DATEDIFF(?, due_date) BETWEEN 1 AND 30 THEN balance_due ELSE 0 END), 0) as bucket_0_30,
            COALESCE(SUM(CASE WHEN due_date < ? AND DATEDIFF(?, due_date) BETWEEN 31 AND 60 THEN balance_due ELSE 0 END), 0) as bucket_31_60,
            COALESCE(SUM(CASE WHEN due_date < ? AND DATEDIFF(?, due_date) BETWEEN 61 AND 90 THEN balance_due ELSE 0 END), 0) as bucket_61_90,
            COALESCE(SUM(CASE WHEN due_date < ? AND DATEDIFF(?, due_date) > 90 THEN balance_due ELSE 0 END), 0) as bucket_over_90',
            [$todayStr, $todayStr, $todayStr, $todayStr, $todayStr, $todayStr, $todayStr, $todayStr, $todayStr]
        )->first();

        $overdueTenantCount = (int) ((clone $summaryQuery)->reorder()->toBase()
            ->whereDate('due_date', '<', $todayStr)
            ->selectRaw('COUNT(DISTINCT pm_tenant_id) as overdue_tenant_count')
            ->value('overdue_tenant_count') ?? 0);

        $sortBy = in_array($filters['sort'], ['oldest_due', 'days_late', 'balance', 'tenant', 'last_contact', 'invoice_count'], true)
            ? $filters['sort']
            : 'oldest_due';
        $sortDir = in_array($filters['dir'], ['asc', 'desc'], true) ? $filters['dir'] : 'asc';

        $tenantAggSub = (clone $tableQuery)->reorder()->toBase()
            ->where('pm_tenant_id', '>', 0)
            ->selectRaw(
                'pm_tenant_id,
                COUNT(*) as invoice_count,
                COALESCE(SUM(balance_due), 0) as total_balance,
                MIN(due_date) as oldest_due,
                MAX(GREATEST(DATEDIFF(?, due_date), 0)) as max_days_overdue',
                [$todayStr]
            )
            ->groupBy('pm_tenant_id');

        $contactAggSub = PmTenantCollectionContact::query()
            ->selectRaw('pm_tenant_id, MAX(contacted_at) as last_contact')
            ->groupBy('pm_tenant_id')
            ->toBase();

        $tenantRowsQuery = DB::query()->fromSub($tenantAggSub, 'agg')
            ->leftJoinSub($contactAggSub, 'contacts', 'contacts.pm_tenant_id', '=', 'agg.pm_tenant_id')
            ->join('pm_tenants as tenant', 'tenant.id', '=', 'agg.pm_tenant_id');

        $aggregated = (clone $tenantRowsQuery)
            ->orderBy(match ($sortBy) {
                'tenant' => 'tenant.name',
                'days_late' => 'agg.max_days_overdue',
                'balance' => 'agg.total_balance',
                'last_contact' => 'contacts.last_contact',
                'invoice_count' => 'agg.invoice_count',
                default => 'agg.oldest_due',
            }, $sortDir)
            ->get([
                'agg.pm_tenant_id',
                'agg.invoice_count',
                'agg.total_balance',
                'agg.oldest_due',
                'agg.max_days_overdue',
                'contacts.last_contact',
                'tenant.name as tenant_name',
                'tenant.phone as tenant_phone',
                'tenant.email as tenant_email',
                'tenant.account_number as tenant_account',
            ])
            ->map(function ($row) use ($today) {
                $maxDaysOverdue = (int) ($row->max_days_overdue ?? 0);
                $oldestDue = $row->oldest_due ? Carbon::parse((string) $row->oldest_due) : null;

                return [
                    'tenant_id' => (int) $row->pm_tenant_id,
                    'tenant_name' => (string) ($row->tenant_name ?? '—'),
                    'tenant_phone' => (string) ($row->tenant_phone ?? ''),
                    'tenant_email' => (string) ($row->tenant_email ?? ''),
                    'tenant_account' => (string) ($row->tenant_account ?? ''),
                    'invoice_count' => (int) ($row->invoice_count ?? 0),
                    'invoice_ids' => [],
                    'units' => collect(),
                    'types' => [],
                    'oldest_due' => $oldestDue,
                    'days_late' => $maxDaysOverdue > 0
                        ? $maxDaysOverdue
                        : ($oldestDue ? (int) $today->diffInDays($oldestDue->copy()->startOfDay(), true) : 0),
                    'aging_label' => $maxDaysOverdue > 0
                        ? (string) $maxDaysOverdue
                        : $this->arrearsAgingLabel($oldestDue, $today),
                    'balance' => (float) ($row->total_balance ?? 0),
                    'last_contact' => $row->last_contact ? Carbon::parse((string) $row->last_contact) : null,
                    'workflow' => $this->arrearsWorkflowForDaysOverdue($maxDaysOverdue),
                ];
            })
            ->values();

        $summaryTenantIds = (clone $summaryQuery)
            ->reorder()
            ->where('pm_tenant_id', '>', 0)
            ->distinct()
            ->pluck('pm_tenant_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $followUps = $summaryTenantIds === []
            ? collect()
            : PmTenantCollectionContact::query()
                ->with(['tenant:id,name,phone', 'createdBy:id,name'])
                ->whereIn('pm_tenant_id', $summaryTenantIds)
                ->whereNotNull('follow_up_at')
                ->whereNull('follow_up_completed_at')
                ->whereDate('follow_up_at', '<=', $today->copy()->addDays(7)->toDateString())
                ->orderBy('follow_up_at')
                ->limit(30)
                ->get();
        $promiseService = app(TenantCollectionPromiseService::class);
        $followUps->each(function (PmTenantCollectionContact $contact) use ($promiseService): void {
            $promiseService->reconcile($contact);
        });
        $followUps = $followUps
            ->reject(fn (PmTenantCollectionContact $contact): bool => $contact->outcome === 'promise_to_pay' && $contact->promise_status === 'kept')
            ->values();
        $allArrearsTenantIds = array_values(array_unique(array_merge(
            $summaryTenantIds,
            $aggregated->pluck('tenant_id')->map(fn ($id) => (int) $id)->all(),
        )));
        $statementBalances = $this->statementClosingBalances($allArrearsTenantIds);
        $notYetDueBalances = $allArrearsTenantIds === []
            ? []
            : app(FinanceBalanceSnapshotService::class)->billableArQuery()
                ->whereIn('pm_tenant_id', $allArrearsTenantIds)
                ->whereDate('due_date', '>=', $todayStr)
                ->selectRaw('pm_tenant_id, COALESCE(SUM(balance_due), 0) as balance')
                ->groupBy('pm_tenant_id')
                ->pluck('balance', 'pm_tenant_id')
                ->map(fn ($balance): float => (float) $balance)
                ->all();
        $adjustedStatementBalance = static fn (int $tenantId): float => max(
            0.0,
            (float) ($statementBalances[$tenantId] ?? 0.0) - (float) ($notYetDueBalances[$tenantId] ?? 0.0),
        );
        $aggregated = $aggregated->map(function (array $row) use ($adjustedStatementBalance) {
            $row['balance'] = $adjustedStatementBalance((int) $row['tenant_id']);

            return $row;
        })->values();
        if ($sortBy === 'balance') {
            $aggregated = ($sortDir === 'desc'
                ? $aggregated->sortByDesc(fn (array $row) => (float) $row['balance'])
                : $aggregated->sortBy(fn (array $row) => (float) $row['balance']))
                ->values();
        }

        $export = strtolower((string) $request->query('export', ''));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            $exportRows = $this->hydrateArrearsTenantRows($aggregated, $tableQuery);

            return TabularExport::stream(
                'arrears-'.now()->format('Ymd_His'),
                ['Tenant', 'Phone', 'Email', 'Account', 'Units', 'Invoices', 'Arrears types', 'Oldest due', 'Aging', 'Total balance', 'Last contact', 'Workflow'],
                function () use ($exportRows) {
                    foreach ($exportRows as $row) {
                        yield [
                            $row['tenant_name'],
                            $row['tenant_phone'],
                            $row['tenant_email'],
                            $row['tenant_account'],
                            $row['units']->implode(', '),
                            (string) $row['invoice_count'],
                            implode(', ', $row['types']),
                            $row['oldest_due']?->format('Y-m-d') ?? '',
                            (string) ($row['aging_label'] ?? $row['days_late']),
                            number_format($row['balance'], 2, '.', ''),
                            $row['last_contact']?->format('Y-m-d') ?? '',
                            $row['workflow'],
                        ];
                    }
                },
                $export
            );
        }

        $page = max(1, (int) $request->query('page', 1));
        $total = $aggregated->count();
        $sliced = $this->hydrateArrearsTenantRows(
            $aggregated->slice(($page - 1) * $perPage, $perPage)->values(),
            $tableQuery
        );
        $paginator = new LengthAwarePaginator(
            $sliced,
            $total,
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        $summaryBuckets = [
            'not_due' => (float) ($summaryRow->not_due ?? 0),
            '0_30' => (float) ($summaryRow->bucket_0_30 ?? 0),
            '31_60' => (float) ($summaryRow->bucket_31_60 ?? 0),
            '61_90' => (float) ($summaryRow->bucket_61_90 ?? 0),
            'over_90' => (float) ($summaryRow->bucket_over_90 ?? 0),
        ];
        // Exclude open future-due invoices from statement totals shown as arrears.
        // Opening balances remain represented in the tenant statement balance.
        $summaryTotal = round(array_sum(array_map(
            $adjustedStatementBalance,
            $summaryTenantIds,
        )), 2);
        $summaryOverdue = $summaryBuckets['0_30'] + $summaryBuckets['31_60'] + $summaryBuckets['61_90'] + $summaryBuckets['over_90'];
        $summaryInvoiceCount = (int) ($summaryRow->invoice_count ?? 0);
        $summaryTenantCount = (int) ($summaryRow->tenant_count ?? 0);
        $summaryCollectedOnOpen = (float) ($summaryRow->total_collected ?? 0);
        $avgPerTenant = $summaryTenantCount > 0 ? $summaryTotal / $summaryTenantCount : 0.0;

        $statsPrimary = [
            [
                'label' => 'Total tenant arrears',
                'value' => PropertyMoney::kes($summaryTotal),
                'emphasis' => true,
            ],
            [
                'label' => 'Total overdue',
                'value' => PropertyMoney::kes($summaryOverdue),
                'emphasis' => true,
            ],
            [
                'label' => 'Partially paid (open)',
                'value' => PropertyMoney::kes($summaryCollectedOnOpen),
            ],
            [
                'label' => 'Tenants with arrears',
                'value' => (string) $summaryTenantCount,
            ],
            [
                'label' => 'Tenants overdue',
                'value' => (string) $overdueTenantCount,
            ],
            [
                'label' => 'Unpaid invoices',
                'value' => (string) $summaryInvoiceCount,
            ],
            [
                'label' => 'Avg per tenant',
                'value' => PropertyMoney::kes($avgPerTenant),
            ],
        ];

        $statsAging = [
            [
                'label' => '0–30 days overdue',
                'value' => PropertyMoney::kes($summaryBuckets['0_30']),
            ],
            [
                'label' => '31–60 days',
                'value' => PropertyMoney::kes($summaryBuckets['31_60']),
            ],
            [
                'label' => '61–90 days',
                'value' => PropertyMoney::kes($summaryBuckets['61_90']),
            ],
            [
                'label' => '90+ days',
                'value' => PropertyMoney::kes($summaryBuckets['over_90']),
            ],
        ];

        $statsTable = [
            [
                'label' => 'Rows in table',
                'value' => (string) $total,
            ],
        ];

        $rows = $sliced->map(function (array $r) {
            $invoiceIdsCsv = implode(',', $r['invoice_ids']);
            $tenantLabel = e($r['tenant_name']);
            $selector = new HtmlString(
                '<label class="inline-flex items-center" data-row-ignore-click><input type="checkbox" class="property-bulk-row-checkbox arrears-invoice-pick h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" value="'.e($invoiceIdsCsv).'" data-invoice-count="'.(int) $r['invoice_count'].'" aria-label="Select tenant '.$tenantLabel.'" /><span class="sr-only">Select</span></label>'
            );
            $unitsList = $r['units'];
            $unitText = $unitsList->take(2)->implode(', ');
            if ($unitsList->count() > 2) {
                $unitText .= ' +'.($unitsList->count() - 2).' more';
            }
            if ($unitText === '') {
                $unitText = '—';
            }
            $invoiceCell = (int) $r['invoice_count'] === 1 ? '1 invoice' : $r['invoice_count'].' invoices';
            $typesText = $r['types'] === [] ? '—' : implode(', ', $r['types']);
            $phoneCell = $this->buildPhoneCell($r['tenant_phone']);
            $oldestDue = $r['oldest_due']?->format('Y-m-d') ?? '—';
            $lastContact = $r['last_contact']?->format('Y-m-d') ?? '—';

            $detailUrl = route('property.revenue.arrears.tenant', ['tenant' => $r['tenant_id']], false);
            $tenantCell = new HtmlString(
                '<a href="'.e($detailUrl).'" class="font-medium text-slate-800 hover:text-indigo-700">'.$tenantLabel.'</a>'
            );
            $actions = new HtmlString(view('property.agent.partials.arrears_row_actions', [
                'tenantId' => (int) $r['tenant_id'],
                'invoiceIds' => $r['invoice_ids'] ?? [],
                'primaryInvoiceId' => (int) (($r['invoice_ids'][0] ?? 0)),
            ])->render());

            return [
                $selector,
                $tenantCell,
                $phoneCell,
                $unitText,
                $invoiceCell,
                $typesText,
                $oldestDue,
                (string) ($r['aging_label'] ?? $r['days_late']),
                WorkspaceRowAlert::followUpAmount((float) $r['balance'], PropertyMoney::kes((float) $r['balance'])),
                $lastContact,
                $r['workflow'],
                $actions,
            ];
        })->all();

        $grandTotalBalance = (float) $aggregated->sum(fn (array $r) => (float) $r['balance']);
        $grandTotalInvoices = (int) $aggregated->sum(fn (array $r) => (int) $r['invoice_count']);
        $invoiceTotalLabel = $grandTotalInvoices === 1 ? '1 invoice' : $grandTotalInvoices.' invoices';
        $tenantTotalLabel = $total === 1 ? '1 tenant' : $total.' tenants';
        $tableFooterRow = [
            '',
            new HtmlString('<span class="font-semibold text-slate-900 dark:text-white">Totals</span>'),
            '',
            '',
            new HtmlString(
                '<span>'.$invoiceTotalLabel.'</span>'.
                '<span class="block text-xs font-normal text-slate-500 dark:text-slate-400">'.$tenantTotalLabel.'</span>'
            ),
            '',
            '',
            '',
            new HtmlString('<span class="font-semibold text-rose-700 dark:text-rose-400">'.PropertyMoney::kes($grandTotalBalance).'</span>'),
            '',
            '',
            '',
        ];

        $reminderTargets = (clone $tableQuery)
            ->with('tenant:id,name')
            ->orderBy('due_date')
            ->limit(500)
            ->get(['id', 'invoice_no', 'pm_tenant_id', 'due_date'])
            ->filter(fn (PmInvoice $i) => (int) ($i->pm_tenant_id ?? 0) > 0)
            ->map(fn (PmInvoice $i) => [
                'id' => (int) $i->id,
                'label' => (string) ($i->invoice_no.' · '.($i->tenant->name ?? 'Tenant').' · '.$i->due_date?->format('Y-m-d')),
            ])
            ->values()
            ->all();

        $cascade = app(PropertyFilterCascadeCatalog::class);
        $propertyId = (int) $filters['property_id'];
        $unitId = (int) $filters['unit_id'];
        $tenantId = (int) $filters['tenant_id'];

        return property_view('property.agent.revenue.arrears', [
            'stats' => $statsPrimary,
            'statsPrimary' => $statsPrimary,
            'statsAging' => $statsAging,
            'statsTable' => $statsTable,
            'dueRangeLabel' => $dueRangeLabel,
            'columns' => ['Pick', 'Tenant', 'Phone', 'Unit(s)', 'Invoices', 'Arrears types', 'Oldest due', 'Aging', 'Balance', 'Last contact', 'Workflow', 'Actions'],
            'tableRows' => $rows,
            'tableFooterRow' => $tableFooterRow,
            'paginator' => $paginator,
            'perPage' => $perPage,
            'reminderTargets' => $reminderTargets,
            'followUps' => $followUps,
            'filters' => [
                ...$filters,
                'sort' => $sortBy,
                'dir' => $sortDir,
                'per_page' => (string) $perPage,
            ],
            'properties' => $cascade->properties(),
            'units' => $cascade->unitsForProperty($propertyId),
            'tenantsForFilter' => $cascade->invoiceTenantsForFilter($tenantId, $propertyId, $unitId),
        ]);
    }

    /**
     * Per-tenant arrears detail. Lists every unpaid invoice for the
     * tenant with the same per-invoice "pick + send reminders" flow as
     * the legacy arrears index.
     */
    public function arrearsTenant(Request $request, PmTenant $tenant): View|StreamedResponse
    {
        $sortBy = strtolower(trim((string) $request->query('sort', 'due_date')));
        $sortDir = strtolower(trim((string) $request->query('dir', 'asc')));
        if (! in_array($sortBy, ['due_date', 'balance', 'invoice_no', 'updated_at', 'id'], true)) {
            $sortBy = 'due_date';
        }
        if (! in_array($sortDir, ['asc', 'desc'], true)) {
            $sortDir = 'asc';
        }

        $orderColumn = $sortBy === 'balance' ? 'amount' : $sortBy;

        $invoices = $this->buildArrearsInvoices([])
            ->with(['unit.property'])
            ->where('pm_tenant_id', $tenant->id)
            ->reorder()
            ->orderBy($orderColumn, $sortDir)
            ->orderBy('id')
            ->get();

        $today = now()->startOfDay();
        $balanceSnapshot = app(FinanceBalanceSnapshotService::class);
        $totalBalance = 0.0;
        $totalAmount = 0.0;
        $totalPaid = 0.0;
        $accountBalance = app(TenantStatementLedgerService::class)->closingBalance($tenant);

        $rows = $invoices->map(function (PmInvoice $i) use ($today, &$totalBalance, &$totalAmount, &$totalPaid, $balanceSnapshot) {
            $bal = $balanceSnapshot->invoiceBalance($i);
            $totalBalance += $bal;
            $totalAmount += (float) $i->amount;
            $totalPaid += (float) $i->amount_paid;
            $daysOverdue = $this->arrearsDaysOverdue($i->due_date, $today);
            $agingLabel = $this->arrearsAgingLabel($i->due_date, $today);
            $workflow = $this->arrearsWorkflowForDaysOverdue($daysOverdue);
            $type = strtoupper((string) ($i->invoice_type ?: 'rent'));
            $typeLabel = $type;
            if (is_string($i->description) && trim($i->description) !== '') {
                $typeLabel .= ' - '.trim($i->description);
            }
            $selector = new HtmlString(
                '<label class="inline-flex items-center" data-row-ignore-click><input type="checkbox" class="property-bulk-row-checkbox arrears-invoice-pick h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" value="'.(int) $i->id.'" aria-label="Select invoice '.e((string) $i->invoice_no).'" /><span class="sr-only">Select</span></label>'
            );
            $invoiceLink = new HtmlString(
                '<a href="'.e(route('property.revenue.invoices.show', ['invoice' => $i->id], false)).'" class="text-indigo-600 hover:text-indigo-700 font-medium">'.e((string) ($i->invoice_no ?? '—')).'</a>'
            );
            $actions = new HtmlString(view('property.agent.partials.arrears_invoice_row_actions', [
                'invoice' => $i,
            ])->render());

            return [
                $selector,
                $invoiceLink,
                trim(((string) ($i->unit?->property?->name ?? 'Unknown property')).' / '.((string) ($i->unit?->label ?? 'Unknown unit')), ' /'),
                $typeLabel,
                $i->issue_date?->format('Y-m-d') ?? '—',
                $i->due_date?->format('Y-m-d') ?? '—',
                $agingLabel,
                PropertyMoney::kes((float) $i->amount),
                PropertyMoney::kes((float) $i->amount_paid),
                WorkspaceRowAlert::followUpAmount($bal, PropertyMoney::kes($bal)),
                $i->updated_at?->format('Y-m-d') ?? '—',
                $workflow,
                $actions,
            ];
        })->all();

        $accountGap = round($accountBalance - $totalBalance, 2);
        if (abs($accountGap) > 0.009) {
            $rows[] = [
                '',
                '—',
                '—',
                'Account balance not on these invoices',
                '—',
                '—',
                '—',
                '—',
                '—',
                WorkspaceRowAlert::followUpAmount($accountGap, PropertyMoney::kes($accountGap)),
                '—',
                '—',
                '',
            ];
            $totalBalance = $accountBalance;
        }

        $export = strtolower((string) $request->query('export', ''));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            $exportInvoices = $invoices;

            return TabularExport::stream(
                'arrears-tenant-'.($tenant->name ? \Illuminate\Support\Str::slug($tenant->name) : (string) $tenant->id).'-'.now()->format('Ymd_His'),
                ['Invoice', 'Unit', 'Type', 'Issued', 'Due', 'Aging', 'Amount', 'Paid', 'Balance', 'Last update', 'Workflow'],
                function () use ($exportInvoices, $today, $balanceSnapshot) {
                    foreach ($exportInvoices as $i) {
                        $bal = $balanceSnapshot->invoiceBalance($i);
                        $daysOverdue = $this->arrearsDaysOverdue($i->due_date, $today);
                        $workflow = $this->arrearsWorkflowForDaysOverdue($daysOverdue);
                        yield [
                            (string) ($i->invoice_no ?? ''),
                            (string) (($i->unit?->property?->name ?? '').'/'.($i->unit?->label ?? '')),
                            strtoupper((string) ($i->invoice_type ?: 'rent')),
                            $i->issue_date?->format('Y-m-d') ?? '',
                            $i->due_date?->format('Y-m-d') ?? '',
                            $this->arrearsAgingLabel($i->due_date, $today),
                            number_format((float) $i->amount, 2, '.', ''),
                            number_format((float) $i->amount_paid, 2, '.', ''),
                            number_format($bal, 2, '.', ''),
                            $i->updated_at?->format('Y-m-d') ?? '',
                            $workflow,
                        ];
                    }
                },
                $export
            );
        }

        $oldestDue = $invoices->pluck('due_date')->filter()->min();
        $maxDaysOverdue = (int) $invoices->max(fn (PmInvoice $i) => $this->arrearsDaysOverdue($i->due_date, $today));
        $maxDays = $maxDaysOverdue > 0
            ? $maxDaysOverdue
            : ($oldestDue ? (int) $today->diffInDays($oldestDue->copy()->startOfDay(), true) : 0);
        $workflow = $this->arrearsWorkflowForDaysOverdue($maxDaysOverdue);
        $lastContactAt = PmTenantCollectionContact::query()
            ->where('pm_tenant_id', $tenant->id)
            ->max('contacted_at');

        $tableFooterRow = [
            '',
            new HtmlString('<span class="font-semibold text-slate-900 dark:text-white">Totals</span>'),
            '',
            '',
            '',
            '',
            '',
            PropertyMoney::kes($totalAmount),
            PropertyMoney::kes($totalPaid),
            new HtmlString('<span class="font-semibold text-rose-700 dark:text-rose-400">'.PropertyMoney::kes($totalBalance).'</span>'),
            '',
            '',
            '',
        ];

        $reminderTargets = $invoices
                ->map(fn (PmInvoice $i) => [
                    'id' => (int) $i->id,
                'label' => (string) ($i->invoice_no.' · '.$i->due_date?->format('Y-m-d')),
                ])
                ->values()
            ->all();

        return property_view('property.agent.revenue.arrears_tenant', [
            'tenant' => $tenant,
            'tableRows' => $rows,
            'tableFooterRow' => $tableFooterRow,
            'columns' => ['Pick', 'Invoice', 'Unit', 'Arrears type', 'Issued', 'Due', 'Aging', 'Amount', 'Paid', 'Balance', 'Last update', 'Workflow', 'Actions'],
            'reminderTargets' => $reminderTargets,
            'summary' => [
                'invoice_count' => $invoices->count(),
                'total_balance' => $accountBalance,
                'oldest_due' => $oldestDue?->format('Y-m-d') ?? '—',
                'days_late' => $maxDays,
                'aging_label' => $maxDaysOverdue > 0
                    ? (string) $maxDaysOverdue
                    : $this->arrearsAgingLabel($oldestDue, $today),
                'workflow' => $workflow,
                'last_contact' => $lastContactAt ? Carbon::parse((string) $lastContactAt)->format('Y-m-d') : '—',
            ],
            'filters' => [
                'sort' => $sortBy,
                'dir' => $sortDir,
            ],
        ]);
    }

    /**
     * Build the base PmInvoice query that drives both the arrears index
     * and the per-tenant detail view. Centralised so filtering rules stay
     * in lockstep.
     *
     * @param  array<string, string>  $filters
     */
    private function buildArrearsInvoices(array $filters): \Illuminate\Database\Eloquent\Builder
    {
        $today = now()->toDateString();

        $query = PmInvoice::query()
            ->with(['tenant', 'unit.property'])
            ->withOutstandingBalance()
            // Arrears means an unpaid balance whose due date has passed.
            // Invoices due today or later remain open receivables.
            ->whereDate('due_date', '<', $today)
            ->where('balance_due', '>', 0)
            ->where(function (\Illuminate\Database\Eloquent\Builder $inner) {
                $inner->whereNull('invoice_kind')
                    ->orWhere('invoice_kind', PmInvoice::KIND_INVOICE);
            });

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $query->where(function ($inner) use ($q) {
                $inner->where('invoice_no', 'like', '%'.$q.'%')
                    ->orWhereHas('tenant', fn ($tq) => $tq
                        ->where('name', 'like', '%'.$q.'%')
                        ->orWhere('phone', 'like', '%'.$q.'%'))
                    ->orWhereHas('unit', fn ($uq) => $uq
                        ->where('label', 'like', '%'.$q.'%')
                        ->orWhereHas('property', fn ($pq) => $pq->where('name', 'like', '%'.$q.'%')));
            });
        }

        $aging = strtolower((string) ($filters['aging'] ?? ''));
        if ($aging === 'overdue') {
            $query->where('due_date', '<', $today);
        }

        if (! empty($filters['from'])) {
            $query->where('due_date', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->where('due_date', '<=', $filters['to']);
        }

        $workflow = strtolower((string) ($filters['workflow'] ?? ''));
        if (in_array($workflow, ['reminder', 'follow-up', 'escalated'], true)) {
            $todayDate = Carbon::parse($today);
            if ($workflow === 'escalated') {
                $query->where('due_date', '<=', $todayDate->copy()->subDays(30)->toDateString());
            } elseif ($workflow === 'follow-up') {
                $query->where('due_date', '<=', $todayDate->copy()->subDays(14)->toDateString())
                    ->where('due_date', '>', $todayDate->copy()->subDays(30)->toDateString());
            } else {
                // Reminder: upcoming unpaid OR overdue under 14 days.
                $query->where(function (\Illuminate\Database\Eloquent\Builder $inner) use ($today) {
                    $inner->where('due_date', '>=', $today)
                        ->orWhere(function (\Illuminate\Database\Eloquent\Builder $overdue) use ($today) {
                            $overdue->where('due_date', '<', $today)
                                ->where('due_date', '>', Carbon::parse($today)->subDays(14)->toDateString());
                        });
                });
            }
        }

        return app(PropertyFilterCascadeCatalog::class)->applyToInvoiceQuery($query, $filters)->orderBy('due_date')->orderBy('id');
    }

    /**
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $rows
     * @param  \Illuminate\Database\Eloquent\Builder<PmInvoice>  $tableQuery
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function hydrateArrearsTenantRows($rows, \Illuminate\Database\Eloquent\Builder $tableQuery)
    {
        if ($rows->isEmpty()) {
            return $rows;
        }

        $tenantIds = $rows->pluck('tenant_id')->filter()->values()->all();
        $pageInvoices = (clone $tableQuery)
            ->whereIn('pm_tenant_id', $tenantIds)
            ->with(['unit.property:id,name'])
            ->get(['id', 'pm_tenant_id', 'property_unit_id', 'invoice_type', 'description']);

        $grouped = $pageInvoices->groupBy('pm_tenant_id');

        return $rows->map(function (array $row) use ($grouped) {
            $group = $grouped->get($row['tenant_id'], collect());
            $row['invoice_ids'] = $group->pluck('id')->map(fn ($id) => (int) $id)->all();
            $row['units'] = $group
                ->map(fn (PmInvoice $invoice) => trim(((string) ($invoice->unit?->property?->name ?? '')).' / '.((string) ($invoice->unit?->label ?? '')), ' /'))
                ->filter(fn ($label) => $label !== '')
                ->unique()
                ->values();
            $row['types'] = $group
                ->map(function (PmInvoice $invoice): string {
                    $type = strtolower(trim((string) ($invoice->invoice_type ?? '')));
                    $description = strtolower(trim((string) ($invoice->description ?? '')));
                    if (str_contains($type, 'deposit') || str_contains($description, 'deposit')) {
                        return 'DEPOSIT';
                    }

                    return strtoupper(str_replace(['_', '-'], ' ', $type !== '' ? $type : 'rent'));
                })
                ->unique()
                ->values()
                ->all();

            return $row;
        })->values();
    }

    public function sendArrearsReminders(
        Request $request,
        BulkSmsService $sms,
        TenantCommunicationStageService $stageService,
        PropertyCommunicationTemplateService $templateService,
        PropertyAgentContactResolver $agentContacts,
    ): RedirectResponse {
        $data = $request->validate([
            'channel' => ['required', 'in:sms,email,both'],
            'template_key' => ['required', 'in:friendly,firm,final'],
            'target_mode' => ['nullable', 'in:all,single,selected'],
            'single_invoice_id' => ['nullable', 'integer', 'exists:pm_invoices,id'],
            'selected_invoice_ids' => ['nullable', 'array'],
            'selected_invoice_ids.*' => ['integer', 'exists:pm_invoices,id'],
            'selected_invoice_ids_raw' => ['nullable', 'string'],
        ]);

        $targetMode = (string) ($data['target_mode'] ?? 'all');
        $singleInvoiceId = (int) ($data['single_invoice_id'] ?? 0);
        $selectedFromArray = collect((array) ($data['selected_invoice_ids'] ?? []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0);
        $selectedFromRaw = collect(preg_split('/[\s,;]+/', (string) ($data['selected_invoice_ids_raw'] ?? '')) ?: [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->values();
        $selectedInvoiceIds = $selectedFromArray
            ->merge($selectedFromRaw)
            ->unique()
            ->values()
            ->all();

        $invoicesQuery = $this->buildArrearsInvoices([])
            ->with(['tenant:id,name,email,phone', 'unit:id,label,property_id', 'unit.property:id,name']);

        if ($targetMode === 'single') {
            if ($singleInvoiceId <= 0) {
                return back()->withErrors([
                    'single_invoice_id' => 'Choose an invoice for single reminder.',
                ])->withInput();
            }
            $invoicesQuery->where('id', $singleInvoiceId);
        } elseif ($targetMode === 'selected') {
            if ($selectedInvoiceIds === []) {
                return back()->withErrors([
                    'selected_invoice_ids' => 'Select one or more arrears rows first.',
                ])->withInput();
            }
            $invoicesQuery->whereIn('id', $selectedInvoiceIds);
        }

        $invoices = $invoicesQuery
            ->orderBy('due_date')
            ->orderBy('id')
            ->limit(500)
            ->get();

        $sentSms = 0;
        $sentEmail = 0;
        $failed = 0;
        $today = now()->toDateString();
        $failedReasons = [];
        $skippedReasons = [];

        $addFailedReason = static function (string $reason) use (&$failedReasons): void {
            $failedReasons[$reason] = (int) ($failedReasons[$reason] ?? 0) + 1;
        };
        $addSkippedReason = static function (string $reason) use (&$skippedReasons): void {
            $skippedReasons[$reason] = (int) ($skippedReasons[$reason] ?? 0) + 1;
        };

        foreach ($invoices as $inv) {
            $tenant = $inv->tenant;
            if (! $tenant) {
                $addSkippedReason('missing tenant');

                continue;
            }

            $inv = app(RentReminderEligibilityService::class)->syncInvoiceForReminder($inv);
            $balance = $inv->balanceFloat();
            if ($balance <= 0.009) {
                continue;
            }

            $dueDate = $inv->due_date?->toDateString();
            if (! $dueDate) {
                $addSkippedReason('missing due date');

                continue;
            }

            $daysOverdue = $this->arrearsDaysOverdue($inv->due_date, now()->startOfDay());
            $propertyUnit = trim((string) (($inv->unit?->property?->name ?? '—').'/'.($inv->unit?->label ?? '—')), '/');
            $stage = $stageService->resolveFromDueDate(
                $inv->due_date?->copy()->startOfDay() ?? now()->startOfDay(),
                now()->startOfDay()
            );
            if ($stage === null && $daysOverdue > 0) {
                $bucket = $stageService->bucketStageKeyForDaysOverdue($daysOverdue);
                $def = $stageService->stageDefinition($bucket) ?? [];
                $stage = [
                    'stage_key' => $bucket,
                    'internal_stage' => 'D+'.$daysOverdue,
                    'display_label' => (string) ($def['display_label'] ?? $bucket),
                    'sms_header' => (string) ($def['sms_header'] ?? 'RENT OVERDUE'),
                    'email_subject' => (string) ($def['email_subject'] ?? 'Rent overdue'),
                    'stage_message' => (string) ($def['stage_message'] ?? ''),
                    'days_overdue' => $daysOverdue,
                ];
            }
            if ($stage === null) {
                $addSkippedReason('no communication stage for due date');

                continue;
            }
            if ($data['template_key'] === 'final' && $daysOverdue >= 14) {
                $finalDef = $stageService->stageDefinition('FINAL_DEMAND') ?? [];
                $stage['stage_key'] = 'FINAL_DEMAND';
                $stage['display_label'] = (string) ($finalDef['display_label'] ?? $stage['display_label']);
                $stage['sms_header'] = (string) ($finalDef['sms_header'] ?? $stage['sms_header']);
                $stage['email_subject'] = (string) ($finalDef['email_subject'] ?? $stage['email_subject']);
                $stage['stage_message'] = (string) ($finalDef['stage_message'] ?? $stage['stage_message']);
            } elseif ($data['template_key'] === 'firm') {
                $stage['stage_message'] = trim((string) $stage['stage_message']).' Please treat this as urgent.';
            }

            $messageContext = app(RentReminderEligibilityService::class)->buildRentReminderContext($inv, $stage, $agentContacts);
            $staffSubject = $stageService->staffSubjectLine([
                'internal_stage' => $stage['internal_stage'],
                'display_label' => $stage['display_label'],
                'invoice_no' => $inv->invoice_no,
            ]);
            $emailPack = $templateService->buildRentReminderEmail($messageContext);
            $smsBody = $templateService->resolveRentReminderSms($messageContext);
            $tenantEmail = strtolower(trim((string) ($tenant->email ?? '')));
            $noticeCreated = false;
            $propertyId = (int) ($inv->unit?->property_id ?? 0);
            $communicationExemptions = app(PropertyCommunicationExemptionService::class);

            if (in_array($data['channel'], ['email', 'both'], true)) {
                if ($communicationExemptions->isExempt($propertyId, 'email', 'balance')) {
                    $addSkippedReason('email exempted for property');
                } elseif ($tenantEmail === '') {
                    $addSkippedReason('email missing');
                } elseif (! filter_var($tenantEmail, FILTER_VALIDATE_EMAIL)) {
                    $addSkippedReason('invalid email format');
                } else {
                    $alreadyEmailed = PmMessageLog::query()
                        ->where('channel', 'email')
                        ->where('subject', $staffSubject)
                        ->where('to_address', $tenantEmail)
                        ->whereDate('created_at', $today)
                        ->exists();

                    if (! $alreadyEmailed) {
                        try {
                            Mail::raw($emailPack['body'], function ($m) use ($tenantEmail, $emailPack) {
                                $m->to($tenantEmail)->subject((string) $emailPack['subject']);
                            });
                            PmMessageLog::query()->create([
                                'user_id' => $request->user()?->id,
                                'channel' => 'email',
                                'to_address' => $tenantEmail,
                                'subject' => $staffSubject,
                                'internal_stage' => $stage['internal_stage'],
                                'display_stage' => $stage['display_label'],
                                'template_category' => 'rent_reminder',
                                'body' => $emailPack['body'],
                                'delivery_status' => 'sent',
                                'sent_at' => now(),
                            ]);
                            $sentEmail++;
                            if (! $noticeCreated) {
                                $noticeCreated = $this->createArrearsNoticeIfMissing($inv, $emailPack['body'], $request->user()?->id, $stage);
                            }
                            PmInvoice::recordTenantChannelDelivery(
                                (int) $inv->id,
                                'email',
                                $request->user()?->id,
                                'Arrears reminder emailed to '.$tenantEmail
                            );
                        } catch (\Throwable $e) {
                            $failed++;
                            $addFailedReason('email send error');
                            PmMessageLog::query()->create([
                                'user_id' => $request->user()?->id,
                                'channel' => 'email',
                                'to_address' => $tenantEmail,
                                'subject' => $staffSubject,
                                'internal_stage' => $stage['internal_stage'],
                                'display_stage' => $stage['display_label'],
                                'template_category' => 'rent_reminder',
                                'body' => $emailPack['body'],
                                'delivery_status' => 'failed',
                                'delivery_error' => 'Email failed: '.$e->getMessage(),
                                'sent_at' => null,
                            ]);
                            Log::warning('arrears_reminder_email_failed', [
                                'invoice_id' => $inv->id,
                                'invoice_no' => $inv->invoice_no,
                                'tenant_id' => $tenant->id,
                                'tenant_email' => $tenantEmail,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    } else {
                        $addSkippedReason('email already sent today');
                    }
                }
            }

            if (in_array($data['channel'], ['sms', 'both'], true)) {
                if ($communicationExemptions->isExempt($propertyId, 'sms', 'balance')) {
                    $addSkippedReason('sms exempted for property');
                } elseif (empty($tenant->phone)) {
                    $addSkippedReason('phone missing');
                } else {
                    $phones = $sms->normalizeRecipientList((string) $tenant->phone);
                    if ($phones !== []) {
                        $smsTo = implode(',', $phones);
                        $alreadySms = PmMessageLog::query()
                            ->where('channel', 'sms')
                            ->where('subject', $staffSubject)
                            ->where('to_address', $smsTo)
                            ->whereDate('created_at', $today)
                            ->exists();

                        if (! $alreadySms) {
                            $result = $sms->sendNow($smsBody, $phones, $request->user()?->id, null, 'property');
                            if (($result['ok'] ?? false) === true) {
                                PmMessageLog::query()->create([
                                    'user_id' => $request->user()?->id,
                                    'channel' => 'sms',
                                    'to_address' => $smsTo,
                                    'subject' => $staffSubject,
                                    'internal_stage' => $stage['internal_stage'],
                                    'display_stage' => $stage['display_label'],
                                    'template_category' => 'rent_reminder',
                                    'body' => $smsBody,
                                    'delivery_status' => 'sent',
                                    'sent_at' => now(),
                                ]);
                                $sentSms++;
                                if (! $noticeCreated) {
                                    $noticeCreated = $this->createArrearsNoticeIfMissing($inv, $smsBody, $request->user()?->id, $stage);
                                }
                                PmInvoice::recordTenantChannelDelivery(
                                    (int) $inv->id,
                                    'sms',
                                    $request->user()?->id,
                                    'Arrears reminder SMS sent to '.$smsTo
                                );
                            } else {
                                $failed++;
                                $addFailedReason('sms provider error');
                            }
                        } else {
                            $addSkippedReason('sms already sent today');
                        }
                    } else {
                        $addSkippedReason('invalid phone format');
                    }
                }
            }
        }

        $failedSummary = collect($failedReasons)
            ->map(fn (int $count, string $reason) => "{$reason}={$count}")
            ->implode(', ');
        $skippedSummary = collect($skippedReasons)
            ->map(fn (int $count, string $reason) => "{$reason}={$count}")
            ->implode(', ');

        $message = "Arrears reminders sent. SMS: {$sentSms}, Email: {$sentEmail}, Failed: {$failed}.";
        if ($failedSummary !== '') {
            $message .= " Failed reasons: {$failedSummary}.";
        }
        if ($skippedSummary !== '') {
            $message .= " Skipped: {$skippedSummary}.";
        }

        return back()->with('success', $message);
    }

    public function previewArrearsReminder(Request $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate([
            'template_key' => ['required', 'in:friendly,firm,final'],
            'channel' => ['required', 'in:sms,email,both'],
        ]);

        $stages = app(TenantCommunicationStageService::class);
        $templates = app(PropertyCommunicationTemplateService::class);
        $stageKey = $data['template_key'] === 'final' ? 'FINAL_DEMAND' : 'D+14';
        $stage = $stages->stageDefinition($stageKey) ?? [];
        $stage['stage_key'] = $stageKey;
        $stage['internal_stage'] = 'D+14';
        $stage['days_overdue'] = 14;
        $stage['stage_message'] = $stages->stageMessageTemplate($stageKey);
        if ($data['template_key'] === 'firm') {
            $stage['stage_message'] = trim((string) $stage['stage_message']).' Please treat this as urgent.';
        }

        $context = $templates->previewSampleContext('D+14');
        $context['stage'] = $stage;
        $context['status_message'] = $stages->renderMessageText((string) ($stage['stage_message'] ?? ''), [
            'tenant_name' => (string) $context['tenant_name'],
            'unit_name' => (string) $context['unit_name'],
            'due_date' => (string) $context['due_date'],
            'balance' => (string) $context['balance'],
            'invoice_no' => (string) $context['invoice_no'],
            'invoice_number' => (string) $context['invoice_no'],
        ]);
        $context['account_balance'] = $context['balance'];
        $context['invoice_balance'] = $context['balance'];
        $context['payment_prompt'] = '';

        $messages = [];
        if (in_array($data['channel'], ['sms', 'both'], true)) {
            $messages['sms'] = $templates->resolveRentReminderSms($context);
        }
        if (in_array($data['channel'], ['email', 'both'], true)) {
            $email = $templates->buildRentReminderEmail($context);
            $messages['email'] = ['subject' => $email['subject'], 'body' => $email['body']];
        }

        return response()->json([
            'sample' => true,
            'sample_note' => 'Sample preview using a tenant 14 days overdue. Names, balances, dates and wording can vary for each account.',
            'messages' => $messages,
        ]);
    }

    private function createArrearsNoticeIfMissing(PmInvoice $invoice, string $message, ?int $userId, ?array $stage = null): bool
    {
        $invoiceNo = (string) ($invoice->invoice_no ?? '');
        if ($invoiceNo === '') {
            return false;
        }
        $today = now()->toDateString();
        $needle = 'Invoice: '.$invoiceNo;
        $exists = PmTenantNotice::query()
            ->where('pm_tenant_id', (int) $invoice->pm_tenant_id)
            ->where('property_unit_id', (int) $invoice->property_unit_id)
            ->where('notice_type', 'arrears_reminder')
            ->whereDate('due_on', $today)
            ->where('notes', 'like', '%'.$needle.'%')
            ->exists();
        if ($exists) {
            return false;
        }

        $stageLines = '';
        if (is_array($stage)) {
            $stageLines = 'Internal stage: '.($stage['internal_stage'] ?? '—')."\n".
                'Display label: '.($stage['display_label'] ?? '—')."\n";
        }

        PmTenantNotice::query()->create([
            'pm_tenant_id' => (int) $invoice->pm_tenant_id,
            'property_unit_id' => (int) $invoice->property_unit_id,
            'notice_type' => 'arrears_reminder',
            'status' => 'sent',
            'due_on' => $today,
            'notes' => "Auto arrears reminder\n{$stageLines}Invoice: {$invoiceNo}\n\n{$message}",
            'created_by_user_id' => $userId,
        ]);

        return true;
    }

    public function sendArrearsTestEmail(Request $request): RedirectResponse
    {
        $user = $request->user();
        $to = trim((string) ($user?->email ?? ''));
        if ($to === '' || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return back()->withErrors([
                'arrears_test_email' => 'Your account email is missing or invalid. Update your profile email and retry.',
            ]);
        }

        $subject = '[ARREARS TEST] Mail diagnostics';
        $body = "This is a test email from arrears reminders.\n".
            'Sent at: '.now()->format('Y-m-d H:i:s')."\n".
            'User ID: '.(string) ($user?->id ?? 'n/a')."\n";

        try {
            Mail::raw($body, function ($m) use ($to, $subject) {
                $m->to($to)->subject($subject);
            });

            PmMessageLog::query()->create([
                'user_id' => $user?->id,
                'channel' => 'email',
                'to_address' => $to,
                'subject' => $subject,
                'body' => $body,
                'delivery_status' => 'sent',
                'sent_at' => now(),
            ]);

            return back()->with('success', 'Test email sent to '.$to.'.');
        } catch (\Throwable $e) {
            Log::warning('arrears_test_email_failed', [
                'user_id' => $user?->id,
                'to' => $to,
                'error' => $e->getMessage(),
            ]);

            return back()->withErrors([
                'arrears_test_email' => 'Test email failed: '.$e->getMessage(),
            ]);
        }
    }

    public function penalties(Request $request): View|StreamedResponse
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => strtolower(trim((string) $request->query('status', ''))),
            'scope' => trim((string) $request->query('scope', '')),
            'sort' => strtolower(trim((string) $request->query('sort', 'name'))),
            'dir' => strtolower(trim((string) $request->query('dir', 'asc'))),
        ];
        $perPage = \App\Support\ListPageSize::resolve($request->query('per_page'), 30);

        $query = PmPenaltyRule::query()->with(['property:id,name', 'unit.property:id,name']);
        if ($filters['q'] !== '') {
            $q = $filters['q'];
            $query->where(function ($inner) use ($q) {
                $inner->where('name', 'like', '%'.$q.'%')
                    ->orWhere('scope', 'like', '%'.$q.'%')
                    ->orWhere('trigger_event', 'like', '%'.$q.'%')
                    ->orWhere('formula', 'like', '%'.$q.'%');
            });
        }
        if ($filters['status'] !== '' && in_array($filters['status'], ['active', 'off'], true)) {
            $query->where('is_active', $filters['status'] === 'active');
        }
        if ($filters['scope'] !== '') {
            $query->where('scope', $filters['scope']);
        }
        $sortMap = ['name' => 'name', 'scope' => 'scope', 'trigger_event' => 'trigger_event', 'effective_from' => 'effective_from', 'id' => 'id'];
        $sortBy = $sortMap[$filters['sort']] ?? 'name';
        $dir = in_array($filters['dir'], ['asc', 'desc'], true) ? $filters['dir'] : 'asc';
        $query->orderBy($sortBy, $dir)->orderByDesc('id');

        $export = strtolower((string) $request->query('export', ''));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            $exportRows = (clone $query)->limit(5000)->get();

            return TabularExport::stream(
                'penalty-rules-'.now()->format('Ymd_His'),
                ['Rule name', 'Applies to', 'How it is calculated', 'When it is charged', 'Wait after due date', 'Maximum charge', 'Starts', 'Status'],
                function () use ($exportRows) {
                    foreach ($exportRows as $r) {
                        yield [
                            (string) $r->name,
                            $r->unit_id ? (($r->unit?->property?->name ?? 'Property').' / '.($r->unit?->label ?? 'Unit')) : ($r->property_id ? ($r->property?->name ?? 'Property') : 'All properties'),
                            PmPenaltyRule::formulaLabel((string) $r->formula),
                            PmPenaltyRule::compoundingLabel((string) $r->compounding_mode),
                            (string) ((int) $r->grace_days).' day(s)',
                            $r->cap !== null ? PropertyMoney::kes((float) $r->cap) : '—',
                            $r->effective_from?->format('Y-m-d') ?? '—',
                            $r->is_active ? 'On' : 'Off',
                        ];
                    }
                },
                $export
            );
        }

        $rules = (clone $query)->paginate($perPage)->withQueryString();
        $active = $rules->getCollection()->where('is_active', true);
        $penaltyApplications = PmInvoicePenaltyApplication::query()
            ->with(['invoice:id,invoice_no,invoice_type,pm_tenant_id'])
            ->whereHas('invoice', fn (Builder $q) => $q->where('invoice_type', PmInvoice::TYPE_RENT))
            ->latest('applied_at')->limit(25)->get();
        $monthApplied = PmInvoicePenaltyApplication::query()->whereHas('invoice', fn (Builder $q) => $q->where('invoice_type', PmInvoice::TYPE_RENT))
            ->whereNull('reversed_at')->whereMonth('applied_at', now()->month)->whereYear('applied_at', now()->year)->sum('amount');
        $monthWaived = PmInvoicePenaltyApplication::query()->whereHas('invoice', fn (Builder $q) => $q->where('invoice_type', PmInvoice::TYPE_RENT))
            ->whereNotNull('reversed_at')->whereMonth('reversed_at', now()->month)->whereYear('reversed_at', now()->year)->sum('amount');

        $rows = $rules->getCollection()->map(function (PmPenaltyRule $r) {
            $how = PmPenaltyRule::formulaLabel((string) $r->formula);
            if ($r->percent !== null && (float) $r->percent > 0) {
                $how .= ' · '.(string) $r->percent.'%';
            }
            if ($r->amount !== null && (float) $r->amount > 0) {
                $how .= ' · '.PropertyMoney::kes((float) $r->amount);
            }

            $maximum = $r->cap !== null ? PropertyMoney::kes((float) $r->cap) : 'No limit';
            if ($r->cumulative_cap !== null && (float) $r->cumulative_cap > 0) {
                $maximum .= ' (total '.PropertyMoney::kes((float) $r->cumulative_cap).')';
            }

            return [
                $r->name,
                $r->unit_id ? (($r->unit?->property?->name ?? 'Property').' / '.($r->unit?->label ?? 'Unit')) : ($r->property_id ? ($r->property?->name ?? 'Property') : 'All properties'),
                $how,
                PmPenaltyRule::compoundingLabel((string) $r->compounding_mode).' · wait '.(int) $r->grace_days.' day(s)',
                $maximum,
                $r->effective_from?->format('Y-m-d') ?? 'Immediately',
                $r->is_active ? 'On' : 'Off',
            ];
        })->all();

        return property_view('property.agent.revenue.penalties', [
            'stats' => [
                ['label' => 'Rules', 'value' => (string) $rules->total(), 'hint' => 'Filtered total'],
                ['label' => 'Active', 'value' => (string) $active->count(), 'hint' => ''],
                ['label' => 'Charged this month', 'value' => PropertyMoney::kes((float) $monthApplied), 'hint' => 'Charges posted this month'],
                ['label' => 'Waived this month', 'value' => PropertyMoney::kes((float) $monthWaived), 'hint' => 'Reversals with audit reason'],
            ],
            'columns' => ['Rule name', 'Applies to', 'How it is calculated', 'When it is charged', 'Maximum charge', 'Starts', 'Status'],
            'tableRows' => $rows,
            'penaltyRules' => $rules->getCollection(),
            'penaltyApplications' => $penaltyApplications,
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
            'penaltyUnits' => PropertyUnit::query()->with('property:id,name')->orderBy('property_id')->orderBy('label')->get(['id', 'property_id', 'label']),
            'paginator' => $rules,
            'filters' => [
                ...$filters,
                'sort' => $sortBy,
                'dir' => $dir,
                'per_page' => (string) $perPage,
            ],
            'scopes' => PmPenaltyRule::query()->select('scope')->distinct()->orderBy('scope')->pluck('scope')->values(),
        ]);
    }

    public function storePenaltyRule(Request $request): RedirectResponse
    {
        $data = $this->validatedPenaltyRuleData($request);

        $rule = PmPenaltyRule::query()->create([
            ...$data,
            'is_active' => $request->boolean('is_active', true),
        ]);

        $warnings = app(PenaltyEngineService::class)->ruleOperatorWarnings($rule);
        $message = __('Penalty rule saved.');
        if ($warnings !== []) {
            $message .= ' Warning: '.implode(' ', $warnings);
        }

        return back()->with('success', $message);
    }

    public function updatePenaltyRule(Request $request, PmPenaltyRule $penalty_rule): RedirectResponse
    {
        $data = $this->validatedPenaltyRuleData($request);
        $penalty_rule->update([
            ...$data,
            'is_active' => $request->boolean('is_active', true),
        ]);

        $warnings = app(PenaltyEngineService::class)->ruleOperatorWarnings($penalty_rule->refresh());
        $message = __('Penalty rule updated.');
        if ($warnings !== []) {
            $message .= ' Warning: '.implode(' ', $warnings);
        }

        return back()->with('success', $message);
    }

    /** @return array<string, mixed> */
    private function validatedPenaltyRuleData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:128'],
            'scope' => ['required', 'in:global'],
            'property_id' => ['nullable', 'integer', 'exists:properties,id'],
            'unit_id' => ['nullable', 'integer', 'exists:property_units,id'],
            'trigger_event' => ['required', 'in:days_after_due'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:365'],
            'formula' => ['required', 'in:percent_of_rent,flat,percent_plus_flat'],
            'base_scope' => ['required_unless:formula,flat', 'nullable', 'in:rent_only,invoice_balance'],
            'compounding_mode' => ['required', 'in:simple,daily_compound,one_shot'],
            'amount' => ['nullable', 'required_if:formula,flat,percent_plus_flat', 'numeric', 'min:0'],
            'percent' => ['nullable', 'required_unless:formula,flat', 'numeric', 'min:0', 'max:100'],
            'cap' => ['nullable', 'numeric', 'min:0'],
            'minimum_balance' => ['nullable', 'numeric', 'min:0'],
            'cumulative_cap' => ['nullable', 'numeric', 'min:0'],
            'effective_from' => ['nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (! empty($data['unit_id'])) {
            $unit = PropertyUnit::query()->findOrFail($data['unit_id']);
            if (! empty($data['property_id']) && (int) $data['property_id'] !== (int) $unit->property_id) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'unit_id' => 'The selected unit does not belong to the selected property.',
                ]);
            }
            $data['property_id'] = (int) $unit->property_id;
        }

        return $data;
    }

    public function destroyPenaltyRule(PmPenaltyRule $penalty_rule): RedirectResponse
    {
        $penalty_rule->delete();

        return back()->with('success', __('Rule removed.'));
    }

    public function receipts(Request $request): View|StreamedResponse
    {
        if (Schema::hasTable('pm_ezen_receipt_register') && PmEzenReceiptRegister::query()->exists()) {
            return $this->ezenReceiptRegisterIndex($request);
        }

        return $this->paidInvoiceReceiptStubs($request);
    }

    public function ezenReceiptRegisterIndex(Request $request): View|StreamedResponse
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'property_id' => max(0, (int) $request->query('property_id', 0)),
            'unit_id' => max(0, (int) $request->query('unit_id', 0)),
            'tenant_id' => max(0, (int) $request->query('tenant_id', 0)),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
            'match' => strtolower(trim((string) $request->query('match', ''))),
            'sort' => strtolower(trim((string) $request->query('sort', 'banking_date'))),
            'dir' => strtolower(trim((string) $request->query('dir', 'desc'))),
        ];
        $perPage = \App\Support\ListPageSize::resolve($request->query('per_page'), 30);

        $query = PmEzenReceiptRegister::query()->with(['tenant', 'payment']);
        if ($filters['q'] !== '') {
            $q = $filters['q'];
            $query->where(function ($inner) use ($q): void {
                $inner->where('ezen_receipt_no', 'like', '%'.$q.'%')
                    ->orWhere('ref_no', 'like', '%'.$q.'%')
                    ->orWhere('register_tenant_name', 'like', '%'.$q.'%')
                    ->orWhere('tnt_account', 'like', '%'.$q.'%')
                    ->orWhere('phone', 'like', '%'.$q.'%')
                    ->orWhere('unit_label', 'like', '%'.$q.'%')
                    ->orWhere('property_code', 'like', '%'.$q.'%');
            });
        }
        if ($filters['tenant_id'] > 0) {
            $query->where('pm_tenant_id', $filters['tenant_id']);
        }
        if ($filters['from'] !== '') {
            $query->whereDate('banking_date', '>=', $filters['from']);
        }
        if ($filters['to'] !== '') {
            $query->whereDate('banking_date', '<=', $filters['to']);
        }
        if ($filters['property_id'] > 0) {
            $propertyCode = \App\Models\Property::query()->whereKey($filters['property_id'])->value('code');
            if (is_string($propertyCode) && trim($propertyCode) !== '') {
                $query->where('property_code', strtoupper(trim($propertyCode)));
            }
        }
        if ($filters['unit_id'] > 0) {
            $unitLabel = \App\Models\PropertyUnit::query()->whereKey($filters['unit_id'])->value('label');
            if (is_string($unitLabel) && trim($unitLabel) !== '') {
                $query->where('unit_label', trim($unitLabel));
            }
        }

        match ($filters['match']) {
            'linked' => $query->whereNotNull('pm_payment_id'),
            'unmatched' => $query->whereNull('pm_payment_id'),
            'tenant_missing' => $query->where('link_status', PmEzenReceiptRegister::LINK_NO_TENANT),
            'in_system' => $query->whereNotNull('pm_tenant_id'),
            'tenant_unlinked' => $query->whereNotNull('pm_tenant_id')->whereNull('pm_payment_id'),
            default => null,
        };

        $sortMap = [
            'banking_date' => 'banking_date',
            'amount' => 'amount',
            'ezen_receipt_no' => 'ezen_receipt_no',
            'ref_no' => 'ref_no',
            'link_status' => 'link_status',
            'id' => 'id',
        ];
        $sortBy = $sortMap[$filters['sort']] ?? 'banking_date';
        $dir = in_array($filters['dir'], ['asc', 'desc'], true) ? $filters['dir'] : 'desc';

        // In-system / linked receipts first; tenant-not-imported rows sink to the bottom.
        $query->orderByRaw(
            'CASE pm_ezen_receipt_register.link_status
                WHEN ? THEN 0
                WHEN ? THEN 1
                WHEN ? THEN 2
                WHEN ? THEN 3
                ELSE 4
            END ASC',
            [
                PmEzenReceiptRegister::LINK_PAYMENT,
                PmEzenReceiptRegister::LINK_TENANT,
                PmEzenReceiptRegister::LINK_IMPORTED,
                PmEzenReceiptRegister::LINK_NO_TENANT,
            ]
        );

        if ($sortBy === 'link_status') {
            $query->orderBy('link_status', $dir);
        } else {
            $query->orderBy($sortBy, $dir);
        }
        $query->orderByDesc('id');

        $export = strtolower((string) $request->query('export', ''));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            $items = (clone $query)->limit(5000)->get();

            return TabularExport::stream(
                'ezen-receipt-register-'.now()->format('Ymd_His'),
                ['Receipt #', 'Ref. no', 'Property / unit', 'Tenant', 'Phone', 'Payment method', 'Amount', 'Banking date', 'Link status'],
                function () use ($items) {
                    foreach ($items as $receipt) {
                        yield [
                            $receipt->ezen_receipt_no,
                            (string) ($receipt->ref_no ?? ''),
                            trim(($receipt->property_code ?? '').' '.($receipt->unit_label ?? '')),
                            $receipt->displayTenantName(),
                            (string) ($receipt->phone ?? ''),
                            $receipt->displayPaymentMethod(),
                            number_format((float) $receipt->amount, 2, '.', ''),
                            $receipt->banking_date?->format('Y-m-d') ?? '',
                            $receipt->link_status,
                        ];
                    }
                },
                $export
            );
        }

        $receipts = (clone $query)->paginate($perPage)->withQueryString();
        $totalAmount = (clone $query)->sum('amount');
        $linkedCount = (clone $query)->whereNotNull('pm_payment_id')->count();
        $missingTenantCount = (clone $query)->where('link_status', PmEzenReceiptRegister::LINK_NO_TENANT)->count();
        $unmatchedPaymentCount = (clone $query)->whereNull('pm_payment_id')->count();

        $stats = [
            ['label' => 'Imported receipts', 'value' => (string) $receipts->total(), 'hint' => 'Legacy receipt register', 'emphasis' => true],
            ['label' => 'Total amount', 'value' => PropertyMoney::kes((float) $totalAmount), 'hint' => 'Filtered register total'],
            ['label' => 'Linked to payment', 'value' => (string) $linkedCount, 'hint' => 'Matched in Collections → Payments'],
            ['label' => 'Unmatched payment', 'value' => (string) $unmatchedPaymentCount, 'hint' => 'Receipt with no PAY- row yet — use Match filter'],
            ['label' => 'Tenant missing', 'value' => (string) $missingTenantCount, 'hint' => 'Receipt kept — link when tenant is added'],
        ];

        $rows = $receipts->getCollection()->map(function (PmEzenReceiptRegister $receipt) {
            $propertyUnit = trim(($receipt->property_code ?? '').' · '.($receipt->unit_label ?? ''), ' ·');
            $linkLabel = match ($receipt->link_status) {
                PmEzenReceiptRegister::LINK_PAYMENT => 'Linked',
                PmEzenReceiptRegister::LINK_TENANT => 'Tenant only',
                PmEzenReceiptRegister::LINK_NO_TENANT => 'Tenant missing',
                default => 'Imported',
            };
            $paymentLink = $receipt->pm_payment_id
                ? new HtmlString('<a href="'.route('property.revenue.payments', ['q' => 'PAY-'.$receipt->pm_payment_id], false).'" data-turbo-frame="property-main" class="text-indigo-600 hover:text-indigo-700 font-medium">PAY-'.$receipt->pm_payment_id.'</a>')
                : '—';

            $actions = new HtmlString(view('property.agent.partials.receipt_register_row_actions', [
                'receipt' => $receipt,
            ])->render());

            return [
                $receipt->ezen_receipt_no,
                $receipt->ref_no !== null && $receipt->ref_no !== '' ? $receipt->ref_no : '—',
                $propertyUnit !== '' ? $propertyUnit : '—',
                $receipt->displayTenantName() !== '' ? $receipt->displayTenantName() : ($receipt->tnt_account ?? '—'),
                $receipt->phone !== null && $receipt->phone !== '' ? $receipt->phone : '—',
                $receipt->displayPaymentMethod(),
                number_format((float) $receipt->amount, 2),
                $receipt->banking_date?->format('Y-m-d') ?? '—',
                $linkLabel,
                $paymentLink,
                $actions,
            ];
        })->all();

        $cascade = app(PropertyFilterCascadeCatalog::class);
        $propertyId = (int) $filters['property_id'];
        $unitId = (int) $filters['unit_id'];
        $tenantId = (int) $filters['tenant_id'];

        return property_view('property.agent.revenue.receipts', [
            'stats' => $stats,
            'columns' => ['Receipt #', 'Ref. no', 'Property / unit', 'Tenant', 'Phone', 'Payment method', 'Amount', 'Banking date', 'Link status', 'Payment', 'Actions'],
            'tableRows' => $rows,
            'paginator' => $receipts,
            'filters' => [
                ...$filters,
                'sort' => $sortBy,
                'dir' => $dir,
                'per_page' => (string) $perPage,
            ],
            'properties' => $cascade->properties(),
            'units' => $cascade->unitsForProperty($propertyId),
            'tenantsForFilter' => $cascade->paymentTenantsForFilter($tenantId, $propertyId, $unitId),
            'ezenReceiptRegister' => true,
        ]);
    }

    private function paidInvoiceReceiptStubs(Request $request): View|StreamedResponse
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'property_id' => max(0, (int) $request->query('property_id', 0)),
            'unit_id' => max(0, (int) $request->query('unit_id', 0)),
            'tenant_id' => max(0, (int) $request->query('tenant_id', 0)),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
            'sort' => strtolower(trim((string) $request->query('sort', 'updated_at'))),
            'dir' => strtolower(trim((string) $request->query('dir', 'desc'))),
        ];
        $perPage = \App\Support\ListPageSize::resolve($request->query('per_page'), 30);

        $query = PmInvoice::query()
            ->with(['tenant', 'unit.property'])
            ->where('status', PmInvoice::STATUS_PAID)
            ->whereNotNull('updated_at');
        $query = app(PropertyFilterCascadeCatalog::class)->applyToInvoiceQuery($query, $filters);
        if ($filters['q'] !== '') {
            $q = $filters['q'];
            $query->where(function ($inner) use ($q) {
                $inner->where('invoice_no', 'like', '%'.$q.'%')
                    ->orWhere('id', $q)
                    ->orWhereHas('tenant', fn ($tq) => $tq
                        ->where('name', 'like', '%'.$q.'%')
                        ->orWhere('phone', 'like', '%'.$q.'%'))
                    ->orWhereHas('unit', fn ($uq) => $uq
                        ->where('label', 'like', '%'.$q.'%')
                        ->orWhereHas('property', fn ($pq) => $pq->where('name', 'like', '%'.$q.'%')));
            });
        }
        if ($filters['from'] !== '') {
            $query->whereDate('updated_at', '>=', $filters['from']);
        }
        if ($filters['to'] !== '') {
            $query->whereDate('updated_at', '<=', $filters['to']);
        }
        $sortMap = ['updated_at' => 'updated_at', 'amount' => 'amount', 'invoice_no' => 'invoice_no', 'id' => 'id'];
        $sortBy = $sortMap[$filters['sort']] ?? 'updated_at';
        $dir = in_array($filters['dir'], ['asc', 'desc'], true) ? $filters['dir'] : 'desc';
        $query->orderBy($sortBy, $dir)->orderByDesc('id');

        $export = strtolower((string) $request->query('export', ''));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            $items = (clone $query)->limit(5000)->get();

            return TabularExport::stream(
                'receipts-'.now()->format('Ymd_His'),
                ['Receipt #', 'Invoice', 'Tenant', 'Amount', 'Tax', 'Submitted', 'eTIMS status'],
                function () use ($items) {
                    foreach ($items as $i) {
                        yield [
                            'RCP-'.$i->id,
                            (string) $i->invoice_no,
                            (string) ($i->tenant->name ?? ''),
                            PropertyMoney::kes((float) $i->amount),
                            'KES 0.00',
                            $i->updated_at?->format('Y-m-d') ?? '',
                            'Not connected — sandbox onboarding required',
                        ];
                    }
                },
                $export
            );
        }

        $invoices = (clone $query)->paginate($perPage)->withQueryString();

        $stats = [
            ['label' => 'Paid invoices', 'value' => (string) $invoices->total(), 'hint' => 'Filtered total'],
            ['label' => 'eTIMS linked', 'value' => '0', 'hint' => 'Not connected'],
            ['label' => 'Connection status', 'value' => 'Sandbox setup required', 'hint' => 'KRA credentials and certification are not configured'],
        ];

        $rows = $invoices->getCollection()->map(fn (PmInvoice $i) => [
            'RCP-'.$i->id,
            (string) ($i->invoice_no ?? '—'),
            (string) ($i->tenant?->name ?? '—'),
            PropertyMoney::kes((float) $i->amount),
            'KES 0.00',
            $i->updated_at?->format('Y-m-d') ?? '—',
            'Not connected — sandbox onboarding required',
            new HtmlString('<a href="'.route('property.revenue.invoices.show', ['invoice' => $i->id], false).'" data-turbo-frame="property-main" class="text-indigo-600 hover:text-indigo-700 font-medium">View</a>'),
        ])->all();

        $cascade = app(PropertyFilterCascadeCatalog::class);
        $propertyId = (int) $filters['property_id'];
        $unitId = (int) $filters['unit_id'];
        $tenantId = (int) $filters['tenant_id'];

        return property_view('property.agent.revenue.receipts', [
            'stats' => $stats,
            'columns' => ['Receipt #', 'Invoice', 'Tenant', 'Amount', 'Tax', 'Submitted', 'eTIMS status', 'Actions'],
            'tableRows' => $rows,
            'paginator' => $invoices,
            'filters' => [
                ...$filters,
                'sort' => $sortBy,
                'dir' => $dir,
                'per_page' => (string) $perPage,
            ],
            'properties' => $cascade->properties(),
            'units' => $cascade->unitsForProperty($propertyId),
            'tenantsForFilter' => $cascade->invoiceTenantsForFilter($tenantId, $propertyId, $unitId),
        ]);
    }

    /**
     * @param  array<int,mixed>  $rows
     */
    private function paginateRows(array $rows, int $perPage, Request $request): LengthAwarePaginator
    {
        $page = max(1, (int) $request->query('page', 1));
        $total = count($rows);
        $offset = ($page - 1) * $perPage;
        $items = array_slice($rows, $offset, $perPage);

        return (new LengthAwarePaginator(
            $items,
            $total,
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        ))->withQueryString();
    }

    /**
     * @param  array<string, string>  $filters
     */
    private function arrearsInvoiceMatchesDisplayFilters(PmInvoice $invoice, array $filters, \Carbon\Carbon $today): bool
    {
        $aging = strtolower(trim((string) ($filters['aging'] ?? '')));
        if ($aging === 'overdue') {
            if (! $invoice->due_date || ! $invoice->due_date->copy()->startOfDay()->lt($today)) {
                return false;
            }
        } elseif ($aging === 'not_due') {
            if (! $invoice->due_date || $invoice->due_date->copy()->startOfDay()->lt($today)) {
                return false;
            }
        }

        $workflow = strtolower(trim((string) ($filters['workflow'] ?? '')));
        if ($workflow === '') {
            return true;
        }

        $daysOverdue = $this->arrearsDaysOverdue($invoice->due_date, $today);

        return match ($workflow) {
            'escalated' => $daysOverdue >= 30,
            'follow-up' => $daysOverdue >= 14 && $daysOverdue < 30,
            'reminder' => $invoice->due_date && (
                $invoice->due_date->copy()->startOfDay()->gte($today)
                || ($daysOverdue >= 0 && $daysOverdue < 14)
            ),
            default => true,
        };
    }

    private function arrearsDaysOverdue(?\Carbon\CarbonInterface $dueDate, \Carbon\Carbon $today): int
    {
        if (! $dueDate) {
            return 0;
        }

        $due = \Carbon\Carbon::parse($dueDate)->startOfDay();
        if ($due->gte($today)) {
            return 0;
        }

        return (int) $due->diffInDays($today, true);
    }

    private function arrearsAgingLabel(?\Carbon\CarbonInterface $dueDate, \Carbon\Carbon $today): string
    {
        if (! $dueDate) {
            return '—';
        }

        $stage = app(TenantCommunicationStageService::class)->resolveFromDueDate(
            \Carbon\Carbon::parse($dueDate)->startOfDay(),
            $today->copy()->startOfDay()
        );

        return $stage['display_label'] ?? '—';
    }

    private function arrearsWorkflowForDaysOverdue(int $daysOverdue): string
    {
        return $daysOverdue >= 30 ? 'Escalated' : ($daysOverdue >= 14 ? 'Follow-up' : 'Reminder');
    }

    /**
     * @param  array{not_due: float, 0_30: float, 31_60: float, 61_90: float, over_90: float}  $buckets
     */
    /**
     * @return array{0: int, 1: string, 2: Carbon, 3: Carbon, 4: string}
     */
    private function resolveArrearsDueRange(Request $request): array
    {
        $allowed = [0, 1, 2, 3, 6, 12];
        $rangeMonths = (int) $request->query('range_months', 0);
        if (! in_array($rangeMonths, $allowed, true)) {
            $rangeMonths = 0;
        }

        $rangeEndYm = trim((string) $request->query('range_end', now()->format('Y-m')));
        if (preg_match('/^\d{4}\-\d{2}$/', $rangeEndYm) !== 1) {
            $rangeEndYm = now()->format('Y-m');
        }

        $rangeTo = Carbon::createFromFormat('Y-m', $rangeEndYm)->endOfMonth()->startOfDay();
        $rangeFrom = $rangeTo->copy()->subMonths(max(0, $rangeMonths - 1))->startOfMonth()->startOfDay();

        $dueRangeLabel = match ($rangeMonths) {
            0 => 'All due dates',
            1 => 'Due '.$rangeFrom->format('M Y'),
            default => 'Due '.$rangeFrom->format('M Y').' – '.$rangeTo->format('M Y').' ('.$rangeMonths.' mo)',
        };

        return [$rangeMonths, $rangeEndYm, $rangeFrom, $rangeTo, $dueRangeLabel];
    }

    /**
     * Account balance used on the tenant directory (statement closing), keyed by tenant id.
     *
     * @param  list<int>  $tenantIds
     * @return array<int, float>
     */
    private function statementClosingBalances(array $tenantIds): array
    {
        $tenantIds = array_values(array_unique(array_filter(array_map('intval', $tenantIds))));
        if ($tenantIds === []) {
            return [];
        }

        $ledger = app(TenantStatementLedgerService::class);
        $balances = [];
        // The statement builder needs every tenant's lease/unit history. Load
        // that graph for the whole arrears set once instead of lazy-loading it
        // while calculating each tenant's closing balance.
        foreach (PmTenant::query()->with(['leases.units'])->whereIn('id', $tenantIds)->get() as $tenant) {
            $balances[(int) $tenant->id] = $ledger->closingBalance($tenant);
        }

        return $balances;
    }

    private function addToArrearsBuckets(?\Carbon\CarbonInterface $dueDate, \Carbon\Carbon $today, float $balance, array &$buckets): void
    {
        if ($balance <= 0) {
            return;
        }

        if (! $dueDate || \Carbon\Carbon::parse($dueDate)->startOfDay()->gte($today)) {
            $buckets['not_due'] += $balance;

            return;
        }

        $days = $this->arrearsDaysOverdue($dueDate, $today);
        if ($days < 31) {
            $buckets['0_30'] += $balance;
        } elseif ($days < 61) {
            $buckets['31_60'] += $balance;
        } elseif ($days < 91) {
            $buckets['61_90'] += $balance;
        } else {
            $buckets['over_90'] += $balance;
        }
    }

    /**
     * Renders a phone column cell for the arrears table:
     *  - normalises Kenyan numbers to E.164 (+254...) for the tel: link
     *  - keeps the human-readable form on screen
     *  - falls back to a dash when no phone is on file
     */
    private function buildPhoneCell(string $rawPhone): HtmlString|string
    {
        $display = trim($rawPhone);
        if ($display === '') {
            return '—';
        }

        // Strip everything except digits and a leading +.
        $digits = preg_replace('/[^\d+]/', '', $display) ?? '';
        $tel = $digits;
        if ($tel !== '' && $tel[0] !== '+') {
            // Common KE formats: 07XXXXXXXX, 7XXXXXXXX, 254XXXXXXXXX.
            if (str_starts_with($tel, '254') && strlen($tel) >= 12) {
                $tel = '+'.$tel;
            } elseif (str_starts_with($tel, '0') && strlen($tel) === 10) {
                $tel = '+254'.substr($tel, 1);
            } elseif (strlen($tel) === 9) {
                $tel = '+254'.$tel;
            } else {
                $tel = '+'.$tel;
            }
        }

        // Without a usable number, just show the raw text.
        if ($tel === '+' || strlen($tel) < 8) {
            return e($display);
        }

        $icon = '<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 inline-block -mt-0.5 mr-1" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M2 3a1 1 0 0 1 1-1h2.153a1 1 0 0 1 .986.836l.74 4.435a1 1 0 0 1-.54 1.06l-1.548.773a11.037 11.037 0 0 0 6.105 6.105l.774-1.548a1 1 0 0 1 1.059-.54l4.435.74a1 1 0 0 1 .836.986V17a1 1 0 0 1-1 1h-2C7.82 18 2 12.18 2 5V3Z"/></svg>';

        return new HtmlString(
            '<a href="tel:'.e($tel).'" class="inline-flex whitespace-nowrap items-center text-emerald-700 hover:text-emerald-800 font-medium" title="Call '.e($display).'">'
            .$icon.e($display).'</a>'
        );
    }
}
