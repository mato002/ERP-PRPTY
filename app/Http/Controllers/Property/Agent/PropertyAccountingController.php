<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Jobs\SendPayrollPayslipEmailJob;
use App\Models\AccountingChartAccount;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Models\AccountingJournalBatch;
use App\Models\AccountingJournalLine;
use App\Models\AccountingPayrollLine;
use App\Models\AccountingPayrollPeriod;
use App\Models\AccountingPeriod;
use App\Models\Employee;
use App\Models\EmployeePayComponent;
use App\Models\StaffFinalSettlement;
use App\Models\PmInvoice;
use App\Models\PmPayment;
use App\Models\PmLandlordLedgerEntry;
use App\Models\PmLandlordCommissionInvoice;
use App\Models\PmLandlordPayout;
use App\Models\PmLandlordPayoutItem;
use App\Models\PmMaintenanceJob;
use App\Models\PmMessageDelivery;
use App\Models\PmAccountingEntry;
use App\Models\PmBankStatement;
use App\Models\PmBankStatementLine;
use App\Models\PmEzenBill;
use App\Models\PmEzenPaymentVoucher;
use App\Models\PmTenant;
use App\Models\PmTenantDeposit;
use App\Models\PmTenantDepositRefund;
use App\Models\LeaseDepositLine;
use App\Models\PmLeaseDepositDeduction;
use App\Models\UnassignedPayment;
use App\Models\PmPropertyTakeonBalance;
use App\Models\Property;
use App\Models\PropertyExpenseAllocationRule;
use App\Models\PropertyUnit;
use App\Models\User;
use App\Models\PropertyPortalSetting;
use App\Services\Property\AccountingPeriodService;
use App\Services\Property\FinanceBalanceSnapshotService;
use App\Services\Property\LandlordAdvanceService;
use App\Services\Property\LandlordPaymentFeesService;
use App\Services\Property\LandlordSettlementService;
use App\Services\Property\EzenPaymentVouchersImportService;
use App\Services\Property\PropertyB2cPayoutService;
use App\Services\Property\PropertyCommissionsService;
use App\Services\Integrations\MpesaDarajaService;
use App\Services\Property\FinancialReportingFormulaService;
use App\Services\Property\FinanceIntegrityService;
use App\Services\Property\PropertyAccountingPostingService;
use App\Services\Property\PropertyMoney;
use App\Services\Property\KenyaPayrollCalculator;
use App\Services\Property\PropertyPayrollHrInputs;
use App\Services\Property\MriScheduleService;
use App\Services\Property\PropertyTrustAccountingService;
use App\Services\Property\PropertyTakeonBalanceService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Support\TabularExport;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;

class PropertyAccountingController extends Controller
{
    public function index(): View
    {
        $monthTotals = PmAccountingEntry::query()
            ->whereYear('entry_date', now()->year)
            ->whereMonth('entry_date', now()->month)
            ->selectRaw('COALESCE(SUM(CASE WHEN category = ? AND entry_type = ? THEN amount ELSE 0 END), 0) as income_total', [PmAccountingEntry::CATEGORY_INCOME, PmAccountingEntry::TYPE_CREDIT])
            ->selectRaw('COALESCE(SUM(CASE WHEN category = ? AND entry_type = ? THEN amount ELSE 0 END), 0) as expense_total', [PmAccountingEntry::CATEGORY_EXPENSE, PmAccountingEntry::TYPE_DEBIT])
            ->first();
        $income = (float) ($monthTotals->income_total ?? 0);
        $expenses = (float) ($monthTotals->expense_total ?? 0);

        $cashBalance = (float) PmAccountingEntry::query()
            ->where(function ($q) {
                $q->where('account_name', 'like', '%cash%')
                    ->orWhere('account_name', 'like', '%bank%');
            })
            ->selectRaw("COALESCE(SUM(CASE WHEN entry_type = ? THEN amount ELSE 0 END),0) - COALESCE(SUM(CASE WHEN entry_type = ? THEN amount ELSE 0 END),0) as bal", [PmAccountingEntry::TYPE_DEBIT, PmAccountingEntry::TYPE_CREDIT])
            ->value('bal');

        $formulas = app(FinancialReportingFormulaService::class);
        $accountsReceivable = $formulas->outstandingGlobal();
        $landlordPayable = $formulas->landlordPayableGlobal();
        $trustBalances = app(PropertyTrustAccountingService::class)->balances((int) (AgentWorkspaceScope::currentAgentUserId() ?? 0), now());

        $accountsPayable = (float) PmAccountingEntry::query()
            ->where('account_name', 'like', '%payable%')
            ->selectRaw("COALESCE(SUM(CASE WHEN entry_type = ? THEN amount ELSE 0 END),0) - COALESCE(SUM(CASE WHEN entry_type = ? THEN amount ELSE 0 END),0) as bal", [PmAccountingEntry::TYPE_CREDIT, PmAccountingEntry::TYPE_DEBIT])
            ->value('bal');

        $trendStart = now()->startOfMonth()->subMonths(5);
        $trendRows = PmAccountingEntry::query()
            ->whereDate('entry_date', '>=', $trendStart->toDateString())
            ->selectRaw("DATE_FORMAT(entry_date, '%Y-%m') as ym")
            ->selectRaw("COALESCE(SUM(CASE WHEN category = ? AND entry_type = ? THEN amount ELSE 0 END),0) as income_total", [PmAccountingEntry::CATEGORY_INCOME, PmAccountingEntry::TYPE_CREDIT])
            ->selectRaw("COALESCE(SUM(CASE WHEN category = ? AND entry_type = ? THEN amount ELSE 0 END),0) as expense_total", [PmAccountingEntry::CATEGORY_EXPENSE, PmAccountingEntry::TYPE_DEBIT])
            ->groupBy('ym')
            ->orderBy('ym')
            ->get()
            ->keyBy('ym');
        $monthlyTrend = collect(range(0, 5))->map(function ($i) use ($trendStart, $trendRows) {
            $m = $trendStart->copy()->addMonths($i);
            $ym = $m->format('Y-m');
            $row = $trendRows->get($ym);
            return [
                'label' => $m->format('M'),
                'income' => (float) ($row->income_total ?? 0),
                'expense' => (float) ($row->expense_total ?? 0),
            ];
        })->all();

        $rentSnapshot = PmInvoice::query()
            ->where('invoice_type', PmInvoice::TYPE_RENT)
            ->whereYear('issue_date', now()->year)
            ->whereMonth('issue_date', now()->month)
            ->selectRaw('COALESCE(SUM(amount), 0) as billed_total')
            ->selectRaw('COALESCE(SUM(amount_paid), 0) as collected_total')
            ->first();
        $rentBilled = (float) ($rentSnapshot->billed_total ?? 0);
        $rentCollected = (float) ($rentSnapshot->collected_total ?? 0);

        $integritySummary = app(FinanceIntegrityService::class)->cachedSummaryForDashboard();

        $alerts = [
            'overdue_tenants' => PmInvoice::countPastDueTenants(),
            'unreconciled_bank' => Schema::hasTable('unassigned_payments') ? (int) UnassignedPayment::query()->count() : 0,
            'pending_payouts' => Schema::hasTable('pm_landlord_payouts') ? (int) PmLandlordPayout::query()->whereIn('status', ['draft', 'approved'])->count() : 0,
            'failed_messages' => Schema::hasTable('pm_message_deliveries') ? (int) PmMessageDelivery::query()->where('status', 'failed')->count() : 0,
            'negative_cash' => $cashBalance < 0 ? 1 : 0,
            'finance_drift_critical' => (int) ($integritySummary['critical'] ?? 0),
            'finance_drift_total' => (int) ($integritySummary['total_issues'] ?? 0),
            'finance_drift_stale' => (bool) ($integritySummary['stale'] ?? true),
            'finance_drift_last_scan' => ! empty($integritySummary['last_scan_at'])
                ? Carbon::parse((string) $integritySummary['last_scan_at'])->diffForHumans()
                : null,
        ];

        return property_view('property.agent.accounting.index', [
            'stats' => [
                ['label' => 'Cash Balance', 'value' => PropertyMoney::kes($cashBalance), 'hint' => 'Cash & bank'],
                ['label' => 'Tenant arrears', 'value' => PropertyMoney::kes($accountsReceivable), 'hint' => 'Billable open invoice balances'],
                ['label' => 'Landlord payable', 'value' => PropertyMoney::kes($landlordPayable), 'hint' => 'Net owed to landlords'],
                ['label' => 'Tenant deposits held', 'value' => PropertyMoney::kes((float) $trustBalances['tenant_deposit_liability']), 'hint' => 'Ring-fenced refundable liability'],
                ['label' => 'Trust cash available', 'value' => PropertyMoney::kes((float) $trustBalances['cash_available_after_deposits']), 'hint' => 'Cash and bank less held deposits'],
                ['label' => 'Agency earned revenue', 'value' => PropertyMoney::kes((float) $trustBalances['agency_earned_revenue']), 'hint' => 'Posted income this month'],
                ['label' => 'Accounts Payable', 'value' => PropertyMoney::kes($accountsPayable), 'hint' => 'Supplier and other payables'],
                ['label' => 'Revenue (This Month)', 'value' => PropertyMoney::kes($income), 'hint' => 'Income credits'],
                ['label' => 'Expenses (This Month)', 'value' => PropertyMoney::kes($expenses), 'hint' => 'Expense debits'],
                ['label' => 'Net Income', 'value' => PropertyMoney::kes($income - $expenses), 'hint' => 'Revenue - Expenses'],
            ],
            'monthlyTrend' => $monthlyTrend,
            'rentSnapshot' => ['billed' => $rentBilled, 'collected' => $rentCollected],
            'alerts' => $alerts,
        ]);
    }

    public function entries(Request $request): View
    {
        $user = $request->user();
        $agentUserId = AgentWorkspaceScope::ownerIdForNewRecord();
        $workspaceOwnerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [$agentUserId];
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
            'source' => trim((string) $request->query('source', '')),
            'status' => trim((string) $request->query('status', '')),
            'account_id' => (int) $request->integer('account_id'),
            'property_id' => (int) $request->integer('property_id'),
        ];
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();

        $monthBatches = AccountingJournalBatch::query()
            ->where(function ($q) use ($workspaceOwnerIds) {
                $q->whereNull('agent_user_id')->orWhereIn('agent_user_id', $workspaceOwnerIds);
            })
            ->whereBetween('date', [$monthStart, $monthEnd]);

        $monthBatchIds = (clone $monthBatches)->pluck('id');
        $monthLines = AccountingJournalLine::query()
            ->whereIn('batch_id', $monthBatchIds)
            ->selectRaw('COALESCE(SUM(debit),0) as debit_total, COALESCE(SUM(credit),0) as credit_total')
            ->first();

        $query = AccountingJournalBatch::query()
            ->with(['createdByUser:id,name'])
            ->where(function ($q) use ($workspaceOwnerIds) {
                $q->whereNull('agent_user_id')->orWhereIn('agent_user_id', $workspaceOwnerIds);
            });

        if ($filters['from'] !== '') {
            $query->whereDate('date', '>=', $filters['from']);
        }
        if ($filters['to'] !== '') {
            $query->whereDate('date', '<=', $filters['to']);
        }
        if ($filters['source'] !== '') {
            if ($filters['source'] === 'manual') {
                $query->where('source_type', 'manual');
            } elseif ($filters['source'] === 'system') {
                $query->where('source_type', '!=', 'manual');
            } else {
                $query->where('source_type', $filters['source']);
            }
        }
        if (in_array($filters['status'], ['posted', 'reversed'], true)) {
            $query->where('status', $filters['status']);
        }
        if ($filters['q'] !== '') {
            $q = $filters['q'];
            $query->where(function ($sub) use ($q) {
                $sub->where('description', 'like', '%'.$q.'%')
                    ->orWhere('source_key', 'like', '%'.$q.'%')
                    ->orWhere('id', $q);
            });
        }
        if ($filters['account_id'] > 0) {
            $accountId = $filters['account_id'];
            $query->whereHas('lines', fn ($lq) => $lq->where('account_id', $accountId));
        }
        if ($filters['property_id'] > 0) {
            $propertyId = $filters['property_id'];
            $query->whereHas('lines', fn ($lq) => $lq->where('property_id', $propertyId));
        }

        $paginator = $query->orderByDesc('date')->orderByDesc('id')->paginate(\App\Support\ListPageSize::resolve(request()->input('per_page'), 100))->withQueryString();
        $batchIds = $paginator->getCollection()->pluck('id')->all();
        $lineSums = AccountingJournalLine::query()
            ->whereIn('batch_id', $batchIds)
            ->selectRaw('batch_id, COALESCE(SUM(debit),0) as debit_total, COALESCE(SUM(credit),0) as credit_total')
            ->groupBy('batch_id')
            ->get()
            ->keyBy('batch_id');

        $rows = $paginator->getCollection()->map(function (AccountingJournalBatch $batch) use ($lineSums) {
            $totals = $lineSums->get((int) $batch->id);
            $debit = (float) ($totals->debit_total ?? 0);
            $credit = (float) ($totals->credit_total ?? 0);
            $source = $this->journalSourceLabel((string) $batch->source_type);
            $statusLabel = (string) $batch->status;
            $viewUrl = route('property.accounting.entries.show', ['batch' => $batch->id], false);
            $exportUrl = route('property.accounting.entries.export', ['q' => 'BATCH#'.$batch->id], false);
            $action = new HtmlString(
                '<div class="flex gap-2">'.
                '<a href="'.$viewUrl.'" data-turbo-frame="property-main" class="text-indigo-600 hover:text-indigo-700 font-medium">View</a>'.
                (($statusLabel === 'posted' && is_null($batch->reversed_at))
                    ? '<form method="POST" action="'.route('property.accounting.entries.reverse', ['entry' => $batch->id], false).'" data-swal-title="Post reversal?" data-swal-confirm="Post reversal for this journal?" data-swal-confirm-text="Yes, reverse">'.csrf_field().'<button type="submit" class="text-rose-600 hover:text-rose-700 font-medium">Reverse</button></form>'
                    : '<span class="text-slate-500">Reverse</span>').
                '<a href="'.$exportUrl.'" class="text-slate-700 hover:text-slate-900 font-medium">Export</a>'.
                '</div>'
            );

            return [
                $batch->date?->format('Y-m-d') ?? '—',
                'JRN-'.str_pad((string) $batch->id, 6, '0', STR_PAD_LEFT),
                $batch->description ?: '—',
                PropertyMoney::kes($debit),
                PropertyMoney::kes($credit),
                $source,
                ucfirst($statusLabel),
                $batch->createdByUser?->name ?: 'System',
                $action,
            ];
        })->all();

        $mappedSources = [
            'manual' => 'Manual',
            'pm_invoice' => 'Invoice',
            'pm_payment' => 'Payment',
            'pm_maintenance_job' => 'Maintenance',
            'payroll' => 'Payroll',
        ];

        $accounts = AccountingChartAccount::query()
            ->where(function ($q) use ($workspaceOwnerIds) {
                $q->whereNull('agent_user_id')->orWhereIn('agent_user_id', $workspaceOwnerIds);
            })
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'type', 'account_type']);

        $properties = Property::query()->withCount('units')->orderBy('name')
            ->get(['id', 'name', 'agent_user_id', 'gross_lettable_area', 'net_lettable_area', 'area_unit']);
        $visibleOwnerIds = $properties->pluck('agent_user_id')->map(fn ($id) => (int) $id)->filter()->unique()->values();

        return property_view('property.agent.accounting.entries', [
            'stats' => [
                ['label' => 'Total Entries (This Month)', 'value' => (string) (clone $monthBatches)->count(), 'hint' => 'Journal batches'],
                ['label' => 'Total Debits', 'value' => PropertyMoney::kes((float) ($monthLines?->debit_total ?? 0)), 'hint' => 'This month'],
                ['label' => 'Total Credits', 'value' => PropertyMoney::kes((float) ($monthLines?->credit_total ?? 0)), 'hint' => 'This month'],
                ['label' => 'Manual Entries Count', 'value' => (string) (clone $monthBatches)->where('source_type', 'manual')->count(), 'hint' => 'This month'],
                ['label' => 'System Entries Count', 'value' => (string) (clone $monthBatches)->where('source_type', '!=', 'manual')->count(), 'hint' => 'This month'],
            ],
            'columns' => ['Date', 'Reference', 'Description', 'Total Debit', 'Total Credit', 'Source', 'Status', 'Created By', 'Actions'],
            'tableRows' => $rows,
            'paginator' => $paginator,
            'properties' => $properties,
            'recurringExpenseRules' => PropertyExpenseAllocationRule::query()->whereIn('agent_user_id', $visibleOwnerIds)->latest('id')->limit(50)->get(),
            'accounts' => $accounts,
            'accountMap' => PropertyAccountingPostingService::accountMap(),
            'sourceOptions' => $mappedSources,
            'statusOptions' => ['posted' => 'Posted', 'reversed' => 'Reversed'],
            'filters' => $filters,
            'mappingOptions' => $accounts->mapWithKeys(fn ($a) => [(string) $a->name => $a->code.' - '.$a->name])->all(),
        ]);
    }

    public function exportEntriesCsv(Request $request): StreamedResponse
    {
        $agentUserId = (int) $request->user()->id;
        $workspaceOwnerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [$agentUserId];
        $query = AccountingJournalBatch::query()
            ->where(function ($q) use ($workspaceOwnerIds) {
                $q->whereNull('agent_user_id')->orWhereIn('agent_user_id', $workspaceOwnerIds);
            })
            ->orderByDesc('date')
            ->orderByDesc('id');
        if ($request->filled('from')) {
            $query->whereDate('date', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('date', '<=', $request->date('to'));
        }
        $source = trim((string) $request->query('source', ''));
        if ($source !== '') {
            if ($source === 'manual') {
                $query->where('source_type', 'manual');
            } elseif ($source === 'system') {
                $query->where('source_type', '!=', 'manual');
            } else {
                $query->where('source_type', $source);
            }
        }
        $status = trim((string) $request->query('status', ''));
        if (in_array($status, ['posted', 'reversed'], true)) {
            $query->where('status', $status);
        }
        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('description', 'like', '%'.$q.'%')
                    ->orWhere('source_key', 'like', '%'.$q.'%')
                    ->orWhere('id', $q);
            });
        }

        $rowsData = $query->limit(5000)->get();
        $batchIds = $rowsData->pluck('id')->all();
        $lineTotals = AccountingJournalLine::query()
            ->whereIn('batch_id', $batchIds)
            ->selectRaw('batch_id, COALESCE(SUM(debit),0) as debit_total, COALESCE(SUM(credit),0) as credit_total')
            ->groupBy('batch_id')
            ->get()
            ->keyBy('batch_id');
        $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));

        $headers = ['Date', 'Reference', 'Description', 'Total Debit', 'Total Credit', 'Source', 'Status', 'Reversal Link'];
        $rowsClosure = function () use ($rowsData, $lineTotals) {
            foreach ($rowsData as $e) {
                $totals = $lineTotals->get((int) $e->id);
                yield [
                    $e->date?->format('Y-m-d') ?? '',
                    'JRN-'.str_pad((string) $e->id, 6, '0', STR_PAD_LEFT),
                    (string) ($e->description ?? ''),
                    (string) ((float) ($totals->debit_total ?? 0)),
                    (string) ((float) ($totals->credit_total ?? 0)),
                    $this->journalSourceLabel((string) $e->source_type),
                    (string) $e->status,
                    $e->reversed_from_batch_id ? ('reversal_of_'.$e->reversed_from_batch_id) : '',
                ];
            }
        };

        return TabularExport::stream('property-accounting-entries', $headers, $rowsClosure, $format);
    }

    public function auditTrail(Request $request): View
    {
        $query = $this->buildAuditTrailBatchQuery($request);
        $paginator = $query->paginate(\App\Support\ListPageSize::resolve(request()->input('per_page'), 100))->withQueryString();
        $rowsData = $paginator->getCollection();
        $batchIds = $rowsData->pluck('id')->all();

        $lineMap = $this->loadBatchLineSummaries($batchIds);
        $reversalChildren = AccountingJournalBatch::query()
            ->whereIn('reversed_from_batch_id', $batchIds)
            ->get(['id', 'reversed_from_batch_id', 'created_at'])
            ->groupBy('reversed_from_batch_id');
        $previewPayload = [];

        $rows = $rowsData->map(function (AccountingJournalBatch $b) use ($lineMap, $reversalChildren, &$previewPayload) {
            $summary = $lineMap->get((int) $b->id, ['impact' => '—', 'impact_html' => '—']);
            $reference = (string) ($b->source_key ?: ($b->source_type.'#'.$b->source_id));
            $userLabel = $b->postedByUser?->name ?: ($b->createdByUser?->name ?: ('User #'.((string) ($b->posted_by ?: $b->created_by ?: '—'))));
            $entity = (string) $b->source_type;
            $sourceType = $this->auditSourceTypeLabel($b);
            $sourceTypeBadge = match ($sourceType) {
                'Manual' => '<span class="inline-flex rounded-full border border-amber-300 bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700">Manual</span>',
                'API' => '<span class="inline-flex rounded-full border border-violet-300 bg-violet-50 px-2 py-0.5 text-[11px] font-semibold text-violet-700">API</span>',
                'Webhook' => '<span class="inline-flex rounded-full border border-cyan-300 bg-cyan-50 px-2 py-0.5 text-[11px] font-semibold text-cyan-700">Webhook</span>',
                default => '<span class="inline-flex rounded-full border border-emerald-300 bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">System</span>',
            };
            $action = (string) $b->event_type;
            $childReversals = $reversalChildren->get($b->id, collect());
            $isReversal = ! is_null($b->reversed_from_batch_id) || str_contains(strtolower((string) $b->event_type), 'revers');
            $reversalBadge = '';
            if ($isReversal) {
                $reversalBadge = ' <span class="inline-flex rounded-full border border-amber-300 bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-700">Reversal</span>';
            } elseif ($childReversals->isNotEmpty()) {
                $reversalBadge = ' <span class="inline-flex rounded-full border border-sky-300 bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-700">Has reversal</span>';
            }
            $sourceLink = $this->resolveBatchSourceLink($b);
            $sourceAction = $sourceLink['url']
                ? '<a class="text-slate-700 hover:text-slate-900" href="'.$sourceLink['url'].'">Source</a>'
                : '<span class="text-slate-400">Source</span>';
            $previewPayload[(int) $b->id] = [
                'batch' => 'JRN-'.str_pad((string) $b->id, 6, '0', STR_PAD_LEFT),
                'date' => $b->date?->format('Y-m-d') ?? optional($b->created_at)?->format('Y-m-d') ?? '—',
                'action' => $action,
                'entity' => $entity,
                'reference' => $reference,
                'source_type' => $sourceType,
                'status' => ucfirst((string) $b->status),
                'description' => (string) ($b->description ?: 'No description captured.'),
                'impact' => (string) $summary['impact'],
                'reversal_of' => $b->reversed_from_batch_id ? ('JRN-'.str_pad((string) $b->reversed_from_batch_id, 6, '0', STR_PAD_LEFT)) : null,
                'reversal_count' => $childReversals->count(),
            ];

            return [
                $b->date?->format('Y-m-d') ?? optional($b->created_at)?->format('Y-m-d') ?? '—',
                $userLabel,
                $action,
                $entity,
                $reference,
                new HtmlString($sourceTypeBadge),
                new HtmlString((string) ($summary['impact_html'] ?? e((string) $summary['impact']))),
                new HtmlString(ucfirst((string) $b->status).$reversalBadge),
                new HtmlString('<div class="flex gap-2"><a class="text-indigo-600 hover:text-indigo-700 font-medium" href="'.route('property.accounting.audit_trail.show', ['batch' => $b->id]).'">Trace</a>'.$sourceAction.'<button type="button" data-audit-preview-id="'.$b->id.'" data-row-ignore-click class="text-slate-700 hover:text-slate-900">Preview</button></div>'),
            ];
        })->all();

        $summaryQuery = $this->buildAuditTrailBatchQuery($request);
        $total = (clone $summaryQuery)->count();
        $manual = (clone $summaryQuery)->where(function ($q) {
            $q->where('source_type', 'like', '%manual%')->orWhere('event_type', 'like', '%manual%');
        })->count();
        $system = max(0, $total - $manual);
        $reversals = (clone $summaryQuery)->where(function ($q) {
            $q->where('event_type', 'like', '%revers%')->orWhereNotNull('reversed_from_batch_id');
        })->count();
        $today = (clone $summaryQuery)->whereDate('created_at', now()->toDateString())->count();

        return property_view('property.agent.accounting.audit_trail', [
            'stats' => [
                ['label' => 'Total Activities', 'value' => (string) $total, 'hint' => 'Filtered scope'],
                ['label' => 'Manual Actions', 'value' => (string) $manual, 'hint' => 'User initiated'],
                ['label' => 'System Actions', 'value' => (string) $system, 'hint' => 'Automated/API/webhook'],
                ['label' => 'Reversals', 'value' => (string) $reversals, 'hint' => 'Reverse events'],
                ['label' => "Today's Activity", 'value' => (string) $today, 'hint' => 'Today'],
            ],
            'columns' => ['Date', 'User', 'Action', 'Entity', 'Reference', 'Source Type', 'Financial Impact', 'Status', 'Actions'],
            'tableRows' => $rows,
            'previewPayload' => $previewPayload,
            'paginator' => $paginator,
            'actionTypes' => [
                'invoice_created', 'payment_received', 'payment_allocated', 'maintenance_posted', 'payroll_posted',
                'journal_posted', 'journal_reversed', 'payout_created', 'payout_paid',
            ],
            'entityTypes' => ['pm_invoice', 'pm_payment', 'pm_maintenance_job', 'pm_landlord_payout', 'accounting_manual', 'pm_tenant_deposit'],
            'users' => DB::table('users')->select('id', 'name')->orderBy('name')->limit(300)->get(),
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
            'tenants' => PmTenant::query()->orderBy('name')->get(['id', 'name']),
            'accountOptions' => AccountingChartAccount::query()->orderBy('code')->limit(500)->get(['id', 'code', 'name']),
            'filters' => [
                'from' => $request->input('from'),
                'to' => $request->input('to'),
                'user_id' => $request->input('user_id'),
                'action_type' => $request->input('action_type'),
                'entity_type' => $request->input('entity_type'),
                'reference' => $request->input('reference'),
                'property_id' => $request->input('property_id'),
                'tenant_id' => $request->input('tenant_id'),
                'account_id' => $request->input('account_id'),
                'source_type' => $request->input('source_type'),
                'q' => $request->input('q'),
            ],
        ]);
    }

    public function exportAuditTrailCsv(Request $request): StreamedResponse
    {
        $rowsData = $this->buildAuditTrailBatchQuery($request)->limit(5000)->get();
        $lineMap = $this->loadBatchLineSummaries($rowsData->pluck('id')->all());
        $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));
        $headers = ['Date', 'User', 'Action', 'Entity', 'Reference', 'Source Type', 'Financial Impact', 'Status', 'Reversal Link'];
        $rowsClosure = function () use ($rowsData, $lineMap) {
            foreach ($rowsData as $e) {
                $impact = (string) ($lineMap->get((int) $e->id)['impact'] ?? '—');
                yield [
                    $e->date?->format('Y-m-d') ?? '',
                    $e->postedByUser?->name ?: ($e->createdByUser?->name ?: ''),
                    (string) $e->event_type,
                    (string) $e->source_type,
                    (string) $e->source_key,
                    $this->auditSourceTypeLabel($e),
                    $impact,
                    (string) $e->status,
                    $e->reversed_from_batch_id ? ('reversal_of_'.$e->reversed_from_batch_id) : '',
                ];
            }
        };

        return TabularExport::stream('property-accounting-audit-trail', $headers, $rowsClosure, $format);
    }

    public function auditTrailShow(Request $request, AccountingJournalBatch $batch): View
    {
        $this->ensureAuditBatchScope($request, $batch);
        $batch->load(['lines.structuredAccount', 'createdByUser', 'postedByUser', 'reversedFrom']);

        $lineImpact = $batch->lines->map(function (AccountingJournalLine $line) {
            $account = (string) ($line->structuredAccount?->name ?: 'Account #'.$line->account_id);
            $dr = (float) $line->debit;
            $cr = (float) $line->credit;
            $sign = $dr >= $cr ? '+' : '-';
            $amount = abs($dr - $cr);
            return $account.' '.$sign.PropertyMoney::kes($amount);
        })->values()->all();

        $sourceRecord = $this->resolveAuditSourceRecord($batch);
        $linkedBatches = AccountingJournalBatch::query()
            ->where('source_type', $batch->source_type)
            ->where('source_id', $batch->source_id)
            ->orderByDesc('id')
            ->get();
        $landlordImpact = PmLandlordLedgerEntry::query()
            ->where(function ($q) use ($batch) {
                $q->where('reference_type', $batch->source_type)
                    ->orWhere('reference_type', $batch->source_type.'_reversal')
                    ->orWhere('reference_type', 'pm_payment')
                    ->orWhere('reference_type', 'pm_payment_reversal');
            })
            ->where('reference_id', $batch->source_id)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $reversalHistory = AccountingJournalBatch::query()
            ->where('id', $batch->id)
            ->orWhere('reversed_from_batch_id', $batch->id)
            ->orWhere('id', $batch->reversed_from_batch_id)
            ->orderBy('id')
            ->get();

        return property_view('property.agent.accounting.audit_trail_show', [
            'batch' => $batch,
            'lineImpact' => $lineImpact,
            'sourceRecord' => $sourceRecord,
            'linkedBatches' => $linkedBatches,
            'landlordImpact' => $landlordImpact,
            'reversalHistory' => $reversalHistory,
        ]);
    }

    /**
     * @param list<string> $header
     * @param list<list<string>> $rows
     */
    protected function streamCsv(string $filename, array $header, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function buildEntriesQuery(Request $request)
    {
        $query = PmAccountingEntry::query()
            ->with('property')
            ->orderByDesc('entry_date')
            ->orderByDesc('id');

        $reversalFilter = $request->string('reversal')->toString();
        if ($reversalFilter === 'only_reversals') {
            $query->whereNotNull('reversal_of_id');
        } elseif ($reversalFilter === 'without_reversals') {
            $query->whereNull('reversal_of_id');
        }

        $sourceFilter = $request->string('source_key')->toString();
        if ($sourceFilter !== '') {
            $query->where('source_key', $sourceFilter);
        }
        if ($request->filled('from')) {
            $query->whereDate('entry_date', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('entry_date', '<=', $request->date('to'));
        }
        $q = trim($request->string('q')->toString());
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('account_name', 'like', '%'.$q.'%')
                    ->orWhere('reference', 'like', '%'.$q.'%')
                    ->orWhere('description', 'like', '%'.$q.'%')
                    ->orWhere('source_key', 'like', '%'.$q.'%');
            });
        }

        return $query;
    }

    public function storeEntry(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'property_id' => ['nullable', 'exists:properties,id'],
            'reference' => ['nullable', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:3000'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer', 'exists:accounting_chart_accounts,id'],
            'lines.*.property_id' => ['nullable', 'integer', 'exists:properties,id'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
        ]);

        $agentUserId = (int) $request->user()->id;
        $workspaceOwnerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [$agentUserId];
        $lines = collect($data['lines'] ?? [])->map(function (array $line) use ($data) {
            return [
                'account_id' => (int) ($line['account_id'] ?? 0),
                'property_id' => (int) ($line['property_id'] ?? 0) ?: ((int) ($data['property_id'] ?? 0) ?: null),
                'description' => trim((string) ($line['description'] ?? '')),
                'debit' => (float) ($line['debit'] ?? 0),
                'credit' => (float) ($line['credit'] ?? 0),
            ];
        })->values();

        $propertyIds = $lines->pluck('property_id')
            ->push((int) ($data['property_id'] ?? 0) ?: null)
            ->filter(fn ($id) => (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        if ($propertyIds->isNotEmpty()) {
            $visiblePropertyIds = Property::query()->whereIn('id', $propertyIds)->pluck('id')->map(fn ($id) => (int) $id);
            if ($visiblePropertyIds->count() !== $propertyIds->count()) {
                return back()->withErrors(['property_id' => 'One or more selected properties are outside your workspace.'])->withInput();
            }

            $propertyOwnerIds = Property::query()->whereIn('id', $propertyIds)
                ->pluck('agent_user_id')->map(fn ($id) => (int) $id)->filter()->unique()->values();
            if ($propertyOwnerIds->isNotEmpty()) {
                if ($propertyOwnerIds->count() !== 1) {
                    return back()->withErrors(['property_id' => 'Assign all property lines in this journal to one agent workspace.'])->withInput();
                }
                $propertyOwnerId = (int) $propertyOwnerIds->first();
                if (($request->user()->is_super_admin ?? false) !== true && ! in_array($propertyOwnerId, $workspaceOwnerIds, true)) {
                    return back()->withErrors(['property_id' => 'One or more selected properties are outside your workspace.'])->withInput();
                }
                $agentUserId = $propertyOwnerId;
                $workspaceOwnerIds = [$propertyOwnerId];
            }
        }

        $accountIds = $lines->pluck('account_id')->all();
        $accounts = AccountingChartAccount::query()
            ->whereIn('id', $accountIds)
            ->where(function ($q) use ($workspaceOwnerIds) {
                $q->whereNull('agent_user_id')->orWhereIn('agent_user_id', $workspaceOwnerIds);
            })
            ->get()
            ->keyBy('id');

        if ($accounts->count() !== count(array_unique($accountIds))) {
            return back()->withErrors(['lines' => 'One or more selected accounts are outside your workspace.'])->withInput();
        }
        if ($accounts->contains(fn (AccountingChartAccount $a) => ! $a->is_active)) {
            return back()->withErrors(['lines' => 'Disabled accounts cannot be posted.'])->withInput();
        }

        $period = AccountingPeriod::query()
            ->where(function ($q) use ($workspaceOwnerIds) {
                $q->whereNull('agent_user_id')->orWhereIn('agent_user_id', $workspaceOwnerIds);
            })
            ->whereDate('start_date', '<=', $data['entry_date'])
            ->whereDate('end_date', '>=', $data['entry_date'])
            ->orderByDesc('id')
            ->first();
        if (! $period) {
            return back()->withErrors(['entry_date' => 'No accounting period is configured for this date. Initialize the period before posting.'])->withInput();
        }
        if ($period && in_array((string) $period->status, [AccountingPeriod::STATUS_CLOSED, AccountingPeriod::STATUS_LOCKED], true)) {
            return back()->withErrors(['entry_date' => 'This accounting period is locked/closed.'])->withInput();
        }

        $totals = $lines->reduce(function (array $carry, array $line) {
            $debit = (float) ($line['debit'] ?? 0);
            $credit = (float) ($line['credit'] ?? 0);
            if (($debit > 0 && $credit > 0) || ($debit <= 0 && $credit <= 0)) {
                $carry['invalid'] = true;
            }
            if ($debit < 0 || $credit < 0) {
                $carry['invalid'] = true;
            }
            $carry['debit'] += $debit;
            $carry['credit'] += $credit;
            return $carry;
        }, ['debit' => 0.0, 'credit' => 0.0, 'invalid' => false]);

        if ($totals['invalid']) {
            return back()->withErrors(['lines' => 'Each line must have exactly one side (debit or credit) and positive amount.'])->withInput();
        }
        if (abs(((float) $totals['debit']) - ((float) $totals['credit'])) > 0.0001) {
            return back()->withErrors(['lines' => 'Journal is unbalanced: total debit must equal total credit.'])->withInput();
        }

        $sourceKey = 'manual:'.now()->format('YmdHis').':'.$request->user()->id.':'.substr(md5((string) microtime(true)), 0, 8);
        $reference = trim((string) ($data['reference'] ?? ''));
        if ($reference === '') {
            $reference = 'JRN-'.now()->format('Ymd-His');
        }

        DB::transaction(function () use ($data, $request, $lines, $accounts, $agentUserId, $sourceKey, $reference): void {
            $batch = AccountingJournalBatch::query()->create([
                'date' => $data['entry_date'],
                'description' => (string) $data['description'],
                'source_type' => 'manual',
                'source_id' => 0,
                'event_type' => 'manual_entry',
                'source_key' => $sourceKey,
                'status' => AccountingJournalBatch::STATUS_POSTED,
                'agent_user_id' => $agentUserId,
                'created_by' => $request->user()->id,
                'posted_by' => $request->user()->id,
                'posted_at' => now(),
            ]);

            foreach ($lines as $line) {
                $account = $accounts->get($line['account_id']);
                AccountingJournalLine::query()->create([
                    'batch_id' => $batch->id,
                    'account_id' => $account->id,
                    'accounting_chart_account_id' => $account->id,
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'memo' => $line['description'] !== '' ? $line['description'] : (string) $data['description'],
                    'reference' => $reference,
                    'property_id' => $line['property_id'],
                    'agent_user_id' => $agentUserId,
                ]);

                PmAccountingEntry::query()->create([
                    'property_id' => $line['property_id'],
                    'recorded_by_user_id' => $request->user()->id,
                    'entry_date' => $data['entry_date'],
                    'account_name' => (string) $account->name,
                    'category' => (string) (($account->type ?: $account->account_type) ?: PmAccountingEntry::CATEGORY_EXPENSE),
                    'entry_type' => ((float) $line['debit']) > 0 ? PmAccountingEntry::TYPE_DEBIT : PmAccountingEntry::TYPE_CREDIT,
                    'amount' => ((float) $line['debit']) > 0 ? (float) $line['debit'] : (float) $line['credit'],
                    'reference' => $reference,
                    'description' => (string) $data['description'],
                    'source_key' => 'manual_entry',
                ]);
            }
        });

        return back()->with('success', 'Journal entry posted.');
    }

    public function storeRecurringExpenseRule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'expense_account_id' => ['required', 'integer', 'exists:accounting_chart_accounts,id'],
            'offset_account_id' => ['required', 'integer', 'different:expense_account_id', 'exists:accounting_chart_accounts,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'basis' => ['required', 'in:equal,units,area'],
            'property_ids' => ['required', 'array', 'min:2', 'max:30'],
            'property_ids.*' => ['required', 'integer', 'exists:properties,id'],
            'start_on' => ['required', 'date'],
        ]);
        $actorId = (int) $request->user()->id;
        $workspaceOwnerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [$actorId];
        $propertyIds = collect($data['property_ids'])->map(fn ($id) => (int) $id)->unique()->values();
        if ($propertyIds->count() < 2) {
            return back()->withErrors(['property_ids' => 'Select at least two different properties.'])->withInput();
        }
        $properties = Property::query()->whereIn('id', $propertyIds)->get();
        if ($properties->count() !== $propertyIds->count()) {
            return back()->withErrors(['property_ids' => 'One or more properties are outside your workspace.'])->withInput();
        }
        $ownerIds = $properties->pluck('agent_user_id')->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($ownerIds->count() !== 1 || $properties->contains(fn (Property $property) => (int) ($property->agent_user_id ?? 0) !== (int) $ownerIds->first())) {
            return back()->withErrors(['property_ids' => 'Recurring shared expenses must belong to one agent workspace.'])->withInput();
        }
        $ownerId = (int) $ownerIds->first();
        if (($request->user()->is_super_admin ?? false) !== true && ! in_array($ownerId, $workspaceOwnerIds, true)) {
            return back()->withErrors(['property_ids' => 'Selected properties are outside your workspace.'])->withInput();
        }
        if ($data['basis'] === 'area') {
            $areaUnits = $properties->map(fn (Property $property) => strtolower(trim((string) $property->area_unit)))->unique();
            if ($areaUnits->contains('') || $areaUnits->count() !== 1 || $properties->contains(fn (Property $property) => (float) ($property->net_lettable_area ?: $property->gross_lettable_area ?: 0) <= 0)) {
                return back()->withErrors(['basis' => 'Area allocation needs lettable areas recorded in the same unit for every property.'])->withInput();
            }
        }
        $accounts = AccountingChartAccount::query()->whereIn('id', [(int) $data['expense_account_id'], (int) $data['offset_account_id']])
            ->where(function ($q) use ($ownerId): void { $q->whereNull('agent_user_id')->orWhere('agent_user_id', $ownerId); })
            ->where('is_active', true)->get()->keyBy('id');
        $expenseAccount = $accounts->get((int) $data['expense_account_id']);
        $offsetAccount = $accounts->get((int) $data['offset_account_id']);
        $expenseType = strtolower((string) ($expenseAccount?->type ?: $expenseAccount?->account_type));
        $offsetType = strtolower((string) ($offsetAccount?->type ?: $offsetAccount?->account_type));
        if ($accounts->count() !== 2 || $expenseType !== 'expense' || ! in_array($offsetType, ['asset', 'liability'], true)) {
            return back()->withErrors(['expense_account_id' => 'Choose an active expense account and an active offset account from this workspace.'])->withInput();
        }

        PropertyExpenseAllocationRule::query()->create([
            'agent_user_id' => $ownerId,
            'created_by' => $actorId,
            'name' => trim((string) $data['name']),
            'expense_account_id' => (int) $data['expense_account_id'],
            'offset_account_id' => (int) $data['offset_account_id'],
            'amount' => round((float) $data['amount'], 2),
            'basis' => (string) $data['basis'],
            'property_ids' => $propertyIds->all(),
            'next_run_on' => $data['start_on'],
            'is_active' => true,
        ]);

        return back()->with('success', 'Recurring shared expense rule saved. It will post on the selected start date and monthly after that.');
    }

    public function pauseRecurringExpenseRule(Request $request, PropertyExpenseAllocationRule $rule): RedirectResponse
    {
        $ownerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id];
        abort_unless(($request->user()->is_super_admin ?? false) === true || in_array((int) $rule->agent_user_id, $ownerIds, true), 403);
        $rule->update(['is_active' => false]);
        return back()->with('success', 'Recurring expense rule paused.');
    }

    public function reverseEntry(Request $request, int $entry): RedirectResponse
    {
        $batch = AccountingJournalBatch::query()->with('lines')->findOrFail($entry);
        $workspaceOwnerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id];
        if (! in_array((int) ($batch->agent_user_id ?? 0), $workspaceOwnerIds, true)) {
            abort(403);
        }
        if ($batch->status !== AccountingJournalBatch::STATUS_POSTED) {
            return back()->withErrors(['entry' => 'Only posted journals can be reversed.']);
        }
        if (! is_null($batch->reversed_at)) {
            return back()->withErrors(['entry' => 'This journal is already reversed.']);
        }
        $alreadyReversed = AccountingJournalBatch::query()
            ->where('reversed_from_batch_id', $batch->id)
            ->exists();
        if ($alreadyReversed) {
            return back()->withErrors(['entry' => 'This journal is already reversed.']);
        }
        $period = AccountingPeriod::query()
            ->where(function ($q) use ($workspaceOwnerIds) {
                $q->whereNull('agent_user_id')->orWhereIn('agent_user_id', $workspaceOwnerIds);
            })
            ->whereDate('start_date', '<=', now()->toDateString())
            ->whereDate('end_date', '>=', now()->toDateString())
            ->orderByDesc('id')
            ->first();
        if ($period && in_array((string) $period->status, [AccountingPeriod::STATUS_CLOSED, AccountingPeriod::STATUS_LOCKED], true)) {
            return back()->withErrors(['entry' => 'Current accounting period is locked/closed.']);
        }

        DB::transaction(function () use ($request, $batch): void {
            $newSourceKey = 'manual_reversal:batch:'.$batch->id.':'.now()->format('YmdHis');
            $reversal = AccountingJournalBatch::query()->create([
                'date' => now()->toDateString(),
                'description' => 'Reversal of journal #'.$batch->id,
                'source_type' => 'manual',
                'source_id' => $batch->id,
                'event_type' => 'manual_reversal',
                'source_key' => $newSourceKey,
                'status' => AccountingJournalBatch::STATUS_POSTED,
                'agent_user_id' => $batch->agent_user_id,
                'created_by' => $request->user()->id,
                'posted_by' => $request->user()->id,
                'reversed_from_batch_id' => $batch->id,
                'posted_at' => now(),
            ]);

            foreach ($batch->lines as $line) {
                $accountName = (string) optional(AccountingChartAccount::query()->find($line->account_id ?: $line->accounting_chart_account_id))->name;
                AccountingJournalLine::query()->create([
                    'batch_id' => $reversal->id,
                    'account_id' => $line->account_id ?: $line->accounting_chart_account_id,
                    'accounting_chart_account_id' => $line->account_id ?: $line->accounting_chart_account_id,
                    'debit' => (float) $line->credit,
                    'credit' => (float) $line->debit,
                    'memo' => 'Reversal: '.(string) ($line->memo ?? ''),
                    'reference' => 'REV-'.((string) ($line->reference ?: ('BATCH-'.$batch->id))),
                    'property_id' => $line->property_id,
                    'tenant_id' => $line->tenant_id,
                    'landlord_id' => $line->landlord_id,
                    'unit_id' => $line->unit_id,
                    'agent_user_id' => $batch->agent_user_id,
                ]);

                if ($accountName !== '') {
                    PmAccountingEntry::query()->create([
                        'property_id' => $line->property_id,
                        'recorded_by_user_id' => $request->user()->id,
                        'entry_date' => now()->toDateString(),
                        'account_name' => $accountName,
                        'category' => $this->categoryFromAccountName($accountName),
                        'entry_type' => ((float) $line->credit) > 0 ? PmAccountingEntry::TYPE_DEBIT : PmAccountingEntry::TYPE_CREDIT,
                        'amount' => ((float) $line->credit) > 0 ? (float) $line->credit : (float) $line->debit,
                        'reference' => 'REV-'.((string) ($line->reference ?: ('BATCH-'.$batch->id))),
                        'description' => 'Reversal of journal #'.$batch->id,
                        'source_key' => 'manual_reversal',
                    ]);
                }
            }

            $batch->status = AccountingJournalBatch::STATUS_REVERSED;
            $batch->reversed_by = $request->user()->id;
            $batch->reversed_at = now();
            $batch->save();
        });

        return back()->with('success', 'Journal reversed successfully.');
    }

    public function bulkEntries(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:reverse_selected'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'min:1'],
        ]);

        $ids = array_unique(array_map('intval', $data['ids']));
        if (count($ids) === 0) {
            return back()->withErrors(['ids' => 'No entries selected.']);
        }

        if ($data['action'] === 'reverse_selected') {
            $entries = PmAccountingEntry::query()->whereIn('id', $ids)->get();

            // Determine which are eligible for reversal.
            $alreadyReversedIds = PmAccountingEntry::query()
                ->whereIn('reversal_of_id', $ids)
                ->pluck('reversal_of_id')
                ->map(fn ($v) => (int) $v)
                ->all();

            $eligible = $entries->filter(function (PmAccountingEntry $e) use ($alreadyReversedIds) {
                return $e->reversal_of_id === null && ! in_array((int) $e->id, $alreadyReversedIds, true);
            });

            $created = 0;
            DB::transaction(function () use ($request, $eligible, &$created): void {
                foreach ($eligible as $entry) {
                    $reverseType = $entry->entry_type === PmAccountingEntry::TYPE_DEBIT
                        ? PmAccountingEntry::TYPE_CREDIT
                        : PmAccountingEntry::TYPE_DEBIT;

                    PmAccountingEntry::query()->create([
                        'property_id' => $entry->property_id,
                        'recorded_by_user_id' => $request->user()->id,
                        'entry_date' => now()->toDateString(),
                        'account_name' => $entry->account_name,
                        'category' => $entry->category,
                        'entry_type' => $reverseType,
                        'amount' => (float) $entry->amount,
                        'reference' => 'REV-'.($entry->reference ?: $entry->id),
                        'description' => 'Reversal of entry #'.$entry->id,
                        'reversal_of_id' => $entry->id,
                        'source_key' => 'manual_reversal',
                    ]);
                    $created++;
                }
            });

            $skipped = count($ids) - $created;
            $msg = "Reversed {$created} entr".($created === 1 ? 'y' : 'ies').($skipped > 0 ? " ({$skipped} skipped)" : '');

            return back()->with('success', $msg);
        }

        return back()->withErrors(['action' => 'Unsupported bulk action.']);
    }

    public function saveAccountMap(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'accounts_receivable' => ['required', 'integer', 'exists:accounting_chart_accounts,id'],
            'rental_income' => ['required', 'integer', 'exists:accounting_chart_accounts,id'],
            'cash_bank' => ['required', 'integer', 'exists:accounting_chart_accounts,id'],
            'maintenance_expense' => ['required', 'integer', 'exists:accounting_chart_accounts,id'],
            'accounts_payable' => ['required', 'integer', 'exists:accounting_chart_accounts,id'],
        ]);

        $agentUserId = (int) $request->user()->id;
        $accounts = AccountingChartAccount::query()
            ->whereIn('id', array_values($data))
            ->whereIn('agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [$agentUserId])
            ->get()
            ->keyBy('id');
        if ($accounts->count() !== count(array_unique(array_values($data)))) {
            return back()->withErrors(['accounts_receivable' => 'Some selected accounts are outside your workspace.']);
        }
        if ($accounts->contains(fn (AccountingChartAccount $a) => ! $a->is_active)) {
            return back()->withErrors(['accounts_receivable' => 'Mappings must point to active accounts only.']);
        }

        $payload = [];
        foreach ($data as $key => $id) {
            $payload[$key] = (string) ($accounts->get((int) $id)?->name ?? '');
        }

        PropertyPortalSetting::query()->updateOrCreate(
            ['key' => 'property_accounting_account_map'],
            ['value' => json_encode($payload, JSON_UNESCAPED_UNICODE)]
        );

        return back()->with('success', 'Account mapping saved.');
    }

    public function showEntry(Request $request, AccountingJournalBatch $batch): View
    {
        $workspaceOwnerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id];
        $owned = in_array((int) $batch->agent_user_id, $workspaceOwnerIds, true);
        abort_unless($owned, 403);

        $batch->load([
            'createdByUser:id,name',
            'postedByUser:id,name',
            'lines.structuredAccount:id,code,name',
            'lines.property:id,name',
        ]);

        $totalDebit = (float) $batch->lines->sum(fn (AccountingJournalLine $line) => (float) $line->debit);
        $totalCredit = (float) $batch->lines->sum(fn (AccountingJournalLine $line) => (float) $line->credit);
        $linkedReverse = AccountingJournalBatch::query()
            ->where('reversed_from_batch_id', $batch->id)
            ->first();

        return property_view('property.agent.accounting.entry_show', [
            'batch' => $batch,
            'totalDebit' => $totalDebit,
            'totalCredit' => $totalCredit,
            'linkedReverse' => $linkedReverse,
            'sourceLabel' => $this->journalSourceLabel((string) $batch->source_type),
        ]);
    }

    public function trialBalance(Request $request): View
    {
        $from = $request->date('from')?->toDateString();
        $asAt = $request->date('as_at')?->toDateString() ?? now()->toDateString();
        $q = trim($request->string('q')->toString());
        $category = strtolower(trim($request->string('category')->toString()));
        $onlyImbalanced = $request->boolean('only_imbalanced');
        $sort = strtolower(trim($request->string('sort')->toString()));
        $dir = strtolower(trim($request->string('dir')->toString()));
        $perPage = \App\Support\ListPageSize::resolve($request->query('per_page'), 50);

        $entries = PmAccountingEntry::query()
            ->whereDate('entry_date', '<=', $asAt);
        if ($from) {
            $entries->whereDate('entry_date', '>=', $from);
        }
        if ($q !== '') {
            $entries->where('account_name', 'like', '%'.$q.'%');
        }
        $entries = $entries->get();

        $accounts = $entries->groupBy('account_name')->map(function ($group, $accountName) {
            $debits = (float) $group->where('entry_type', PmAccountingEntry::TYPE_DEBIT)->sum('amount');
            $credits = (float) $group->where('entry_type', PmAccountingEntry::TYPE_CREDIT)->sum('amount');
            $byCategory = $group->groupBy('category')->map(fn ($g) => (float) $g->sum('amount'));
            $dominantCategory = (string) ($byCategory->sortDesc()->keys()->first() ?? '');

            return [
                'account' => $accountName,
                'category' => $dominantCategory,
                'debit' => $debits,
                'credit' => $credits,
                'balance' => $debits - $credits,
            ];
        })->values();

        $validCategories = array_keys(PmAccountingEntry::categoryOptions());
        if ($category !== '' && in_array($category, $validCategories, true)) {
            $accounts = $accounts->where('category', $category)->values();
        }
        if ($onlyImbalanced) {
            $accounts = $accounts->filter(fn (array $a) => abs((float) ($a['balance'] ?? 0)) > 0.0001)->values();
        }

        $sortField = in_array($sort, ['account', 'category', 'debit', 'credit', 'balance'], true) ? $sort : 'account';
        $sortDir = in_array($dir, ['asc', 'desc'], true) ? $dir : 'asc';
        $accounts = $accounts->sortBy($sortField, SORT_NATURAL | SORT_FLAG_CASE, $sortDir === 'desc')->values();

        $totalDebit = (float) $accounts->sum('debit');
        $totalCredit = (float) $accounts->sum('credit');
        $difference = $totalDebit - $totalCredit;
        $isBalanced = abs($difference) < 0.0001;

        $paginator = $this->paginateCollection($request, $accounts->all(), $perPage);
        $pageAccounts = collect($paginator->items());

        $rows = $pageAccounts->map(fn (array $a) => [
            new HtmlString('<a class="text-indigo-600 hover:text-indigo-700 font-medium" href="'.route('property.accounting.entries', ['q' => $a['account']]).'">'.e($a['account']).'</a>'),
            ucfirst((string) ($a['category'] ?: 'other')),
            PropertyMoney::kes($a['debit']),
            PropertyMoney::kes($a['credit']),
            PropertyMoney::kes($a['balance']),
        ])->all();

        return property_view('property.agent.accounting.reports.trial_balance', [
            'stats' => [
                ['label' => 'Total debit', 'value' => PropertyMoney::kes($totalDebit), 'hint' => 'All accounts'],
                ['label' => 'Total credit', 'value' => PropertyMoney::kes($totalCredit), 'hint' => 'All accounts'],
                ['label' => 'Difference', 'value' => PropertyMoney::kes($difference), 'hint' => $isBalanced ? 'Balanced' : 'Out of balance'],
            ],
            'columns' => ['Account', 'Type', 'Debit', 'Credit', 'Balance (Dr-Cr)'],
            'tableRows' => $rows,
            'paginator' => $paginator,
            'isBalanced' => $isBalanced,
            'difference' => $difference,
            'totals' => [
                'debit' => $totalDebit,
                'credit' => $totalCredit,
                'difference' => $difference,
            ],
            'filters' => [
                'q' => $q,
                'from' => $from,
                'as_at' => $asAt,
                'category' => $category,
                'sort' => $sortField,
                'dir' => $sortDir,
                'per_page' => (string) $perPage,
                'only_imbalanced' => $onlyImbalanced ? '1' : '0',
            ],
            'categoryOptions' => PmAccountingEntry::categoryOptions(),
        ]);
    }

    public function incomeStatement(Request $request): View
    {
        $from = $request->date('from')?->toDateString() ?? now()->startOfMonth()->toDateString();
        $to = $request->date('to')?->toDateString() ?? now()->endOfMonth()->toDateString();
        $propertyId = (int) $request->integer('property_id');
        $perPage = \App\Support\ListPageSize::resolve($request->query('per_page'), 30);

        $queryBase = PmAccountingEntry::query()
            ->with('property')
            ->whereDate('entry_date', '>=', $from)
            ->whereDate('entry_date', '<=', $to);
        if ($propertyId > 0) {
            $queryBase->where('property_id', $propertyId);
        }

        $income = (float) (clone $queryBase)
            ->where('category', PmAccountingEntry::CATEGORY_INCOME)
            ->where('entry_type', PmAccountingEntry::TYPE_CREDIT)
            ->sum('amount');
        $expenses = (float) (clone $queryBase)
            ->where('category', PmAccountingEntry::CATEGORY_EXPENSE)
            ->where('entry_type', PmAccountingEntry::TYPE_DEBIT)
            ->sum('amount');
        $net = $income - $expenses;

        $fromDate = \Carbon\Carbon::parse($from)->startOfDay();
        $toDate = \Carbon\Carbon::parse($to)->endOfDay();
        $days = max(1, $fromDate->diffInDays($toDate) + 1);
        $prevFrom = $fromDate->copy()->subDays($days)->toDateString();
        $prevTo = $fromDate->copy()->subDay()->toDateString();

        $prevBase = PmAccountingEntry::query()
            ->whereDate('entry_date', '>=', $prevFrom)
            ->whereDate('entry_date', '<=', $prevTo);
        if ($propertyId > 0) {
            $prevBase->where('property_id', $propertyId);
        }
        $prevIncome = (float) (clone $prevBase)
            ->where('category', PmAccountingEntry::CATEGORY_INCOME)
            ->where('entry_type', PmAccountingEntry::TYPE_CREDIT)
            ->sum('amount');
        $prevExpenses = (float) (clone $prevBase)
            ->where('category', PmAccountingEntry::CATEGORY_EXPENSE)
            ->where('entry_type', PmAccountingEntry::TYPE_DEBIT)
            ->sum('amount');
        $prevNet = $prevIncome - $prevExpenses;

        $incomeBreakdown = (clone $queryBase)
            ->where('category', PmAccountingEntry::CATEGORY_INCOME)
            ->where('entry_type', PmAccountingEntry::TYPE_CREDIT)
            ->selectRaw('account_name, COALESCE(SUM(amount),0) as total')
            ->groupBy('account_name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($r) => [
                'account' => (string) $r->account_name,
                'total' => (float) $r->total,
                'pct' => $income > 0 ? round(((float) $r->total / $income) * 100, 1) : 0.0,
            ])
            ->values()
            ->all();

        $expenseBreakdown = (clone $queryBase)
            ->where('category', PmAccountingEntry::CATEGORY_EXPENSE)
            ->where('entry_type', PmAccountingEntry::TYPE_DEBIT)
            ->selectRaw('account_name, COALESCE(SUM(amount),0) as total')
            ->groupBy('account_name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($r) => [
                'account' => (string) $r->account_name,
                'total' => (float) $r->total,
                'pct' => $expenses > 0 ? round(((float) $r->total / $expenses) * 100, 1) : 0.0,
            ])
            ->values()
            ->all();

        $propertyBreakdown = (clone $queryBase)
            ->leftJoin('properties', 'properties.id', '=', 'pm_accounting_entries.property_id')
            ->selectRaw("COALESCE(properties.name, 'General') as property_name")
            ->selectRaw("COALESCE(SUM(CASE WHEN pm_accounting_entries.category = ? AND pm_accounting_entries.entry_type = ? THEN pm_accounting_entries.amount ELSE 0 END),0) as income_total", [PmAccountingEntry::CATEGORY_INCOME, PmAccountingEntry::TYPE_CREDIT])
            ->selectRaw("COALESCE(SUM(CASE WHEN pm_accounting_entries.category = ? AND pm_accounting_entries.entry_type = ? THEN pm_accounting_entries.amount ELSE 0 END),0) as expense_total", [PmAccountingEntry::CATEGORY_EXPENSE, PmAccountingEntry::TYPE_DEBIT])
            ->groupBy('properties.name')
            ->orderBy('property_name')
            ->get()
            ->map(fn ($r) => [
                'property' => (string) $r->property_name,
                'income' => (float) $r->income_total,
                'expenses' => (float) $r->expense_total,
                'net' => (float) $r->income_total - (float) $r->expense_total,
            ])
            ->values()
            ->all();

        $trendStart = now()->startOfMonth()->subMonths(5);
        $trendEnd = now()->endOfMonth();
        $trendBase = PmAccountingEntry::query()
            ->whereDate('entry_date', '>=', $trendStart->toDateString())
            ->whereDate('entry_date', '<=', $trendEnd->toDateString());
        if ($propertyId > 0) {
            $trendBase->where('property_id', $propertyId);
        }
        $trendRows = (clone $trendBase)
            ->selectRaw("DATE_FORMAT(entry_date, '%Y-%m') as ym")
            ->selectRaw("COALESCE(SUM(CASE WHEN category = ? AND entry_type = ? THEN amount ELSE 0 END),0) as income_total", [PmAccountingEntry::CATEGORY_INCOME, PmAccountingEntry::TYPE_CREDIT])
            ->selectRaw("COALESCE(SUM(CASE WHEN category = ? AND entry_type = ? THEN amount ELSE 0 END),0) as expense_total", [PmAccountingEntry::CATEGORY_EXPENSE, PmAccountingEntry::TYPE_DEBIT])
            ->groupBy('ym')
            ->orderBy('ym')
            ->get()
            ->keyBy('ym');
        $trend = collect(range(0, 5))->map(function ($i) use ($trendStart, $trendRows) {
            $m = $trendStart->copy()->addMonths($i);
            $ym = $m->format('Y-m');
            $row = $trendRows->get($ym);
            $incomeVal = (float) ($row->income_total ?? 0);
            $expenseVal = (float) ($row->expense_total ?? 0);
            return [
                'label' => $m->format('M Y'),
                'income' => $incomeVal,
                'expenses' => $expenseVal,
                'net' => $incomeVal - $expenseVal,
            ];
        })->all();

        $txnPaginator = (clone $queryBase)
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'txn_page')
            ->withQueryString();

        return property_view('property.agent.accounting.reports.income_statement', [
            'income' => PropertyMoney::kes($income),
            'expenses' => PropertyMoney::kes($expenses),
            'net' => PropertyMoney::kes($net),
            'noi' => PropertyMoney::kes($net),
            'incomeRaw' => $income,
            'expensesRaw' => $expenses,
            'netRaw' => $net,
            'prevIncomeRaw' => $prevIncome,
            'prevExpensesRaw' => $prevExpenses,
            'prevNetRaw' => $prevNet,
            'incomeBreakdown' => $incomeBreakdown,
            'expenseBreakdown' => $expenseBreakdown,
            'propertyBreakdown' => $propertyBreakdown,
            'trend' => $trend,
            'txnPaginator' => $txnPaginator,
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
            'periodLabel' => \Carbon\Carbon::parse($from)->format('d M Y').' - '.\Carbon\Carbon::parse($to)->format('d M Y'),
            'filters' => [
                'from' => $from,
                'to' => $to,
                'property_id' => $propertyId > 0 ? (string) $propertyId : '',
                'per_page' => (string) $perPage,
            ],
        ]);
    }

    public function cashBook(Request $request): View
    {
        $rowsRaw = PmAccountingEntry::query()
            ->where('account_name', 'like', '%cash%')
            ->orWhere('account_name', 'like', '%bank%')
            ->when($request->filled('from'), fn ($q) => $q->whereDate('entry_date', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('entry_date', '<=', $request->date('to')))
            ->when(trim($request->string('q')->toString()) !== '', function ($q) use ($request) {
                $s = trim($request->string('q')->toString());
                $q->where(function ($sub) use ($s) {
                    $sub->where('account_name', 'like', '%'.$s.'%')
                        ->orWhere('description', 'like', '%'.$s.'%')
                        ->orWhere('reference', 'like', '%'.$s.'%');
                });
            })
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get();

        $running = 0.0;
        $rows = $rowsRaw->map(function (PmAccountingEntry $e) use (&$running) {
            $debit = $e->entry_type === PmAccountingEntry::TYPE_DEBIT ? (float) $e->amount : 0.0;
            $credit = $e->entry_type === PmAccountingEntry::TYPE_CREDIT ? (float) $e->amount : 0.0;
            $running += $debit - $credit;

            return [
                $e->entry_date?->format('Y-m-d') ?? '—',
                $e->description ?: '—',
                PropertyMoney::kes($debit),
                PropertyMoney::kes($credit),
                PropertyMoney::kes($running),
                $e->reference ?: '—',
            ];
        })->all();

        $paginator = $this->paginateCollection($request, $rows, 50);

        return property_view('property.agent.accounting.reports.cash_book', [
            'columns' => ['Date', 'Description', 'Debit', 'Credit', 'Balance', 'Reference'],
            'tableRows' => $paginator->items(),
            'stats' => [
                ['label' => 'Rows', 'value' => (string) count($rows), 'hint' => 'Cash/Bank records'],
            ],
            'paginator' => $paginator,
            'filters' => ['from' => $request->input('from'), 'to' => $request->input('to'), 'q' => $request->input('q')],
        ]);
    }

    public function payroll(Request $request): View|StreamedResponse
    {
        $user = $request->user();
        $workspaceOwnerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $user->id];
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $filters = [
            'period' => trim((string) $request->query('period', '')),
            'status' => strtolower(trim((string) $request->query('status', ''))),
            'employee_id' => (int) $request->integer('employee_id'),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];
        $payrollSettingsRaw = PropertyPortalSetting::query()->where('key', 'property_payroll_settings')->value('value');
        $payrollRules = is_string($payrollSettingsRaw) ? (json_decode($payrollSettingsRaw, true) ?: []) : [];
        $payrollRules = [
            'attendance_hourly_pay_enabled' => (bool) ($payrollRules['attendance_hourly_pay_enabled'] ?? false),
            'absence_proration_enabled' => (bool) ($payrollRules['absence_proration_enabled'] ?? false),
            'overtime_multiplier' => (float) ($payrollRules['overtime_multiplier'] ?? 1.5),
        ];

        $runsQuery = AccountingPayrollPeriod::query()
            ->with(['createdByUser:id,name', 'postedByUser:id,name'])
            ->whereIn('agent_user_id', $workspaceOwnerIds);

        if ($filters['period'] !== '' && preg_match('/^\d{4}-\d{2}$/', $filters['period'])) {
            [$y, $m] = array_map('intval', explode('-', $filters['period']));
            $runsQuery->where('period_year', $y)->where('period_month', $m);
        }
        if (in_array($filters['status'], ['draft', 'approved', 'posted', 'reversed'], true)) {
            $runsQuery->where('status', $filters['status']);
        }
        if ($filters['from'] !== '') {
            $runsQuery->whereDate('period_start', '>=', $filters['from']);
        }
        if ($filters['to'] !== '') {
            $runsQuery->whereDate('period_end', '<=', $filters['to']);
        }
        if ($filters['employee_id'] > 0) {
            $runsQuery->whereHas('lines', fn ($q) => $q->where('employee_id', $filters['employee_id']));
        }

        $export = strtolower(trim((string) $request->query('export', '')));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            $runs = (clone $runsQuery)->orderByDesc('period_year')->orderByDesc('period_month')->orderByDesc('id')->limit(2000)->get();

            return TabularExport::stream(
                'payroll-runs-'.now()->format('Ymd_His'),
                ['Run', 'Period', 'Gross', 'Deductions', 'Net', 'Status', 'Created by', 'Posted at'],
                function () use ($runs) {
                    foreach ($runs as $run) {
                        yield [
                            (string) $run->id,
                            (string) ($run->label ?: ($run->period_start?->format('M Y') ?? '')),
                            number_format((float) $run->total_gross, 2, '.', ''),
                            number_format((float) $run->total_deductions, 2, '.', ''),
                            number_format((float) $run->total_net, 2, '.', ''),
                            (string) $run->status,
                            (string) ($run->createdByUser?->name ?? ''),
                            $run->posted_at?->format('Y-m-d H:i') ?? '',
                        ];
                    }
                },
                $export,
                [
                    'title' => 'Payroll runs',
                    'subtitle' => $runs->count().' run'.($runs->count() === 1 ? '' : 's'),
                ],
            );
        }

        $paginator = $runsQuery->orderByDesc('period_year')->orderByDesc('period_month')->orderByDesc('id')
            ->paginate(\App\Support\ListPageSize::resolve(request()->input('per_page'), 100))
            ->withQueryString();

        $baseScope = AccountingPayrollPeriod::query()->whereIn('agent_user_id', $workspaceOwnerIds);
        $thisMonthScope = (clone $baseScope)->whereBetween('period_start', [$monthStart, $monthEnd]);
        $employeesPaidThisMonth = AccountingPayrollLine::query()
            ->whereHas('period', function ($q) use ($workspaceOwnerIds, $monthStart, $monthEnd) {
                $q->whereIn('agent_user_id', $workspaceOwnerIds)
                    ->whereBetween('period_start', [$monthStart, $monthEnd]);
            })
            ->distinct('employee_id')
            ->count('employee_id');

        $rows = $paginator->getCollection()->map(function (AccountingPayrollPeriod $run) {
            $actions = [];
            $actions[] = '<a class="text-indigo-600 hover:text-indigo-700 font-medium" href="'.route('property.accounting.payroll.show', ['period' => $run->id]).'">View run</a>';
            if ($run->status === AccountingPayrollPeriod::STATUS_DRAFT) {
                $actions[] = '<form method="post" action="'.route('property.accounting.payroll.approve', ['period' => $run->id]).'" style="display:inline;">'.csrf_field().'<button class="text-emerald-700 hover:text-emerald-800 font-medium" type="submit">Approve run</button></form>';
            }
            if ($run->status === AccountingPayrollPeriod::STATUS_APPROVED) {
                $actions[] = '<form method="post" action="'.route('property.accounting.payroll.post', ['period' => $run->id]).'" style="display:inline;">'.csrf_field().'<button class="text-blue-700 hover:text-blue-800 font-medium" type="submit">Post to accounting</button></form>';
            }
            if ($run->status === AccountingPayrollPeriod::STATUS_POSTED) {
                $actions[] = '<form method="post" action="'.route('property.accounting.payroll.reverse', ['period' => $run->id]).'" style="display:inline;">'.csrf_field().'<button class="text-rose-700 hover:text-rose-800 font-medium" type="submit">Reverse</button></form>';
            }
            $actions[] = '<a class="text-slate-700 hover:text-slate-900 font-medium" href="'.route('property.accounting.payroll.export', ['period' => $run->id]).'">Export</a>';
            return [
                '#'.$run->id,
                $run->label ?: ($run->period_start?->format('M Y') ?? '—'),
                PropertyMoney::kes((float) $run->total_gross),
                PropertyMoney::kes((float) $run->total_deductions),
                PropertyMoney::kes((float) $run->total_net),
                ucfirst((string) $run->status),
                $run->createdByUser?->name ?? '—',
                $run->posted_at?->format('Y-m-d H:i') ?? '—',
                new HtmlString(implode(' <span class="text-slate-300">|</span> ', $actions)),
            ];
        })->all();

        return property_view('property.agent.accounting.payroll.index', [
            'stats' => [
                ['label' => 'Employees Paid (this month)', 'value' => (string) $employeesPaidThisMonth, 'hint' => 'Distinct employees'],
                ['label' => 'Total Payroll (this month)', 'value' => PropertyMoney::kes((float) (clone $thisMonthScope)->sum('total_gross')), 'hint' => 'Gross payroll'],
                ['label' => 'Pending Payroll Runs', 'value' => (string) (clone $baseScope)->whereIn('status', ['draft', 'approved'])->count(), 'hint' => 'Awaiting posting'],
                ['label' => 'Posted Payroll Runs', 'value' => (string) (clone $baseScope)->where('status', 'posted')->count(), 'hint' => 'Finalized'],
                ['label' => 'Payroll Expense (this month)', 'value' => PropertyMoney::kes((float) (clone $thisMonthScope)->sum('total_gross')), 'hint' => 'Debited to expense'],
            ],
            'columns' => ['Run ID', 'Period', 'Total Gross', 'Total Deductions', 'Net Pay', 'Status', 'Created By', 'Posted At', 'Actions'],
            'tableRows' => $rows,
            'paginator' => $paginator,
            'employees' => Employee::query()->with(['assignedProperties:id,name', 'payComponents' => fn ($q) => $q->where('is_active', true)->whereDate('effective_from', '<=', now()->endOfMonth())->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', now()->startOfMonth()))])->whereIn('agent_user_id', $workspaceOwnerIds)->orderBy('first_name')->orderBy('last_name')->get([
            'id', 'first_name', 'last_name', 'email', 'pay_basis', 'pay_rate', 'pay_frequency', 'tax_residency',
                'additional_pension_contribution', 'post_retirement_medical_fund', 'mortgage_interest', 'insurance_premiums',
            ]),
            'runOptions' => (clone $baseScope)->orderByDesc('period_year')->orderByDesc('period_month')->limit(24)->get(['id', 'label', 'status']),
            'filters' => $filters,
            'payrollRules' => $payrollRules,
        ]);
    }

    public function payrollHrInputs(Request $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate([
            'period_month' => ['required', 'integer', 'between:1,12'],
            'period_year' => ['required', 'integer', 'between:2000,2200'],
        ]);
        $ownerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id];
        $employees = Employee::query()->whereIn('agent_user_id', $ownerIds)->get([
            'id', 'pay_basis', 'pay_rate', 'pay_frequency',
        ]);
        $summaries = app(PropertyPayrollHrInputs::class)->summarize(
            $employees,
            (int) $data['period_year'],
            (int) $data['period_month'],
            $request->user(),
        );
        $components = EmployeePayComponent::query()->whereIn('employee_id', $employees->pluck('id'))
            ->where('is_active', true)->whereDate('effective_from', '<=', Carbon::create((int) $data['period_year'], (int) $data['period_month'], 1)->endOfMonth()->toDateString())
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', Carbon::create((int) $data['period_year'], (int) $data['period_month'], 1)->startOfMonth()->toDateString()))
            ->get(['employee_id','property_id','label','amount','frequency','effective_from','effective_to'])
            ->groupBy('employee_id')->map(fn ($rows) => $rows->map(fn ($row) => [
                'property_id' => $row->property_id, 'label' => $row->label, 'amount' => (float) $row->amount,
                'frequency' => $row->frequency, 'effective_from' => $row->effective_from?->toDateString(),
            ])->values()->all());
        $finalSettlements = StaffFinalSettlement::query()->whereIn('employee_id', $employees->pluck('id'))
            ->where('status', 'approved')->whereYear('exit_date', (int) $data['period_year'])->whereMonth('exit_date', (int) $data['period_month'])
            ->get(['employee_id','salary_due','leave_encashment','notice_pay','other_pay','recoveries'])
            ->groupBy('employee_id')->map(fn ($rows) => $rows->map(fn ($row) => [
                'gross' => round((float) $row->salary_due + (float) $row->leave_encashment + (float) $row->notice_pay + (float) $row->other_pay, 2),
                'recoveries' => (float) $row->recoveries,
            ])->values()->all());

        return response()->json([
            'period' => sprintf('%04d-%02d', $data['period_year'], $data['period_month']),
            'summaries' => $summaries,
            'pay_components' => $components,
            'final_settlements' => $finalSettlements,
        ]);
    }

    public function payrollStore(Request $request): RedirectResponse
    {
        $user = $request->user();
        $agentUserId = AgentWorkspaceScope::ownerIdForNewRecord();
        $data = $request->validate([
            'period_month' => ['required', 'integer', 'min:1', 'max:12'],
            'period_year' => ['required', 'integer', 'min:2000', 'max:2200'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'action' => ['required', 'in:save_draft,approve'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.employee_id' => ['required', 'integer', 'distinct', 'exists:employees,id'],
            'lines.*.property_id' => ['nullable', 'integer'],
            'lines.*.basic_pay' => ['required', 'numeric', 'min:0'],
            'lines.*.allowances' => ['nullable', 'numeric', 'min:0'],
            'lines.*.deductions' => ['nullable', 'numeric', 'min:0'],
            'lines.*.apply_hr_unpaid_leave' => ['nullable', 'boolean'],
            'lines.*.apply_attendance_pay' => ['nullable', 'boolean'],
            'lines.*.apply_absence_proration' => ['nullable', 'boolean'],
        ]);

        $this->assertPayrollEmployeesInWorkspace($request, array_column($data['lines'], 'employee_id'));

        $periodMonth = (int) $data['period_month'];
        $periodYear = (int) $data['period_year'];
        $periodStart = Carbon::create($periodYear, $periodMonth, 1)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();
        $existing = AccountingPayrollPeriod::query()
            ->whereIn('agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [$agentUserId])
            ->where('period_month', $periodMonth)
            ->where('period_year', $periodYear)
            ->first();
        if ($existing && in_array((string) $existing->status, [AccountingPayrollPeriod::STATUS_POSTED, AccountingPayrollPeriod::STATUS_REVERSED], true)) {
            return back()->withErrors(['period_month' => 'This payroll period is already posted/reversed. Create a new period only by reversal workflow.'])->withInput();
        }

        $totals = ['gross' => 0.0, 'deductions' => 0.0, 'net' => 0.0];
        $rows = [];
        $employeeProfiles = Employee::query()->with('assignedProperties:id')->whereIn('id', array_map('intval', array_column($data['lines'], 'employee_id')))->get()->keyBy('id');
        $workspacePropertyIds = Property::query()->whereIn('agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [$agentUserId])->pluck('id')->map(fn ($id) => (int) $id)->all();
        $hrInputs = app(PropertyPayrollHrInputs::class)->summarize(
            $employeeProfiles->values(), $periodYear, $periodMonth, $user,
        );
        $payrollSettingsRaw = PropertyPortalSetting::query()->where('key', 'property_payroll_settings')->value('value');
        $payrollRules = is_string($payrollSettingsRaw) ? (json_decode($payrollSettingsRaw, true) ?: []) : [];
        $overtimeMultiplier = min(3, max(1, (float) ($payrollRules['overtime_multiplier'] ?? 1.5)));
        foreach ($data['lines'] as $lineIndex => $line) {
            $basic = (float) ($line['basic_pay'] ?? 0);
            $allowances = (float) ($line['allowances'] ?? 0);
            $recurringAllowance = 0.0;
            $gross = $basic + $allowances;
            $otherDeductions = (float) ($line['deductions'] ?? 0);
            $employee = $employeeProfiles->get((int) $line['employee_id']);
            $propertyId = (int) ($line['property_id'] ?? 0);
            if ($propertyId > 0 && (! in_array($propertyId, $workspacePropertyIds, true) || ! $employee?->assignedProperties?->contains('id', $propertyId))) {
                return back()->withErrors(["lines.$lineIndex.property_id" => 'Choose a property assigned to this employee in your workspace.'])->withInput();
            }
            $hrSummary = $hrInputs[(int) $line['employee_id']] ?? [];
            $periodMonthDate = Carbon::create($periodYear, $periodMonth, 1);
            $recurringAllowance = (float) EmployeePayComponent::query()->where('employee_id', (int) $line['employee_id'])
                ->where('is_active', true)->whereIn('component_type', ['allowance','benefit'])
                ->whereDate('effective_from', '<=', $periodEnd->toDateString())
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $periodStart->toDateString()))
                ->where(fn ($q) => $q->whereNull('property_id')->orWhere('property_id', $propertyId > 0 ? $propertyId : -1))
                ->get(['amount','frequency'])->sum(function (EmployeePayComponent $component) use ($periodMonthDate): float {
                    return match ($component->frequency) {
                        'weekly' => (float) $component->amount * 4.333333,
                        'one_off' => Carbon::parse($component->effective_from)->isSameMonth($periodMonthDate) ? (float) $component->amount : 0.0,
                        default => (float) $component->amount,
                    };
                });
            $finalSettlement = StaffFinalSettlement::query()->where('employee_id', (int) $line['employee_id'])
                ->where('agent_user_id', $agentUserId)->where('status', 'approved')
                ->whereYear('exit_date', $periodYear)->whereMonth('exit_date', $periodMonth)->lockForUpdate()->first();
            $finalSettlementGross = $finalSettlement ? round((float) $finalSettlement->salary_due + (float) $finalSettlement->leave_encashment + (float) $finalSettlement->notice_pay + (float) $finalSettlement->other_pay, 2) : 0.0;
            $finalSettlementRecovery = (float) ($finalSettlement?->recoveries ?? 0);
            $allowances += $recurringAllowance;
            $allowances += $finalSettlementGross;
            $otherDeductions += $finalSettlementRecovery;
            $gross = $basic + $allowances;
            $applyUnpaidLeave = filter_var($line['apply_hr_unpaid_leave'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $applyAttendancePay = filter_var($line['apply_attendance_pay'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $applyAbsenceProration = filter_var($line['apply_absence_proration'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $payBasis = strtolower((string) ($employee?->pay_basis ?? ''));
            $payFrequency = strtolower((string) ($employee?->pay_frequency ?? ''));
            $overtimePay = 0.0;
            if ($applyAttendancePay) {
                if (! ($payrollRules['attendance_hourly_pay_enabled'] ?? false) || $payBasis !== 'hourly') {
                    return back()->withErrors(['lines' => 'Attendance-based hourly pay is disabled or this employee is not set to an hourly rate.'])->withInput();
                }
                $hourlyRate = (float) ($employee?->pay_rate ?? 0);
                $hours = (float) ($hrSummary['hours_recorded'] ?? 0);
                $overtimeHours = (float) ($hrSummary['overtime_hours'] ?? 0);
                $regularHours = max(0, $hours - $overtimeHours);
                $basic = round($regularHours * $hourlyRate, 2);
                $overtimePay = round($overtimeHours * $hourlyRate * $overtimeMultiplier, 2);
                $gross = $basic + $overtimePay + $allowances;
            }
            $canProrateMonthly = strtolower((string) ($employee?->pay_basis ?? '')) === 'salary'
                && strtolower((string) ($employee?->pay_frequency ?? '')) === 'monthly';
            if ($applyUnpaidLeave && ! $canProrateMonthly) {
                return back()->withErrors(['lines' => 'Approved unpaid-leave proration is currently available only for monthly salaried employees.'])->withInput();
            }
            $unpaidLeaveDays = min((int) ($hrSummary['unpaid_leave_days'] ?? 0), (int) ($hrSummary['working_days_in_month'] ?? 0));
            $unpaidLeaveDeduction = $applyUnpaidLeave && $unpaidLeaveDays > 0 && (int) ($hrSummary['working_days_in_month'] ?? 0) > 0
                ? round(($basic / (int) $hrSummary['working_days_in_month']) * $unpaidLeaveDays, 2)
                : 0.0;
            $absenceDeduction = 0.0;
            if ($applyAbsenceProration) {
                if (! ($payrollRules['absence_proration_enabled'] ?? false)) {
                    return back()->withErrors(['lines' => 'Absence proration is disabled in Payroll settings.'])->withInput();
                }
                $absenceDays = (int) ($hrSummary['payable_absent_days'] ?? 0);
                if ($payBasis === 'salary' && $payFrequency === 'monthly') {
                    $absenceDeduction = (int) ($hrSummary['working_days_in_month'] ?? 0) > 0
                        ? round(($basic / (int) $hrSummary['working_days_in_month']) * $absenceDays, 2) : 0.0;
                } elseif ($payBasis === 'salary' && $payFrequency === 'weekly') {
                    $plannedShifts = (int) ($hrSummary['planned_shifts'] ?? 0);
                    $missedShifts = (int) ($hrSummary['missed_shifts'] ?? 0);
                    $absenceDeduction = $plannedShifts > 0 ? round(($basic / $plannedShifts) * $missedShifts, 2) : 0.0;
                } else {
                    return back()->withErrors(['lines' => 'Absence proration applies to monthly or weekly salaried employees only.'])->withInput();
                }
            }
            $gross = max(0, $gross - $unpaidLeaveDeduction - $absenceDeduction);
            $statutory = app(KenyaPayrollCalculator::class)->calculate(
                $gross,
                $periodStart,
                (string) ($employee?->tax_residency ?? 'resident') !== 'non_resident',
                [
                    'additional_pension_contribution' => $employee?->additional_pension_contribution ?? 0,
                    'post_retirement_medical_fund' => $employee?->post_retirement_medical_fund ?? 0,
                    'mortgage_interest' => $employee?->mortgage_interest ?? 0,
                    'insurance_premiums' => $employee?->insurance_premiums ?? 0,
                ],
            );
            $statutory['hr_period_summary'] = [
                ...$hrSummary,
                'final_settlement_gross' => $finalSettlementGross,
                'final_settlement_recoveries' => $finalSettlementRecovery,
                'unpaid_leave_deduction_applied' => round($unpaidLeaveDeduction, 2),
                'absence_deduction_applied' => round($absenceDeduction, 2),
                'overtime_hours_paid' => $applyAttendancePay ? (float) ($hrSummary['overtime_hours'] ?? 0) : 0.0,
                'overtime_pay_applied' => round($overtimePay, 2),
                'overtime_multiplier' => $overtimeMultiplier,
            ];
            $deductions = (float) $statutory['employee_statutory_total'] + $otherDeductions;
            $net = $gross - $deductions;
            if ($gross <= 0 || $net < 0) {
                return back()->withErrors(['lines' => 'Each line must have positive gross and non-negative net pay.'])->withInput();
            }
            $rows[] = [
                'employee_id' => (int) $line['employee_id'],
                'property_id' => $propertyId ?: null,
                'basic_pay' => $basic,
                'allowances' => $allowances,
                'gross_pay' => $gross,
                'deductions' => $deductions,
                'other_deductions' => $otherDeductions,
                'statutory_breakdown' => $statutory,
                'net_pay' => $net,
            ];
            $totals['gross'] += $gross;
            $totals['deductions'] += $deductions;
            $totals['net'] += $net;
        }

        $targetStatus = match ((string) $data['action']) {
            'approve' => AccountingPayrollPeriod::STATUS_APPROVED,
            default => AccountingPayrollPeriod::STATUS_DRAFT,
        };

        $period = DB::transaction(function () use ($existing, $agentUserId, $user, $periodStart, $periodEnd, $periodMonth, $periodYear, $data, $rows, $totals, $targetStatus) {
            $period = $existing ?: new AccountingPayrollPeriod();
            if ($period->exists && ! in_array($period->status, [AccountingPayrollPeriod::STATUS_DRAFT, AccountingPayrollPeriod::STATUS_APPROVED], true)) {
                abort(422, 'Posted/reversed payroll runs are not editable.');
            }
            $period->fill([
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'period_month' => $periodMonth,
                'period_year' => $periodYear,
                'label' => $periodStart->format('F Y'),
                'status' => $targetStatus,
                'notes' => $data['notes'] ?? null,
                'total_gross' => $totals['gross'],
                'total_deductions' => $totals['deductions'],
                'total_net' => $totals['net'],
                'agent_user_id' => $agentUserId,
                'created_by' => $period->created_by ?: $user->id,
            ]);
            if ($targetStatus === AccountingPayrollPeriod::STATUS_APPROVED) {
                $period->approved_by = $user->id;
                $period->approved_at = now();
            }
            $period->save();

            $period->lines()->delete();
            foreach ($rows as $line) {
                $period->lines()->create([
                    ...$line,
                    'payslip_number' => 'PSL-'.$periodYear.str_pad((string) $periodMonth, 2, '0', STR_PAD_LEFT).'-'.$line['employee_id'],
                ]);
            }

            return $period->fresh(['lines']);
        });

        return redirect()->route('property.accounting.payroll.show', ['period' => $period->id])->with('success', $targetStatus === AccountingPayrollPeriod::STATUS_APPROVED ? 'Payroll run saved and approved.' : 'Payroll run saved as draft.');
    }

    public function exportTrialBalanceCsv(Request $request): StreamedResponse
    {
        $from = $request->date('from')?->toDateString();
        $asAt = $request->date('as_at')?->toDateString() ?? now()->toDateString();
        $q = trim($request->string('q')->toString());
        $category = strtolower(trim($request->string('category')->toString()));
        $onlyImbalanced = $request->boolean('only_imbalanced');
        $sort = strtolower(trim($request->string('sort')->toString()));
        $sort = in_array($sort, ['account', 'category', 'debit', 'credit', 'balance'], true) ? $sort : 'account';
        $dir = strtolower(trim($request->string('dir')->toString())) === 'desc' ? 'desc' : 'asc';

        $entries = PmAccountingEntry::query()->whereDate('entry_date', '<=', $asAt);
        if ($from) {
            $entries->whereDate('entry_date', '>=', $from);
        }
        if ($q !== '') {
            $entries->where('account_name', 'like', '%'.$q.'%');
        }
        $grouped = $entries->get()->groupBy('account_name');
        $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));
        $headers = ['Account', 'Type', 'Debit', 'Credit', 'Balance'];
        $accounts = $grouped->map(function ($group, $accountName) {
                $byCategory = $group->groupBy('category')->map(fn ($g) => (float) $g->sum('amount'));
                $dominantCategory = (string) ($byCategory->sortDesc()->keys()->first() ?? '');
                $debit = (float) $group->where('entry_type', PmAccountingEntry::TYPE_DEBIT)->sum('amount');
                $credit = (float) $group->where('entry_type', PmAccountingEntry::TYPE_CREDIT)->sum('amount');
                return ['account' => (string) $accountName, 'category' => $dominantCategory, 'debit' => $debit, 'credit' => $credit, 'balance' => $debit - $credit];
            })
            ->filter(fn (array $row) => ($category === '' || $row['category'] === $category) && (! $onlyImbalanced || abs($row['balance']) > 0.0001))
            ->sortBy($sort, SORT_NATURAL | SORT_FLAG_CASE, $dir === 'desc')
            ->values();
        $rowsClosure = function () use ($accounts) {
            foreach ($accounts as $account) {
                yield [$account['account'], $account['category'], (string) $account['debit'], (string) $account['credit'], (string) $account['balance']];
            }
        };

        return TabularExport::stream('property-accounting-trial-balance', $headers, $rowsClosure, $format);
    }

    public function exportIncomeStatementCsv(Request $request): StreamedResponse
    {
        $from = $request->date('from')?->toDateString() ?? now()->startOfMonth()->toDateString();
        $to = $request->date('to')?->toDateString() ?? now()->endOfMonth()->toDateString();
        $propertyId = (int) $request->integer('property_id');
        $queryBase = PmAccountingEntry::query()
            ->whereDate('entry_date', '>=', $from)
            ->whereDate('entry_date', '<=', $to);
        if ($propertyId > 0) {
            $queryBase->where('property_id', $propertyId);
        }
        $income = (float) (clone $queryBase)->where('category', PmAccountingEntry::CATEGORY_INCOME)->where('entry_type', PmAccountingEntry::TYPE_CREDIT)->sum('amount');
        $expenses = (float) (clone $queryBase)->where('category', PmAccountingEntry::CATEGORY_EXPENSE)->where('entry_type', PmAccountingEntry::TYPE_DEBIT)->sum('amount');
        $incomeLines = (clone $queryBase)
            ->where('category', PmAccountingEntry::CATEGORY_INCOME)
            ->where('entry_type', PmAccountingEntry::TYPE_CREDIT)
            ->selectRaw('account_name, COALESCE(SUM(amount),0) as total')
            ->groupBy('account_name')
            ->orderByDesc('total')
            ->get();
        $expenseLines = (clone $queryBase)
            ->where('category', PmAccountingEntry::CATEGORY_EXPENSE)
            ->where('entry_type', PmAccountingEntry::TYPE_DEBIT)
            ->selectRaw('account_name, COALESCE(SUM(amount),0) as total')
            ->groupBy('account_name')
            ->orderByDesc('total')
            ->get();
        $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));
        $headers = ['Section', 'Line', 'Amount'];
        $rowsClosure = function () use ($from, $to, $income, $expenses, $incomeLines, $expenseLines) {
            yield ['Period', $from.' to '.$to, ''];
            yield ['Summary', 'Income', (string) $income];
            foreach ($incomeLines as $line) {
                yield ['Income breakdown', (string) $line->account_name, (string) $line->total];
            }
            yield ['Summary', 'Expenses', (string) $expenses];
            foreach ($expenseLines as $line) {
                yield ['Expense breakdown', (string) $line->account_name, (string) $line->total];
            }
            yield ['Summary', 'Net / NOI', (string) ($income - $expenses)];
        };

        return TabularExport::stream('property-accounting-income-statement', $headers, $rowsClosure, $format);
    }

    public function exportCashBookCsv(Request $request): StreamedResponse
    {
        $rowsRaw = PmAccountingEntry::query()
            ->where('account_name', 'like', '%cash%')
            ->orWhere('account_name', 'like', '%bank%')
            ->when($request->filled('from'), fn ($q) => $q->whereDate('entry_date', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('entry_date', '<=', $request->date('to')))
            ->when(trim($request->string('q')->toString()) !== '', function ($q) use ($request) {
                $s = trim($request->string('q')->toString());
                $q->where(function ($sub) use ($s) {
                    $sub->where('account_name', 'like', '%'.$s.'%')
                        ->orWhere('description', 'like', '%'.$s.'%')
                        ->orWhere('reference', 'like', '%'.$s.'%');
                });
            })
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get();
        $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));
        $headers = ['Date', 'Account', 'Description', 'Debit', 'Credit', 'Running balance'];
        $rowsClosure = function () use ($rowsRaw) {
            $running = 0.0;
            foreach ($rowsRaw as $e) {
                $debit = $e->entry_type === PmAccountingEntry::TYPE_DEBIT ? (float) $e->amount : 0.0;
                $credit = $e->entry_type === PmAccountingEntry::TYPE_CREDIT ? (float) $e->amount : 0.0;
                $running += $debit - $credit;
                yield [
                    $e->entry_date?->format('Y-m-d') ?? '',
                    $e->account_name,
                    $e->description ?? '',
                    (string) $debit,
                    (string) $credit,
                    (string) $running,
                ];
            }
        };

        return TabularExport::stream('property-accounting-cash-book', $headers, $rowsClosure, $format);
    }

    public function payrollPayslips(Request $request): View
    {
        $workspaceOwnerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) ($request->user()->id ?? 0)];
        $filters = [
            'period' => trim((string) $request->query('period', '')),
            'employee_id' => (int) $request->integer('employee_id'),
            'status' => strtolower(trim((string) $request->query('status', ''))),
            'payroll_run_id' => (int) $request->integer('payroll_run_id'),
            'payment_status' => strtolower(trim((string) $request->query('payment_status', ''))),
            'q' => trim($request->string('q')->toString()),
        ];

        $query = AccountingPayrollLine::query()
            ->with(['employee', 'period.journalBatch'])
            ->whereHas('period', function ($q) use ($workspaceOwnerIds) {
                $q->whereIn('agent_user_id', $workspaceOwnerIds);
            })
            ->when($filters['period'] !== '' && preg_match('/^\d{4}-\d{2}$/', $filters['period']), function ($q) use ($filters) {
                [$year, $month] = array_map('intval', explode('-', $filters['period']));
                $q->whereHas('period', fn ($pq) => $pq->where('period_year', $year)->where('period_month', $month));
            })
            ->when($filters['employee_id'] > 0, fn ($q) => $q->where('employee_id', $filters['employee_id']))
            ->when($filters['payroll_run_id'] > 0, fn ($q) => $q->where('accounting_payroll_period_id', $filters['payroll_run_id']))
            ->when(in_array($filters['payment_status'], ['paid', 'unpaid'], true), fn ($q) => $q->where('payment_status', $filters['payment_status']))
            ->when(in_array($filters['status'], ['draft', 'approved', 'posted', 'paid', 'reversed'], true), function ($q) use ($filters) {
                if ($filters['status'] === 'paid') {
                    $q->where('payment_status', 'paid')
                        ->whereHas('period', fn ($pq) => $pq->where('status', AccountingPayrollPeriod::STATUS_POSTED));
                    return;
                }
                $q->whereHas('period', fn ($pq) => $pq->where('status', $filters['status']));
            })
            ->when($filters['q'] !== '', function ($q) use ($filters) {
                $s = $filters['q'];
                $q->where(function ($sq) use ($s) {
                    $sq->where('payslip_number', 'like', '%'.$s.'%')
                        ->orWhere('payment_reference', 'like', '%'.$s.'%')
                        ->orWhereHas('employee', function ($eq) use ($s) {
                            $eq->whereRaw("CONCAT(COALESCE(first_name,''), ' ', COALESCE(last_name,'')) like ?", ['%'.$s.'%'])
                                ->orWhere('email', 'like', '%'.$s.'%');
                        });
                });
            })
            ->orderByDesc('id');

        $summaryBase = clone $query;
        $paginator = $query->paginate(\App\Support\ListPageSize::resolve(request()->input('per_page'), 100))->withQueryString();
        $rows = $paginator->getCollection()->map(function (AccountingPayrollLine $line) {
            $period = $line->period;
            $derivedStatus = (string) ($period?->status ?? 'draft');
            if ($derivedStatus === AccountingPayrollPeriod::STATUS_POSTED && (string) $line->payment_status === 'paid') {
                $derivedStatus = 'paid';
            }
            $journalBatchCell = $period?->journal_batch_id
                ? new HtmlString('<a class="text-indigo-600 hover:text-indigo-700 font-medium" href="'.route('property.accounting.entries.show', ['batch' => $period->journal_batch_id]).'">#'.$period->journal_batch_id.'</a>')
                : '—';
            $actionBits = [
                '<a class="text-indigo-600 hover:text-indigo-700 font-medium" href="'.route('property.accounting.payroll.lines.payslip.show', ['period' => $line->accounting_payroll_period_id, 'line' => $line->id]).'">View</a>',
                '<a class="text-slate-700 hover:text-slate-900 font-medium" href="'.route('property.accounting.payroll.lines.payslip.download', ['period' => $line->accounting_payroll_period_id, 'line' => $line->id]).'">Download PDF</a>',
            ];
            if ($period?->journal_batch_id) {
                $actionBits[] = '<a class="text-blue-700 hover:text-blue-800 font-medium" href="'.route('property.accounting.entries.show', ['batch' => $period->journal_batch_id]).'">View Journal</a>';
            }
            if ((string) $period?->status === AccountingPayrollPeriod::STATUS_POSTED) {
                if ((string) $line->payment_status !== 'paid') {
                    $actionBits[] = '<form method="post" action="'.route('property.accounting.payroll.lines.payment.update', ['period' => $line->accounting_payroll_period_id, 'line' => $line->id]).'" style="display:inline-flex;gap:4px;align-items:center;">'
                        .csrf_field()
                        .'<input type="hidden" name="payment_status" value="paid" />'
                        .'<input type="date" name="payment_date" value="'.now()->toDateString().'" class="rounded border border-slate-200 px-1 py-0.5 text-xs" />'
                        .'<input type="text" name="payment_reference" placeholder="Ref" class="rounded border border-slate-200 px-1 py-0.5 text-xs w-24" />'
                        .'<button class="text-emerald-700 hover:text-emerald-800 font-medium" type="submit">Mark paid</button></form>';
                } else {
                    $actionBits[] = '<form method="post" action="'.route('property.accounting.payroll.lines.payment.update', ['period' => $line->accounting_payroll_period_id, 'line' => $line->id]).'" style="display:inline;">'
                        .csrf_field()
                        .'<input type="hidden" name="payment_status" value="unpaid" />'
                        .'<button class="text-amber-700 hover:text-amber-800 font-medium" type="submit">Mark unpaid</button></form>';
                }
                $actionBits[] = '<form method="post" action="'.route('property.accounting.payroll.reverse', ['period' => $line->accounting_payroll_period_id]).'" style="display:inline;">'.csrf_field().'<button class="text-rose-700 hover:text-rose-800 font-medium" type="submit">Reverse</button></form>';
            }
            return [
                (string) ($line->employee?->full_name ?: 'Employee #'.$line->employee_id),
                (string) ($period?->label ?: '—'),
                PropertyMoney::kes((float) $line->gross_pay),
                PropertyMoney::kes((float) $line->deductions),
                PropertyMoney::kes((float) $line->net_pay),
                ucfirst($derivedStatus),
                '#'.(string) ($line->accounting_payroll_period_id),
                $journalBatchCell,
                (string) ((string) $line->payment_status === 'paid'
                    ? ('Paid'.($line->payment_date ? ' '.$line->payment_date->format('Y-m-d') : '').($line->payment_reference ? ' ('.$line->payment_reference.')' : ''))
                    : 'Unpaid'),
                new HtmlString(implode(' <span class="text-slate-300">|</span> ', $actionBits)),
            ];
        })->all();

        $employees = Employee::query()->whereIn('agent_user_id', $workspaceOwnerIds)->orderBy('first_name')->orderBy('last_name')->get(['id', 'first_name', 'last_name']);
        $runOptions = AccountingPayrollPeriod::query()
            ->whereIn('agent_user_id', $workspaceOwnerIds)
            ->orderByDesc('period_year')
            ->orderByDesc('period_month')
            ->limit(60)
            ->get(['id', 'label', 'status']);

        return property_view('property.agent.accounting.payroll.payslips', [
            'stats' => [
                ['label' => 'Total Payslips', 'value' => (string) (clone $summaryBase)->count(), 'hint' => 'Filtered result'],
                ['label' => 'Total Gross', 'value' => PropertyMoney::kes((float) (clone $summaryBase)->sum('gross_pay')), 'hint' => 'Payroll gross'],
                ['label' => 'Total Deductions', 'value' => PropertyMoney::kes((float) (clone $summaryBase)->sum('deductions')), 'hint' => 'Statutory/other'],
                ['label' => 'Total Net', 'value' => PropertyMoney::kes((float) (clone $summaryBase)->sum('net_pay')), 'hint' => 'Payable to staff'],
                ['label' => 'Posted Payslips', 'value' => (string) (clone $summaryBase)->whereHas('period', fn ($q) => $q->where('status', AccountingPayrollPeriod::STATUS_POSTED))->count(), 'hint' => 'Linked to journals'],
                ['label' => 'Paid Payslips', 'value' => (string) (clone $summaryBase)->where('payment_status', 'paid')->count(), 'hint' => 'Cash settled'],
            ],
            'columns' => ['Employee', 'Period', 'Gross', 'Deductions', 'Net', 'Status', 'Payroll Run', 'Journal Batch', 'Payment Status', 'Actions'],
            'tableRows' => $rows,
            'paginator' => $paginator,
            'filters' => $filters,
            'employees' => $employees,
            'runOptions' => $runOptions,
        ]);
    }

    public function exportPayrollPayslipsCsv(Request $request): StreamedResponse
    {
        $ownerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) ($request->user()->id ?? 0)];
        $items = AccountingPayrollLine::query()
            ->with(['employee', 'period'])
            ->whereHas('period', fn ($q) => $q->whereIn('agent_user_id', $ownerIds))
            ->orderByDesc('id')
            ->limit(5000)
            ->get();
        $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));
        $headers = ['Payslip', 'Employee', 'Period', 'Gross', 'Deductions', 'Net', 'Run Status', 'Payment Status', 'Payment Date', 'Payment Reference'];
        $rowsClosure = function () use ($items) {
            foreach ($items as $line) {
                yield [
                    (string) ($line->payslip_number ?: ('PSL-'.$line->accounting_payroll_period_id.'-'.$line->id)),
                    (string) ($line->employee?->full_name ?: 'Employee #'.$line->employee_id),
                    (string) ($line->period?->label ?: ''),
                    (string) $line->gross_pay,
                    (string) $line->deductions,
                    (string) $line->net_pay,
                    (string) ($line->period?->status ?: 'draft'),
                    (string) ($line->payment_status ?: 'unpaid'),
                    $line->payment_date?->format('Y-m-d') ?? '',
                    (string) ($line->payment_reference ?? ''),
                ];
            }
        };

        return TabularExport::stream('property-accounting-payroll-payslip-ledger', $headers, $rowsClosure, $format);
    }

    public function payrollSettings(): View
    {
        $raw = PropertyPortalSetting::query()->where('key', 'property_payroll_settings')->value('value');
        $settings = is_string($raw) ? (json_decode($raw, true) ?: []) : [];

        return property_view('property.agent.accounting.payroll.settings', [
            'settings' => $settings,
        ]);
    }

    public function payrollSettingsSave(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'expense_account' => ['required', 'string', 'max:120'],
            'payable_account' => ['required', 'string', 'max:120'],
            'deductions_payable_account' => ['required', 'string', 'max:120'],
            'default_posting_day' => ['nullable', 'integer', 'min:1', 'max:28'],
            'lock_processed_periods' => ['nullable', 'boolean'],
            'attendance_hourly_pay_enabled' => ['nullable', 'boolean'],
            'absence_proration_enabled' => ['nullable', 'boolean'],
            'overtime_multiplier' => ['required', 'numeric', 'min:1', 'max:3'],
        ]);
        $data['lock_processed_periods'] = $request->boolean('lock_processed_periods');
        $data['attendance_hourly_pay_enabled'] = $request->boolean('attendance_hourly_pay_enabled');
        $data['absence_proration_enabled'] = $request->boolean('absence_proration_enabled');

        PropertyPortalSetting::query()->updateOrCreate(
            ['key' => 'property_payroll_settings'],
            ['value' => json_encode($data, JSON_UNESCAPED_UNICODE)]
        );

        return back()->with('success', 'Payroll settings saved.');
    }

    public function payrollShow(Request $request, AccountingPayrollPeriod $period): View
    {
        $this->ensurePayrollScope($request, $period);
        $period->load(['lines.employee', 'lines.property:id,name', 'createdByUser:id,name', 'approvedByUser:id,name', 'postedByUser:id,name', 'reversedByUser:id,name']);

        return property_view('property.agent.accounting.payroll.show', [
            'period' => $period,
            'totals' => [
                'gross' => (float) $period->total_gross,
                'deductions' => (float) $period->total_deductions,
                'net' => (float) $period->total_net,
            ],
            'b2cConfigured' => app(MpesaDarajaService::class)->isB2cConfigured(),
        ]);
    }

    public function payrollApprove(Request $request, AccountingPayrollPeriod $period): RedirectResponse
    {
        $this->ensurePayrollScope($request, $period);
        if ($period->status !== AccountingPayrollPeriod::STATUS_DRAFT) {
            return back()->withErrors(['payroll' => 'Only draft payroll runs can be approved.']);
        }
        $period->forceFill([
            'status' => AccountingPayrollPeriod::STATUS_APPROVED,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ])->save();

        return back()->with('success', 'Payroll run approved.');
    }

    public function payrollPost(Request $request, AccountingPayrollPeriod $period): RedirectResponse
    {
        $this->ensurePayrollScope($request, $period);
        return $this->postPayrollRun($request, $period);
    }

    public function payrollReverse(Request $request, AccountingPayrollPeriod $period): RedirectResponse
    {
        $this->ensurePayrollScope($request, $period);
        if ($period->status !== AccountingPayrollPeriod::STATUS_POSTED || ! $period->journal_batch_id) {
            return back()->withErrors(['payroll' => 'Only posted payroll runs can be reversed.']);
        }
        if ($period->reversal_journal_batch_id) {
            return back()->withErrors(['payroll' => 'Payroll run already reversed.']);
        }
        $batch = AccountingJournalBatch::query()->with('lines')->findOrFail($period->journal_batch_id);
        $periodLines = $period->lines()->get();
        $employerStatutory = (float) $periodLines->sum(fn (AccountingPayrollLine $line): float => (float) data_get($line->statutory_breakdown, 'employer_statutory_total', 0));
        $expenseAllocations = $this->payrollExpenseAllocations($periodLines);

        DB::transaction(function () use ($request, $period, $batch, $employerStatutory, $expenseAllocations): void {
            $reverse = AccountingJournalBatch::query()->create([
                'date' => now()->toDateString(),
                'description' => 'Payroll reversal for run #'.$period->id,
                'source_type' => 'payroll',
                'source_id' => $period->id,
                'event_type' => 'payroll_reversal',
                'source_key' => 'payroll_run_reversal',
                'status' => AccountingJournalBatch::STATUS_POSTED,
                'agent_user_id' => AgentWorkspaceScope::ownerIdForNewRecord(),
                'created_by' => $request->user()->id,
                'posted_by' => $request->user()->id,
                'posted_at' => now(),
                'reversed_from_batch_id' => $batch->id,
            ]);
            foreach ($batch->lines as $line) {
                AccountingJournalLine::query()->create([
                    'batch_id' => $reverse->id,
                    'date' => now()->toDateString(),
                    'account_id' => $line->account_id ?: $line->accounting_chart_account_id,
                    'accounting_chart_account_id' => $line->accounting_chart_account_id ?: $line->account_id,
                    'description' => 'Reversal: '.($line->description ?: 'Payroll run #'.$period->id),
                    'debit' => (float) $line->credit,
                    'credit' => (float) $line->debit,
                    'reference' => 'PAY-REV-'.$period->id,
                    'property_id' => $line->property_id,
                ]);
            }

            $this->mirrorPayrollToPmEntries(
                $request,
                (float) $period->total_gross + $employerStatutory,
                (float) $period->total_deductions + $employerStatutory,
                (float) $period->total_net,
                now()->toDateString(),
                'PAY-REV-'.$period->id,
                true,
                $expenseAllocations
            );

            $period->forceFill([
                'status' => AccountingPayrollPeriod::STATUS_REVERSED,
                'reversed_by' => $request->user()->id,
                'reversed_at' => now(),
                'reversal_journal_batch_id' => $reverse->id,
            ])->save();
        });

        return back()->with('success', 'Payroll run reversed with linked journal reversal.');
    }

    public function payrollExport(Request $request, AccountingPayrollPeriod $period): StreamedResponse
    {
        $this->ensurePayrollScope($request, $period);
        $period->load('lines.employee');
        $headers = ['Employee', 'Basic', 'Allowances', 'Gross', 'Deductions', 'Net'];

        return TabularExport::stream('payroll-run-'.$period->id, $headers, function () use ($period) {
            foreach ($period->lines as $line) {
                yield [
                    (string) ($line->employee?->full_name ?: 'Employee #'.$line->employee_id),
                    (string) $line->basic_pay,
                    (string) $line->allowances,
                    (string) $line->gross_pay,
                    (string) $line->deductions,
                    (string) $line->net_pay,
                ];
            }
        }, 'csv');
    }

    public function payrollP9Export(Request $request, int $year): StreamedResponse
    {
        abort_unless($year >= 2000 && $year <= 2200, 404);
        $ownerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id];
        $lines = AccountingPayrollLine::query()
            ->with(['employee', 'period'])
            ->whereHas('period', fn ($q) => $q->whereIn('agent_user_id', $ownerIds)->where('period_year', $year)->where('status', AccountingPayrollPeriod::STATUS_POSTED))
            ->get()
            ->groupBy('employee_id');
        $headers = ['Employee name', 'Employee KRA PIN'];
        foreach (range(1, 12) as $month) {
            $label = Carbon::create($year, $month, 1)->format('M');
            $headers[] = $label.' gross pay';
            $headers[] = $label.' taxable pay';
            $headers[] = $label.' tax charged';
            $headers[] = $label.' total reliefs (personal/insurance/AHL)';
            $headers[] = $label.' PAYE';
        }
        $headers = [...$headers, 'Annual gross pay', 'Annual taxable pay', 'Annual PAYE', 'Completeness'];

        return TabularExport::stream('p9-tax-deduction-card-'.$year, $headers, function () use ($lines, $year) {
            foreach ($lines as $employeeLines) {
                /** @var AccountingPayrollLine|null $first */
                $first = $employeeLines->first();
                if (! $first) continue;
                $monthMap = $employeeLines->keyBy(fn (AccountingPayrollLine $line): int => (int) $line->period->period_month);
                $row = [(string) ($first->employee?->full_name ?: 'Employee #'.$first->employee_id), (string) ($first->employee?->kra_pin ?? '')];
                $annualGross = $annualTaxable = $annualPaye = 0.0;
                $complete = true;
                foreach (range(1, 12) as $month) {
                    $line = $monthMap->get($month);
                    if (! $line || ! is_array($line->statutory_breakdown)) {
                    array_push($row, '', '', '', '', '');
                        $complete = false;
                        continue;
                    }
                    $gross = (float) $line->gross_pay;
                    $taxable = (float) data_get($line->statutory_breakdown, 'taxable_pay', 0);
                    $paye = (float) data_get($line->statutory_breakdown, 'paye', 0);
                    $taxCharged = (float) data_get($line->statutory_breakdown, 'paye_before_relief', 0);
                    $reliefs = (float) data_get($line->statutory_breakdown, 'personal_relief', 0)
                        + (float) data_get($line->statutory_breakdown, 'insurance_relief', 0)
                        + (float) data_get($line->statutory_breakdown, 'affordable_housing_relief', 0);
                    array_push($row, number_format($gross, 2, '.', ''), number_format($taxable, 2, '.', ''), number_format($taxCharged, 2, '.', ''), number_format($reliefs, 2, '.', ''), number_format($paye, 2, '.', ''));
                    $annualGross += $gross;
                    $annualTaxable += $taxable;
                    $annualPaye += $paye;
                }
                array_push($row, number_format($annualGross, 2, '.', ''), number_format($annualTaxable, 2, '.', ''), number_format($annualPaye, 2, '.', ''), $complete ? 'Complete' : 'Incomplete: missing posted monthly statutory snapshots');
                yield $row;
            }
        }, 'csv');
    }

    public function payrollLinePayslipShow(Request $request, AccountingPayrollPeriod $period, AccountingPayrollLine $line): View
    {
        $this->ensurePayrollScope($request, $period);
        abort_unless((int) $line->accounting_payroll_period_id === (int) $period->id, 404);
        $line->load('employee');

        [$companyName, $logoUrl, $entries] = $this->buildRunPayslipPayload($period, $line);

        return property_view('property.agent.accounting.payroll.payslip', [
            'reference' => $line->payslip_number ?: ('PSL-'.$period->id.'-'.$line->id),
            'entryDate' => $period->period_end?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'employeeName' => (string) ($line->employee?->full_name ?: 'Employee #'.$line->employee_id),
            'companyName' => $companyName,
            'companyLogoUrl' => $logoUrl,
            'basicPay' => (float) $line->basic_pay,
            'allowances' => (float) $line->allowances,
            'grossPay' => (float) $line->gross_pay,
            'deductions' => (float) $line->deductions,
            'otherDeductions' => (float) ($line->other_deductions ?? 0),
            'statutoryBreakdown' => is_array($line->statutory_breakdown) ? $line->statutory_breakdown : [],
            'netPay' => (float) $line->net_pay,
            'entries' => $entries,
        ]);
    }

    public function payrollLinePayslipDownload(Request $request, AccountingPayrollPeriod $period, AccountingPayrollLine $line): StreamedResponse
    {
        $this->ensurePayrollScope($request, $period);
        abort_unless((int) $line->accounting_payroll_period_id === (int) $period->id, 404);
        $line->load('employee');
        [$companyName, $logoUrl, $entries] = $this->buildRunPayslipPayload($period, $line);

        $pdf = app('dompdf.wrapper');
        $pdf->loadView('property.agent.accounting.payroll.payslip', [
            'reference' => $line->payslip_number ?: ('PSL-'.$period->id.'-'.$line->id),
            'entryDate' => $period->period_end?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'employeeName' => (string) ($line->employee?->full_name ?: 'Employee #'.$line->employee_id),
            'companyName' => $companyName,
            'companyLogoUrl' => $logoUrl,
            'basicPay' => (float) $line->basic_pay,
            'allowances' => (float) $line->allowances,
            'grossPay' => (float) $line->gross_pay,
            'deductions' => (float) $line->deductions,
            'otherDeductions' => (float) ($line->other_deductions ?? 0),
            'statutoryBreakdown' => is_array($line->statutory_breakdown) ? $line->statutory_breakdown : [],
            'netPay' => (float) $line->net_pay,
            'entries' => $entries,
        ]);

        return response()->streamDownload(
            static fn () => print($pdf->output()),
            ($line->payslip_number ?: ('payslip-'.$period->id.'-'.$line->id)).'.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }

    public function payrollLinePayslipEmail(Request $request, AccountingPayrollPeriod $period, AccountingPayrollLine $line): RedirectResponse
    {
        $this->ensurePayrollScope($request, $period);
        abort_unless((int) $line->accounting_payroll_period_id === (int) $period->id, 404);
        $line->load('employee');
        $employee = $line->employee;
        if (! $employee || ! $employee->email) {
            return back()->withErrors(['email' => 'Employee email is missing.']);
        }

        SendPayrollPayslipEmailJob::dispatch((int) $period->id, (int) $line->id);

        return back()->with('success', 'Payslip email queued for delivery.');
    }

    public function payrollPayslipsEmailAll(Request $request, AccountingPayrollPeriod $period): RedirectResponse
    {
        $this->ensurePayrollScope($request, $period);
        $period->load(['lines.employee']);

        $queued = 0;
        $skipped = 0;
        foreach ($period->lines as $line) {
            $employee = $line->employee;
            if (! $employee || ! $employee->email) {
                $skipped++;
                continue;
            }
            SendPayrollPayslipEmailJob::dispatch((int) $period->id, (int) $line->id);
            $queued++;
        }

        return back()->with('success', 'Payslips queued. Queued: '.$queued.', Skipped (missing email): '.$skipped.'.');
    }

    public function payrollLinePaymentUpdate(Request $request, AccountingPayrollPeriod $period, AccountingPayrollLine $line): RedirectResponse
    {
        $this->ensurePayrollScope($request, $period);
        abort_unless((int) $line->accounting_payroll_period_id === (int) $period->id, 404);
        if (! in_array((string) $period->status, [AccountingPayrollPeriod::STATUS_POSTED, AccountingPayrollPeriod::STATUS_REVERSED], true)) {
            return back()->withErrors(['payment' => 'Only posted payroll runs can be reconciled with payments.']);
        }
        if ((string) $period->status === AccountingPayrollPeriod::STATUS_REVERSED) {
            return back()->withErrors(['payment' => 'Reversed payroll runs cannot be marked as paid.']);
        }

        $data = $request->validate([
            'payment_status' => ['required', 'in:paid,unpaid'],
            'payment_date' => ['nullable', 'date'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
        ]);
        $isPaid = (string) $data['payment_status'] === 'paid';
        $line->forceFill([
            'payment_status' => $data['payment_status'],
            'payment_date' => $isPaid ? ($data['payment_date'] ?? now()->toDateString()) : null,
            'payment_reference' => $isPaid ? ($data['payment_reference'] ?? null) : null,
        ])->save();

        return back()->with('success', 'Payslip payment status updated.');
    }

    public function payrollLinePayViaMpesa(
        Request $request,
        AccountingPayrollPeriod $period,
        AccountingPayrollLine $line,
        PropertyB2cPayoutService $b2c
    ): RedirectResponse {
        $this->ensurePayrollScope($request, $period);
        abort_unless((int) $line->accounting_payroll_period_id === (int) $period->id, 404);

        $data = $request->validate([
            'mpesa_phone' => ['required', 'string', 'max:32'],
        ]);

        $line->loadMissing('employee');
        $phone = trim((string) $data['mpesa_phone']);
        if ($phone === '' && filled($line->employee?->phone)) {
            $phone = (string) $line->employee->phone;
        }

        $result = $b2c->initiatePayrollLine($period, $line, $phone, $request->user());
        if (! ($result['ok'] ?? false)) {
            return back()->withErrors(['mpesa_phone' => $result['message'] ?? 'B2C failed.'])->withInput();
        }

        return back()->with('success', 'M-Pesa B2C sent for '.$line->payslip_number.'. Status updates when Safaricom confirms.');
    }

    public function payrollEmployeeStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'accounting_payroll_period_id' => ['required', 'integer', 'exists:accounting_payroll_periods,id'],
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'basic_pay' => ['required', 'numeric', 'min:0'],
            'allowances' => ['nullable', 'numeric', 'min:0'],
            'deductions' => ['nullable', 'numeric', 'min:0'],
            'send_email' => ['nullable', 'boolean'],
        ]);

        $period = AccountingPayrollPeriod::query()->findOrFail((int) $data['accounting_payroll_period_id']);
        $this->ensurePayrollScope($request, $period);
        $this->assertPayrollEmployeesInWorkspace($request, [(int) $data['employee_id']]);
        if (! in_array((string) $period->status, [AccountingPayrollPeriod::STATUS_DRAFT, AccountingPayrollPeriod::STATUS_APPROVED], true)) {
            return back()->withErrors(['period' => 'Posted/reversed runs are not editable.'])->withInput();
        }

        $allowances = (float) ($data['allowances'] ?? 0);
        $basic = (float) $data['basic_pay'];
        $gross = $basic + $allowances;
        $otherDeductions = (float) ($data['deductions'] ?? 0);
        $employee = Employee::query()->findOrFail((int) $data['employee_id']);
        $statutory = app(KenyaPayrollCalculator::class)->calculate(
            $gross,
            Carbon::create((int) $period->period_year, (int) $period->period_month, 1),
            (string) ($employee->tax_residency ?? 'resident') !== 'non_resident',
            [
                'additional_pension_contribution' => $employee->additional_pension_contribution ?? 0,
                'post_retirement_medical_fund' => $employee->post_retirement_medical_fund ?? 0,
                'mortgage_interest' => $employee->mortgage_interest ?? 0,
                'insurance_premiums' => $employee->insurance_premiums ?? 0,
            ],
        );
        $deductions = (float) $statutory['employee_statutory_total'] + $otherDeductions;
        $net = $gross - $deductions;

        if ($net <= 0) {
            return back()->withErrors(['deductions' => 'Deductions cannot be equal to or exceed gross pay.'])->withInput();
        }

        $line = AccountingPayrollLine::query()->updateOrCreate(
            [
                'accounting_payroll_period_id' => $period->id,
                'employee_id' => (int) $data['employee_id'],
            ],
            [
                'basic_pay' => $basic,
                'allowances' => $allowances,
                'gross_pay' => $gross,
                'deductions' => $deductions,
                'other_deductions' => $otherDeductions,
                'statutory_breakdown' => $statutory,
                'net_pay' => $net,
                'payslip_number' => 'PSL-'.$period->period_year.str_pad((string) $period->period_month, 2, '0', STR_PAD_LEFT).'-'.$data['employee_id'],
            ]
        );
        $period->update([
            'total_gross' => (float) $period->lines()->sum('gross_pay'),
            'total_deductions' => (float) $period->lines()->sum('deductions'),
            'total_net' => (float) $period->lines()->sum('net_pay'),
        ]);

        if ($request->boolean('send_email')) {
            $employee = Employee::query()->find((int) $data['employee_id']);
            if ($employee && $employee->email) {
                Mail::raw(
                    'Payslip '.$line->payslip_number.' for '.$period->label.' | Net pay: '.PropertyMoney::kes((float) $line->net_pay),
                    fn ($mail) => $mail->to($employee->email)->subject('Payslip '.$period->label)
                );
                $line->forceFill(['email_sent_at' => now()])->save();
            }
        }

        return redirect()->route('property.accounting.payroll.show', ['period' => $period->id])->with('success', 'Payslip breakdown generated.');
    }

    public function payrollPayslipShow(string $reference): View
    {
        $entries = PmAccountingEntry::query()
            ->where('source_key', 'payroll_employee')
            ->where('reference', $reference)
            ->orderBy('id')
            ->get();

        abort_if($entries->isEmpty(), 404);

        $first = $entries->first();
        $meta = $this->parsePayrollEmployeeMeta((string) ($first?->description ?? ''));

        $gross = (float) $entries
            ->where('entry_type', PmAccountingEntry::TYPE_DEBIT)
            ->sum('amount');
        $credits = (float) $entries
            ->where('entry_type', PmAccountingEntry::TYPE_CREDIT)
            ->sum('amount');
        $deductions = max(0.0, $credits - (float) ($meta['net_pay'] ?? 0));
        $net = (float) ($meta['net_pay'] ?? ($gross - $deductions));
        $branding = \App\Support\Property\PropertyWorkspaceBranding::documentSnapshot(
            (int) ($request->user()?->id ?? 0) > 0 && strtolower((string) ($request->user()?->property_portal_role ?? '')) === 'agent'
                ? (int) $request->user()->id
                : null
        );
        $companyName = (string) ($branding['company_name'] ?? config('app.name', 'Property Management'));
        $logoUrl = trim((string) (($branding['logo_url'] ?? '') ?: ($branding['company_logo_url'] ?? ''))) ?: null;

        return property_view('property.agent.accounting.payroll.payslip', [
            'reference' => $reference,
            'entryDate' => $first?->entry_date?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'employeeName' => (string) ($meta['employee_name'] ?? 'Employee'),
            'companyName' => $companyName,
            'companyLogoUrl' => $logoUrl,
            'basicPay' => (float) ($meta['basic_pay'] ?? 0),
            'allowances' => (float) ($meta['allowances'] ?? 0),
            'grossPay' => $gross,
            'deductions' => $deductions,
            'netPay' => $net,
            'entries' => $entries,
        ]);
    }

    /**
     * @param array{employee_name:string,basic_pay:float,allowances:float,deductions:float,gross_pay:float,net_pay:float} $data
     */
    private function buildPayrollEmployeeMeta(array $data): string
    {
        return implode('|', [
            'PAYROLL_EMPLOYEE',
            'employee_name='.str_replace('|', ' ', $data['employee_name']),
            'basic_pay='.$data['basic_pay'],
            'allowances='.$data['allowances'],
            'deductions='.$data['deductions'],
            'gross_pay='.$data['gross_pay'],
            'net_pay='.$data['net_pay'],
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    private function parsePayrollEmployeeMeta(string $description): array
    {
        if (! str_starts_with($description, 'PAYROLL_EMPLOYEE|')) {
            return [];
        }

        $out = [];
        $parts = explode('|', $description);
        foreach ($parts as $part) {
            if (! str_contains($part, '=')) {
                continue;
            }
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            $out[$key] = is_numeric($value) ? (float) $value : $value;
        }

        return $out;
    }

    public function chartOfAccounts(Request $request): View
    {
        $user = $request->user();
        $agentId = (int) ($user?->id ?? 0);
        $q = trim($request->string('q')->toString());
        $type = strtolower(trim($request->string('type')->toString()));
        $status = strtolower(trim($request->string('status')->toString()));
        $systemFilter = strtolower(trim($request->string('system_filter')->toString()));
        $usageFilter = strtolower(trim($request->string('usage')->toString()));

        $query = AccountingChartAccount::query()
            ->with('parent')
            ->where(function ($sq) use ($agentId) {
                $sq->whereNull('agent_user_id')->orWhere('agent_user_id', $agentId);
            })
            ->orderBy('code');

        if ($q !== '') {
            $query->where(function ($sq) use ($q) {
                $sq->where('code', 'like', '%'.$q.'%')
                    ->orWhere('name', 'like', '%'.$q.'%');
            });
        }
        if (in_array($type, ['asset', 'liability', 'equity', 'income', 'expense'], true)) {
            $query->where(function ($q) use ($type) {
                $q->where('type', $type)->orWhere('account_type', $type);
            });
        }
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'disabled' || $status === 'inactive') {
            $query->where('is_active', false);
        }

        $controlledApproverAssignmentsAvailable = Schema::hasTable('accounting_controlled_account_approvers');
        if ($controlledApproverAssignmentsAvailable) {
            $query->with('controlledApprovers:id');
        }
        $accounts = $query->get();
        if (! $controlledApproverAssignmentsAvailable) {
            $accounts->each(fn (AccountingChartAccount $account) => $account->setRelation('controlledApprovers', collect()));
        }
        $accountIds = $accounts->pluck('id')->all();

        $journalStats = AccountingJournalLine::query()
            ->where(function ($q) use ($accountIds) {
                $q->whereIn('account_id', $accountIds)->orWhereIn('accounting_chart_account_id', $accountIds);
            })
            ->selectRaw('COALESCE(account_id, accounting_chart_account_id) as aid')
            ->selectRaw('COUNT(*) as tx_count')
            ->selectRaw('COALESCE(SUM(debit),0) as debit_total')
            ->selectRaw('COALESCE(SUM(credit),0) as credit_total')
            ->groupBy('aid')
            ->get()
            ->keyBy('aid');

        $accountNames = $accounts->pluck('name')->filter()->unique()->values()->all();
        $pmStats = $accountNames === []
            ? collect()
            : PmAccountingEntry::query()
                ->whereIn('account_name', $accountNames)
                ->selectRaw('account_name, COUNT(*) as tx_count')
                ->selectRaw("COALESCE(SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE 0 END),0) as debit_total")
                ->selectRaw("COALESCE(SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE 0 END),0) as credit_total")
                ->groupBy('account_name')
                ->get()
                ->keyBy('account_name');

        $accountMap = PropertyAccountingPostingService::accountMap();
        $protectedCodes = ['1100', '1200', '1250', '2100', '2200', '2260', '2300', '2350', '4100', '4200', '5101'];
        $protectedNameHints = ['cash', 'accounts receivable', 'landlord payable', 'tenant deposit', 'suspense', 'accounts payable', 'payroll payable', 'rental income', 'management fee', 'maintenance expense'];

        $typed = $accounts->map(function (AccountingChartAccount $a) use ($journalStats, $pmStats, $accountMap, $protectedCodes, $protectedNameHints) {
            $type = strtolower((string) ($a->type ?: $a->account_type));
            $j = $journalStats->get((int) $a->id);
            $p = $pmStats->get((string) $a->name);
            $debit = (float) ($j->debit_total ?? 0) + (float) ($p->debit_total ?? 0);
            $credit = (float) ($j->credit_total ?? 0) + (float) ($p->credit_total ?? 0);
            $txCount = (int) ($j->tx_count ?? 0) + (int) ($p->tx_count ?? 0);

            $usage = $this->resolveAccountUsage((string) $a->name, (string) $a->code, $accountMap, $type, $txCount);
            $nameLc = strtolower((string) $a->name);
            $isProtected = in_array((string) $a->code, $protectedCodes, true)
                || collect($protectedNameHints)->contains(fn ($h) => str_contains($nameLc, $h))
                || (bool) ($a->is_control_account ?? false)
                || (bool) ($a->is_controlled_account ?? false);
            $isSystem = is_null($a->agent_user_id) || $isProtected;
            $normal = strtolower((string) ($a->normal_balance ?: (($type === 'asset' || $type === 'expense') ? 'debit' : 'credit')));
            $balance = $normal === 'debit' ? ($debit - $credit) : ($credit - $debit);

            return [
                'model' => $a,
                'id' => (int) $a->id,
                'code' => (string) $a->code,
                'name' => (string) $a->name,
                'type' => $type,
                'parent_id' => $a->parent_id ? (int) $a->parent_id : null,
                'parent_name' => (string) optional($a->parent)->name,
                'balance' => $balance,
                'tx_count' => $txCount,
                'usage' => $usage,
                'is_active' => (bool) $a->is_active,
                'is_system' => $isSystem,
                'is_control' => (bool) ($a->is_control_account ?? false) || (bool) ($a->is_controlled_account ?? false),
                'is_protected' => $isProtected,
                'mapping_used' => in_array((string) $a->name, array_values($accountMap), true),
            ];
        });

        if ($systemFilter === 'system') {
            $typed = $typed->where('is_system', true)->values();
        } elseif ($systemFilter === 'custom') {
            $typed = $typed->where('is_system', false)->values();
        }
        if ($usageFilter !== '' && $usageFilter !== 'all') {
            $typed = $typed->filter(function (array $a) use ($usageFilter) {
                return collect($a['usage'])->contains(fn ($u) => strtolower((string) $u) === $usageFilter);
            })->values();
        }

        $typeOrder = ['asset', 'liability', 'equity', 'income', 'expense'];
        $groups = collect($typeOrder)->map(function (string $groupType) use ($typed) {
            $items = $typed->where('type', $groupType)->values();
            if ($items->isEmpty()) {
                return null;
            }
            $indexed = $items->keyBy('id')->all();
            $rows = $this->flattenAccountHierarchy($indexed, null, 0);
            return [
                'type' => $groupType,
                'label' => ucfirst($groupType).'s',
                'total_balance' => (float) $items->sum('balance'),
                'count' => $items->count(),
                'rows' => $rows,
            ];
        })->filter()->values();

        $summarySource = $typed;
        $summary = [
            'total_accounts' => $summarySource->count(),
            'assets_balance' => (float) $summarySource->where('type', 'asset')->sum('balance'),
            'liabilities_balance' => (float) $summarySource->where('type', 'liability')->sum('balance'),
            'income_balance' => (float) $summarySource->where('type', 'income')->sum('balance'),
            'expenses_balance' => (float) $summarySource->where('type', 'expense')->sum('balance'),
            'disabled_accounts' => (int) $summarySource->where('is_active', false)->count(),
        ];

        return property_view('property.agent.accounting.chart_accounts', [
            'groups' => $groups,
            'summary' => $summary,
            'typeOptions' => ['asset', 'liability', 'equity', 'income', 'expense'],
            'usageOptions' => ['invoice', 'payment', 'maintenance', 'payroll', 'landlord', 'deposit', 'manual'],
            'controlledApproverAssignmentsAvailable' => $controlledApproverAssignmentsAvailable,
            'approvalUsers' => User::query()
                ->whereIn('id', Employee::query()
                    ->whereIn('agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [AgentWorkspaceScope::ownerIdForNewRecord()])
                    ->whereNotNull('user_id')
                    ->pluck('user_id'))
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'filters' => [
                'q' => $q,
                'type' => $type,
                'status' => $status,
                'system_filter' => $systemFilter,
                'usage' => $usageFilter,
            ],
            'parentOptions' => $typed->map(fn ($a) => ['id' => $a['id'], 'label' => $a['code'].' - '.$a['name']])->values(),
        ]);
    }

    public function storeChartAccount(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:asset,liability,equity,income,expense'],
            'parent_id' => ['nullable', 'integer', 'exists:accounting_chart_accounts,id'],
            'normal_balance' => ['required', 'in:debit,credit'],
            'is_control_account' => ['nullable', 'boolean'],
            'is_controlled_account' => ['nullable', 'boolean'],
            'control_requires_approval' => ['nullable', 'boolean'],
            'control_always_require_approval' => ['nullable', 'boolean'],
            'control_threshold_enabled' => ['nullable', 'boolean'],
            'control_threshold_amount' => ['nullable', 'numeric', 'min:0'],
            'control_applies_to' => ['required', 'in:both,debit,credit'],
            'control_approval_type' => ['required', 'in:any,all,role'],
            'control_approval_role' => ['nullable', 'required_if:control_approval_type,role', 'string', 'max:80'],
            'approver_user_ids' => ['nullable', 'array'],
            'approver_user_ids.*' => ['integer', 'exists:users,id'],
            'default_usage' => ['nullable', 'string', 'max:50'],
            'status' => ['required', 'in:active,disabled'],
        ]);
        $this->validateControlledAccountApprovers($request, $data);

        $exists = AccountingChartAccount::query()
            ->where('code', $data['code'])
            ->where(function ($q) use ($request) {
                $q->whereNull('agent_user_id')->orWhereIn('agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [AgentWorkspaceScope::ownerIdForNewRecord()]);
            })
            ->exists();
        if ($exists) {
            return back()->withErrors(['code' => 'Account code already exists in this workspace.'])->withInput();
        }

        $account = AccountingChartAccount::query()->create([
            'code' => $data['code'],
            'name' => $data['name'],
            'type' => $data['type'],
            'account_type' => $data['type'],
            'parent_id' => $data['parent_id'] ?? null,
            'normal_balance' => $data['normal_balance'],
            'is_control_account' => $request->boolean('is_control_account'),
            'is_controlled_account' => $request->boolean('is_controlled_account') || $request->boolean('is_control_account') || $request->boolean('control_requires_approval') || $request->boolean('control_always_require_approval') || $request->boolean('control_threshold_enabled'),
            'control_requires_approval' => $request->boolean('control_requires_approval') || $request->boolean('control_always_require_approval') || $request->boolean('control_threshold_enabled'),
            'control_always_require_approval' => $request->boolean('control_always_require_approval'),
            'control_threshold_enabled' => $request->boolean('control_threshold_enabled'),
            'control_threshold_amount' => $data['control_threshold_amount'] ?? null,
            'control_applies_to' => $data['control_applies_to'],
            'control_approval_type' => $data['control_approval_type'],
            'control_approval_role' => $data['control_approval_role'] ?? null,
            'agent_user_id' => AgentWorkspaceScope::ownerIdForNewRecord(),
            'is_active' => $data['status'] === 'active',
            'module' => 'property',
        ]);
        $this->syncControlledAccountApprovers($account, $data['approver_user_ids'] ?? []);

        $usage = strtolower(trim((string) ($data['default_usage'] ?? '')));
        if ($usage !== '') {
            $raw = (string) PropertyPortalSetting::getWorkspaceValue('property_coa_usage_map_json', '{}');
            $map = json_decode($raw, true);
            $map = is_array($map) ? $map : [];
            $map[(string) $account->id] = $usage;
            PropertyPortalSetting::setWorkspaceValue('property_coa_usage_map_json', json_encode($map, JSON_UNESCAPED_UNICODE));
        }

        return back()->with('success', 'Account created successfully.');
    }

    /** @param array<int, int|string> $userIds */
    private function syncControlledAccountApprovers(AccountingChartAccount $account, array $userIds): void
    {
        $ids = collect($userIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if (! Schema::hasTable('accounting_controlled_account_approvers')) {
            if ($ids->isNotEmpty()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'approver_user_ids' => 'Named approvers are unavailable until the accounting approval migration is applied.',
                ]);
            }

            return;
        }
        if ($ids->isEmpty()) {
            $account->controlledApprovers()->sync([]);

            return;
        }

        $workspaceUserIds = Employee::query()
            ->whereIn('agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [AgentWorkspaceScope::ownerIdForNewRecord()])
            ->whereNotNull('user_id')
            ->whereIn('user_id', $ids)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id);

        if ($workspaceUserIds->count() !== $ids->count()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'approver_user_ids' => 'Choose approvers who belong to this workspace.',
            ]);
        }

        $account->controlledApprovers()->sync($workspaceUserIds->all());
    }

    /** @param array<string, mixed> $data */
    private function validateControlledAccountApprovers(Request $request, array $data): void
    {
        $type = (string) ($data['control_approval_type'] ?? 'any');
        $approvalEnabled = $request->boolean('control_requires_approval')
            || $request->boolean('control_always_require_approval')
            || $request->boolean('control_threshold_enabled');
        if ($approvalEnabled && $type !== 'role' && empty($data['approver_user_ids'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'approver_user_ids' => 'Select at least one named approver, or choose a specific role.',
            ]);
        }
        if ($request->boolean('control_threshold_enabled') && (float) ($data['control_threshold_amount'] ?? 0) <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'control_threshold_amount' => 'Enter a threshold greater than zero, or turn off the minimum amount rule.',
            ]);
        }

        $ids = collect($data['approver_user_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->unique();
        if ($ids->isNotEmpty()) {
            $eligibleCount = Employee::query()
                ->whereIn('agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [AgentWorkspaceScope::ownerIdForNewRecord()])
                ->whereIn('user_id', $ids)
                ->distinct('user_id')
                ->count('user_id');
            if ($eligibleCount !== $ids->count()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'approver_user_ids' => 'Choose approvers who belong to this workspace.',
                ]);
            }
        }
    }

    public function disableChartAccount(Request $request, AccountingChartAccount $account): RedirectResponse
    {
        $this->ensureChartAccountScope($request, $account);
        $request->validate([
            'confirm' => ['nullable', 'in:yes'],
            'tx_count' => ['nullable', 'integer', 'min:0'],
        ]);

        if ($this->isProtectedChartAccount($account)) {
            return back()->withErrors(['account' => 'This system/control account cannot be disabled.']);
        }

        $txCount = $this->chartAccountTransactionCount($account);
        if ($txCount > 0 && $request->input('confirm') !== 'yes') {
            return back()->withErrors(['account' => 'Account has transactions. Confirm disable first.']);
        }

        $account->is_active = false;
        $account->save();

        return back()->with('success', 'Account disabled.');
    }

    public function updateChartAccountApprovalControls(Request $request, AccountingChartAccount $account): RedirectResponse
    {
        $this->ensureChartAccountScope($request, $account);
        $data = $request->validate([
            'is_controlled_account' => ['nullable', 'boolean'],
            'control_requires_approval' => ['nullable', 'boolean'],
            'control_always_require_approval' => ['nullable', 'boolean'],
            'control_threshold_enabled' => ['nullable', 'boolean'],
            'control_threshold_amount' => ['nullable', 'numeric', 'min:0'],
            'control_applies_to' => ['required', 'in:both,debit,credit'],
            'control_approval_type' => ['required', 'in:any,all,role'],
            'control_approval_role' => ['nullable', 'required_if:control_approval_type,role', 'string', 'max:80'],
            'approver_user_ids' => ['nullable', 'array'],
            'approver_user_ids.*' => ['integer', 'exists:users,id'],
        ]);
        $this->validateControlledAccountApprovers($request, $data);

        $account->fill([
            'is_controlled_account' => $request->boolean('is_controlled_account') || $request->boolean('control_requires_approval') || $request->boolean('control_always_require_approval') || $request->boolean('control_threshold_enabled'),
            'control_requires_approval' => $request->boolean('control_requires_approval') || $request->boolean('control_always_require_approval') || $request->boolean('control_threshold_enabled'),
            'control_always_require_approval' => $request->boolean('control_always_require_approval'),
            'control_threshold_enabled' => $request->boolean('control_threshold_enabled'),
            'control_threshold_amount' => $data['control_threshold_amount'] ?? null,
            'control_applies_to' => $data['control_applies_to'],
            'control_approval_type' => $data['control_approval_type'],
            'control_approval_role' => $data['control_approval_role'] ?? null,
        ])->save();
        $this->syncControlledAccountApprovers($account, $data['approver_user_ids'] ?? []);

        return back()->with('success', 'Posting approval controls updated.');
    }

    public function updateChartAccount(Request $request, AccountingChartAccount $account): RedirectResponse
    {
        $this->ensureChartAccountScope($request, $account);
        if ($this->isProtectedChartAccount($account)) return back()->withErrors(['account' => 'Protected system/control accounts cannot be edited.']);
        if ($this->chartAccountTransactionCount($account) > 0) return back()->withErrors(['account' => 'Accounts with posted transactions cannot be edited; create a replacement and transfer the mapping instead.']);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:asset,liability,equity,income,expense'],
            'parent_id' => ['nullable', 'integer', 'exists:accounting_chart_accounts,id', 'not_in:'.$account->id],
            'normal_balance' => ['required', 'in:debit,credit'],
            'is_control_account' => ['nullable', 'boolean'],
            'is_controlled_account' => ['nullable', 'boolean'],
            'control_requires_approval' => ['nullable', 'boolean'],
            'control_always_require_approval' => ['nullable', 'boolean'],
            'control_threshold_enabled' => ['nullable', 'boolean'],
            'control_threshold_amount' => ['nullable', 'numeric', 'min:0'],
            'control_applies_to' => ['required', 'in:both,debit,credit'],
            'control_approval_type' => ['required', 'in:any,all,role'],
            'control_approval_role' => ['nullable', 'required_if:control_approval_type,role', 'string', 'max:80'],
            'approver_user_ids' => ['nullable', 'array'],
            'approver_user_ids.*' => ['integer', 'exists:users,id'],
            'default_usage' => ['nullable', 'in:invoice,payment,maintenance,payroll,landlord,deposit,manual'],
            'status' => ['required', 'in:active,disabled'],
        ]);
        $this->validateControlledAccountApprovers($request, $data);
        $duplicateCode = AccountingChartAccount::query()->where('code', $data['code'])->whereKeyNot($account->id)
            ->where(function ($q) { $q->whereNull('agent_user_id')->orWhereIn('agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [AgentWorkspaceScope::ownerIdForNewRecord()]); })->exists();
        if ($duplicateCode) return back()->withErrors(['code' => 'Account code already exists in this workspace.'])->withInput();
        if (! empty($data['parent_id'])) {
            $parent = AccountingChartAccount::query()->findOrFail((int) $data['parent_id']);
            $this->ensureChartAccountScope($request, $parent);
            if ($parent->isDescendantOf((int) $account->id)) return back()->withErrors(['parent_id' => 'An account cannot be moved under one of its descendants.'])->withInput();
        }
        $account->fill([
            'code' => $data['code'], 'name' => $data['name'], 'type' => $data['type'], 'account_type' => $data['type'],
            'parent_id' => $data['parent_id'] ?? null, 'normal_balance' => $data['normal_balance'],
            'is_control_account' => $request->boolean('is_control_account'), 'is_active' => $data['status'] === 'active',
            'is_controlled_account' => $request->boolean('is_controlled_account') || $request->boolean('is_control_account') || $request->boolean('control_requires_approval') || $request->boolean('control_always_require_approval') || $request->boolean('control_threshold_enabled'),
            'control_requires_approval' => $request->boolean('control_requires_approval') || $request->boolean('control_always_require_approval') || $request->boolean('control_threshold_enabled'),
            'control_always_require_approval' => $request->boolean('control_always_require_approval'),
            'control_threshold_enabled' => $request->boolean('control_threshold_enabled'),
            'control_threshold_amount' => $data['control_threshold_amount'] ?? null,
            'control_applies_to' => $data['control_applies_to'],
            'control_approval_type' => $data['control_approval_type'],
            'control_approval_role' => $data['control_approval_role'] ?? null,
        ])->save();
        $this->syncControlledAccountApprovers($account, $data['approver_user_ids'] ?? []);
        $raw = (string) PropertyPortalSetting::getWorkspaceValue('property_coa_usage_map_json', '{}');
        $map = json_decode($raw, true); $map = is_array($map) ? $map : [];
        $usage = trim((string) ($data['default_usage'] ?? ''));
        if ($usage === '') unset($map[(string) $account->id]); else $map[(string) $account->id] = $usage;
        PropertyPortalSetting::setWorkspaceValue('property_coa_usage_map_json', json_encode($map, JSON_UNESCAPED_UNICODE));

        return back()->with('success', 'Account updated.');
    }

    public function cloneChartAccount(Request $request, AccountingChartAccount $account): RedirectResponse
    {
        $this->ensureChartAccountScope($request, $account);
        $base = preg_replace('/[^0-9]/', '', (string) $account->code) ?: ((string) $account->code);
        $newCode = $base.'9';
        while (AccountingChartAccount::query()->where('code', $newCode)->exists()) {
            $newCode .= '9';
        }

        AccountingChartAccount::query()->create([
            'code' => $newCode,
            'name' => $account->name.' (Copy)',
            'type' => $account->type ?: $account->account_type,
            'account_type' => $account->type ?: $account->account_type,
            'parent_id' => $account->parent_id,
            'normal_balance' => $account->normal_balance,
            'is_control_account' => false,
            'agent_user_id' => AgentWorkspaceScope::ownerIdForNewRecord(),
            'is_active' => true,
            'module' => 'property',
        ]);

        return back()->with('success', 'Account cloned.');
    }

    public function setDefaultUsage(Request $request, AccountingChartAccount $account): RedirectResponse
    {
        $this->ensureChartAccountScope($request, $account);
        $data = $request->validate(['usage' => ['required', 'in:invoice,payment,maintenance,payroll,landlord,deposit,manual']]);
        $raw = (string) PropertyPortalSetting::getWorkspaceValue('property_coa_usage_map_json', '{}');
        $map = json_decode($raw, true);
        $map = is_array($map) ? $map : [];
        $map[(string) $account->id] = $data['usage'];
        PropertyPortalSetting::setWorkspaceValue('property_coa_usage_map_json', json_encode($map, JSON_UNESCAPED_UNICODE));

        return back()->with('success', 'Default usage mapping updated.');
    }

    public function exportChartOfAccounts(Request $request): StreamedResponse
    {
        $dataRequest = Request::create('/internal', 'GET', $request->query());
        $dataRequest->setUserResolver(fn () => $request->user());
        $view = $this->chartOfAccounts($dataRequest);
        $payload = $view->getData();
        $groups = collect($payload['groups'] ?? []);
        $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));

        return TabularExport::stream(
            'property-chart-of-accounts',
            ['Type', 'Code', 'Account Name', 'Parent', 'Balance', 'Usage', 'Status', 'Protection', 'Transactions'],
            function () use ($groups) {
                foreach ($groups as $group) {
                    foreach (($group['rows'] ?? []) as $row) {
                        yield [
                            (string) ($group['label'] ?? ''),
                            (string) ($row['code'] ?? ''),
                            str_repeat('  ', (int) ($row['level'] ?? 0)).(string) ($row['name'] ?? ''),
                            (string) ($row['parent_name'] ?? ''),
                            (string) ($row['balance'] ?? 0),
                            implode('|', (array) ($row['usage'] ?? [])),
                            ! empty($row['is_active']) ? 'active' : 'disabled',
                            ! empty($row['is_control']) ? 'control' : (! empty($row['is_system']) ? 'system' : 'custom'),
                            (string) ($row['tx_count'] ?? 0),
                        ];
                    }
                }
            },
            $format
        );
    }

    public function journalBatches(Request $request): View|StreamedResponse
    {
        $agentUserId = (int) $request->user()->id;
        $status = strtolower(trim($request->string('status')->toString()));
        $sourceType = trim($request->string('source_type')->toString());
        $from = $request->input('from');
        $to = $request->input('to');
        $propertyId = (int) $request->integer('property_id');
        $createdBy = (int) $request->integer('created_by');

        $batchQuery = AccountingJournalBatch::query()
            ->with(['createdByUser:id,name'])
            ->where('agent_user_id', $agentUserId);

        if (in_array($status, [AccountingJournalBatch::STATUS_DRAFT, AccountingJournalBatch::STATUS_POSTED, AccountingJournalBatch::STATUS_REVERSED], true)) {
            $batchQuery->where('status', $status);
        }
        if ($sourceType !== '') {
            $batchQuery->where('source_type', $sourceType);
        }
        if ($request->filled('from')) {
            $batchQuery->whereDate('date', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $batchQuery->whereDate('date', '<=', $request->date('to'));
        }
        if ($propertyId > 0) {
            $batchQuery->whereHas('lines', fn ($q) => $q->where('property_id', $propertyId));
        }
        if ($createdBy > 0) {
            $batchQuery->where('created_by', $createdBy);
        }

        $summaryQuery = clone $batchQuery;
        $summaryBatchIds = (clone $summaryQuery)->pluck('id')->all();
        $summaryTotals = ['debit' => 0.0, 'credit' => 0.0];
        if ($summaryBatchIds !== []) {
            $summaryTotals = (array) AccountingJournalLine::query()
                ->whereIn('batch_id', $summaryBatchIds)
                ->where('agent_user_id', $agentUserId)
                ->selectRaw('COALESCE(SUM(debit),0) as debit, COALESCE(SUM(credit),0) as credit')
                ->first()
                ?->toArray();
        }

        $summary = [
            'total_batches' => (int) (clone $summaryQuery)->count(),
            'total_debit' => (float) ($summaryTotals['debit'] ?? 0),
            'total_credit' => (float) ($summaryTotals['credit'] ?? 0),
            'posted_batches' => (int) (clone $summaryQuery)->where('status', AccountingJournalBatch::STATUS_POSTED)->count(),
            'reversed_batches' => (int) (clone $summaryQuery)->where('status', AccountingJournalBatch::STATUS_REVERSED)->count(),
        ];

        $export = strtolower(trim((string) $request->query('export', '')));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            $exportBatches = (clone $batchQuery)->orderByDesc('date')->orderByDesc('id')->limit(5000)->get();
            $exportIds = $exportBatches->pluck('id')->all();
            $exportTotals = collect();
            if ($exportIds !== []) {
                $exportTotals = AccountingJournalLine::query()
                    ->whereIn('batch_id', $exportIds)
                    ->where('agent_user_id', $agentUserId)
                    ->selectRaw('batch_id, COALESCE(SUM(debit),0) as debit_total, COALESCE(SUM(credit),0) as credit_total')
                    ->groupBy('batch_id')
                    ->get()
                    ->keyBy('batch_id');
            }

            return TabularExport::stream(
                'journal-batches-'.now()->format('Ymd_His'),
                ['Batch', 'Date', 'Source', 'Description', 'Debit', 'Credit', 'Status', 'Created by'],
                function () use ($exportBatches, $exportTotals) {
                    foreach ($exportBatches as $batch) {
                        $totals = $exportTotals->get($batch->id);
                        yield [
                            (string) $batch->id,
                            optional($batch->date)->format('Y-m-d') ?? '',
                            (string) ($batch->source_type ?? ''),
                            (string) ($batch->description ?? ''),
                            number_format((float) ($totals->debit_total ?? 0), 2, '.', ''),
                            number_format((float) ($totals->credit_total ?? 0), 2, '.', ''),
                            (string) ($batch->status ?? ''),
                            (string) ($batch->createdByUser?->name ?? ''),
                        ];
                    }
                },
                $export,
                [
                    'title' => 'Journal batches',
                    'subtitle' => $exportBatches->count().' batch'.($exportBatches->count() === 1 ? '' : 'es'),
                ],
            );
        }

        $batches = $batchQuery
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate(\App\Support\ListPageSize::resolve(request()->input('per_page'), 100))
            ->withQueryString();

        $batchIds = $batches->getCollection()->pluck('id')->all();
        $lineTotals = collect();
        $batchLines = collect();
        if ($batchIds !== []) {
            $lineTotals = AccountingJournalLine::query()
                ->whereIn('batch_id', $batchIds)
                ->where('agent_user_id', $agentUserId)
                ->selectRaw('batch_id, COALESCE(SUM(debit),0) as debit_total, COALESCE(SUM(credit),0) as credit_total')
                ->groupBy('batch_id')
                ->get()
                ->keyBy('batch_id');
            $batchLines = AccountingJournalLine::query()
                ->with(['structuredAccount:id,code,name'])
                ->whereIn('batch_id', $batchIds)
                ->where('agent_user_id', $agentUserId)
                ->orderBy('id')
                ->get()
                ->groupBy('batch_id');
        }

        $sourceTypes = AccountingJournalBatch::query()
            ->where('agent_user_id', $agentUserId)
            ->select('source_type')
            ->distinct()
            ->orderBy('source_type')
            ->pluck('source_type');

        $properties = Property::query()->orderBy('name')->get(['id', 'name']);
        $creators = DB::table('users')
            ->join('accounting_journal_batches', 'accounting_journal_batches.created_by', '=', 'users.id')
            ->where('accounting_journal_batches.agent_user_id', $agentUserId)
            ->selectRaw('users.id, users.name')
            ->distinct()
            ->orderBy('users.name')
            ->get();
        $accounts = AccountingChartAccount::query()
            ->where(function ($q) use ($agentUserId) {
                $q->whereNull('agent_user_id')->orWhere('agent_user_id', $agentUserId);
            })
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name']);
        $sourceLinks = [];
        foreach ($batches as $batch) {
            $sourceLinks[(int) $batch->id] = $this->resolveBatchSourceLink($batch);
        }

        return property_view('property.agent.accounting.journal_batches', [
            'batches' => $batches,
            'lineTotals' => $lineTotals,
            'batchLines' => $batchLines,
            'summary' => $summary,
            'sourceLinks' => $sourceLinks,
            'sourceTypes' => $sourceTypes,
            'properties' => $properties,
            'creators' => $creators,
            'accounts' => $accounts,
            'filters' => compact('status', 'sourceType', 'from', 'to', 'propertyId', 'createdBy'),
        ]);
    }

    public function exportJournalBatch(Request $request, AccountingJournalBatch $batch): StreamedResponse
    {
        $workspaceOwnerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id];
        abort_unless(in_array((int) $batch->agent_user_id, $workspaceOwnerIds, true), 403);

        $batch->load(['createdByUser:id,name', 'lines.structuredAccount:id,code,name']);

        return TabularExport::stream(
            'journal-batch-'.$batch->id,
            ['Batch ID', 'Date', 'Source', 'Status', 'Created By', 'Account Code', 'Account Name', 'Debit', 'Credit', 'Memo', 'Reference'],
            function () use ($batch) {
                foreach ($batch->lines as $line) {
                    $account = $line->structuredAccount;
                    yield [
                        (string) $batch->id,
                        optional($batch->date)->format('Y-m-d') ?? '',
                        (string) $batch->source_type,
                        (string) $batch->status,
                        (string) ($batch->createdByUser?->name ?? 'System'),
                        (string) ($account?->code ?? ''),
                        (string) ($account?->name ?? 'Unknown account'),
                        (string) ((float) $line->debit),
                        (string) ((float) $line->credit),
                        (string) ($line->memo ?? ''),
                        (string) ($line->reference ?? ''),
                    ];
                }
            },
            'csv'
        );
    }

    public function accountsReceivable(Request $request): View
    {
        $propertyId = (int) $request->integer('property_id');
        $tenantId = (int) $request->integer('tenant_id');
        $overdue = strtolower(trim($request->string('overdue')->toString()));
        $minBalance = (float) $request->input('min_balance', 0);
        $maxBalanceRaw = trim((string) $request->input('max_balance', ''));
        $maxBalance = is_numeric($maxBalanceRaw) ? (float) $maxBalanceRaw : null;

        $rows = PmInvoice::query()
            ->billableAr()
            ->with(['tenant', 'unit.property'])
            ->where('balance_due', '>', 0)
            ->when($propertyId > 0, fn ($q) => $q->whereHas('unit.property', fn ($sq) => $sq->where('id', $propertyId)))
            ->when($tenantId > 0, fn ($q) => $q->where('pm_tenant_id', $tenantId))
            ->when($overdue === 'overdue', fn ($q) => $q->where('due_date', '<', now()->toDateString()))
            ->when($overdue === 'current', fn ($q) => $q->where('due_date', '>=', now()->toDateString()))
            ->orderByDesc('due_date')
            ->paginate(\App\Support\ListPageSize::resolve(request()->input('per_page'), 100))
            ->withQueryString();

        if ($minBalance > 0 || $maxBalance !== null) {
            $rows->setCollection($rows->getCollection()->filter(function (PmInvoice $inv) use ($minBalance, $maxBalance) {
                $bal = (float) $inv->balance_due;
                if ($bal < $minBalance) {
                    return false;
                }
                if ($maxBalance !== null && $bal > $maxBalance) {
                    return false;
                }
                return true;
            })->values());
        }

        return property_view('property.agent.accounting.receivables_accounts', [
            'rows' => $rows,
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
            'tenants' => PmTenant::query()->orderBy('name')->get(['id', 'name']),
            'filters' => compact('propertyId', 'tenantId', 'overdue', 'minBalance', 'maxBalanceRaw'),
        ]);
    }

    public function tenantStatements(Request $request): View|StreamedResponse
    {
        $formulas = app(FinancialReportingFormulaService::class);
        $q = trim((string) $request->query('q', ''));
        $propertyId = max(0, (int) $request->query('property_id', 0));

        $tenantQuery = PmTenant::query()
            ->withCount('invoices')
            ->when($q !== '', function ($tenant) use ($q): void {
                $tenant->where(function ($w) use ($q): void {
                    $w->where('name', 'like', '%'.$q.'%')
                        ->orWhere('phone', 'like', '%'.$q.'%')
                        ->orWhere('account_number', 'like', '%'.$q.'%');
                });
            })
            ->when($propertyId > 0, function ($tenant) use ($propertyId): void {
                $tenant->whereHas('leases.units', fn ($unit) => $unit->where('property_units.property_id', $propertyId));
            })
            ->orderBy('name');

        $export = strtolower(trim((string) $request->query('export', '')));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            @set_time_limit(180);
            $exportTenants = (clone $tenantQuery)->limit(3000)->get();
            $statementTotals = $formulas->tenantStatementTotalsMap($exportTenants->modelKeys());

            return TabularExport::stream(
                'tenant-statements-'.now()->format('Ymd_His'),
                ['Tenant', 'Ac/No', 'Phone', 'Opening balance', 'Invoices', 'Payments', 'Closing balance'],
                function () use ($exportTenants, $statementTotals) {
                    foreach ($exportTenants as $tenant) {
                        $totals = $statementTotals[(int) $tenant->id] ?? ['collections' => 0.0, 'closing_balance' => 0.0];
                        yield [
                            (string) $tenant->name,
                            (string) ($tenant->account_number ?? ''),
                            (string) ($tenant->phone ?? ''),
                            '0.00',
                            (string) (int) ($tenant->invoices_count ?? 0),
                            number_format($totals['collections'], 2, '.', ''),
                            number_format($totals['closing_balance'], 2, '.', ''),
                        ];
                    }
                },
                $export,
                [
                    'title' => 'Tenant statements',
                    'subtitle' => $exportTenants->count().' tenant'.($exportTenants->count() === 1 ? '' : 's'),
                ],
            );
        }

        $tenants = $tenantQuery
            ->paginate(\App\Support\ListPageSize::resolve(request()->input('per_page'), 100))
            ->withQueryString();

        $statementTotals = $formulas->tenantStatementTotalsMap($tenants->getCollection()->modelKeys());
        $statementRows = $tenants->getCollection()->map(function (PmTenant $tenant) use ($statementTotals) {
            $totals = $statementTotals[(int) $tenant->id] ?? ['collections' => 0.0, 'closing_balance' => 0.0];
            return [
                'name' => (string) $tenant->name,
                'opening_balance' => 0.0,
                'invoice_count' => (int) ($tenant->invoices_count ?? 0),
                'collections' => $totals['collections'],
                'closing_balance' => $totals['closing_balance'],
                'tenant_id' => (int) $tenant->id,
            ];
        })->all();

        return property_view('property.agent.accounting.receivables_tenant_statements', [
            'tenants' => $tenants,
            'statementRows' => $statementRows,
            'filters' => ['q' => $q, 'property_id' => $propertyId],
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function landlordPayables(Request $request): View|StreamedResponse
    {
        $propertyId = (int) $request->integer('property_id');
        $landlord = trim($request->string('landlord')->toString());
        $query = PmLandlordLedgerEntry::query()
            ->selectRaw('user_id, property_id')
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'credit' THEN amount ELSE 0 END),0) - COALESCE(SUM(CASE WHEN direction = 'debit' THEN amount ELSE 0 END),0) as amount_due")
            ->when($propertyId > 0, fn ($q) => $q->where('property_id', $propertyId))
            ->groupBy('user_id', 'property_id')
            ->havingRaw('amount_due > 0')
            ->with(['user', 'property'])
            ->when($landlord !== '', fn ($q) => $q->whereHas('user', fn ($uq) => $uq->where('name', 'like', '%'.$landlord.'%')))
            ->orderByDesc('amount_due');

        $export = strtolower(trim((string) $request->query('export', '')));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            $exportRows = (clone $query)->limit(5000)->get();

            return TabularExport::stream(
                'landlord-payables-'.now()->format('Ymd_His'),
                ['Landlord', 'Property', 'Amount due', 'Commission', 'Net payable'],
                function () use ($exportRows) {
                    foreach ($exportRows as $row) {
                        $due = (float) $row->amount_due;
                        $commissionPct = app(\App\Services\Property\AgentCommissionService::class)->commissionPercentForProperty((int) ($row->property_id ?? $row->property?->id ?? 0));
                        $commission = $due * ($commissionPct / 100);
                        yield [
                            (string) ($row->user?->name ?? ''),
                            (string) ($row->property?->name ?? ''),
                            number_format($due, 2, '.', ''),
                            number_format($commission, 2, '.', ''),
                            number_format(max(0, $due - $commission), 2, '.', ''),
                        ];
                    }
                },
                $export,
                [
                    'title' => 'Landlord payables',
                    'subtitle' => $exportRows->count().' balance'.($exportRows->count() === 1 ? '' : 's'),
                ],
            );
        }

        $rows = $query->paginate(\App\Support\ListPageSize::resolve(request()->input('per_page'), 100))->withQueryString();

        return property_view('property.agent.accounting.payables_landlord', [
            'rows' => $rows,
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
            'filters' => ['property_id' => $propertyId, 'landlord' => $landlord],
        ]);
    }

    public function landlordPaymentFees(Request $request, LandlordPaymentFeesService $paymentFees): View|StreamedResponse
    {
        $month = trim($request->string('month')->toString());
        if ($month === '') {
            $month = now()->format('Y-m');
        }

        $filters = [
            'property_id' => (int) $request->integer('property_id'),
            'landlord_id' => (int) $request->integer('landlord_id'),
            'month' => $month,
            'status' => trim($request->string('status')->toString()),
            'search' => trim($request->string('search')->toString()),
            'show_zero' => $request->boolean('show_zero'),
        ];

        $grid = $paymentFees->buildGrid($filters);

        $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));
        if ($request->has('export') || $request->has('format')) {
            $headers = [
                'Property',
                'Landlord',
                'Type',
                'On',
                'Date prepared',
                'Period',
                'Mgt fees',
                'Mgt fees tax',
                'Amt payable',
                'Paid/posted',
                'Paid/posted on',
                'Agreed pay date',
                'Open advances',
                'Status',
                'Fees posted',
            ];

            return TabularExport::stream(
                'landlord-payment-fees-'.$grid['period_month'],
                $headers,
                fn () => $paymentFees->exportRows($grid['rows']),
                $format,
                ['title' => 'Landlord Payment & Fees — '.$grid['period_label']],
            );
        }

        $properties = Property::query()->orderBy('name')->get(['id', 'name']);
        $landlords = DB::table('property_landlord as pl')
            ->join('users as u', 'u.id', '=', 'pl.user_id')
            ->when($filters['property_id'] > 0, fn ($q) => $q->where('pl.property_id', $filters['property_id']))
            ->when(AgentWorkspaceScope::shouldApply(), fn ($q) => $q->join('properties as p', 'p.id', '=', 'pl.property_id')->whereIn('p.agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id]))
            ->distinct()
            ->orderBy('u.name')
            ->get(['u.id', 'u.name']);

        return property_view('property.agent.accounting.landlord_payment_fees', [
            'rows' => $grid['rows'],
            'stats' => $grid['stats'],
            'properties' => $properties,
            'landlords' => $landlords,
            'filters' => $filters,
            'period_label' => $grid['period_label'],
            'period_month' => $grid['period_month'],
        ]);
    }

    public function propertyCommissions(Request $request, PropertyCommissionsService $commissions): View|StreamedResponse
    {
        $year = (int) $request->integer('year', (int) now()->year);
        $month = $request->has('month') ? (int) $request->integer('month') : (int) now()->month;

        $filters = [
            'year' => $year,
            'month' => $month,
            'property_id' => (int) $request->integer('property_id'),
            'landlord_id' => (int) $request->integer('landlord_id'),
            'city' => trim($request->string('city')->toString()),
            'on' => trim($request->string('on')->toString()),
            'search' => trim($request->string('search')->toString()),
            'show_zero' => $request->boolean('show_zero'),
        ];

        $register = $commissions->buildRegister($filters);

        $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));
        if ($request->has('export') || $request->has('format')) {
            return TabularExport::stream(
                'property-commissions-'.$register['year'].($register['month'] > 0 ? '-'.str_pad((string) $register['month'], 2, '0', STR_PAD_LEFT) : ''),
                [
                    'Property',
                    'Region',
                    'Landlord',
                    'On',
                    'Date prepared',
                    'Period',
                    'Collected rent',
                    'Fee %',
                    'Commission Amt',
                    'Commission VAT',
                    'Total Commission',
                    'Invoice / payout',
                    'Invoice date',
                    'Status',
                ],
                fn () => $commissions->exportRows($register['rows']),
                $format,
                ['title' => 'Property Commissions — '.$register['period_label']],
            );
        }

        $properties = Property::query()->orderBy('name')->get(['id', 'name', 'code']);
        $landlords = DB::table('property_landlord as pl')
            ->join('users as u', 'u.id', '=', 'pl.user_id')
            ->when($filters['property_id'] > 0, fn ($q) => $q->where('pl.property_id', $filters['property_id']))
            ->when(AgentWorkspaceScope::shouldApply(), fn ($q) => $q->join('properties as p', 'p.id', '=', 'pl.property_id')->whereIn('p.agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id]))
            ->distinct()
            ->orderBy('u.name')
            ->get(['u.id', 'u.name']);

        return property_view('property.agent.accounting.property_commissions', [
            'rows' => $register['rows'],
            'stats' => $register['stats'],
            'properties' => $properties,
            'landlords' => $landlords,
            'cities' => $commissions->cities(),
            'filters' => $filters,
            'period_label' => $register['period_label'],
            'vat_percent' => $register['vat_percent'],
            'years' => range((int) now()->year, (int) now()->year - 4),
        ]);
    }

    public function paymentVouchers(Request $request): View|StreamedResponse
    {
        if (! Schema::hasTable('pm_ezen_payment_vouchers')) {
            return property_view('property.agent.accounting.payment_vouchers', [
                'stats' => [['label' => 'Vouchers', 'value' => '0', 'hint' => 'Voucher register is unavailable until setup is complete']],
                'columns' => ['Voucher #', 'Date', 'Property / unit', 'Method', 'Ref', 'Particulars', 'Paid to', 'Amount', 'Category', 'Status'],
                'tableRows' => [],
                'paginator' => null,
                'properties' => collect(),
                'filterUnits' => collect(),
                'filters' => [
                    'q' => '',
                    'category' => '',
                    'status' => '',
                    'property_id' => '',
                    'property_unit_id' => '',
                    'from' => '',
                    'to' => '',
                ],
            ]);
        }

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'category' => strtolower(trim((string) $request->query('category', ''))),
            'status' => strtolower(trim((string) $request->query('status', ''))),
            'property_id' => trim((string) $request->query('property_id', '')),
            'property_unit_id' => trim((string) $request->query('property_unit_id', '')),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];
        $perPage = \App\Support\ListPageSize::resolve($request->query('per_page'), 30);

        $properties = Property::query()->orderBy('name')->get(['id', 'name', 'code']);
        $propertyByCode = [];
        foreach ($properties as $property) {
            $code = strtoupper(trim((string) ($property->code ?? '')));
            if ($code !== '') {
                $propertyByCode[$code] = $property;
            }
        }

        $query = PmEzenPaymentVoucher::query()->with(['property', 'unit', 'landlord', 'payout']);
        if ($filters['q'] !== '') {
            $q = $filters['q'];
            $query->where(function ($inner) use ($q): void {
                $inner->where('ezen_voucher_no', 'like', '%'.$q.'%')
                    ->orWhere('ref_no', 'like', '%'.$q.'%')
                    ->orWhere('paid_to', 'like', '%'.$q.'%')
                    ->orWhere('payee_name', 'like', '%'.$q.'%')
                    ->orWhere('particulars', 'like', '%'.$q.'%')
                    ->orWhere('property_code', 'like', '%'.$q.'%');
            });
        }
        if (in_array($filters['category'], ['remittance', 'commission', 'tax', 'expense'], true)) {
            $query->where('category', $filters['category']);
        }
        if ($filters['status'] !== '') {
            $query->where('link_status', $filters['status']);
        }
        $this->applyPaymentVoucherPropertyFilter($query, $filters['property_id'], $properties, $propertyByCode);
        $unitFilter = (int) $filters['property_unit_id'];
        if ($unitFilter > 0 && Schema::hasColumn('pm_ezen_payment_vouchers', 'property_unit_id')) {
            $query->where('property_unit_id', $unitFilter);
        }
        if ($filters['from'] !== '') {
            $query->whereDate('txn_date', '>=', $filters['from']);
        }
        if ($filters['to'] !== '') {
            $query->whereDate('txn_date', '<=', $filters['to']);
        }

        $query->orderByDesc('txn_date')->orderByDesc('ezen_voucher_no');

        if ($request->has('export') || $request->has('format')) {
            $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));
            $items = (clone $query)->limit(5000)->get();

            return TabularExport::stream(
                'ezen-payment-vouchers-'.now()->format('Ymd_His'),
                ['Voucher #', 'Date', 'Property', 'Unit', 'Method', 'Ref', 'Particulars', 'Paid from', 'Paid to', 'Amount', 'Category', 'Status', 'Recorded by'],
                function () use ($items, $propertyByCode) {
                    foreach ($items as $voucher) {
                        $linkedProperty = $this->voucherProperty($voucher, $propertyByCode);
                        yield [
                            $voucher->ezen_voucher_no,
                            $voucher->txn_date?->format('Y-m-d') ?? '',
                            $linkedProperty?->name ?: 'Unassigned',
                            $voucher->unit?->label ?: '',
                            (string) ($voucher->method ?? ''),
                            (string) ($voucher->ref_no ?? ''),
                            (string) ($voucher->particulars ?? ''),
                            (string) ($voucher->paid_from ?? ''),
                            $voucher->displayPayee(),
                            number_format((float) $voucher->amount, 2, '.', ''),
                            $voucher->displayCategory(),
                            $voucher->displayLinkStatus(),
                            (string) ($voucher->recorded_by ?? ''),
                        ];
                    }
                },
                $format,
                ['title' => 'Payment Vouchers'],
            );
        }

        $vouchers = (clone $query)->paginate($perPage)->withQueryString();
        $totalAmount = (clone $query)->sum('amount');
        $remittanceCount = (clone $query)->where('category', PmEzenPaymentVoucher::CATEGORY_REMITTANCE)->count();
        $unmatchedCount = (clone $query)->where('link_status', PmEzenPaymentVoucher::LINK_UNMATCHED)->count();

        $landlords = DB::table('property_landlord as pl')
            ->join('users as u', 'u.id', '=', 'pl.user_id')
            ->when(AgentWorkspaceScope::shouldApply(), fn ($q) => $q->join('properties as p', 'p.id', '=', 'pl.property_id')->whereIn('p.agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id]))
            ->distinct()
            ->orderBy('u.name')
            ->get(['u.id', 'u.name']);

        $unassignedCount = (clone $query)->whereNull('property_id')->count();
        $filterPropertyId = ctype_digit($filters['property_id']) ? (int) $filters['property_id'] : 0;
        $filterUnits = $filterPropertyId > 0
            ? PropertyUnit::query()->where('property_id', $filterPropertyId)->orderBy('label')->get(['id', 'property_id', 'label'])
            : collect();

        $pagePropertyIds = [];
        foreach ($vouchers->getCollection() as $voucher) {
            $linked = $this->voucherProperty($voucher, $propertyByCode);
            if ($linked) {
                $pagePropertyIds[] = (int) $linked->id;
            }
        }
        $unitsByProperty = PropertyUnit::query()
            ->whereIn('property_id', array_values(array_unique($pagePropertyIds)) ?: [0])
            ->orderBy('label')
            ->get(['id', 'property_id', 'label'])
            ->groupBy('property_id');

        $stats = [
            ['label' => 'Vouchers', 'value' => (string) $vouchers->total(), 'hint' => number_format($unassignedCount).' not linked to a property', 'emphasis' => true],
            ['label' => 'Total amount', 'value' => PropertyMoney::kes((float) $totalAmount), 'hint' => 'Filtered listing total'],
            ['label' => 'Remittances', 'value' => (string) $remittanceCount, 'hint' => 'Rent paid out to landlords'],
            ['label' => 'Unmatched', 'value' => (string) $unmatchedCount, 'hint' => 'Payee not linked yet'],
        ];

        $rows = $vouchers->getCollection()->map(function (PmEzenPaymentVoucher $voucher) use ($request, $landlords, $properties, $propertyByCode, $unitsByProperty) {
            $posted = '—';
            if ($voucher->pm_landlord_payout_id) {
                $posted = new HtmlString('<a href="'.e(route('property.accounting.payables.landlord_payouts', ['q' => $voucher->pm_landlord_payout_id], false)).'" data-turbo-frame="property-main" class="text-indigo-600 hover:text-indigo-700 font-medium">PAY-'.$voucher->pm_landlord_payout_id.'</a>');
            } elseif ($voucher->pm_accounting_entry_id) {
                $posted = $voucher->ezen_voucher_no;
            }

            $showUrl = route('property.accounting.payables.payment_vouchers.show', $voucher, false);
            $linkedProperty = $this->voucherProperty($voucher, $propertyByCode);
            $actions = new HtmlString(view('property.agent.partials.payment_voucher_row_actions', [
                'voucher' => $voucher,
                'landlords' => $landlords,
                'linkedProperty' => $linkedProperty,
            ])->render());
            $linkedPropertyId = (int) ($linkedProperty?->id ?? 0);

            return [
                new HtmlString('<a href="'.e($showUrl).'" data-turbo-frame="property-main" class="font-medium text-indigo-700 hover:underline">'.e($voucher->ezen_voucher_no).'</a>'),
                $voucher->txn_date?->format('Y-m-d') ?? '—',
                new HtmlString(view('property.agent.partials.payment_voucher_property_fields', [
                    'voucher' => $voucher,
                    'properties' => $properties,
                    'units' => $unitsByProperty->get($linkedPropertyId, collect()),
                    'selectedPropertyId' => $linkedPropertyId,
                ])->render()),
                $voucher->method !== null && $voucher->method !== '' ? $voucher->method : '—',
                $voucher->ref_no !== null && $voucher->ref_no !== '' ? $voucher->ref_no : '—',
                $voucher->particulars !== null && $voucher->particulars !== '' ? $voucher->particulars : '—',
                $voucher->displayPayee(),
                number_format((float) $voucher->amount, 2),
                $voucher->displayCategory(),
                $voucher->displayLinkStatus(),
                $posted,
                $actions,
            ];
        })->all();

        return property_view('property.agent.accounting.payment_vouchers', [
            'stats' => $stats,
            'columns' => ['Voucher #', 'Date', 'Property / unit', 'Method', 'Ref', 'Particulars', 'Paid to', 'Amount', 'Category', 'Status', 'Posted', 'Actions'],
            'tableRows' => $rows,
            'paginator' => $vouchers,
            'filters' => $filters,
            'properties' => $properties,
            'filterUnits' => $filterUnits,
        ]);
    }

    public function assignPaymentVoucherProperty(Request $request, PmEzenPaymentVoucher $voucher): RedirectResponse
    {
        $data = $request->validate([
            'property_id' => ['nullable', 'integer'],
            'property_unit_id' => ['nullable', 'integer'],
        ]);

        $propertyId = (int) ($data['property_id'] ?? 0);
        $unitId = (int) ($data['property_unit_id'] ?? 0);
        $property = $propertyId > 0 ? Property::query()->find($propertyId) : null;
        if ($propertyId > 0 && ! $property) {
            return back()->withErrors(['property_id' => 'Choose a property in this workspace.']);
        }

        $unit = $unitId > 0 ? PropertyUnit::query()->find($unitId) : null;
        if ($unitId > 0 && ! $unit) {
            return back()->withErrors(['property_unit_id' => 'Choose a unit on the selected property.']);
        }
        if ($unit && ! $property) {
            $property = Property::query()->find((int) $unit->property_id);
        }
        if ($unit && $property && (int) $unit->property_id !== (int) $property->id) {
            $unit = null;
        }

        $voucher->property_id = $property?->id;
        if (Schema::hasColumn('pm_ezen_payment_vouchers', 'property_unit_id')) {
            $voucher->property_unit_id = $unit?->id;
        }
        if ($property && trim((string) $voucher->property_code) === '') {
            $voucher->property_code = (string) ($property->code ?? '');
        }
        $voucher->save();

        $label = $property?->name ?? 'unassigned';
        if ($unit) {
            $label .= ' · '.$unit->label;
        }

        return back()->with('status', $voucher->ezen_voucher_no.' linked to '.$label.'.');
    }

    public function assignPaymentVoucherExport(Request $request, EzenPaymentVouchersImportService $vouchers): RedirectResponse
    {
        $data = $request->validate([
            'property_id' => ['required', 'integer'],
            'register_file' => ['required', 'file', 'max:20480'],
        ]);

        $extension = strtolower((string) $request->file('register_file')?->getClientOriginalExtension());
        if (! in_array($extension, ['xls', 'xlsx', 'csv', 'txt'], true)) {
            return back()->withErrors(['register_file' => 'Upload an .xls, .xlsx, .csv, or .txt voucher export.']);
        }

        $property = Property::query()->find((int) $data['property_id']);
        if (! $property) {
            return back()->withErrors(['property_id' => 'Choose a property in this workspace.']);
        }

        $path = $request->file('register_file')?->getRealPath();
        if (! is_string($path) || $path === '') {
            return back()->withErrors(['register_file' => 'The export file could not be read.']);
        }

        $ownerIds = AgentWorkspaceScope::workspaceOwnerIds();
        $agentUserId = (int) ($ownerIds[0] ?? $request->user()->id);
        $summary = $vouchers->assignPropertyExport($path, $property, $agentUserId);

        return redirect()
            ->route('property.accounting.payables.payment_vouchers', ['property_id' => $property->id])
            ->with('status', $property->name.': '.$summary['updated'].' vouchers linked'
                .($summary['created'] > 0 ? ', '.$summary['created'].' added' : '')
                .', '.$summary['units'].' tied to a unit.');
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<PmEzenPaymentVoucher>  $query
     * @param  \Illuminate\Support\Collection<int, Property>  $properties
     * @param  array<string, Property>  $propertyByCode
     */
    private function applyPaymentVoucherPropertyFilter($query, string $propertyFilter, $properties, array $propertyByCode): void
    {
        if ($propertyFilter === 'unassigned') {
            $codes = array_keys($propertyByCode);
            $query->whereNull('property_id');
            if ($codes !== []) {
                $query->where(function ($inner) use ($codes): void {
                    $inner->whereNull('property_code')
                        ->orWhere('property_code', '')
                        ->orWhereNotIn(DB::raw('UPPER(property_code)'), $codes);
                });
            }

            return;
        }

        if (! ctype_digit($propertyFilter) || (int) $propertyFilter <= 0) {
            return;
        }

        $propertyId = (int) $propertyFilter;
        $code = strtoupper(trim((string) ($properties->firstWhere('id', $propertyId)?->code ?? '')));
        $query->where(function ($inner) use ($propertyId, $code): void {
            $inner->where('property_id', $propertyId);
            if ($code !== '') {
                $inner->orWhereRaw('UPPER(property_code) = ?', [$code]);
            }
            if (Schema::hasTable('pm_ezen_payment_voucher_lines')) {
                $inner->orWhereExists(function ($sub) use ($propertyId): void {
                    $sub->select(DB::raw('1'))
                        ->from('pm_ezen_payment_voucher_lines as voucher_lines')
                        ->whereColumn('voucher_lines.pm_ezen_payment_voucher_id', 'pm_ezen_payment_vouchers.id')
                        ->where('voucher_lines.property_id', $propertyId);
                });
            }
        });
    }

    /**
     * @param  array<string, Property>  $propertyByCode
     */
    private function voucherProperty(PmEzenPaymentVoucher $voucher, array $propertyByCode): ?Property
    {
        if ($voucher->property) {
            return $voucher->property;
        }

        $code = strtoupper(trim((string) ($voucher->property_code ?? '')));

        return $code !== '' ? ($propertyByCode[$code] ?? null) : null;
    }

    public function createPaymentVoucher(Request $request): View
    {
        $billId = (int) $request->query('bill_id', 0);
        $bill = $billId > 0 ? PmEzenBill::query()->find($billId) : null;
        $openBills = PmEzenBill::query()
            ->where('amount_due', '>', 0)
            ->where('listing_status', 'open')
            ->orderBy('vendor_name')
            ->orderByDesc('bill_date')
            ->limit(500)
            ->get(['id', 'ezen_bill_no', 'vendor_invoice_no', 'vendor_name', 'memo', 'amount_due', 'property_id', 'bill_date']);

        return property_view('property.agent.accounting.payment_voucher_create', [
            ...$this->paymentVoucherFormData($request),
            'preselectedBill' => $bill,
            'openBills' => $openBills,
        ]);
    }

    public function storePaymentVoucher(Request $request, EzenPaymentVouchersImportService $vouchers): RedirectResponse
    {
        $data = $request->validate([
            'txn_date' => ['required', 'date'],
            'payee' => ['required', 'string', 'max:191'],
            'paid_from' => ['required', 'string', 'max:128'],
            'method' => ['required', 'in:'.implode(',', PmEzenPaymentVoucher::PAYMENT_METHODS)],
            'ref_no' => ['required', 'string', 'max:128'],
            'cheque_no' => ['nullable', 'string', 'max:64'],
            'cheque_date' => ['nullable', 'date'],
            'expense_group' => ['required', 'in:'.implode(',', array_keys(PmEzenPaymentVoucher::EXPENSE_GROUPS))],
            'landlord_id' => ['nullable', 'integer', 'exists:users,id'],
            'narration' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'control_amount' => ['required', 'numeric', 'gt:0'],
            'wht_rate' => ['nullable', 'numeric', 'in:0,3,5,20'],
            'pm_ezen_bill_id' => ['nullable', 'integer'],
            'return_to' => ['nullable', 'in:vendors'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.property_id' => ['nullable', 'integer', 'exists:properties,id'],
            'lines.*.expense_group' => ['nullable', 'string', 'max:80'],
            'lines.*.utility_account' => ['nullable', 'string', 'max:120'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.amount' => ['nullable', 'numeric', 'min:0'],
            'lines.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        if ((float) ($data['wht_rate'] ?? 0) > 0 && ! in_array((string) $data['expense_group'], ['operating', 'utilities', 'repairs'], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['wht_rate' => 'WHT is available for operating, utilities, and repairs vendor expenses.']);
        }

        $voucher = $vouchers->recordManual(
            (int) $request->user()->id,
            $request->user(),
            $data,
            $data['lines'],
        );

        if (\App\Support\Property\PropertyFormModal::fromModal($request)) {
            return response()->view('property.agent.partials.form_modal_success', [
                'message' => 'Voucher '.$voucher->ezen_voucher_no.' recorded.',
            ]);
        }

        if (($data['return_to'] ?? null) === 'vendors') {
            return redirect()->route('property.vendors.bills')->with('status', 'Voucher '.$voucher->ezen_voucher_no.' recorded and linked to its vendor bill.');
        }

        return redirect()
            ->route('property.accounting.payables.payment_vouchers.show', $voucher)
            ->with('status', 'Voucher '.$voucher->ezen_voucher_no.' recorded.');
    }

    public function showPaymentVoucher(PmEzenPaymentVoucher $voucher): View
    {
        $voucher->load(['lines.property', 'property', 'unit', 'landlord', 'payout']);
        $properties = Property::query()->orderBy('name')->get(['id', 'name', 'code']);
        $units = $voucher->property_id
            ? PropertyUnit::query()->where('property_id', $voucher->property_id)->orderBy('label')->get(['id', 'property_id', 'label'])
            : collect();

        return property_view('property.agent.accounting.payment_voucher_show', [
            'voucher' => $voucher,
            'properties' => $properties,
            'units' => $units,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentVoucherFormData(Request $request): array
    {
        $landlords = DB::table('property_landlord as pl')
            ->join('users as u', 'u.id', '=', 'pl.user_id')
            ->when(AgentWorkspaceScope::shouldApply(), fn ($q) => $q->join('properties as p', 'p.id', '=', 'pl.property_id')->whereIn('p.agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id]))
            ->distinct()
            ->orderBy('u.name')
            ->get(['u.id', 'u.name']);

        $paidFromAccounts = $this->voucherAccountOptions(cash: true);
        if ($paidFromAccounts === []) {
            $paidFromAccounts = ['Cash account', 'Co-operative Bank', 'M-Pesa', 'Equity Bank', 'KCB Bank'];
        }

        $serviceAccounts = $this->voucherAccountOptions(cash: false);
        foreach (['Water', 'Electricity', 'Garbage', 'Service charge', 'Security', 'Airtime', 'Repairs'] as $fallback) {
            if (! in_array($fallback, $serviceAccounts, true)) {
                $serviceAccounts[] = $fallback;
            }
        }

        return [
            'inPropertyFormModal' => \App\Support\Property\PropertyFormModal::wants($request),
            'properties' => Property::query()->orderBy('name')->get(['id', 'name', 'code']),
            'landlords' => $landlords,
            'expenseGroups' => PmEzenPaymentVoucher::EXPENSE_GROUPS,
            'methods' => PmEzenPaymentVoucher::PAYMENT_METHODS,
            'paidFromAccounts' => $paidFromAccounts,
            'serviceAccounts' => $serviceAccounts,
        ];
    }

    /**
     * @return list<string>
     */
    private function voucherAccountOptions(bool $cash): array
    {
        if (! Schema::hasTable('accounting_chart_accounts')) {
            return [];
        }

        $query = AccountingChartAccount::query()->orderBy('code')->orderBy('name');
        if (Schema::hasColumn('accounting_chart_accounts', 'is_active')) {
            $query->where('is_active', true);
        }
        if ($cash) {
            $query->where(function ($inner): void {
                if (Schema::hasColumn('accounting_chart_accounts', 'is_cash_account')) {
                    $inner->where('is_cash_account', true);
                }
                $inner->orWhere('name', 'like', '%bank%')
                    ->orWhere('name', 'like', '%cash%')
                    ->orWhere('name', 'like', '%mpesa%')
                    ->orWhere('name', 'like', '%m-pesa%');
            });
        } elseif (Schema::hasColumn('accounting_chart_accounts', 'type')) {
            $query->where('type', AccountingChartAccount::TYPE_EXPENSE);
            if (Schema::hasColumn('accounting_chart_accounts', 'account_class')) {
                $query->where(function ($inner): void {
                    $inner->whereNull('account_class')
                        ->orWhere('account_class', AccountingChartAccount::CLASS_DETAIL);
                });
            }
        } else {
            return [];
        }

        return $query->get(['code', 'name'])
            ->map(function (AccountingChartAccount $account): string {
                $code = trim((string) $account->code);
                $name = trim((string) $account->name);

                return $code !== '' ? $code.' '.$name : $name;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function batchLandlordPaymentFees(Request $request, LandlordPaymentFeesService $paymentFees): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:create_draft,approve,pay_post,post_fees_only'],
            'month' => ['required', 'date_format:Y-m'],
            'selection' => ['required', 'array', 'min:1'],
            'selection.*' => ['string'],
        ]);

        $selections = [];
        foreach ($validated['selection'] as $token) {
            if (! preg_match('/^(\d+)\|(\d+)$/', (string) $token, $matches)) {
                continue;
            }

            $selections[] = [
                'property_id' => (int) $matches[1],
                'landlord_id' => (int) $matches[2],
            ];
        }

        if ($selections === []) {
            return back()->withErrors(['selection' => 'Select at least one property row.']);
        }

        $summary = $paymentFees->processBatch(
            $validated['action'],
            $validated['month'],
            $selections,
            $request->user(),
        );

        $parts = array_filter([
            $summary['created'] > 0 ? $summary['created'].' draft payout(s) created' : null,
            $summary['approved'] > 0 ? $summary['approved'].' approved' : null,
            $summary['paid'] > 0 ? $summary['paid'].' paid & posted' : null,
            $summary['fees_posted'] > 0 ? $summary['fees_posted'].' fee journal(s) posted' : null,
            $summary['skipped'] > 0 ? $summary['skipped'].' skipped' : null,
        ]);

        $message = $parts !== [] ? implode('; ', $parts).'.' : 'No changes were made.';
        if ($summary['errors'] !== []) {
            $message .= ' Errors: '.implode(' | ', array_slice($summary['errors'], 0, 3));
        }

        return back()->with('status', $message);
    }

    public function landlordSettlements(Request $request, LandlordSettlementService $settlements): View|StreamedResponse|Response
    {
        $propertyId = (int) $request->integer('property_id');
        $landlordId = (int) $request->integer('landlord_id');
        $month = trim($request->string('month')->toString());
        $fromYm = trim($request->string('from')->toString());
        $toYm = trim($request->string('to')->toString());
        $fy = (int) $request->integer('fy');
        $reportMode = strtolower(trim($request->string('report')->toString()));
        $exportScope = strtolower(trim($request->string('export_scope')->toString()));
        if (in_array($exportScope, ['summary', 'detail'], true) && $reportMode === '') {
            $reportMode = $exportScope;
        }
        if ($reportMode === '') {
            $reportMode = 'detail';
        }

        if (preg_match('/^\d{4}-\d{2}$/', $fromYm) === 1 && preg_match('/^\d{4}-\d{2}$/', $toYm) === 1) {
            $periodStart = Carbon::createFromFormat('Y-m', $fromYm)->startOfMonth();
            $periodEnd = Carbon::createFromFormat('Y-m', $toYm)->endOfMonth();
            if ($periodEnd->lt($periodStart)) {
                [$periodStart, $periodEnd] = [$periodEnd->copy()->startOfMonth(), $periodStart->copy()->endOfMonth()];
            }
            $month = $fromYm === $toYm ? $fromYm : $periodStart->format('Y-m');
        } elseif ($fy >= 2000 && $fy <= 2100 && $month === '') {
            $periodStart = Carbon::create($fy, 1, 1)->startOfDay();
            $periodEnd = $periodStart->copy()->endOfYear();
            $month = '';
            $fromYm = $periodStart->format('Y-m');
            $toYm = $periodEnd->format('Y-m');
        } else {
            if ($month === '') {
                $month = now()->format('Y-m');
            }
            $periodStart = Carbon::createFromFormat('Y-m', $month)?->startOfMonth() ?? now()->startOfMonth();
            $periodEnd = $periodStart->copy()->endOfMonth();
            $fromYm = $periodStart->format('Y-m');
            $toYm = $periodEnd->format('Y-m');
        }

        $properties = Property::query()->orderBy('name')->get(['id', 'name']);
        $landlords = collect();
        $landlordPropertyIds = collect();
        $payoutAllocations = collect();
        if ($propertyId > 0) {
            $landlords = DB::table('property_landlord as pl')
                ->join('users as u', 'u.id', '=', 'pl.user_id')
                ->where('pl.property_id', $propertyId)
                ->orderBy('u.name')
                ->get(['u.id', 'u.name', 'pl.ownership_percent']);
        }
        if ($landlordId > 0) {
            $landlordPropertyIds = DB::table('property_landlord as pl')
                ->join('properties as p', 'p.id', '=', 'pl.property_id')
                ->where('pl.user_id', $landlordId)
                ->whereIn('pl.property_id', $properties->pluck('id'))
                ->orderBy('p.name')
                ->get(['p.id', 'p.name'])
                ->map(fn ($row) => ['id' => (int) $row->id, 'name' => (string) $row->name]);
        }
        $coLandlordIds = $landlords->pluck('id')->map(fn ($id) => (int) $id)->unique()->values();
        if ($coLandlordIds->isNotEmpty()) {
            $payoutAllocations = DB::table('property_landlord as pl')
                ->join('properties as p', 'p.id', '=', 'pl.property_id')
                ->join('users as u', 'u.id', '=', 'pl.user_id')
                ->whereIn('pl.user_id', $coLandlordIds)
                ->whereIn('pl.property_id', $properties->pluck('id'))
                ->orderBy('u.name')->orderBy('p.name')
                ->get(['pl.property_id', 'pl.user_id', 'p.name as property_name', 'u.name as landlord_name'])
                ->map(fn ($row) => [
                    'property_id' => (int) $row->property_id,
                    'landlord_id' => (int) $row->user_id,
                    'property_name' => (string) $row->property_name,
                    'landlord_name' => (string) $row->landlord_name,
                ]);
        }

        $settlement = null;
        $settlementError = null;
        if ($propertyId > 0 && $landlordId > 0) {
            try {
                $settlement = $settlements->buildSettlement($propertyId, $landlordId, $periodStart, $periodEnd);

                $export = strtolower(trim($request->string('export')->toString()));
                if ($reportMode === 'summary' && in_array($export, ['csv', 'xls', 'xlsx', 'pdf', 'word'], true)) {
                    return TabularExport::stream(
                        'landlord-settlement-summary-'.$propertyId.'-'.$landlordId.'-'.$periodStart->format('Y-m').'-'.$periodEnd->format('Y-m'),
                        ['Metric', 'Value'],
                        function () use ($settlement, $periodStart, $periodEnd) {
                            yield ['Property', (string) ($settlement['property_name'] ?? '')];
                            yield ['Landlord', (string) ($settlement['landlord_name'] ?? '')];
                            yield ['Period', $periodStart->format('M Y').' – '.$periodEnd->format('M Y')];
                            yield ['Rent received', number_format((float) ($settlement['rent_received'] ?? 0), 2, '.', '')];
                            yield ['Utility received', number_format((float) ($settlement['utility_received'] ?? 0), 2, '.', '')];
                            yield ['Agreement management fee estimate', number_format((float) ($settlement['agreement']['management_fee'] ?? $settlement['management_fee'] ?? 0), 2, '.', '')];
                            yield ['Additions', number_format((float) ($settlement['additions_total'] ?? 0), 2, '.', '')];
                            yield ['Deductions', number_format((float) ($settlement['deductions_total'] ?? 0), 2, '.', '')];
                            yield ['Balance B/F', number_format((float) ($settlement['balance_brought_forward'] ?? 0), 2, '.', '')];
                            yield ['Net amount due', number_format((float) ($settlement['net_amount_due'] ?? 0), 2, '.', '')];
                        },
                        $export,
                    );
                }
                if ($export === 'pdf' || $export === 'word' || $request->boolean('print')) {
                    return $this->streamLandlordSettlementPdf($settlement);
                }
                if (in_array($export, ['csv', 'xls', 'xlsx'], true)) {
                    return $this->streamLandlordSettlementCsv($settlement);
                }
            } catch (\Throwable $e) {
                $settlementError = $e->getMessage();
            }
        }

        return property_view('property.agent.accounting.landlord_settlements', [
            'properties' => $properties,
            'landlords' => $landlords,
            'landlordProperties' => $landlordPropertyIds,
            'payoutAllocations' => $payoutAllocations,
            'settlement' => $settlement,
            'settlementError' => $settlementError,
            'filters' => [
                'property_id' => $propertyId,
                'landlord_id' => $landlordId,
                'month' => $month,
                'from' => $fromYm,
                'to' => $toYm,
                'fy' => $fy > 0 ? $fy : (int) $periodStart->year,
                'report' => $reportMode,
            ],
        ]);
    }

    public function storeLandlordSettlementPayout(Request $request, LandlordSettlementService $settlements): RedirectResponse
    {
        $validated = $request->validate([
            'property_id' => ['required', 'integer', 'min:1'],
            'landlord_id' => ['required', 'integer', 'min:1'],
            'month' => ['required', 'date_format:Y-m'],
            'allocations' => ['nullable', 'array', 'max:60'],
            'allocations.*.property_id' => ['required', 'integer', 'min:1'],
            'allocations.*.landlord_id' => ['required', 'integer', 'min:1'],
            'allocations.*.selected' => ['nullable', 'in:1'],
        ]);

        $periodStart = Carbon::createFromFormat('Y-m', $validated['month'])->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        $submittedAllocations = $request->has('allocations')
            ? ($validated['allocations'] ?? [])
            : [[
                'property_id' => (int) $validated['property_id'],
                'landlord_id' => (int) $validated['landlord_id'],
                'selected' => '1',
            ]];
        $pairs = collect($submittedAllocations)->filter(fn (array $row) => (string) ($row['selected'] ?? '') === '1')
            ->map(fn (array $row) => ['property_id' => (int) $row['property_id'], 'landlord_id' => (int) $row['landlord_id']])->values();
        if ($pairs->isEmpty()) {
            return back()->withErrors(['allocations' => 'Select at least one settlement line.'])->withInput();
        }
        $pairKeys = $pairs->map(fn (array $row) => $row['property_id'].'|'.$row['landlord_id']);
        if ($pairKeys->unique()->count() !== $pairKeys->count()) {
            return back()->withErrors(['allocations' => 'Each landlord and property combination can only be selected once.'])->withInput();
        }
        $propertyIds = $pairs->pluck('property_id')->unique()->values();
        $visibleIds = Property::query()->whereIn('id', $propertyIds)->pluck('id')->map(fn ($id) => (int) $id);
        if ($visibleIds->count() !== $propertyIds->count()) {
            return back()->withErrors(['allocations' => 'One or more selected properties are outside your workspace.'])->withInput();
        }
        $landlordIds = $pairs->pluck('landlord_id')->unique()->values();
        $validPairs = DB::table('property_landlord')->whereIn('property_id', $propertyIds)->whereIn('user_id', $landlordIds)
            ->get(['property_id', 'user_id'])
            ->map(fn ($row) => (int) $row->property_id.'|'.(int) $row->user_id)->unique();
        if ($pairKeys->diff($validPairs)->isNotEmpty()) {
            return back()->withErrors(['allocations' => 'A selected landlord is not assigned to the corresponding property.'])->withInput();
        }
        $settlementRows = $pairs->map(fn (array $pair) => $settlements->buildSettlement(
            (int) $pair['property_id'], (int) $pair['landlord_id'], $periodStart, $periodEnd,
        ))->all();

        try {
            $payouts = $settlements->createPayoutsFromSettlements($settlementRows, $request->user());
        } catch (\Throwable $e) {
            return back()->withErrors(['allocations' => $e->getMessage()])->withInput();
        }

        $total = round((float) $payouts->sum('total_amount'), 2);

        return redirect()
            ->route('property.accounting.payables.landlord_payouts')
            ->with('status', $payouts->count().' separate draft payout(s) created for '.PropertyMoney::kes($total).'. Each landlord must be paid as a separate recipient.');
    }

    public function issueDirectCollectionCommissionInvoice(Request $request, \App\Services\Property\LandlordCommissionInvoiceService $invoices): RedirectResponse
    {
        $data = $request->validate([
            'property_id' => ['required', 'integer', 'min:1'],
            'landlord_id' => ['required', 'integer', 'min:1'],
            'month' => ['required', 'date_format:Y-m'],
        ]);
        $property = Property::query()->findOrFail((int) $data['property_id']);
        abort_unless($property->landlords()->whereKey((int) $data['landlord_id'])->exists(), 403);
        try {
            $invoice = $invoices->issueForDirectCollectionSettlement(
                (int) $data['property_id'], (int) $data['landlord_id'], (string) $data['month'], (int) $request->user()->id,
            );
        } catch (\Throwable $exception) {
            return back()->withErrors(['commission_invoice' => $exception->getMessage()]);
        }
        if (! $invoice) return back()->withErrors(['commission_invoice' => 'No commission is due for this direct-collection settlement.']);
        return back()->with('status', 'Commission invoice '.$invoice->invoice_no.' is ready for '.$invoice->currency.' '.number_format((float) $invoice->total_amount, 2).'.');
    }

    public function approveLandlordPayout(Request $request, PmLandlordPayout $payout, LandlordSettlementService $settlements): RedirectResponse
    {
        try {
            $settlements->approvePayout($payout, $request->user());
        } catch (\Throwable $e) {
            return back()->withErrors(['payout' => $e->getMessage()]);
        }

        return back()->with('status', 'Payout #'.$payout->id.' approved.');
    }

    public function payLandlordPayout(Request $request, PmLandlordPayout $payout, LandlordSettlementService $settlements): RedirectResponse
    {
        try {
            $settlements->markPayoutPaid($payout, $request->user());
        } catch (\Throwable $e) {
            return back()->withErrors(['payout' => $e->getMessage()]);
        }

        return back()->with('status', 'Payout #'.$payout->id.' marked as paid.');
    }

    public function payLandlordPayoutViaMpesa(
        Request $request,
        PmLandlordPayout $payout,
        PropertyB2cPayoutService $b2c
    ): RedirectResponse {
        $data = $request->validate([
            'mpesa_phone' => ['required', 'string', 'max:32'],
        ]);

        $defaultPhone = '';
        $payout->loadMissing('items.landlord');
        $landlord = $payout->items->first()?->landlord;
        if ($landlord && filled($landlord->phone)) {
            $defaultPhone = (string) $landlord->phone;
        }

        $phone = trim((string) $data['mpesa_phone']) !== '' ? (string) $data['mpesa_phone'] : $defaultPhone;
        $result = $b2c->initiateLandlordPayout($payout, $phone, $request->user());
        if (! ($result['ok'] ?? false)) {
            return back()->withErrors(['mpesa_phone' => $result['message'] ?? 'B2C initiation failed.'])->withInput();
        }

        return back()->with('status', 'M-Pesa B2C sent for payout #'.$payout->id.'. Ledger will post when Safaricom confirms.');
    }

    public function voidLandlordPayout(Request $request, PmLandlordPayout $payout, LandlordSettlementService $settlements): RedirectResponse
    {
        try {
            $settlements->voidDraftPayout($payout, $request->user());
        } catch (\Throwable $e) {
            return back()->withErrors(['payout' => $e->getMessage()]);
        }

        return back()->with('status', 'Draft payout #'.$payout->id.' voided.');
    }

    /**
     * @param  array<string, mixed>  $settlement
     */
    private function streamLandlordSettlementPdf(array $settlement): StreamedResponse|Response
    {
        $propertyAgentId = null;
        $propertyId = (int) ($settlement['property_id'] ?? 0);
        if ($propertyId > 0) {
            $propertyAgentId = Property::query()->whereKey($propertyId)->value('agent_user_id');
            $propertyAgentId = $propertyAgentId ? (int) $propertyAgentId : null;
        }

        $html = view('property.agent.accounting.landlord_settlement_print', [
            'settlement' => $settlement,
            'branding' => $this->settlementBranding($propertyAgentId),
            'generatedAt' => now()->format('d M Y H:i'),
        ])->render();

        $slug = \Illuminate\Support\Str::slug((string) ($settlement['property_name'] ?? 'property'));
        $filename = 'property-account-statement-'.$slug.'-'.((string) ($settlement['period_month'] ?? now()->format('Y-m'))).'.pdf';

        try {
            $options = new Options;
            $options->set('isRemoteEnabled', true);
            $options->set('chroot', public_path());
            $options->set('defaultFont', 'DejaVu Sans');
            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();

            return response($dompdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
            ]);
        } catch (\Throwable) {
            return response($html, 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.str_replace('.pdf', '.html', $filename).'"',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $settlement
     */
    private function streamLandlordSettlementCsv(array $settlement): StreamedResponse
    {
        $slug = \Illuminate\Support\Str::slug((string) ($settlement['property_name'] ?? 'property'));
        $filename = 'property-account-statement-'.$slug.'-'.((string) ($settlement['period_month'] ?? now()->format('Y-m')));
        $n = static fn (float $v): string => number_format($v, 2, '.', '');

        return TabularExport::stream(
            $filename,
            [
                'Section',
                'Unit',
                'Tenant',
                'Rent / month',
                'Bal B/F Rent',
                'Bal B/F Garbage',
                'Bal B/F Water',
                'Monthly Rent',
                'Monthly Garbage',
                'Monthly Water',
                'Paid Rent',
                'Paid Garbage',
                'Paid Water',
                'Amount',
            ],
            function () use ($settlement, $n) {
                yield [
                    'Header',
                    (string) ($settlement['property_name'] ?? ''),
                    (string) ($settlement['landlord_name'] ?? ''),
                    '', '', '', '', '', '', '', '', '', '',
                    (string) (($settlement['period_label'] ?? '').' '.($settlement['period_range_label'] ?? '')),
                ];

                foreach ($settlement['unit_lines'] ?? [] as $line) {
                    yield [
                        'Unit',
                        (string) ($line['unit_label'] ?? ''),
                        (string) ($line['tenant_name'] ?? ''),
                        $n((float) ($line['rent_per_month'] ?? 0)),
                        $n((float) ($line['rent_bf'] ?? 0)),
                        $n((float) ($line['garbage_bf'] ?? 0)),
                        $n((float) ($line['water_bf'] ?? 0)),
                        $n((float) ($line['rent_billed'] ?? 0)),
                        $n((float) ($line['garbage_billed'] ?? 0)),
                        $n((float) ($line['water_billed'] ?? 0)),
                        $n((float) ($line['rent_received'] ?? 0)),
                        $n((float) ($line['garbage_received'] ?? 0)),
                        $n((float) ($line['water_received'] ?? 0)),
                        $n((float) ($line['total_received'] ?? 0)),
                    ];
                }

                $totals = $settlement['unit_totals'] ?? [];
                yield [
                    'Unit totals',
                    '',
                    '',
                    $n((float) ($totals['rent_per_month'] ?? 0)),
                    $n((float) ($totals['rent_bf'] ?? 0)),
                    $n((float) ($totals['garbage_bf'] ?? 0)),
                    $n((float) ($totals['water_bf'] ?? 0)),
                    $n((float) ($totals['rent_billed'] ?? 0)),
                    $n((float) ($totals['garbage_billed'] ?? 0)),
                    $n((float) ($totals['water_billed'] ?? 0)),
                    $n((float) ($totals['rent_received'] ?? 0)),
                    $n((float) ($totals['garbage_received'] ?? 0)),
                    $n((float) ($totals['water_received'] ?? 0)),
                    $n((float) ($totals['total_received'] ?? 0)),
                ];

                yield [
                    'Occupancy',
                    'Occupied',
                    (string) (($settlement['unit_stats']['units_occupied'] ?? 0)),
                    'Vacant',
                    (string) (($settlement['unit_stats']['units_vacant'] ?? 0)),
                    '', '', '', '', '', '', '', '', '',
                ];

                foreach ($settlement['additions'] ?? [] as $addition) {
                    yield [
                        'Addition',
                        '',
                        (string) ($addition['description'] ?? 'Addition'),
                        '', '', '', '', '', '', '', '', '', '',
                        $n((float) ($addition['amount'] ?? 0)),
                    ];
                }
                yield ['Addition totals', '', 'TOTAL ADDITIONS', '', '', '', '', '', '', '', '', '', '', $n((float) ($settlement['additions_total'] ?? 0))];

                foreach ($settlement['deductions'] ?? [] as $deduction) {
                    yield [
                        'Deduction',
                        '',
                        (string) ($deduction['description'] ?? 'Deduction'),
                        '', '', '', '', '', '', '', '', '', '',
                        $n((float) ($deduction['amount'] ?? 0)),
                    ];
                }
                yield ['Deduction totals', '', 'TOTAL DEDUCTIONS', '', '', '', '', '', '', '', '', '', '', $n((float) ($settlement['deductions_total'] ?? 0))];

                yield ['Summary', '', 'Rent received', '', '', '', '', '', '', '', '', '', '', $n((float) ($settlement['rent_received'] ?? 0))];
                yield ['Summary', '', 'Total utility', '', '', '', '', '', '', '', '', '', '', $n((float) ($settlement['utility_received'] ?? 0))];
                yield ['Summary', '', 'Less management fee estimate', '', '', '', '', '', '', '', '', '', '', $n((float) ($settlement['agreement']['management_fee'] ?? $settlement['management_fee'] ?? 0))];
                yield ['Summary', '', 'Less other expenses', '', '', '', '', '', '', '', '', '', '', $n((float) ($settlement['other_expenses'] ?? 0))];
                yield ['Summary', '', 'Add total additions', '', '', '', '', '', '', '', '', '', '', $n((float) ($settlement['additions_total'] ?? 0))];
                yield ['Summary', '', 'Less total deductions', '', '', '', '', '', '', '', '', '', '', $n((float) ($settlement['deductions_total'] ?? 0))];
                yield ['Summary', '', 'Balance B/F', '', '', '', '', '', '', '', '', '', '', $n((float) ($settlement['balance_brought_forward'] ?? 0))];
                yield ['Summary', '', 'Net amount due', '', '', '', '', '', '', '', '', '', '', $n((float) ($settlement['net_amount_due'] ?? 0))];
            },
            TabularExport::FORMAT_CSV,
        );
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @return array<string, mixed>
     */
    private function settlementBranding(?int $agentUserId = null): array
    {
        return \App\Support\Property\PropertyWorkspaceBranding::documentSnapshot($agentUserId);
    }

    public function landlordPayouts(Request $request): View
    {
        $status = strtolower(trim($request->string('status')->toString()));
        $landlordId = (int) $request->integer('landlord_id');
        $rows = PmLandlordPayout::query()
            ->with(['items.property', 'items.landlord'])
            ->when($landlordId > 0, fn ($q) => $q->whereHas('items', fn ($items) => $items->where('landlord_id', $landlordId)))
            ->when(in_array($status, ['draft', 'approved', 'paid', 'pending'], true), function ($q) use ($status) {
                if ($status === 'pending') {
                    return $q->where('payout_status', 'pending');
                }

                return $q->where('status', $status);
            })
            ->orderByDesc('id')
            ->paginate(\App\Support\ListPageSize::resolve(request()->input('per_page'), 100))
            ->withQueryString();

        return property_view('property.agent.accounting.payables_landlord_payouts', [
            'rows' => $rows,
            'filters' => compact('status', 'landlordId'),
            'b2cConfigured' => app(MpesaDarajaService::class)->isB2cConfigured(),
        ]);
    }

    public function landlordAdvances(Request $request, LandlordAdvanceService $advances): View
    {
        $filters = [
            'property_id' => (int) $request->integer('property_id'),
            'landlord_id' => (int) $request->integer('landlord_id'),
            'status' => trim($request->string('status')->toString()),
            'search' => trim($request->string('search')->toString()),
        ];

        $index = $advances->buildIndex($filters);

        $properties = Property::query()->orderBy('name')->get(['id', 'name']);
        $landlords = DB::table('property_landlord as pl')
            ->join('users as u', 'u.id', '=', 'pl.user_id')
            ->when($filters['property_id'] > 0, fn ($q) => $q->where('pl.property_id', $filters['property_id']))
            ->when(AgentWorkspaceScope::shouldApply(), fn ($q) => $q->join('properties as p', 'p.id', '=', 'pl.property_id')->whereIn('p.agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id]))
            ->distinct()
            ->orderBy('u.name')
            ->get(['u.id', 'u.name']);

        return property_view('property.agent.accounting.landlord_advances', [
            'schedules' => $index['schedules'],
            'advances' => $index['advances'],
            'stats' => $index['stats'],
            'properties' => $properties,
            'landlords' => $landlords,
            'filters' => $filters,
        ]);
    }

    public function storeLandlordAdvance(Request $request, LandlordAdvanceService $advances): RedirectResponse
    {
        $validated = $request->validate([
            'property_id' => ['required', 'integer', 'min:1'],
            'landlord_id' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'agreed_pay_date' => ['nullable', 'date'],
            'payment_reference' => ['nullable', 'string', 'max:128'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $advanceAllowed = DB::table('property_landlord')
            ->where('property_id', (int) $validated['property_id'])
            ->where('user_id', (int) $validated['landlord_id'])
            ->value('advances_allowed');
        if ($advanceAllowed === null) {
            return back()->withErrors(['landlord_id' => 'This landlord is not linked to the selected property.']);
        }
        if (! (bool) $advanceAllowed) {
            return back()->withErrors(['amount' => 'Advance payments are disabled for this landlord and property agreement.']);
        }

        $payout = $advances->recordAdvance(
            (int) $validated['property_id'],
            (int) $validated['landlord_id'],
            (float) $validated['amount'],
            $request->user(),
            isset($validated['agreed_pay_date']) ? Carbon::parse($validated['agreed_pay_date']) : null,
            $validated['payment_reference'] ?? null,
            $validated['notes'] ?? null,
            false,
        );

        return back()->with('status', 'Advance recorded as payout #'.$payout->id.' for '.PropertyMoney::kes((float) $payout->total_amount).'.');
    }

    public function updateLandlordAgreedPaySchedule(Request $request, LandlordAdvanceService $advances): RedirectResponse
    {
        $validated = $request->validate([
            'property_id' => ['required', 'integer', 'min:1'],
            'landlord_id' => ['required', 'integer', 'min:1'],
            'agreed_pay_day' => ['nullable', 'integer', 'min:1', 'max:28'],
            'agreed_pay_notes' => ['nullable', 'string', 'max:255'],
        ]);

        $advances->updateAgreedPaySchedule(
            (int) $validated['property_id'],
            (int) $validated['landlord_id'],
            isset($validated['agreed_pay_day']) ? (int) $validated['agreed_pay_day'] : null,
            $validated['agreed_pay_notes'] ?? null,
        );

        return back()->with('status', 'Agreed pay schedule updated.');
    }

    public function markLandlordAdvanceRecovered(Request $request, PmLandlordPayoutItem $item, LandlordAdvanceService $advances): RedirectResponse
    {
        $advances->markAdvanceRecovered($item);

        return back()->with('status', 'Advance #'.$item->id.' marked as recovered.');
    }

    public function writeOffLandlordAdvance(Request $request, PmLandlordPayoutItem $item, LandlordAdvanceService $advances): RedirectResponse
    {
        $advances->markAdvanceWrittenOff($item, $request->user());

        return back()->with('status', 'Advance #'.$item->id.' written off.');
    }

    public function propertyTakeonBalances(Request $request, PropertyTakeonBalanceService $takeons): View
    {
        $filters = [
            'property_id' => (int) $request->integer('property_id'),
            'landlord_id' => (int) $request->integer('landlord_id'),
            'search' => trim($request->string('search')->toString()),
        ];

        $index = $takeons->buildIndex($filters);

        $properties = Property::query()->orderBy('name')->get(['id', 'name', 'code']);
        $landlords = DB::table('property_landlord as pl')
            ->join('users as u', 'u.id', '=', 'pl.user_id')
            ->when($filters['property_id'] > 0, fn ($q) => $q->where('pl.property_id', $filters['property_id']))
            ->when(AgentWorkspaceScope::shouldApply(), fn ($q) => $q->join('properties as p', 'p.id', '=', 'pl.property_id')->whereIn('p.agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id]))
            ->distinct()
            ->orderBy('u.name')
            ->get(['u.id', 'u.name']);

        return property_view('property.agent.accounting.property_takeon_balances', [
            'rows' => $index['rows'],
            'stats' => $index['stats'],
            'properties' => $properties,
            'landlords' => $landlords,
            'filters' => $filters,
        ]);
    }

    public function storePropertyTakeonBalance(Request $request, PropertyTakeonBalanceService $takeons): RedirectResponse
    {
        $validated = $request->validate([
            'property_id' => ['required', 'integer', 'min:1'],
            'landlord_id' => ['required', 'integer', 'min:1'],
            'balance' => ['required', 'numeric', 'not_in:0'],
            'balance_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'takeon_form' => ['nullable', 'string'],
        ]);

        $takeon = $takeons->recordTakeon(
            (int) $validated['property_id'],
            (int) $validated['landlord_id'],
            (float) $validated['balance'],
            Carbon::parse($validated['balance_date']),
            $request->user(),
            $validated['notes'] ?? null,
        );

        return back()->with('status', 'Take-on balance saved for '.($takeon->property?->name ?? 'property').' — '.PropertyMoney::kes((float) $takeon->balance).' as at '.$takeon->balance_date?->format('d M Y').'.');
    }

    public function importPropertyTakeonBalances(Request $request, PropertyTakeonBalanceService $takeons): RedirectResponse
    {
        $validated = $request->validate([
            'import_file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $summary = $takeons->importFromUpload($validated['import_file'], $request->user());

        $message = sprintf(
            'Import complete: %d created, %d updated, %d skipped.',
            (int) ($summary['created'] ?? 0),
            (int) ($summary['updated'] ?? 0),
            (int) ($summary['skipped'] ?? 0),
        );

        if (($summary['errors'] ?? []) !== []) {
            return back()->withErrors(['import_file' => implode(' ', $summary['errors'])]);
        }

        if (($summary['warnings'] ?? []) !== []) {
            $message .= ' '.count($summary['warnings']).' warning(s) — check logs or re-import with dry-run.';
        }

        return back()->with('status', $message);
    }

    public function destroyPropertyTakeonBalance(Request $request, PmPropertyTakeonBalance $takeon, PropertyTakeonBalanceService $takeons): RedirectResponse
    {
        $label = $takeon->property?->name ?? 'property #'.$takeon->property_id;
        $takeons->deleteTakeon($takeon, $request->user());

        return back()->with('status', 'Take-on balance removed for '.$label.'. Ledger reversal posted.');
    }

    public function updatePropertyTakeonBalance(Request $request, PmPropertyTakeonBalance $takeon, PropertyTakeonBalanceService $takeons): RedirectResponse
    {
        $validated = $request->validate([
            'balance' => ['required', 'numeric', 'not_in:0'],
            'balance_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'takeon_form' => ['nullable', 'string'],
            'takeon_id' => ['nullable', 'integer'],
            'takeon_label' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $takeons->recordTakeon(
            (int) $takeon->property_id,
            (int) $takeon->landlord_id,
            (float) $validated['balance'],
            Carbon::parse($validated['balance_date']),
            $request->user(),
            $validated['notes'] ?? null,
            true,
        );

        return back()->with('status', 'Take-on balance updated for '.($updated->property?->name ?? 'property').' — '.PropertyMoney::kes((float) $updated->balance).'.');
    }

    public function matchPaymentVoucher(
        Request $request,
        PmEzenPaymentVoucher $voucher,
        EzenPaymentVouchersImportService $importer,
    ): RedirectResponse {
        $data = $request->validate([
            'landlord_id' => ['required', 'integer', 'exists:users,id'],
            'post_gl' => ['nullable', 'boolean'],
        ]);

        $result = $importer->assignLandlordAndPost(
            $voucher,
            (int) $data['landlord_id'],
            $request->user(),
            $request->boolean('post_gl'),
        );

        if (! ($result['ok'] ?? false)) {
            return back()->withErrors(['landlord_id' => $result['message'] ?? 'Match failed.'])->withInput();
        }

        return back()->with('status', $result['message']);
    }

    public function markVendorBillPaid(Request $request, PmEzenBill $bill): RedirectResponse
    {
        return redirect()
            ->route('property.accounting.payables.payment_vouchers.create', ['bill_id' => $bill->id])
            ->with('status', 'Record a payment voucher to settle this bill and post the property expense.');
    }

    public function accountsPayable(Request $request): View|StreamedResponse
    {
        if (! Schema::hasTable('pm_ezen_bills')) {
            return property_view('property.agent.accounting.payables_accounts', [
                'stats' => [['label' => 'Bills', 'value' => '0', 'hint' => 'Bill register is unavailable until setup is complete']],
                'columns' => ['Bill #', 'Ven. Inv #', 'Date', 'Due date', 'Vendor', 'Property', 'Memo', 'Total', 'Paid', 'Due', 'Status'],
                'tableRows' => [],
                'paginator' => null,
                'filters' => [
                    'q' => '',
                    'vendor' => '',
                    'status' => '',
                    'from' => '',
                    'to' => '',
                ],
            ]);
        }

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'vendor' => trim((string) $request->query('vendor', $request->query('supplier', ''))),
            'status' => strtolower(trim((string) $request->query('status', ''))),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
        ];
        $perPage = \App\Support\ListPageSize::resolve($request->query('per_page'), 30);

        $query = PmEzenBill::query()->with('property');
        if ($filters['q'] !== '') {
            $q = $filters['q'];
            $query->where(function ($inner) use ($q): void {
                $inner->where('ezen_bill_no', 'like', '%'.$q.'%')
                    ->orWhere('vendor_invoice_no', 'like', '%'.$q.'%')
                    ->orWhere('vendor_name', 'like', '%'.$q.'%')
                    ->orWhere('memo', 'like', '%'.$q.'%');
            });
        }
        if ($filters['vendor'] !== '') {
            $query->where('vendor_name', 'like', '%'.$filters['vendor'].'%');
        }
        if (in_array($filters['status'], ['paid', 'partial', 'unpaid', 'closed', 'open'], true)) {
            if (in_array($filters['status'], ['closed', 'open'], true)) {
                $query->where('listing_status', $filters['status']);
            } else {
                $query->where('payment_status', $filters['status']);
            }
        }
        if ($filters['from'] !== '') {
            $query->whereDate('bill_date', '>=', $filters['from']);
        }
        if ($filters['to'] !== '') {
            $query->whereDate('bill_date', '<=', $filters['to']);
        }

        $query->orderByDesc('bill_date')->orderByDesc('ezen_bill_no');

        if ($request->has('export') || $request->has('format')) {
            $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));
            $items = (clone $query)->limit(5000)->get();

            return TabularExport::stream(
                'ezen-bills-'.now()->format('Ymd_His'),
                ['Bill #', 'Ven. Inv #', 'Date', 'Due date', 'Vendor', 'Property', 'Memo', 'Total', 'Paid', 'Due', 'Listing', 'Status'],
                function () use ($items) {
                    foreach ($items as $bill) {
                        yield [
                            $bill->ezen_bill_no,
                            (string) ($bill->vendor_invoice_no ?? ''),
                            $bill->bill_date?->format('Y-m-d') ?? '',
                            $bill->due_date?->format('Y-m-d') ?? '',
                            (string) $bill->vendor_name,
                            (string) ($bill->property?->name ?? ''),
                            (string) ($bill->memo ?? ''),
                            number_format((float) $bill->total_amount, 2, '.', ''),
                            number_format((float) $bill->total_paid, 2, '.', ''),
                            number_format((float) $bill->amount_due, 2, '.', ''),
                            $bill->displayListingStatus(),
                            $bill->displayPaymentStatus(),
                        ];
                    }
                },
                $format,
                ['title' => 'Vendor Bills'],
            );
        }

        $bills = (clone $query)->paginate($perPage)->withQueryString();
        $totalAmount = (clone $query)->sum('total_amount');
        $amountDue = (clone $query)->sum('amount_due');
        $paidCount = (clone $query)->where('payment_status', PmEzenBill::STATUS_PAID)->count();

        $stats = [
            ['label' => 'Bills', 'value' => (string) $bills->total(), 'hint' => 'Imported vendor bills listing', 'emphasis' => true],
            ['label' => 'Total billed', 'value' => PropertyMoney::kes((float) $totalAmount), 'hint' => 'Filtered listing total'],
            ['label' => 'Amount due', 'value' => PropertyMoney::kes((float) $amountDue), 'hint' => 'Still outstanding'],
            ['label' => 'Paid / closed', 'value' => (string) $paidCount, 'hint' => 'Fully settled bills'],
        ];

        $rows = $bills->getCollection()->map(function (PmEzenBill $bill) {
            $actions = new HtmlString(view('property.agent.partials.vendor_bill_row_actions', [
                'bill' => $bill,
            ])->render());

            return [
                $bill->ezen_bill_no,
                $bill->vendor_invoice_no !== null && $bill->vendor_invoice_no !== '' ? $bill->vendor_invoice_no : '—',
                $bill->bill_date?->format('Y-m-d') ?? '—',
                $bill->due_date?->format('Y-m-d') ?? '—',
                $bill->vendor_name,
                $bill->property?->name ?? '—',
                $bill->memo !== null && $bill->memo !== '' ? $bill->memo : '—',
                number_format((float) $bill->total_amount, 2),
                number_format((float) $bill->total_paid, 2),
                number_format((float) $bill->amount_due, 2),
                $bill->displayListingStatus().' / '.$bill->displayPaymentStatus(),
                $actions,
            ];
        })->all();

        return property_view('property.agent.accounting.payables_accounts', [
            'stats' => $stats,
            'columns' => ['Bill #', 'Ven. Inv #', 'Date', 'Due date', 'Vendor', 'Property', 'Memo', 'Total', 'Paid', 'Due', 'Status', 'Actions'],
            'tableRows' => $rows,
            'paginator' => $bills,
            'filters' => $filters,
        ]);
    }

    public function bankReconciliation(Request $request): View
    {
        $cashSide = PmAccountingEntry::query()
            ->where(function ($q) {
                $q->where('account_name', 'like', '%cash%')->orWhere('account_name', 'like', '%bank%');
            })
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $statement = null;
        $bankSide = collect();
        if (Schema::hasTable('pm_bank_statements') && Schema::hasTable('pm_bank_statement_lines')) {
            $statement = PmBankStatement::query()
                ->orderByDesc('period_to')
                ->orderByDesc('id')
                ->first();
            if ($statement) {
                $bankSide = PmBankStatementLine::query()
                    ->where('pm_bank_statement_id', $statement->id)
                    ->orderBy('txn_date')
                    ->orderBy('id')
                    ->get();
            }
        }

        if ($bankSide->isEmpty() && Schema::hasTable('unassigned_payments')) {
            $bankSide = UnassignedPayment::query()->orderByDesc('id')->limit(100)->get();
        }

        return property_view('property.agent.accounting.cash_bank_reconciliation', [
            'cashSide' => $cashSide,
            'bankSide' => $bankSide,
            'statement' => $statement,
        ]);
    }

    public function balanceSheet(Request $request): View|StreamedResponse
    {
        $asAt = $request->date('as_at')?->toDateString() ?? now()->toDateString();
        $entries = PmAccountingEntry::query()->whereDate('entry_date', '<=', $asAt)->get();
        $assets = (float) $entries->where('category', PmAccountingEntry::CATEGORY_ASSET)->reduce(fn ($c, $e) => $c + ($e->entry_type === PmAccountingEntry::TYPE_DEBIT ? (float) $e->amount : -(float) $e->amount), 0);
        $liabilities = (float) $entries->where('category', PmAccountingEntry::CATEGORY_LIABILITY)->reduce(fn ($c, $e) => $c + ($e->entry_type === PmAccountingEntry::TYPE_CREDIT ? (float) $e->amount : -(float) $e->amount), 0);
        $equity = (float) $entries->where('category', PmAccountingEntry::CATEGORY_EQUITY)->reduce(fn ($c, $e) => $c + ($e->entry_type === PmAccountingEntry::TYPE_CREDIT ? (float) $e->amount : -(float) $e->amount), 0);
        // Until year-end closing entries transfer income and expenses into
        // retained earnings, include cumulative net income in the equity section.
        $income = (float) $entries->where('category', PmAccountingEntry::CATEGORY_INCOME)->reduce(fn ($c, $e) => $c + ($e->entry_type === PmAccountingEntry::TYPE_CREDIT ? (float) $e->amount : -(float) $e->amount), 0);
        $expenses = (float) $entries->where('category', PmAccountingEntry::CATEGORY_EXPENSE)->reduce(fn ($c, $e) => $c + ($e->entry_type === PmAccountingEntry::TYPE_DEBIT ? (float) $e->amount : -(float) $e->amount), 0);
        $currentEarnings = $income - $expenses;
        $equity += $currentEarnings;

        $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));
        if (in_array(strtolower((string) $request->query('export', $request->query('format', ''))), TabularExport::REVENUE_FORMATS, true)) {
            return TabularExport::stream('balance-sheet-as-at-'.$asAt, ['Section', 'Amount (KES)'], static function () use ($assets, $liabilities, $equity, $currentEarnings): iterable {
                yield ['Assets', (string) $assets];
                yield ['Liabilities', (string) $liabilities];
                yield ['Equity', (string) $equity];
                yield ['Current earnings included in equity', (string) $currentEarnings];
            }, $format);
        }

        $trustBalances = app(PropertyTrustAccountingService::class)->balances((int) (AgentWorkspaceScope::currentAgentUserId() ?? 0), Carbon::parse($asAt));
        return property_view('property.agent.accounting.reports.balance_sheet', compact('asAt', 'assets', 'liabilities', 'equity', 'currentEarnings', 'trustBalances'));
    }

    public function agedReceivables(Request $request): View|StreamedResponse
    {
        $propertyId = max(0, (int) $request->query('property_id', 0));
        $asOf = $request->date('as_of') ?? now();
        $balanceSnapshot = app(FinanceBalanceSnapshotService::class);
        $invoices = $balanceSnapshot->billableArQuery()->with(['tenant', 'unit.property'])
            ->whereDate('issue_date', '<=', $asOf->toDateString())
            ->when($propertyId > 0, fn ($query) => $query->whereHas('unit', fn ($unit) => $unit->where('property_id', $propertyId)))
            ->get();
        $appliedByInvoice = DB::table('pm_payment_allocations as a')->join('pm_payments as pay', 'pay.id', '=', 'a.pm_payment_id')
            ->whereIn('a.pm_invoice_id', $invoices->pluck('id'))
            ->where('pay.status', PmPayment::STATUS_COMPLETED)->whereDate('pay.paid_at', '<=', $asOf->toDateString())
            ->where(function ($query) use ($asOf): void {
                $query->whereNull('a.is_reversed')->orWhere('a.is_reversed', false)->orWhere('a.reversed_at', '>', $asOf->endOfDay());
            })
            ->selectRaw('a.pm_invoice_id, SUM(a.amount) as applied')->groupBy('a.pm_invoice_id')->pluck('applied', 'a.pm_invoice_id');
        $rows = $invoices->map(function (PmInvoice $inv) use ($appliedByInvoice, $asOf): array {
            $balance = max(0.0, round((float) $inv->amount - (float) ($appliedByInvoice[$inv->id] ?? 0), 2));
            $days = \App\Support\Property\InvoiceAging::overdueDays($inv->due_date, $asOf);
            return ['invoice' => $inv, 'balance' => $balance, 'days' => $days];
        })->filter(fn (array $row) => $row['balance'] > 0.009)->values();

        $tenantIds = $rows->pluck('invoice.pm_tenant_id')->filter()->unique()->values();
        $lastPayments = DB::table('pm_payment_allocations as a')
            ->join('pm_payments as pay', 'pay.id', '=', 'a.pm_payment_id')
            ->join('pm_invoices as i', 'i.id', '=', 'a.pm_invoice_id')
            ->whereIn('i.pm_tenant_id', $tenantIds)
            ->where('pay.status', PmPayment::STATUS_COMPLETED)
            ->whereDate('pay.paid_at', '<=', $asOf->toDateString())
            ->whereNotNull('pay.paid_at')
            ->when($propertyId > 0, fn ($query) => $query->where('i.property_unit_id', '>', 0)->whereExists(fn ($sub) => $sub->selectRaw('1')->from('property_units as u')->whereColumn('u.id', 'i.property_unit_id')->where('u.property_id', $propertyId)))
            ->when(Schema::hasColumn('pm_payment_allocations', 'is_reversed'), fn ($query) => $query->where(fn ($active) => $active->whereNull('a.is_reversed')->orWhere('a.is_reversed', false)))
            ->selectRaw('i.pm_tenant_id, MAX(pay.paid_at) as last_paid_at')->groupBy('i.pm_tenant_id')->pluck('last_paid_at', 'i.pm_tenant_id');
        $rows = $rows->groupBy(fn ($row) => (int) $row['invoice']->pm_tenant_id.'-'.(int) $row['invoice']->property_unit_id)->map(function ($invoices) use ($lastPayments) {
            $first = $invoices->first();
            $tenantId = (int) $first['invoice']->pm_tenant_id;
            $days = max(array_column($invoices->all(), 'days'));
            $buckets = ['0-30' => 0.0, '31-60' => 0.0, '61-90' => 0.0, '90+' => 0.0];
            foreach ($invoices as $invoiceRow) {
                $bucket = match (true) {
                    $invoiceRow['days'] <= 30 => '0-30',
                    $invoiceRow['days'] <= 60 => '31-60',
                    $invoiceRow['days'] <= 90 => '61-90',
                    default => '90+',
                };
                $buckets[$bucket] += (float) $invoiceRow['balance'];
            }
            return [
                'invoice' => $first['invoice'],
                'invoices' => $invoices->pluck('invoice')->values(),
                'balance' => round((float) $invoices->sum('balance'), 2),
                'days' => $days,
                'buckets' => array_map(fn ($amount) => round($amount, 2), $buckets),
                'last_payment_date' => ! empty($lastPayments[$tenantId]) ? Carbon::parse($lastPayments[$tenantId])->toDateString() : null,
            ];
        })->values();

        $export = strtolower((string) $request->query('export', $request->query('format', '')));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            return TabularExport::stream('aged-receivables', ['Tenant', 'Tenant phone', 'Property', 'Invoices', 'Last payment date', 'Days overdue', '0-30', '31-60', '61-90', '90+', 'Balance (KES)'], static function () use ($rows): iterable {
                foreach ($rows as $row) {
                    $invoice = $row['invoice'];
                    $balance = (float) $row['balance'];
                    $days = (int) $row['days'];
                    yield [
                        (string) ($invoice->tenant?->name ?? ''),
                        (string) ($invoice->tenant?->phone ?? ''),
                        (string) ($invoice->unit?->property?->name ?? ''),
                        $row['invoices']->pluck('invoice_no')->filter()->implode(', '),
                        (string) ($row['last_payment_date'] ?? ''),
                        (string) $days,
                        (string) $row['buckets']['0-30'],
                        (string) $row['buckets']['31-60'],
                        (string) $row['buckets']['61-90'],
                        (string) $row['buckets']['90+'],
                        (string) $balance,
                    ];
                }
            }, $export);
        }

        return property_view('property.agent.accounting.reports.aged_receivables', ['rows' => $rows, 'properties' => Property::query()->orderBy('name')->get(['id', 'name']), 'propertyId' => $propertyId, 'asOf' => $asOf->toDateString()]);
    }

    public function agedPayables(Request $request): View|StreamedResponse
    {
        if (Schema::hasTable('pm_ezen_bills') && PmEzenBill::query()->exists()) {
            $rows = PmEzenBill::query()
                ->selectRaw('vendor_name as supplier_name, amount_due as amount, due_date as invoice_date, payment_status as status')
                ->where('amount_due', '>', 0)
                ->orderByDesc('due_date')
                ->get();

            return $this->agedPayablesResponse($request, $rows);
        }

        $agentId = AgentWorkspaceScope::currentAgentUserId();
        $rows = Schema::hasTable('pm_supplier_invoices')
            ? DB::table('pm_supplier_invoices as i')
                ->leftJoin('pm_suppliers as s', 's.id', '=', 'i.supplier_id')
                ->selectRaw('s.name as supplier_name, i.amount, i.invoice_date, i.status')
                ->when($agentId !== null, fn ($q) => $q->where('i.agent_user_id', $agentId))
                ->get()
            : collect();

        return $this->agedPayablesResponse($request, $rows);
    }

    public function agencyNetRevenue(Request $request): View|StreamedResponse
    {
        $from = $request->date('from')?->toDateString() ?? now()->startOfMonth()->toDateString();
        $to = $request->date('to')?->toDateString() ?? now()->toDateString();
        abort_if($from > $to, 422, 'The start date must be before the end date.');
        $propertyId = max(0, (int) $request->query('property_id', 0));
        $rows = [];
        $commissionRows = PmLandlordCommissionInvoice::query()->with(['property', 'landlord'])
            ->whereBetween('issue_date', [$from, $to])->when($propertyId > 0, fn ($q) => $q->where('property_id', $propertyId))->get();
        foreach ($commissionRows as $invoice) {
            $rows[] = [$invoice->issue_date?->toDateString() ?? '', $invoice->property?->name ?? '—', 'Management commission', $invoice->landlord?->name ?? '—', (float) $invoice->commission_amount, 0.0, 'Commission invoice '.$invoice->invoice_no];
        }
        $entries = PmAccountingEntry::query()->whereBetween('entry_date', [$from, $to])
            ->when($propertyId > 0, fn ($q) => $q->where(fn ($scope) => $scope->where('property_id', $propertyId)->orWhereNull('property_id')))
            ->where(function ($q) { $q->where('account_name', 'like', '%agency%')->orWhere('account_name', 'like', '%letting%')->orWhere('account_name', 'like', '%placement%')->orWhere('account_name', 'like', '%retained%'); })
            ->where('account_name', 'not like', '%commission%')
            ->get();
        foreach ($entries as $entry) {
            $income = strtolower((string) $entry->category) === PmAccountingEntry::CATEGORY_INCOME && strtolower((string) $entry->entry_type) === PmAccountingEntry::TYPE_CREDIT;
            $expense = strtolower((string) $entry->category) === PmAccountingEntry::CATEGORY_EXPENSE;
            if (! $income && ! $expense) continue;
            $rows[] = [$entry->entry_date?->toDateString() ?? '', $entry->property?->name ?? 'Agency-wide', (string) $entry->account_name, '', $income ? (float) $entry->amount : 0.0, $expense ? (float) $entry->amount : 0.0, (string) ($entry->description ?: $entry->reference)];
        }
        usort($rows, static fn (array $a, array $b) => strcmp((string) $a[0], (string) $b[0]));
        $incomeTotal = round(array_sum(array_column($rows, 4)), 2);
        $expenseTotal = round(array_sum(array_column($rows, 5)), 2);
        $columns = ['Date', 'Property', 'Revenue / expense category', 'Landlord', 'Agency income (KES)', 'Agency expense (KES)', 'Reference'];
        $export = strtolower((string) $request->query('export', $request->query('format', '')));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            return TabularExport::stream('agency-net-revenue-'.$from.'-'.$to, $columns, static function () use ($rows): iterable { yield from $rows; }, $export, ['title' => 'Agency net revenue and expenses']);
        }
        return property_view('property.agent.accounting.reports.agency_net_revenue', [
            'rows' => $rows, 'columns' => $columns, 'incomeTotal' => $incomeTotal, 'expenseTotal' => $expenseTotal,
            'netTotal' => round($incomeTotal - $expenseTotal, 2), 'from' => $from, 'to' => $to, 'propertyId' => $propertyId,
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function agedPayablesResponse(Request $request, $rows): View|StreamedResponse
    {
        $export = strtolower((string) $request->query('export', $request->query('format', '')));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            return TabularExport::stream('aged-payables', ['Supplier', 'Invoice date', 'Status', 'Days outstanding', 'Amount (KES)'], static function () use ($rows): iterable {
                foreach ($rows as $row) {
                    $date = $row->invoice_date ?? $row->bill_date ?? null;
                    yield [
                        (string) ($row->supplier_name ?? $row->vendor_name ?? ''),
                        $date ? Carbon::parse($date)->toDateString() : '',
                        (string) ($row->status ?? $row->payment_status ?? ''),
                        $date ? (string) max(0, Carbon::parse($date)->startOfDay()->diffInDays(now()->startOfDay(), false)) : '',
                        (string) ($row->amount ?? $row->total_amount ?? 0),
                    ];
                }
            }, $export);
        }
        return property_view('property.agent.accounting.reports.aged_payables', ['rows' => $rows]);
    }

    public function mriSchedule(Request $request, MriScheduleService $mri): View|StreamedResponse
    {
        abort_unless(\App\Support\Property\OperatingRegion::currentCountryCode() === 'KE', 404);
        $year = (int) $request->query('year', now()->year);
        if ($year < now()->subYears(10)->year || $year > now()->addYear()->year) {
            abort(422, 'Select a reporting year within the available range.');
        }

        $propertyId = max(0, (int) $request->query('property_id', 0));
        $landlordId = max(0, (int) $request->query('landlord_id', 0));
        $allRows = $mri->build($year, AgentWorkspaceScope::workspaceOwnerIds());
        $rows = array_values(array_filter($allRows, static fn (array $row): bool => ($propertyId <= 0 || (int) $row['property_id'] === $propertyId) && ($landlordId <= 0 || (int) $row['landlord_id'] === $landlordId)));
        $export = strtolower(trim((string) $request->query('export', '')));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            return TabularExport::stream(
                'mri-rental-income-'.$year,
                ['Month', 'Landlord', 'Landlord KRA PIN', 'Property', 'Property type', 'Gross rent received (KES)', 'Annual gross residential rent in workspace (KES)', 'Indicative MRI at 7.5% (KES)', 'Eligibility note'],
                static function () use ($rows, $year): iterable {
                    foreach ($rows as $row) {
                        yield [
                            Carbon::create($year, (int) $row['month'], 1)->format('F'),
                            $row['landlord'],
                            $row['landlord_kra_pin'] ?? '',
                            $row['property'],
                            $row['property_type'],
                            number_format($row['gross_rent'], 2, '.', ''),
                            number_format($row['annual_gross'], 2, '.', ''),
                            number_format($row['mri_estimate'], 2, '.', ''),
                            $row['eligibility'],
                        ];
                    }
                },
                $export,
            );
        }

        return property_view('property.agent.accounting.reports.mri_schedule', [
            'year' => $year,
            'rows' => $rows,
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
            'landlords' => DB::table('property_landlord as pl')->join('properties as p', 'p.id', '=', 'pl.property_id')->join('users as u', 'u.id', '=', 'pl.user_id')->whereIn('p.agent_user_id', AgentWorkspaceScope::workspaceOwnerIds())->distinct()->orderBy('u.name')->get(['u.id', 'u.name']),
            'propertyId' => $propertyId,
            'landlordId' => $landlordId,
            'grossTotal' => round((float) collect($rows)->sum('gross_rent'), 2),
            'estimateTotal' => round((float) collect($rows)->sum('mri_estimate'), 2),
            'landlordCount' => collect($rows)->pluck('landlord_id')->unique()->count(),
            'rate' => MriScheduleService::RATE,
            'annualMinimum' => MriScheduleService::ANNUAL_MINIMUM,
            'annualMaximum' => MriScheduleService::ANNUAL_MAXIMUM,
        ]);
    }

    public function rentalWithholdingSchedule(Request $request): View|StreamedResponse
    {
        abort_unless(\App\Support\Property\OperatingRegion::currentCountryCode() === 'KE', 404);
        $from = $request->date('from')?->toDateString() ?? now()->startOfYear()->toDateString();
        $to = $request->date('to')?->toDateString() ?? now()->toDateString();
        abort_if($from > $to, 422, 'The start date must be before the end date.');
        $payments = PmPayment::query()
            ->where('channel', 'withholding_tax')
            ->where('status', PmPayment::STATUS_COMPLETED)
            ->whereDate('paid_at', '>=', $from)
            ->whereDate('paid_at', '<=', $to)
            ->with(['tenant:id,name,account_number', 'allocations.invoice.unit.property'])
            ->orderBy('paid_at')
            ->get();
        $rows = [];
        foreach ($payments as $payment) {
            foreach ($payment->allocations as $allocation) {
                $invoice = $allocation->invoice;
                if (! $invoice) continue;
                $rows[] = [
                    $payment->paid_at?->toDateString() ?? '',
                    (string) ($payment->external_ref ?? data_get($payment->meta, 'certificate_number', '')),
                    (string) ($payment->tenant?->name ?? ''),
                    (string) ($invoice->unit?->property?->name ?? ''),
                    (string) $invoice->invoice_no,
                    (string) $allocation->amount,
                    (string) data_get($payment->meta, 'tax_rate_percent', ''),
                ];
            }
        }
        $export = strtolower((string) $request->query('export', $request->query('format', '')));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            return TabularExport::stream('rental-withholding-credits', ['Date', 'KRA certificate', 'Tenant', 'Property', 'Rent invoice', 'Credit amount (KES)', 'Recorded rate %'], static function () use ($rows): iterable { yield from $rows; }, $export);
        }
        return property_view('property.agent.accounting.reports.rental_withholding', compact('from', 'to', 'rows'));
    }

    public function landlordRemittanceReconciliation(Request $request): View|StreamedResponse
    {
        $from = trim((string) $request->query('from', ''));
        $to = trim((string) $request->query('to', ''));
        $propertyId = max(0, (int) $request->query('property_id', 0));
        $landlordId = max(0, (int) $request->query('landlord_id', 0));
        $payouts = PmLandlordPayout::query()->with(['items.property', 'items.landlord'])
            ->when($from !== '', fn ($query) => $query->whereHas('items', fn ($items) => $items->where('period_month', '>=', $from)))
            ->when($to !== '', fn ($query) => $query->whereHas('items', fn ($items) => $items->where('period_month', '<=', $to)))
            ->when($propertyId > 0, fn ($query) => $query->whereHas('items', fn ($items) => $items->where('property_id', $propertyId)))
            ->when($landlordId > 0, fn ($query) => $query->whereHas('items', fn ($items) => $items->where('landlord_id', $landlordId)))
            ->latest('id')->get();
        $rows = [];
        foreach ($payouts as $payout) {
            foreach ($payout->items as $item) {
                if (($from !== '' && (string) $item->period_month < $from) || ($to !== '' && (string) $item->period_month > $to)) continue;
                if ($propertyId > 0 && (int) $item->property_id !== $propertyId) continue;
                if ($landlordId > 0 && (int) $item->landlord_id !== $landlordId) continue;
                $rows[] = [
                    (string) $payout->id,
                    (string) ($item->period_month ?? ''),
                    (string) ($item->landlord?->name ?? ''),
                    (string) ($item->property?->name ?? ''),
                    (string) $item->line_type,
                    (string) $item->amount,
                    (string) $payout->status,
                    $payout->paid_at?->toDateString() ?? '',
                    (string) ($item->payment_reference ?? $payout->payout_transaction_id ?? ''),
                ];
            }
        }
        $export = strtolower((string) $request->query('export', $request->query('format', '')));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            return TabularExport::stream('landlord-remittance-reconciliation', ['Payout #', 'Period', 'Landlord', 'Property', 'Line type', 'Amount (KES)', 'Payout status', 'Paid date', 'Payment reference'], static function () use ($rows): iterable { yield from $rows; }, $export);
        }
        $landlords = User::query()->where('property_portal_role', 'landlord')->orderBy('name')->get(['id', 'name']);
        $properties = Property::query()->orderBy('name')->get(['id', 'name']);
        return property_view('property.agent.accounting.reports.landlord_remittance', compact('rows', 'from', 'to', 'propertyId', 'landlordId', 'landlords', 'properties'));
    }

    public function bankCollectionReconciliation(Request $request): View|StreamedResponse
    {
        $from = $request->date('from')?->toDateString();
        $to = $request->date('to')?->toDateString();
        $status = strtolower(trim((string) $request->query('status', '')));
        $q = trim((string) $request->query('q', ''));
        $lines = PmBankStatementLine::query()->with(['payment.tenant', 'unassignedPayment', 'statement'])
            ->when($from, fn ($query) => $query->whereDate('txn_date', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('txn_date', '<=', $to))
            ->when(in_array($status, ['matched', 'unmatched', 'bank_only'], true), fn ($query) => $query->where('match_status', $status))
            ->when($q !== '', fn ($query) => $query->where(function ($sub) use ($q): void {
                $sub->where('reference', 'like', '%'.$q.'%')->orWhere('counterparty', 'like', '%'.$q.'%')->orWhere('phone', 'like', '%'.$q.'%')->orWhere('narration', 'like', '%'.$q.'%')
                    ->orWhereHas('payment.tenant', fn ($tenant) => $tenant->where('name', 'like', '%'.$q.'%'));
            }))
            ->orderByDesc('txn_date')->orderByDesc('id')->get();
        $rows = $lines->map(static function (PmBankStatementLine $line): array {
            $tenant = $line->payment?->tenant ?? $line->unassignedPayment?->tenant;
            return [
                $line->txn_date?->toDateString() ?? '',
                (string) ($line->statement?->bank_name ?? $line->source_key ?? ''),
                (string) ($line->reference ?? ''),
                (string) ($line->counterparty ?? ''),
                (string) ($line->phone ?? ''),
                (string) ($tenant?->name ?? ''),
                (string) $line->direction,
                (string) $line->amount,
                (string) $line->match_status,
                (string) ($line->matched_type ?? ''),
                (string) ($line->narration ?? ''),
            ];
        })->all();
        $export = strtolower((string) $request->query('export', $request->query('format', '')));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            return TabularExport::stream('bank-and-mpesa-collection-reconciliation', ['Transaction date', 'Statement / source', 'Reference', 'Counterparty', 'Phone', 'Tenant', 'Direction', 'Amount (KES)', 'Match status', 'Matched as', 'Narration'], static function () use ($rows): iterable { yield from $rows; }, $export);
        }
        return property_view('property.agent.accounting.reports.bank_collection_reconciliation', compact('rows', 'from', 'to', 'status', 'q'));
    }

    public function vatSchedule(Request $request): View|StreamedResponse
    {
        abort_unless(\App\Support\Property\OperatingRegion::currentCountryCode() === 'KE', 404);
        $from = $request->date('from')?->toDateString() ?? now()->startOfMonth()->toDateString();
        $to = $request->date('to')?->toDateString() ?? now()->endOfMonth()->toDateString();
        abort_if($from > $to, 422, 'The start date must be before the end date.');
        $invoices = PmInvoice::query()
            ->whereNotIn('status', [PmInvoice::STATUS_DRAFT, PmInvoice::STATUS_CANCELLED])
            ->whereBetween('issue_date', [$from, $to])
            ->with(['tenant:id,name', 'unit.property', 'items'])
            ->orderBy('issue_date')
            ->get();
        $rows = [];
        foreach ($invoices as $invoice) {
            foreach ($invoice->items as $item) {
                if ((float) ($item->tax_amount ?? 0) <= 0) continue;
                $rows[] = [
                    $invoice->issue_date?->toDateString() ?? '',
                    (string) $invoice->invoice_no,
                    (string) ($invoice->tenant?->name ?? ''),
                    (string) ($invoice->unit?->property?->name ?? ''),
                    (string) ($item->description ?? ''),
                    (string) ($item->tax_pct ?? ''),
                    (string) ($item->line_subtotal ?? 0),
                    (string) ($item->tax_amount ?? 0),
                    (string) ($item->line_total ?? 0),
                ];
            }
        }
        $export = strtolower((string) $request->query('export', $request->query('format', '')));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            return TabularExport::stream('vat-sales-support-schedule', ['Date', 'Invoice', 'Tenant', 'Property', 'Taxable line', 'Tax rate %', 'Taxable amount (KES)', 'Tax amount (KES)', 'Gross line (KES)'], static function () use ($rows): iterable { yield from $rows; }, $export);
        }
        return property_view('property.agent.accounting.reports.vat_schedule', compact('from', 'to', 'rows'));
    }

    public function depositLiabilityReport(Request $request): View|StreamedResponse
    {
        $propertyId = max(0, (int) $request->query('property_id', 0));
        $landlordId = max(0, (int) $request->query('landlord_id', 0));
        $rows = [];
        $deposits = PmTenantDeposit::query()->with(['tenant.leases.unit.property'])->when($propertyId > 0, fn ($query) => $query->whereHas('tenant.leases.unit', fn ($unit) => $unit->where('property_id', $propertyId)))->when($landlordId > 0, fn ($query) => $query->whereHas('tenant.leases.unit.property.landlords', fn ($landlord) => $landlord->where('users.id', $landlordId)))->latest('id')->get();
        $refundTotals = Schema::hasTable('pm_tenant_deposit_refunds')
            ? PmTenantDepositRefund::query()->whereIn('pm_tenant_deposit_id', $deposits->pluck('id'))
                ->selectRaw('pm_tenant_deposit_id, SUM(amount) as total')->groupBy('pm_tenant_deposit_id')->pluck('total', 'pm_tenant_deposit_id')
            : collect();
        foreach ($deposits as $deposit) {
            $refunded = (float) ($refundTotals[$deposit->id] ?? 0);
            $held = (float) $deposit->amount;
            $isUsed = strtolower((string) $deposit->status) === 'used';
            $isRefunded = strtolower((string) $deposit->status) === 'refunded';
            $used = $isUsed ? $held : 0.0;
            $refunded = $isRefunded ? max($held - $used, $refunded) : $refunded;
            $rows[] = [
                'source' => 'Tenant deposit',
                'tenant' => (string) ($deposit->tenant?->name ?? ''),
                'held' => $held,
                'used' => $used,
                'refunded' => min($held, $refunded),
                'liability' => max(0, round($held - $used - $refunded, 2)),
                'status' => (string) $deposit->status,
            ];
        }
        if (Schema::hasTable('lease_deposit_lines') && Schema::hasTable('pm_lease_deposit_deductions')) {
            $lines = LeaseDepositLine::query()->where('is_refundable', true)->whereHas('lease')->with(['lease.pmTenant', 'lease.unit.property'])->when($propertyId > 0, fn ($query) => $query->whereHas('lease.unit', fn ($unit) => $unit->where('property_id', $propertyId)))->when($landlordId > 0, fn ($query) => $query->whereHas('lease.unit.property.landlords', fn ($landlord) => $landlord->where('users.id', $landlordId)))->orderBy('id')->get();
            foreach ($lines as $line) {
                $paid = (float) $line->paid_amount;
                $deducted = (float) PmLeaseDepositDeduction::query()->where('lease_deposit_line_id', $line->id)->whereIn('status', ['approved', 'posted'])->sum('amount');
                $refundable = max(0, round($paid - $deducted, 2));
                $isRefunded = strtolower((string) $line->refund_status) === 'refunded';
                $rows[] = [
                    'source' => 'Lease deposit · '.$line->label,
                    'tenant' => (string) ($line->lease?->pmTenant?->name ?? ''),
                    'held' => $paid,
                    'used' => min($paid, $deducted),
                    'refunded' => $isRefunded ? $refundable : 0.0,
                    'liability' => $isRefunded ? 0.0 : $refundable,
                    'status' => (string) $line->refund_status,
                ];
            }
        }

        $export = strtolower((string) $request->query('export', $request->query('format', '')));
        if (in_array($export, TabularExport::REVENUE_FORMATS, true)) {
            return TabularExport::stream('tenant-deposit-liability', ['Source', 'Tenant', 'Deposit held (KES)', 'Used (KES)', 'Refunded (KES)', 'Remaining liability (KES)', 'Status'], static function () use ($rows): iterable {
                foreach ($rows as $row) {
                    yield [$row['source'], $row['tenant'], (string) $row['held'], (string) $row['used'], (string) $row['refunded'], (string) $row['liability'], $row['status']];
                }
            }, $export);
        }

        return property_view('property.agent.accounting.reports.deposit_liability', ['rows' => $rows, 'properties' => Property::query()->orderBy('name')->get(['id', 'name']), 'landlords' => DB::table('property_landlord as pl')->join('properties as p', 'p.id', '=', 'pl.property_id')->join('users as u', 'u.id', '=', 'pl.user_id')->whereIn('p.agent_user_id', AgentWorkspaceScope::workspaceOwnerIds())->distinct()->orderBy('u.name')->get(['u.id', 'u.name']), 'propertyId' => $propertyId, 'landlordId' => $landlordId]);
    }

    public function reversals(Request $request): View
    {
        $entryReversals = PmAccountingEntry::query()
            ->whereNotNull('reversal_of_id')
            ->orderByDesc('id')
            ->paginate(\App\Support\ListPageSize::resolve(request()->input('per_page'), 100))
            ->withQueryString();

        return property_view('property.agent.accounting.controls.reversals', ['rows' => $entryReversals]);
    }

    public function periods(Request $request): View
    {
        $ownerId = AgentWorkspaceScope::ownerIdForNewRecord();
        app(AccountingPeriodService::class)->openTrailingMonths(1, $ownerId);

        $rows = AccountingPeriod::query()->whereIn('agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [$ownerId])->orderByDesc('start_date')->paginate(\App\Support\ListPageSize::resolve(request()->input('per_page'), 100))->withQueryString();

        return property_view('property.agent.accounting.controls.periods', [
            'rows' => $rows,
            'currentMonthLabel' => now()->format('F Y'),
        ]);
    }

    public function initializePeriods(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'months' => ['nullable', 'integer', 'min:1', 'max:24'],
        ]);

        $months = (int) ($data['months'] ?? 1);
        $created = app(AccountingPeriodService::class)->openTrailingMonths($months, AgentWorkspaceScope::ownerIdForNewRecord());

        if ($created === 0) {
            return back()->with('info', 'Accounting periods already exist for the selected range.');
        }

        return back()->with('success', $created === 1
            ? 'Opened 1 accounting period.'
            : "Opened {$created} accounting periods.");
    }

    public function updatePeriodStatus(Request $request, AccountingPeriod $period): RedirectResponse
    {
        abort_unless((int) ($period->agent_user_id ?? 0) > 0 && in_array((int) $period->agent_user_id, AgentWorkspaceScope::workspaceOwnerIds(), true), 404);
        $data = $request->validate(['status' => ['required', 'in:open,closed,locked']]);
        $period->status = $data['status'];
        if ($data['status'] === AccountingPeriod::STATUS_OPEN) {
            $period->closed_by = null;
            $period->closed_at = null;
        } else {
            $period->closed_by = $request->user()->id;
            $period->closed_at = now();
        }
        $period->save();

        return back()->with('success', 'Period status updated.');
    }

    public function accountMapping(): View
    {
        $workspaceOwnerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) request()->user()->id];
        $accounts = AccountingChartAccount::query()
            ->where(function ($query) use ($workspaceOwnerIds): void {
                $query->whereNull('agent_user_id')->orWhereIn('agent_user_id', $workspaceOwnerIds);
            })
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'type', 'account_type', 'is_cash_account']);
        $accountMap = PropertyAccountingPostingService::accountMap();
        $accountMapIds = [];
        foreach (['accounts_receivable', 'rental_income', 'cash_bank', 'maintenance_expense', 'accounts_payable'] as $key) {
            $accountMapIds[$key] = (int) ($accounts->firstWhere('name', $accountMap[$key] ?? '')?->id ?? 0);
        }
        if (($accountMapIds['cash_bank'] ?? 0) <= 0) {
            $cashAccount = $accounts->first(function (AccountingChartAccount $account): bool {
                $identity = strtolower((string) $account->code.' '.(string) $account->name);
                return str_contains($identity, 'trust') && (str_contains($identity, 'bank') || str_contains($identity, 'cash'));
            }) ?? $accounts->first(function (AccountingChartAccount $account): bool {
                $identity = strtolower((string) $account->code.' '.(string) $account->name);
                return str_contains($identity, 'mpesa') || str_contains($identity, 'm-pesa');
            }) ?? $accounts->first(fn (AccountingChartAccount $account): bool => (bool) $account->is_cash_account);
            $accountMapIds['cash_bank'] = (int) ($cashAccount?->id ?? 0);
        }

        return property_view('property.agent.accounting.settings.account_mapping', [
            'accountMap' => $accountMap,
            'accountMapIds' => $accountMapIds,
            'accounts' => $accounts,
        ]);
    }

    public function financialSettings(): View
    {
        $payrollRaw = PropertyPortalSetting::query()->where('key', 'property_payroll_settings')->value('value');
        $payroll = is_string($payrollRaw) ? (json_decode($payrollRaw, true) ?: []) : [];
        $defaultCommission = PropertyPortalSetting::getValue('commission_default_percent', '10');

        return property_view('property.agent.accounting.settings.financial_settings', [
            'defaultCommission' => $defaultCommission,
            'payroll' => $payroll,
        ]);
    }

    private function postPayrollRun(Request $request, AccountingPayrollPeriod $period): RedirectResponse
    {
        if ($period->status !== AccountingPayrollPeriod::STATUS_APPROVED) {
            return back()->withErrors(['payroll' => 'Cannot post payroll unless it is approved.']);
        }
        if ($period->journal_batch_id) {
            return back()->withErrors(['payroll' => 'Payroll run already posted.']);
        }
        if (abs(((float) $period->total_gross) - (((float) $period->total_net) + ((float) $period->total_deductions))) > 0.001) {
            return back()->withErrors(['payroll' => 'Payroll totals are not balanced (gross must equal net + deductions).']);
        }

        $postingPeriod = AccountingPeriod::query()
            ->whereIn('agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [AgentWorkspaceScope::ownerIdForNewRecord()])
            ->whereDate('start_date', '<=', $period->period_end?->toDateString() ?? now()->toDateString())
            ->whereDate('end_date', '>=', $period->period_end?->toDateString() ?? now()->toDateString())
            ->first();
        if (! $postingPeriod) {
            return back()->withErrors(['payroll' => 'No accounting period is configured for the payroll posting date. Initialize the period before posting.']);
        }
        if (in_array((string) $postingPeriod->status, ['closed', 'locked'], true)) {
            return back()->withErrors(['payroll' => 'Cannot post into a locked/closed accounting period.']);
        }

        $raw = PropertyPortalSetting::query()->where('key', 'property_payroll_settings')->value('value');
        $settings = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
        $expenseAccountName = (string) ($settings['expense_account'] ?? 'Payroll Expense');
        $payableAccountName = (string) ($settings['payable_account'] ?? 'Payroll Payable');
        $deductionsPayableAccountName = (string) ($settings['deductions_payable_account'] ?? 'Payroll Deductions Payable');

        $expenseAccount = AccountingChartAccount::query()->where('name', $expenseAccountName)->first();
        $payableAccount = AccountingChartAccount::query()->where('name', $payableAccountName)->first();
        $deductionsAccount = AccountingChartAccount::query()->where('name', $deductionsPayableAccountName)->first();
        if (! $expenseAccount || ! $payableAccount || ! $deductionsAccount) {
            return back()->withErrors(['payroll' => 'Payroll posting accounts are not fully mapped in settings.']);
        }
        foreach ([$expenseAccount, $payableAccount, $deductionsAccount] as $account) {
            if (! ((bool) ($account->is_active ?? true))) {
                return back()->withErrors(['payroll' => 'Cannot post to disabled accounts.']);
            }
        }

        $payrollLines = $period->lines()->get();
        $employerStatutory = (float) $payrollLines->sum(
            fn (AccountingPayrollLine $line): float => (float) data_get($line->statutory_breakdown, 'employer_statutory_total', 0)
        );
        $expenseAllocations = $this->payrollExpenseAllocations($payrollLines);

        DB::transaction(function () use ($request, $period, $expenseAccount, $payableAccount, $deductionsAccount, $employerStatutory, $expenseAllocations, $payrollLines): void {
            $batch = AccountingJournalBatch::query()->create([
                'date' => $period->period_end?->toDateString() ?? now()->toDateString(),
                'description' => 'Payroll run #'.$period->id.' for '.$period->label,
                'source_type' => 'payroll',
                'source_id' => $period->id,
                'event_type' => 'payroll_posting',
                'source_key' => 'payroll_run',
                'status' => AccountingJournalBatch::STATUS_POSTED,
                'agent_user_id' => AgentWorkspaceScope::ownerIdForNewRecord(),
                'created_by' => $request->user()->id,
                'posted_by' => $request->user()->id,
                'posted_at' => now(),
            ]);

            foreach ($expenseAllocations as $allocation) {
                AccountingJournalLine::query()->create([
                    'batch_id' => $batch->id,
                    'date' => $period->period_end?->toDateString() ?? now()->toDateString(),
                    'account_id' => $expenseAccount->id,
                    'accounting_chart_account_id' => $expenseAccount->id,
                    'property_id' => $allocation['property_id'],
                    'description' => 'Payroll expense for '.$period->label,
                    'debit' => $allocation['amount'],
                    'credit' => 0,
                    'reference' => 'PAY-'.$period->id,
                ]);
            }
            AccountingJournalLine::query()->create([
                'batch_id' => $batch->id,
                'date' => $period->period_end?->toDateString() ?? now()->toDateString(),
                'account_id' => $payableAccount->id,
                'accounting_chart_account_id' => $payableAccount->id,
                'description' => 'Payroll payable for '.$period->label,
                'debit' => 0,
                'credit' => (float) $period->total_net,
                'reference' => 'PAY-'.$period->id,
            ]);
            if ((float) $period->total_deductions > 0) {
                AccountingJournalLine::query()->create([
                    'batch_id' => $batch->id,
                    'date' => $period->period_end?->toDateString() ?? now()->toDateString(),
                    'account_id' => $deductionsAccount->id,
                    'accounting_chart_account_id' => $deductionsAccount->id,
                    'description' => 'Statutory payroll deductions for '.$period->label,
                    'debit' => 0,
                    'credit' => (float) $period->total_deductions + $employerStatutory,
                    'reference' => 'PAY-'.$period->id,
                ]);
            }

            $this->mirrorPayrollToPmEntries(
                $request,
                (float) $period->total_gross + $employerStatutory,
                (float) $period->total_deductions + $employerStatutory,
                (float) $period->total_net,
                $period->period_end?->toDateString() ?? now()->toDateString(),
                'PAY-'.$period->id,
                false,
                $expenseAllocations
            );

            $period->forceFill([
                'status' => AccountingPayrollPeriod::STATUS_POSTED,
                'posted_by' => $request->user()->id,
                'posted_at' => now(),
                'journal_batch_id' => $batch->id,
            ])->save();

            foreach ($payrollLines as $line) {
                StaffFinalSettlement::query()->where('employee_id', $line->employee_id)
                    ->where('agent_user_id', AgentWorkspaceScope::ownerIdForNewRecord())
                    ->where('status', 'approved')->whereYear('exit_date', $period->period_year)->whereMonth('exit_date', $period->period_month)
                    ->update(['status' => 'paid', 'accounting_payroll_line_id' => $line->id, 'updated_at' => now()]);
            }
        });

        return redirect()->route('property.accounting.payroll.show', ['period' => $period->id])->with('success', 'Payroll run posted to accounting.');
    }

    private function payrollExpenseAllocations($lines): array
    {
        return $lines->groupBy(fn (AccountingPayrollLine $line) => $line->property_id ? 'property-'.$line->property_id : 'shared')
            ->map(function ($group): array {
                $first = $group->first();
                $employerStatutory = (float) $group->sum(fn (AccountingPayrollLine $line): float => (float) data_get($line->statutory_breakdown, 'employer_statutory_total', 0));
                return [
                    'property_id' => $first->property_id ? (int) $first->property_id : null,
                    'amount' => round((float) $group->sum('gross_pay') + $employerStatutory, 2),
                ];
            })->values()->all();
    }

    private function mirrorPayrollToPmEntries(Request $request, float $gross, float $deductions, float $net, string $entryDate, string $reference, bool $isReversal, array $expenseAllocations = []): void
    {
        $raw = PropertyPortalSetting::query()->where('key', 'property_payroll_settings')->value('value');
        $settings = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
        $expenseAccount = (string) ($settings['expense_account'] ?? 'Payroll Expense');
        $payableAccount = (string) ($settings['payable_account'] ?? 'Payroll Payable');
        $deductionsPayableAccount = (string) ($settings['deductions_payable_account'] ?? 'Payroll Deductions Payable');

        $debitType = $isReversal ? PmAccountingEntry::TYPE_CREDIT : PmAccountingEntry::TYPE_DEBIT;
        $creditType = $isReversal ? PmAccountingEntry::TYPE_DEBIT : PmAccountingEntry::TYPE_CREDIT;
        $common = [
            'property_id' => null,
            'recorded_by_user_id' => AgentWorkspaceScope::ownerIdForNewRecord(),
            'entry_date' => $entryDate,
            'reference' => $reference,
            'source_key' => $isReversal ? 'payroll_run_reversal' : 'payroll_run',
            'description' => $isReversal ? 'Payroll run reversal' : 'Payroll run posting',
        ];
        foreach ($expenseAllocations ?: [['property_id' => null, 'amount' => $gross]] as $allocation) {
            PmAccountingEntry::query()->create([
                ...$common,
                'property_id' => $allocation['property_id'],
                'account_name' => $expenseAccount,
                'category' => PmAccountingEntry::CATEGORY_EXPENSE,
                'entry_type' => $debitType,
                'amount' => $allocation['amount'],
            ]);
        }
        PmAccountingEntry::query()->create([
            ...$common,
            'account_name' => $payableAccount,
            'category' => PmAccountingEntry::CATEGORY_LIABILITY,
            'entry_type' => $creditType,
            'amount' => $net,
        ]);
        if ($deductions > 0) {
            PmAccountingEntry::query()->create([
                ...$common,
                'account_name' => $deductionsPayableAccount,
                'category' => PmAccountingEntry::CATEGORY_LIABILITY,
                'entry_type' => $creditType,
                'amount' => $deductions,
            ]);
        }
    }

    private function assertPayrollEmployeesInWorkspace(Request $request, array $employeeIds): void
    {
        $ownerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id];
        $ids = array_values(array_unique(array_map('intval', $employeeIds)));
        $matched = Employee::query()->whereIn('id', $ids)->whereIn('agent_user_id', $ownerIds)->count();
        abort_unless($matched === count($ids), 404);
    }

    private function ensurePayrollScope(Request $request, AccountingPayrollPeriod $period): void
    {
        $ownerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id];
        abort_unless((int) ($period->agent_user_id ?? 0) > 0 && in_array((int) $period->agent_user_id, $ownerIds, true), 404);
    }

    /**
     * @return array{0:string,1:?string,2:\Illuminate\Support\Collection<int,object>}
     */
    private function buildRunPayslipPayload(AccountingPayrollPeriod $period, AccountingPayrollLine $line): array
    {
        $branding = \App\Support\Property\PropertyWorkspaceBranding::documentSnapshot(
            (int) ($period->agent_user_id ?? 0) > 0 ? (int) $period->agent_user_id : null
        );
        $companyName = (string) ($branding['company_name'] ?? config('app.name', 'Property Management'));
        $logoUrl = trim((string) (($branding['logo_url'] ?? '') ?: ($branding['company_logo_url'] ?? ''))) ?: null;
        $raw = PropertyPortalSetting::query()->where('key', 'property_payroll_settings')->value('value');
        $settings = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
        $expenseAccount = (string) ($settings['expense_account'] ?? 'Payroll Expense');
        $payableAccount = (string) ($settings['payable_account'] ?? 'Payroll Payable');
        $deductionsAccount = (string) ($settings['deductions_payable_account'] ?? 'Payroll Deductions Payable');

        $entries = collect([
            (object) ['account_name' => $expenseAccount, 'entry_type' => 'debit', 'amount' => (float) $line->gross_pay],
            (object) ['account_name' => $payableAccount, 'entry_type' => 'credit', 'amount' => (float) $line->net_pay],
        ]);
        if ((float) $line->deductions > 0) {
            $entries->push((object) ['account_name' => $deductionsAccount, 'entry_type' => 'credit', 'amount' => (float) $line->deductions]);
        }

        return [$companyName, $logoUrl, $entries];
    }

    /**
     * @param  array<int,array<string,mixed>>  $indexed
     * @return array<int,array<string,mixed>>
     */
    private function flattenAccountHierarchy(array $indexed, ?int $parentId, int $level): array
    {
        $rows = [];
        $children = collect($indexed)
            ->filter(fn (array $a) => (($a['parent_id'] ?? null) === $parentId))
            ->sortBy('code')
            ->values()
            ->all();

        foreach ($children as $child) {
            $child['level'] = $level;
            $rows[] = $child;
            $rows = array_merge($rows, $this->flattenAccountHierarchy($indexed, (int) $child['id'], $level + 1));
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function resolveAccountUsage(string $accountName, string $code, array $accountMap, string $type, int $txCount): array
    {
        $tags = [];
        $nameLc = strtolower($accountName);
        $map = array_change_key_case($accountMap, CASE_LOWER);
        foreach ($map as $slot => $mappedName) {
            if (strtolower((string) $mappedName) !== $nameLc) {
                continue;
            }
            if (str_contains($slot, 'invoice') || str_contains($slot, 'receivable') || $slot === 'rental_income') {
                $tags[] = 'invoice';
            }
            if (str_contains($slot, 'cash') || str_contains($slot, 'payment')) {
                $tags[] = 'payment';
            }
            if (str_contains($slot, 'maintenance')) {
                $tags[] = 'maintenance';
            }
            if (str_contains($slot, 'payable')) {
                $tags[] = 'landlord';
            }
        }
        if (str_contains($nameLc, 'payroll') || str_starts_with($code, '23')) {
            $tags[] = 'payroll';
        }
        if (str_contains($nameLc, 'deposit')) {
            $tags[] = 'deposit';
        }
        if ($txCount > 0 && $tags === []) {
            $tags[] = 'manual';
        }
        if ($tags === [] && in_array($type, ['asset', 'liability', 'income', 'expense'], true)) {
            $tags[] = 'manual';
        }

        return array_values(array_unique($tags));
    }

    private function isProtectedChartAccount(AccountingChartAccount $account): bool
    {
        $code = (string) $account->code;
        $nameLc = strtolower((string) $account->name);
        $protectedCodes = ['1100', '1200', '1250', '2100', '2200', '2260', '2300', '2350', '4100', '4200', '5101'];
        $protectedNameHints = ['cash', 'accounts receivable', 'landlord payable', 'tenant deposit', 'suspense', 'accounts payable', 'payroll payable', 'rental income', 'management fee', 'maintenance expense'];
        if (in_array($code, $protectedCodes, true)) {
            return true;
        }
        if ((bool) ($account->is_control_account ?? false) || (bool) ($account->is_controlled_account ?? false)) {
            return true;
        }
        return collect($protectedNameHints)->contains(fn ($h) => str_contains($nameLc, $h));
    }

    private function chartAccountTransactionCount(AccountingChartAccount $account): int
    {
        $journalCount = (int) AccountingJournalLine::query()
            ->where('account_id', $account->id)
            ->orWhere('accounting_chart_account_id', $account->id)
            ->count();
        $pmCount = (int) PmAccountingEntry::query()->where('account_name', $account->name)->count();

        return $journalCount + $pmCount;
    }

    private function ensureChartAccountScope(Request $request, AccountingChartAccount $account): void
    {
        $agentId = (int) ($request->user()->id ?? 0);
        $ok = is_null($account->agent_user_id) || (int) $account->agent_user_id === $agentId;
        abort_unless($ok, 403);
    }

    private function journalSourceLabel(string $sourceType): string
    {
        return match (strtolower(trim($sourceType))) {
            'manual' => 'Manual',
            'pm_invoice' => 'Invoice',
            'pm_payment' => 'Payment',
            'pm_maintenance_job' => 'Maintenance',
            'payroll', 'payroll_batch', 'payroll_employee' => 'Payroll',
            default => ucfirst(str_replace('_', ' ', $sourceType)),
        };
    }

    /**
     * @return array{label:string,url:?string}
     */
    private function resolveBatchSourceLink(AccountingJournalBatch $batch): array
    {
        $sourceType = strtolower(trim((string) $batch->source_type));

        return match ($sourceType) {
            'pm_invoice' => [
                'label' => 'Invoice #'.$batch->source_id,
                'url' => ((int) $batch->source_id > 0 && Route::has('property.revenue.invoices.show'))
                    ? route('property.revenue.invoices.show', ['invoice' => (int) $batch->source_id])
                    : null,
            ],
            'pm_payment' => [
                'label' => 'Payment #'.$batch->source_id,
                'url' => Route::has('property.revenue.payments')
                    ? route('property.revenue.payments', ['payment_id' => (int) $batch->source_id])
                    : null,
            ],
            'pm_maintenance_job' => [
                'label' => 'Maintenance job #'.$batch->source_id,
                'url' => Route::has('property.maintenance.jobs')
                    ? route('property.maintenance.jobs', ['job_id' => (int) $batch->source_id])
                    : null,
            ],
            'payroll', 'payroll_batch', 'payroll_employee' => [
                'label' => 'Payroll',
                'url' => Route::has('property.accounting.payroll')
                    ? route('property.accounting.payroll', ['source_id' => (int) $batch->source_id])
                    : null,
            ],
            'manual' => [
                'label' => 'Manual by '.($batch->createdByUser?->name ?? 'user'),
                'url' => null,
            ],
            default => [
                'label' => $this->journalSourceLabel((string) $batch->source_type),
                'url' => null,
            ],
        };
    }

    private function buildAuditTrailBatchQuery(Request $request)
    {
        $agentId = (int) ($request->user()->id ?? 0);
        $query = AccountingJournalBatch::query()
            ->with(['createdByUser', 'postedByUser'])
            ->where(function ($q) use ($agentId) {
                $q->whereNull('agent_user_id')->orWhere('agent_user_id', $agentId);
            })
            ->orderByDesc('date')
            ->orderByDesc('id');

        if ($request->filled('from')) {
            $query->whereDate('date', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('date', '<=', $request->date('to'));
        }
        if ($request->filled('user_id')) {
            $uid = (int) $request->integer('user_id');
            $query->where(function ($q) use ($uid) {
                $q->where('created_by', $uid)->orWhere('posted_by', $uid);
            });
        }
        $actionType = trim((string) $request->input('action_type', ''));
        if ($actionType !== '') {
            $query->where('event_type', $actionType);
        }
        $entityType = trim((string) $request->input('entity_type', ''));
        if ($entityType !== '') {
            $query->where('source_type', $entityType);
        }
        $reference = trim((string) $request->input('reference', ''));
        if ($reference !== '') {
            $query->where(function ($q) use ($reference) {
                $q->where('source_key', 'like', '%'.$reference.'%')
                    ->orWhere('source_id', $reference);
            });
        }

        $sourceType = strtolower(trim((string) $request->input('source_type', '')));
        if ($sourceType !== '') {
            if ($sourceType === 'manual') {
                $query->where(function ($q) {
                    $q->where('source_type', 'like', '%manual%')->orWhere('event_type', 'like', '%manual%');
                });
            } elseif ($sourceType === 'api') {
                $query->where('source_type', 'like', '%api%');
            } elseif ($sourceType === 'webhook') {
                $query->where('source_type', 'like', '%webhook%');
            } elseif ($sourceType === 'system') {
                $query->where(function ($q) {
                    $q->where('source_type', 'not like', '%api%')
                        ->where('source_type', 'not like', '%webhook%')
                        ->where('source_type', 'not like', '%manual%');
                });
            }
        }

        if ($request->filled('property_id')) {
            $pid = (int) $request->integer('property_id');
            $query->whereHas('lines', fn ($q) => $q->where('property_id', $pid));
        }
        if ($request->filled('tenant_id')) {
            $tid = (int) $request->integer('tenant_id');
            $query->whereHas('lines', fn ($q) => $q->where('tenant_id', $tid));
        }
        if ($request->filled('account_id')) {
            $aid = (int) $request->integer('account_id');
            $query->whereHas('lines', function ($q) use ($aid) {
                $q->where('account_id', $aid)->orWhere('accounting_chart_account_id', $aid);
            });
        }
        $q = trim((string) $request->input('q', ''));
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('description', 'like', '%'.$q.'%')
                    ->orWhere('source_key', 'like', '%'.$q.'%')
                    ->orWhere('source_type', 'like', '%'.$q.'%')
                    ->orWhere('event_type', 'like', '%'.$q.'%');
            });
        }

        return $query;
    }

    private function loadBatchLineSummaries(array $batchIds)
    {
        if ($batchIds === []) {
            return collect();
        }
        $lines = AccountingJournalLine::query()
            ->with('structuredAccount')
            ->whereIn('batch_id', $batchIds)
            ->get();

        return $lines->groupBy('batch_id')->map(function ($group) {
            $parts = $group->map(function (AccountingJournalLine $line) {
                $name = (string) ($line->structuredAccount?->name ?: 'Account');
                $delta = (float) $line->debit - (float) $line->credit;
                $prefix = $delta >= 0 ? '+' : '-';
                return $name.' '.$prefix.PropertyMoney::kes(abs($delta));
            })->take(3)->values()->all();
            $stacked = $group->map(function (AccountingJournalLine $line) {
                $name = (string) ($line->structuredAccount?->name ?: 'Account');
                if ((float) $line->debit > 0) {
                    return '<div class="text-emerald-700 dark:text-emerald-300">'.$name.' +'.PropertyMoney::kes((float) $line->debit).'</div>';
                }
                if ((float) $line->credit > 0) {
                    return '<div class="text-rose-700 dark:text-rose-300">'.$name.' -'.PropertyMoney::kes((float) $line->credit).'</div>';
                }

                return '<div>'.$name.' '.PropertyMoney::kes(0).'</div>';
            })->take(4)->values()->all();
            if ($group->count() > 3) {
                $parts[] = '...';
            }
            if ($group->count() > 4) {
                $stacked[] = '<div class="text-slate-500">...</div>';
            }

            return [
                'impact' => implode(' | ', $parts),
                'impact_html' => implode('', $stacked),
            ];
        });
    }

    private function auditSourceTypeLabel(AccountingJournalBatch $batch): string
    {
        $source = strtolower((string) $batch->source_type);
        if (str_contains($source, 'webhook')) {
            return 'Webhook';
        }
        if (str_contains($source, 'api')) {
            return 'API';
        }
        if (str_contains($source, 'manual')) {
            return 'Manual';
        }

        return 'System';
    }

    private function ensureAuditBatchScope(Request $request, AccountingJournalBatch $batch): void
    {
        $agentId = (int) ($request->user()->id ?? 0);
        $ok = is_null($batch->agent_user_id) || (int) $batch->agent_user_id === $agentId;
        abort_unless($ok, 403);
    }

    /**
     * @return array{type:string,record:mixed}
     */
    private function resolveAuditSourceRecord(AccountingJournalBatch $batch): array
    {
        return match ((string) $batch->source_type) {
            'pm_invoice' => ['type' => 'Invoice', 'record' => PmInvoice::query()->find($batch->source_id)],
            'pm_payment' => ['type' => 'Payment', 'record' => PmPayment::query()->find($batch->source_id)],
            'pm_maintenance_job' => ['type' => 'Maintenance', 'record' => PmMaintenanceJob::query()->find($batch->source_id)],
            'pm_landlord_payout' => ['type' => 'Payout', 'record' => PmLandlordPayout::query()->find($batch->source_id)],
            default => ['type' => ucfirst((string) $batch->source_type), 'record' => null],
        };
    }

    private function categoryFromAccountName(string $accountName): string
    {
        $account = AccountingChartAccount::query()
            ->where('name', $accountName)
            ->first();
        $category = strtolower((string) ($account?->type ?: $account?->account_type));
        if (in_array($category, array_keys(PmAccountingEntry::categoryOptions()), true)) {
            return $category;
        }

        return PmAccountingEntry::CATEGORY_EXPENSE;
    }

    /**
     * @template T
     *
     * @param  list<T>  $items
     */
    private function paginateCollection(Request $request, array $items, int $perPage): LengthAwarePaginator
    {
        $page = max(1, (int) $request->query('page', 1));
        $total = count($items);
        $slice = array_slice($items, ($page - 1) * $perPage, $perPage);

        return new LengthAwarePaginator(
            $slice,
            $total,
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );
    }
}

