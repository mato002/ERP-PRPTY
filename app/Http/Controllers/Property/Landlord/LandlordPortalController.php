<?php

namespace App\Http\Controllers\Property\Landlord;

use App\Http\Controllers\Controller;
use App\Models\PmInvoice;
use App\Models\PmLandlordLedgerEntry;
use App\Models\PmLandlordRemittanceRequest;
use App\Models\PmMaintenanceJob;
use App\Models\PmMaintenanceRequest;
use App\Models\PmPayment;
use App\Models\PmPortalAction;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\User;
use App\Services\Property\FinanceBalanceSnapshotService;
use App\Services\Property\FinancialReportingFormulaService;
use App\Services\Property\LandlordLedger;
use App\Services\Property\LandlordPortalNotifications;
use App\Services\Property\LandlordPortalRemittanceService;
use App\Services\Property\LandlordPortalSnapshotService;
use App\Services\Property\PropertyChartSeries;
use App\Services\Property\PropertyMoney;
use App\Support\Property\PropertyWorkspaceBranding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LandlordPortalController extends Controller
{
    public function portfolio(Request $request): View
    {
        $user = $request->user();
        $properties = $user->landlordProperties()->withCount('units')->get();
        $managedWorkspaces = $this->managedWorkspaceBreakdown($user, $properties);
        $workspaceByAgentId = collect($managedWorkspaces)->keyBy('agent_user_id');
        $propertyIds = $properties->pluck('id');
        $unitStats = PropertyUnit::query()
            ->whereIn('property_id', $propertyIds)
            ->selectRaw('property_id, COUNT(*) as total_units')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as occupied_units', [PropertyUnit::STATUS_OCCUPIED])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as vacant_units', [PropertyUnit::STATUS_VACANT])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as notice_units', [PropertyUnit::STATUS_NOTICE])
            ->groupBy('property_id')
            ->get()
            ->keyBy('property_id');
        $unitIds = PropertyUnit::query()->whereIn('property_id', $propertyIds)->pluck('id');

        $totalU = (int) $unitStats->sum('total_units');
        $occupiedUnits = (int) $unitStats->sum('occupied_units');
        $vacantUnits = (int) $unitStats->sum('vacant_units');
        $noticeUnits = (int) $unitStats->sum('notice_units');
        $occRate = $totalU > 0 ? round(100 * $occupiedUnits / $totalU, 1) : null;

        // Billed MTD: invoices due this month (more intuitive for landlords than issue_date)
        $monthStart = now()->startOfMonth();
        $nextMonth = $monthStart->copy()->addMonth();
        $mtdInvoicesBase = $unitIds->isNotEmpty()
            ? PmInvoice::query()
                ->whereIn('property_unit_id', $unitIds)
                ->where('due_date', '>=', $monthStart->toDateString())
                ->where('due_date', '<', $nextMonth->toDateString())
            : null;
        $gross = $mtdInvoicesBase ? (float) (clone $mtdInvoicesBase)->sum('amount') : 0.0;

        // Collected MTD: allocations whose payment was completed this month (paid_at or created_at as fallback)
        // Use joins (more robust than relationship whereHas when debugging schema differences).
        $mtdCollected = $unitIds->isNotEmpty()
            ? (float) DB::table('pm_payment_allocations as a')
                ->join('pm_payments as p', 'p.id', '=', 'a.pm_payment_id')
                ->join('pm_invoices as i', 'i.id', '=', 'a.pm_invoice_id')
                ->where('p.status', PmPayment::STATUS_COMPLETED)
                ->whereIn('i.property_unit_id', $unitIds)
                ->where(function ($query) use ($monthStart, $nextMonth): void {
                    $query->where(function ($query) use ($monthStart, $nextMonth): void {
                        $query->where('p.paid_at', '>=', $monthStart)
                            ->where('p.paid_at', '<', $nextMonth);
                    })->orWhere(function ($query) use ($monthStart, $nextMonth): void {
                        $query->whereNull('p.paid_at')
                            ->where('p.created_at', '>=', $monthStart)
                            ->where('p.created_at', '<', $nextMonth);
                    });
                })
                ->sum('a.amount')
            : 0.0;

        $collectionRate = $gross > 0 ? round(($mtdCollected / $gross) * 100, 1) : null;

        $formulas = app(FinancialReportingFormulaService::class);
        $unitIdList = $unitIds->all();
        $arrearsByProperty = $formulas->outstandingByPropertyId(null, $propertyIds->all());
        $billedByProperty = $propertyIds->isNotEmpty()
            ? PmInvoice::query()
                ->billableAr()
                ->join('property_units as pu', 'pu.id', '=', 'pm_invoices.property_unit_id')
                ->whereIn('pu.property_id', $propertyIds)
                ->whereBetween('pm_invoices.issue_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                ->selectRaw('pu.property_id as property_id, SUM(pm_invoices.amount) as total')
                ->groupBy('pu.property_id')
                ->pluck('total', 'property_id')
            : collect();

        $arrears = $unitIds->isNotEmpty()
            ? $formulas->unitOutstanding($unitIdList)
            : 0.0;

        $balanceSnapshot = app(FinanceBalanceSnapshotService::class);

        $dueNext30Days = $unitIds->isNotEmpty()
            ? $balanceSnapshot->outstandingSum(
                $balanceSnapshot->billableArQuery()
                    ->whereIn('property_unit_id', $unitIdList)
                    ->whereBetween('due_date', [now()->startOfDay(), now()->copy()->addDays(30)->endOfDay()])
            )
            : 0.0;

        $openMaintenanceCount = $unitIds->isNotEmpty()
            ? PmMaintenanceRequest::query()
                ->whereIn('property_unit_id', $unitIds)
                ->whereNotIn('status', ['done', 'closed'])
                ->count()
            : 0;

        $recentInvoices = $unitIds->isNotEmpty()
            ? PmInvoice::query()
                ->with(['unit.property'])
                ->whereIn('property_unit_id', $unitIds)
                ->orderByDesc('issue_date')
                ->limit(6)
                ->get()
            : collect();

        $propertyBreakdown = $properties->map(function ($property) use ($unitStats, $arrearsByProperty, $billedByProperty, $workspaceByAgentId, $user) {
            $stats = $unitStats->get($property->id);
            $unitCount = (int) ($stats->total_units ?? 0);
            $occupiedCount = (int) ($stats->occupied_units ?? 0);
            $pOcc = $unitCount > 0 ? round(($occupiedCount / $unitCount) * 100, 1) : null;

            $ownershipPct = (float) ($property->pivot->ownership_percent ?? 100);
            $agentUserId = (int) ($property->agent_user_id ?: ($user->agent_user_id ?? 0));
            $workspace = $workspaceByAgentId->get($agentUserId);

            return [
                'name' => $property->name,
                'company' => $workspace['company'] ?? 'Agency not linked',
                'agent' => $workspace['agent'] ?? 'Not assigned',
                'ownership' => $ownershipPct,
                'units' => $unitCount,
                'occupancy' => $pOcc,
                'mtd_billed' => (float) ($billedByProperty[$property->id] ?? 0),
                'arrears' => round((float) ($arrearsByProperty[$property->id] ?? 0), 2),
            ];
        })->sortByDesc('mtd_billed')->values();

        $digest = LandlordPortalNotifications::recent($user, 99);

        // Build 6-month billed vs collected series
        $months = [];
        $billedSeries = [];
        $collectedSeries = [];
        $chartStart = now()->copy()->subMonths(5)->startOfMonth();
        $chartNextMonth = now()->copy()->addMonth()->startOfMonth();
        $periodExpression = DB::connection()->getDriverName() === 'sqlite'
            ? fn (string $column): string => "strftime('%Y-%m', {$column})"
            : fn (string $column): string => "DATE_FORMAT({$column}, '%Y-%m')";
        $billedByMonth = $unitIds->isNotEmpty()
            ? PmInvoice::query()
                ->whereIn('property_unit_id', $unitIds)
                ->where('due_date', '>=', $chartStart->toDateString())
                ->where('due_date', '<', $chartNextMonth->toDateString())
                ->selectRaw($periodExpression('due_date').' as period')
                ->selectRaw('SUM(amount) as total')
                ->groupBy('period')
                ->pluck('total', 'period')
            : collect();
        $collectedByMonth = collect();
        if ($unitIds->isNotEmpty()) {
            $collectionQuery = fn () => DB::table('pm_payment_allocations as a')
                ->join('pm_payments as p', 'p.id', '=', 'a.pm_payment_id')
                ->join('pm_invoices as i', 'i.id', '=', 'a.pm_invoice_id')
                ->where('p.status', PmPayment::STATUS_COMPLETED)
                ->whereIn('i.property_unit_id', $unitIds);
            $paidCollections = $collectionQuery()
                ->whereNotNull('p.paid_at')
                ->where('p.paid_at', '>=', $chartStart)
                ->where('p.paid_at', '<', $chartNextMonth)
                ->selectRaw($periodExpression('p.paid_at').' as period')
                ->selectRaw('SUM(a.amount) as total')
                ->groupBy('period')
                ->get();
            $fallbackCollections = $collectionQuery()
                ->whereNull('p.paid_at')
                ->where('p.created_at', '>=', $chartStart)
                ->where('p.created_at', '<', $chartNextMonth)
                ->selectRaw($periodExpression('p.created_at').' as period')
                ->selectRaw('SUM(a.amount) as total')
                ->groupBy('period')
                ->get();
            foreach ($paidCollections->concat($fallbackCollections) as $collection) {
                $period = (string) $collection->period;
                $collectedByMonth[$period] = (float) ($collectedByMonth[$period] ?? 0) + (float) $collection->total;
            }
        }
        for ($i = 5; $i >= 0; $i--) {
            $ref = now()->copy()->subMonths($i);
            $period = $ref->format('Y-m');
            $label = $ref->format('M');
            $months[] = $label;
            $billed = (float) ($billedByMonth[$period] ?? 0);
            $collected = (float) ($collectedByMonth[$period] ?? 0);
            $billedSeries[] = $billed;
            $collectedSeries[] = $collected;
        }

        // Occupancy per property miniature bar values
        $occPerProperty = $properties->map(function ($p) use ($unitStats) {
            $stats = $unitStats->get($p->id);
            $total = (int) ($stats->total_units ?? 0);
            $occupied = (int) ($stats->occupied_units ?? 0);
            $rate = $total > 0 ? round(($occupied / $total) * 100) : 0;

            return ['name' => $p->name, 'rate' => $rate];
        })->sortByDesc('rate')->take(8)->values();

        $remittance = app(LandlordPortalRemittanceService::class);
        $pendingRemittanceCount = PmLandlordRemittanceRequest::query()
            ->where('user_id', $user->id)
            ->where('status', PmLandlordRemittanceRequest::STATUS_PENDING)
            ->count();

        return property_view('property.landlord.portfolio', [
            'incomeMonth' => PropertyMoney::kes($gross),
            'incomeCollectedMonth' => PropertyMoney::kes($mtdCollected),
            'collectionRateDisplay' => $collectionRate !== null ? $collectionRate.'%' : '—',
            'occupancyDisplay' => $occRate !== null ? $occRate.'%' : '—',
            'occupiedUnitsCount' => $occupiedUnits,
            'vacantUnitsCount' => $vacantUnits,
            'noticeUnitsCount' => $noticeUnits,
            'arrearsImpact' => PropertyMoney::kes($arrears),
            'dueNext30Days' => PropertyMoney::kes($dueNext30Days),
            'openMaintenanceCount' => $openMaintenanceCount,
            'netEarnings' => PropertyMoney::kes(LandlordLedger::balance($user)),
            'propertyCount' => $properties->count(),
            'totalUnitsCount' => $totalU,
            'managedWorkspaces' => $managedWorkspaces,
            'propertyBreakdown' => $propertyBreakdown,
            'recentInvoices' => $recentInvoices,
            'digestCount' => count($digest),
            'pendingRemittanceCount' => $pendingRemittanceCount,
            'availableBalance' => PropertyMoney::kes($remittance->availableForRequest($user)),
            'chartMonths' => $months,
            'chartBilled' => $billedSeries,
            'chartCollected' => $collectedSeries,
            'occPerProperty' => $occPerProperty,
        ]);
    }

    public function earnings(Request $request): View
    {
        $user = $request->user();
        $remittance = app(LandlordPortalRemittanceService::class);
        $propIds = $user->landlordProperties()->pluck('properties.id');
        $unitIds = PropertyUnit::query()->whereIn('property_id', $propIds)->pluck('id');
        $tenantAr = $unitIds->isNotEmpty()
            ? app(FinancialReportingFormulaService::class)->unitOutstanding($unitIds->all())
            : 0.0;

        $payoutPrefs = $this->latestActionContext($user, 'landlord_payout_preferences');

        return property_view('property.landlord.earnings.index', [
            'ledgerBalance' => PropertyMoney::kes($remittance->ledgerBalance($user)),
            'available' => PropertyMoney::kes($remittance->availableForRequest($user)),
            'pendingRemittances' => PropertyMoney::kes($remittance->pendingRemittanceTotal($user)),
            'tenantAr' => PropertyMoney::kes($tenantAr),
            'payoutPrefs' => $payoutPrefs,
        ]);
    }

    public function withdraw(Request $request): View
    {
        $user = $request->user();
        $remittance = app(LandlordPortalRemittanceService::class);
        $prefs = $this->latestActionContext($user, 'landlord_payout_preferences');

        return property_view('property.landlord.earnings.withdraw', [
            'ledgerBalance' => PropertyMoney::kes($remittance->ledgerBalance($user)),
            'available' => PropertyMoney::kes($remittance->availableForRequest($user)),
            'payoutPrefs' => $prefs,
        ]);
    }

    public function withdrawStore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'payout_destination' => ['required', 'in:bank,mpesa'],
            'destination_detail' => ['required', 'string', 'max:120'],
            'reference_note' => ['nullable', 'string', 'max:120'],
        ]);
        $user = $request->user();
        $remittance = app(LandlordPortalRemittanceService::class);

        $dest = $data['payout_destination'];
        $detail = trim((string) $data['destination_detail']);
        $refNote = trim((string) ($data['reference_note'] ?? ''));

        if ($dest === 'mpesa' && ! preg_match('/^\+?\d[\d\s\-]{7,}$/', $detail)) {
            return back()->withErrors(['destination_detail' => 'Enter a valid M-Pesa phone number.'])->withInput();
        }

        try {
            $instruction = $remittance->createRequest(
                $user,
                (float) $data['amount'],
                $dest,
                $detail,
                $refNote !== '' ? $refNote : null,
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['amount' => $e->getMessage()])->withInput();
        }

        $this->recordLandlordAction($request, 'landlord_withdrawal_request', 'Remittance instruction submitted', [
            'remittance_id' => (int) $instruction->id,
            'amount' => (float) $data['amount'],
            'destination' => $dest,
            'destination_detail' => $detail,
            'reference_note' => $refNote !== '' ? $refNote : null,
            'status' => PmLandlordRemittanceRequest::STATUS_PENDING,
        ]);

        return redirect()->route('property.landlord.earnings.remittances')
            ->with('success', 'Remittance instruction submitted. Your agency will process payment manually.');
    }

    public function payoutSettings(Request $request): RedirectResponse
    {
        return redirect()->route('property.landlord.settings.index', ['section' => 'payout']);
    }

    public function savePayoutSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'default_destination' => ['required', 'in:bank,mpesa'],
            'destination_detail' => ['nullable', 'string', 'max:120'],
            'auto_withdraw_enabled' => ['nullable', 'boolean'],
            'auto_withdraw_day' => ['nullable', 'integer', 'min:1', 'max:28'],
            'minimum_payout_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $context = [
            'default_destination' => $data['default_destination'],
            'destination_detail' => $data['destination_detail'] ?? null,
            'auto_withdraw_enabled' => $request->boolean('auto_withdraw_enabled'),
            'auto_withdraw_day' => isset($data['auto_withdraw_day']) ? (int) $data['auto_withdraw_day'] : null,
            'minimum_payout_amount' => isset($data['minimum_payout_amount']) ? (float) $data['minimum_payout_amount'] : null,
        ];

        $this->recordLandlordAction($request, 'landlord_payout_preferences', 'Updated payout preferences', $context);

        return redirect()
            ->route('property.landlord.settings.index', ['section' => 'payout'])
            ->with('success', 'Payout settings saved.');
    }

    public function history(Request $request): View
    {
        $user = $request->user();
        $entries = PmLandlordLedgerEntry::query()
            ->where('user_id', $user->id)
            ->with('property')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $monthStart = now()->startOfMonth();
        $nextMonth = $monthStart->copy()->addMonth();
        $mtdBase = PmLandlordLedgerEntry::query()
            ->where('user_id', $user->id)
            ->where('occurred_at', '>=', $monthStart)
            ->where('occurred_at', '<', $nextMonth);
        $creditMtd = (float) (clone $mtdBase)->where('direction', PmLandlordLedgerEntry::DIRECTION_CREDIT)->sum('amount');
        $debitMtd = (float) (clone $mtdBase)->where('direction', PmLandlordLedgerEntry::DIRECTION_DEBIT)->sum('amount');

        $snapshot = app(LandlordPortalSnapshotService::class);
        $rows = $entries->map(function (PmLandlordLedgerEntry $e) use ($snapshot) {
            $doc = $snapshot->ledgerDocumentLink($e);
            $docCell = '—';
            if ($doc !== null) {
                $docCell = new HtmlString('<a href="'.route($doc['route'], $doc['params']).'" class="text-emerald-700 hover:underline text-xs">'.$doc['label'].'</a>');
            }

            return [
                $e->occurred_at->format('Y-m-d H:i'),
                ucfirst($e->direction),
                $e->description,
                $e->property?->name ?? '—',
                $e->direction === PmLandlordLedgerEntry::DIRECTION_DEBIT ? number_format((float) $e->amount, 2) : '—',
                $e->direction === PmLandlordLedgerEntry::DIRECTION_CREDIT ? number_format((float) $e->amount, 2) : '—',
                number_format((float) $e->balance_after, 2),
                $docCell,
            ];
        })->all();

        return property_view('property.landlord.earnings.history', [
            'stats' => [
                ['label' => 'Ledger balance', 'value' => PropertyMoney::kes(LandlordLedger::balance($user)), 'hint' => 'Latest'],
                ['label' => 'Credits (MTD)', 'value' => PropertyMoney::kes($creditMtd), 'hint' => 'To you'],
                ['label' => 'Debits (MTD)', 'value' => PropertyMoney::kes($debitMtd), 'hint' => 'Fees & repairs'],
                ['label' => 'Movements', 'value' => (string) count($rows), 'hint' => 'Shown'],
            ],
            'columns' => ['Posted', 'Type', 'Description', 'Property', 'Debit', 'Credit', 'Balance', 'Document'],
            'tableRows' => $rows,
        ]);
    }

    public function exportHistoryCsv(Request $request): StreamedResponse
    {
        $entries = PmLandlordLedgerEntry::query()
            ->where('user_id', $request->user()->id)
            ->with('property')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(5000)
            ->get();

        return $this->streamCsv('landlord-ledger-history.csv', [
            'Posted', 'Type', 'Description', 'Property', 'Debit', 'Credit', 'Balance',
        ], $entries->map(fn (PmLandlordLedgerEntry $e) => [
            $e->occurred_at->format('Y-m-d H:i'),
            $e->direction,
            $e->description,
            $e->property?->name ?? '',
            $e->direction === PmLandlordLedgerEntry::DIRECTION_DEBIT ? (string) $e->amount : '',
            $e->direction === PmLandlordLedgerEntry::DIRECTION_CREDIT ? (string) $e->amount : '',
            (string) $e->balance_after,
        ])->all());
    }

    public function exportIncomeReportCsv(Request $request): StreamedResponse
    {
        $user = $request->user();
        $propIds = $user->landlordProperties()->pluck('properties.id');
        $unitIds = PropertyUnit::query()->whereIn('property_id', $propIds)->pluck('id');
        $invoices = $unitIds->isNotEmpty()
            ? PmInvoice::query()->with(['unit.property'])->whereIn('property_unit_id', $unitIds)->orderByDesc('issue_date')->limit(2000)->get()
            : collect();

        return $this->streamCsv('landlord-income-invoices.csv', [
            'Invoice no', 'Issue date', 'Due date', 'Property', 'Amount', 'Paid', 'Status',
        ], $invoices->map(fn (PmInvoice $i) => [
            $i->invoice_no,
            $i->issue_date->format('Y-m-d'),
            $i->due_date->format('Y-m-d'),
            $i->unit->property->name,
            (string) $i->amount,
            (string) $i->amount_paid,
            $i->status,
        ])->all());
    }

    public function exportExpensesReportCsv(Request $request): StreamedResponse
    {
        $user = $request->user();
        $propIds = $user->landlordProperties()->pluck('properties.id');
        $unitIds = PropertyUnit::query()->whereIn('property_id', $propIds)->pluck('id');
        $reqIds = $unitIds->isNotEmpty()
            ? PmMaintenanceRequest::query()->whereIn('property_unit_id', $unitIds)->pluck('id')
            : collect();

        $jobs = $reqIds->isNotEmpty()
            ? PmMaintenanceJob::query()->with(['request.unit.property', 'vendor'])->whereIn('pm_maintenance_request_id', $reqIds)->orderByDesc('id')->limit(2000)->get()
            : collect();

        return $this->streamCsv('landlord-maintenance-expenses.csv', [
            'Job ID', 'Date', 'Category', 'Property', 'Vendor', 'Quote amount', 'Status',
        ], $jobs->map(fn (PmMaintenanceJob $j) => [
            (string) $j->id,
            $j->completed_at?->format('Y-m-d') ?? '',
            $j->request->category,
            $j->request->unit->property->name,
            $j->vendor?->name ?? '',
            $j->quote_amount !== null ? (string) $j->quote_amount : '',
            $j->status,
        ])->all());
    }

    public function exportPropertiesCsv(Request $request): StreamedResponse
    {
        $user = $request->user();
        $properties = $user->landlordProperties()->withCount('units')->orderBy('name')->get();
        $managedWorkspaces = $this->managedWorkspaceBreakdown($user, $properties);
        $workspaceByAgentId = collect($managedWorkspaces)->keyBy('agent_user_id');

        return $this->streamCsv('landlord-properties-summary.csv', [
            'Property', 'Managing company', 'Managing agent', 'Code', 'City', 'Units',
        ], $properties->map(fn ($p) => [
            $p->name,
            $workspaceByAgentId->get((int) ($p->agent_user_id ?: ($user->agent_user_id ?? 0)))['company'] ?? 'Agency not linked',
            $workspaceByAgentId->get((int) ($p->agent_user_id ?: ($user->agent_user_id ?? 0)))['agent'] ?? 'Not assigned',
            $p->code ?? '',
            $p->city ?? '',
            (string) $p->units_count,
        ])->all());
    }

    /**
     * @param  list<string>  $header
     * @param  list<list<string>>  $rows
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

    public function propertyShow(Request $request, Property $property): View
    {
        $allowed = $this->landlordPropertyIds($request->user());
        abort_unless($allowed->contains((int) $property->id), 404);

        $property->loadMissing(['units']);
        $rows = $property->units
            ->sortBy('label')
            ->map(function (PropertyUnit $u) {
                $status = ucfirst(str_replace('_', ' ', (string) $u->status));
                $badge = match ($u->status) {
                    PropertyUnit::STATUS_OCCUPIED => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
                    PropertyUnit::STATUS_NOTICE => 'bg-amber-50 text-amber-700 ring-amber-200',
                    default => 'bg-slate-100 text-slate-700 ring-slate-200',
                };
                $summary = new HtmlString(
                    '<div class="flex items-center gap-2">'.
                    '<span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold ring-1 '.$badge.'">'.e($status).'</span>'.
                    '<span class="text-xs text-slate-500">'.e($u->unitTypeLabel()).'</span>'.
                    '</div>'
                );
                $actions = new HtmlString(
                    '<div class="flex flex-wrap gap-2">'.
                    '<a href="'.route('property.landlord.maintenance', ['property_id' => $u->property_id]).'" data-turbo-frame="property-main" class="inline-flex rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Maintenance</a>'.
                    '<a href="'.route('property.landlord.reports.income', ['property_id' => $u->property_id]).'" data-turbo-frame="property-main" class="inline-flex rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Income</a>'.
                    '</div>'
                );

                return [
                    'Unit '.$u->label,
                    $summary,
                    PropertyMoney::kes((float) ($u->rent_amount ?? 0)),
                    $actions,
                ];
            })->values()->all();

        return property_view('property.landlord.property_show', [
            'property' => $property,
            'management' => $this->managedWorkspaceBreakdown($request->user(), collect([$property]))[0] ?? null,
            'columns' => ['Unit', 'Summary', 'Rent', 'Actions'],
            'tableRows' => $rows,
        ]);
    }

    public function properties(Request $request): View
    {
        $user = $request->user();
        $view = (string) $request->query('view', 'list');

        if ($view === 'vacancies') {
            $units = app(LandlordPortalSnapshotService::class)->vacantUnits($user);
            $properties = $user->landlordProperties()->withCount('units')->get();

            return property_view('property.landlord.properties', [
                'activeView' => 'vacancies',
                'vacancyUnits' => $units,
                'stats' => [
                    ['label' => 'Vacant / notice', 'value' => (string) count($units), 'hint' => ''],
                    ['label' => 'Properties', 'value' => (string) $properties->count(), 'hint' => ''],
                ],
                'columns' => [],
                'tableRows' => [],
            ]);
        }

        $properties = $user->landlordProperties()->with('units')->withCount('units')->orderBy('name')->get();
        $managedWorkspaces = $this->managedWorkspaceBreakdown($user, $properties);
        $workspaceByAgentId = collect($managedWorkspaces)->keyBy('agent_user_id');
        $rows = $properties->map(function ($p) use ($user, $workspaceByAgentId) {
            $units = $p->units;
            $occ = $units->where('status', PropertyUnit::STATUS_OCCUPIED)->count();
            $vac = $units->where('status', PropertyUnit::STATUS_VACANT)->count();
            $gross = (float) $units->sum(fn ($u) => (float) $u->rent_amount);
            $notice = $units->where('status', PropertyUnit::STATUS_NOTICE)->count();

            $unitLines = $units
                ->sortBy('label')
                ->take(6)
                ->map(function (PropertyUnit $u): string {
                    $status = strtolower((string) $u->status);
                    $badgeClass = match ($status) {
                        PropertyUnit::STATUS_OCCUPIED => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
                        PropertyUnit::STATUS_NOTICE => 'bg-amber-50 text-amber-700 ring-amber-200',
                        default => 'bg-slate-100 text-slate-700 ring-slate-200',
                    };
                    $rent = PropertyMoney::kes((float) ($u->rent_amount ?? 0));

                    return '<div class="mb-1 flex items-center justify-between gap-2">'.
                        '<span class="truncate text-xs font-medium text-slate-700">'.e('Unit '.$u->label).'</span>'.
                        '<span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold ring-1 '.$badgeClass.'">'.e(ucfirst($status ?: 'unknown')).'</span>'.
                        '<span class="text-[11px] text-slate-500">'.$rent.'</span>'.
                        '</div>';
                })
                ->implode('');
            if ($units->count() > 6) {
                $unitLines .= '<div class="text-xs text-slate-500">+'.($units->count() - 6).' more unit(s)</div>';
            }
            if ($unitLines === '') {
                $unitLines = '<span class="text-xs text-slate-500">No units linked</span>';
            }

            $propertyMeta = new HtmlString(
                '<div class="font-medium text-slate-800"><a href="'.route('property.landlord.properties.show', $p).'" data-turbo-frame="property-main" class="hover:underline">'.e((string) $p->name).'</a></div>'.
                '<div class="text-xs text-slate-500">'.e(collect([$p->code, $p->city])->filter()->implode(' • ') ?: '—').'</div>'
            );
            $agentUserId = (int) ($p->agent_user_id ?: ($user->agent_user_id ?? 0));
            $workspace = $workspaceByAgentId->get($agentUserId);
            $management = new HtmlString(
                '<div class="font-medium text-slate-800">'.e((string) ($workspace['company'] ?? 'Agency not linked')).'</div>'.
                '<div class="text-xs text-slate-500">Agent: '.e((string) ($workspace['agent'] ?? 'Not assigned')).'</div>'
            );
            $unitSummary = new HtmlString($unitLines);
            $actionLinks = new HtmlString(
                '<div class="flex flex-wrap gap-2">'.
                    '<a href="'.route('property.landlord.reports.index', ['panel' => 'income', 'property_id' => $p->id]).'" data-turbo-frame="property-main" class="inline-flex rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Income</a>'.
                    '<a href="'.route('property.landlord.reports.index', ['panel' => 'statement', 'property_id' => $p->id]).'" data-turbo-frame="property-main" class="inline-flex rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Ledger</a>'.
                    '<a href="'.route('property.landlord.maintenance', ['property_id' => $p->id]).'" data-turbo-frame="property-main" class="inline-flex rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Maintenance</a>'.
                '</div>'
            );

            return [
                $propertyMeta,
                $management,
                (string) $units->count(),
                (string) $occ,
                (string) $vac,
                (string) $notice,
                PropertyMoney::kes($gross),
                $unitSummary,
                $actionLinks,
            ];
        })->all();

        return property_view('property.landlord.properties', [
            'activeView' => 'list',
            'stats' => [
                ['label' => 'Properties', 'value' => (string) $properties->count(), 'hint' => ''],
                ['label' => 'Units', 'value' => (string) $properties->sum('units_count'), 'hint' => ''],
                ['label' => 'Occupied', 'value' => (string) $properties->sum(fn ($p) => $p->units->where('status', PropertyUnit::STATUS_OCCUPIED)->count()), 'hint' => ''],
                ['label' => 'Vacant/Notice', 'value' => (string) $properties->sum(fn ($p) => $p->units->whereIn('status', [PropertyUnit::STATUS_VACANT, PropertyUnit::STATUS_NOTICE])->count()), 'hint' => ''],
            ],
            'columns' => ['Property', 'Managing company / agent', 'Units', 'Occupied', 'Vacant', 'Notice', 'Gross rent', 'Units under property', 'Actions'],
            'tableRows' => $rows,
        ]);
    }

    /**
     * @param  Collection<int, Property>  $properties
     * @return list<array{agent_user_id:int,company:string,agent:string,property_names:list<string>,property_count:int,unit_count:int}>
     */
    private function managedWorkspaceBreakdown(User $landlord, Collection $properties): array
    {
        $fallbackAgentId = (int) ($landlord->agent_user_id ?? 0);
        $groups = $properties->groupBy(function (Property $property) use ($fallbackAgentId): int {
            return (int) ($property->agent_user_id ?: $fallbackAgentId);
        });

        if ($fallbackAgentId > 0 && ! $groups->has($fallbackAgentId)) {
            $groups->put($fallbackAgentId, collect());
        }

        $historicalAgentIds = Schema::hasTable('pm_portal_actions')
            ? PmPortalAction::query()
                ->where('portal_role', 'agent')
                ->where('action_key', 'landlord_onboarded')
                ->where('context->landlord_user_id', (int) $landlord->id)
                ->distinct()
                ->pluck('user_id')
                ->map(fn ($id): int => (int) $id)
                ->filter(fn (int $id): bool => $id > 0)
            : collect();
        foreach ($historicalAgentIds as $agentId) {
            if (! $groups->has($agentId)) {
                $groups->put($agentId, collect());
            }
        }

        if ($groups->isEmpty()) {
            $groups->put(0, collect());
        }

        $agentIds = $groups->keys()->map(fn ($id): int => (int) $id)->filter(fn (int $id): bool => $id > 0)->values();
        $agents = $agentIds->isNotEmpty()
            ? User::query()
                ->whereIn('id', $agentIds)
                ->where('property_portal_role', 'agent')
                ->get(['id', 'name'])
                ->keyBy('id')
            : collect();

        return $groups->map(function (Collection $workspaceProperties, $agentId) use ($agents): array {
            $agentUserId = (int) $agentId;
            $agent = $agentUserId > 0 ? $agents->get($agentUserId) : null;
            $agentName = trim((string) ($agent?->name ?? ''));
            $companyName = $agent
                ? trim((string) PropertyWorkspaceBranding::getForAgent('company_name', $agentUserId, $agentName))
                : '';

            return [
                'agent_user_id' => $agentUserId,
                'company' => $companyName !== '' ? $companyName : ($agentName !== '' ? $agentName : 'Agency not linked'),
                'agent' => $agentName !== '' ? $agentName : 'Not assigned',
                'property_names' => $workspaceProperties->pluck('name')->map(fn ($name): string => (string) $name)->values()->all(),
                'property_count' => $workspaceProperties->count(),
                'unit_count' => (int) $workspaceProperties->sum(fn (Property $property): int => (int) ($property->units_count ?? 0)),
            ];
        })->values()->all();
    }

    public function notifications(Request $request): View
    {
        $user = $request->user();
        $items = LandlordPortalNotifications::recent($user);
        $prefs = $this->latestActionContext($user, 'landlord_notification_preferences');
        $showRent = (bool) ($prefs['notify_rent_collected'] ?? true);
        $showOverdue = (bool) ($prefs['notify_overdue'] ?? true);
        $showMaintenance = (bool) ($prefs['notify_maintenance'] ?? true);
        $showLease = (bool) ($prefs['notify_lease_expiry'] ?? true);

        $items = array_values(array_filter($items, static function (array $n) use ($showRent, $showOverdue, $showMaintenance, $showLease): bool {
            $title = strtolower((string) ($n['title'] ?? ''));
            if (str_contains($title, 'rent') && ! $showRent) {
                return false;
            }
            if (str_contains($title, 'overdue') && ! $showOverdue) {
                return false;
            }
            if (str_contains($title, 'maintenance') && ! $showMaintenance) {
                return false;
            }
            if (str_contains($title, 'lease') && ! $showLease) {
                return false;
            }

            return true;
        }));

        return property_view('property.landlord.notifications', [
            'notifications' => $items,
        ]);
    }

    public function saveNotificationPreferences(Request $request): RedirectResponse
    {
        $context = [
            'notify_rent_collected' => $request->boolean('notify_rent_collected'),
            'notify_overdue' => $request->boolean('notify_overdue'),
            'notify_maintenance' => $request->boolean('notify_maintenance'),
            'notify_lease_expiry' => $request->boolean('notify_lease_expiry'),
        ];
        $this->recordLandlordAction($request, 'landlord_notification_preferences', 'Updated notification preferences', $context);

        return redirect()
            ->route('property.landlord.settings.index', ['section' => 'alerts'])
            ->with('success', 'Notification preferences saved.');
    }

    public function maintenance(Request $request): View
    {
        $user = $request->user();
        $propIds = $this->landlordPropertyIds($user);
        $selectedPropertyId = $request->integer('property_id');
        if ($selectedPropertyId > 0 && $propIds->contains($selectedPropertyId)) {
            $propIds = collect([$selectedPropertyId]);
        }
        $unitIds = PropertyUnit::query()->whereIn('property_id', $propIds)->pluck('id');

        $threshold = (float) ($this->latestActionContext($user, 'landlord_maintenance_threshold')['approval_threshold'] ?? 15000);
        $pendingOnly = $request->boolean('pending_only');
        $jobs = $unitIds->isNotEmpty()
            ? PmMaintenanceJob::query()
                ->with(['request.unit.property', 'vendor'])
                ->whereHas('request', fn ($q) => $q->whereIn('property_unit_id', $unitIds))
                ->when($pendingOnly, fn ($q) => $q->whereIn('status', ['quoted', 'approved', 'in_progress']))
                ->orderByDesc('updated_at')
                ->limit(100)
                ->get()
            : collect();

        $jobsForApproval = $jobs->filter(fn (PmMaintenanceJob $j) => (float) ($j->quote_amount ?? 0) >= $threshold);
        $stats = [
            ['label' => 'Awaiting your approval', 'value' => (string) $jobsForApproval->whereIn('status', ['quoted', 'approved'])->count(), 'hint' => 'Over threshold'],
            ['label' => 'Spend (YTD)', 'value' => PropertyMoney::kes((float) $jobs->where('completed_at', '>=', now()->startOfYear())->sum(fn ($j) => (float) ($j->actual_amount ?? 0))), 'hint' => 'Completed jobs, actual cost'],
            ['label' => 'Open jobs', 'value' => (string) $jobs->whereNotIn('status', ['done', 'cancelled'])->count(), 'hint' => 'In progress'],
        ];

        return property_view('property.landlord.maintenance', [
            'stats' => $stats,
            'jobs' => $jobs,
            'approvalThreshold' => $threshold,
            'pendingOnly' => $pendingOnly,
            'selectedPropertyId' => $selectedPropertyId > 0 ? $selectedPropertyId : null,
            'maintenanceCategories' => app(\App\Services\Property\PropertyWorkspaceCatalogService::class)->activeMaintenanceCategories(
                (int) (Property::query()->whereIn('id', $propIds)->value('agent_user_id') ?? 0)
            ),
            'units' => $unitIds->isNotEmpty()
                ? PropertyUnit::query()->with('property')->whereIn('id', $unitIds)->orderBy('property_id')->orderBy('label')->get()
                : collect(),
        ]);
    }

    public function approveMaintenanceJob(Request $request, PmMaintenanceJob $job): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:2000'],
            'approval_threshold' => ['nullable', 'numeric', 'min:0'],
        ]);

        $propIds = $this->landlordPropertyIds($request->user());
        $isOwnerJob = PmMaintenanceRequest::query()
            ->whereKey($job->pm_maintenance_request_id)
            ->whereHas('unit', fn ($q) => $q->whereIn('property_id', $propIds))
            ->exists();

        if (! $isOwnerJob) {
            abort(403);
        }

        if (! in_array((string) $job->status, ['quoted', 'approved'], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'decision' => 'Only quoted or approved maintenance jobs can receive a landlord decision.',
            ]);
        }
        if ($job->tenant_charge_invoice_id !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'decision' => 'This job has an issued tenant recovery invoice. Issue a credit note before changing its status.',
            ]);
        }

        $nextStatus = $data['decision'] === 'approve' ? 'approved' : 'cancelled';
        $job->update([
            'status' => $nextStatus,
            'notes' => trim(($job->notes ? $job->notes."\n" : '').'Landlord '.$data['decision'].($data['note'] ? ': '.$data['note'] : '')),
        ]);

        $context = [
            'job_id' => $job->id,
            'decision' => $data['decision'],
            'quote_amount' => (float) ($job->quote_amount ?? 0),
            'note' => $data['note'] ?? null,
        ];
        $this->recordLandlordAction($request, 'landlord_maintenance_approval', 'Maintenance job decision', $context);

        if (array_key_exists('approval_threshold', $data)) {
            $this->recordLandlordAction($request, 'landlord_maintenance_threshold', 'Updated maintenance approval threshold', [
                'approval_threshold' => (float) $data['approval_threshold'],
            ]);
        }

        return back()->with('success', 'Maintenance decision recorded.');
    }

    public function saveMaintenanceThreshold(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'approval_threshold' => ['required', 'numeric', 'min:0'],
        ]);

        $this->recordLandlordAction($request, 'landlord_maintenance_threshold', 'Updated maintenance approval threshold', [
            'approval_threshold' => (float) $data['approval_threshold'],
        ]);

        return redirect()->route('property.landlord.maintenance', [
            'pending_only' => $request->boolean('pending_only') ? 1 : null,
        ])->with('success', 'Approval threshold updated.');
    }

    public function reportIncome(Request $request, bool $forHub = false): View|RedirectResponse
    {
        if (! $forHub) {
            return $this->redirectToReportsHub('income', $request);
        }

        $user = $request->user();
        $month = $request->string('month')->toString() ?: now()->format('Y-m');
        [$year, $monthNum] = array_pad(explode('-', $month), 2, null);
        $year = (int) $year;
        $monthNum = (int) $monthNum;
        if ($year < 2000 || $monthNum < 1 || $monthNum > 12) {
            $year = (int) now()->format('Y');
            $monthNum = (int) now()->format('m');
            $month = sprintf('%04d-%02d', $year, $monthNum);
        }
        $monthStart = now()->setDate($year, $monthNum, 1)->startOfMonth();
        $nextMonth = $monthStart->copy()->addMonth();
        $propIds = $user->landlordProperties()->pluck('properties.id');
        $selectedPropertyId = $request->integer('property_id');
        if ($selectedPropertyId > 0 && $propIds->contains($selectedPropertyId)) {
            $propIds = collect([$selectedPropertyId]);
        }
        $unitIds = PropertyUnit::query()->whereIn('property_id', $propIds)->pluck('id');
        $invoices = $unitIds->isNotEmpty()
            ? PmInvoice::query()
                ->with(['unit.property'])
                ->whereIn('property_unit_id', $unitIds)
                ->where('due_date', '>=', $monthStart->toDateString())
                ->where('due_date', '<', $nextMonth->toDateString())
                ->orderByDesc('due_date')
                ->limit(500)
                ->get()
            : collect();

        $collected = $unitIds->isNotEmpty()
            ? (float) DB::table('pm_payment_allocations as a')
                ->join('pm_payments as p', 'p.id', '=', 'a.pm_payment_id')
                ->join('pm_invoices as i', 'i.id', '=', 'a.pm_invoice_id')
                ->where('p.status', PmPayment::STATUS_COMPLETED)
                ->whereIn('i.property_unit_id', $unitIds)
                ->where(function ($query) use ($monthStart, $nextMonth): void {
                    $query->where(function ($query) use ($monthStart, $nextMonth): void {
                        $query->where('p.paid_at', '>=', $monthStart)
                            ->where('p.paid_at', '<', $nextMonth);
                    })->orWhere(function ($query) use ($monthStart, $nextMonth): void {
                        $query->whereNull('p.paid_at')
                            ->where('p.created_at', '>=', $monthStart)
                            ->where('p.created_at', '<', $nextMonth);
                    });
                })
                ->sum('a.amount')
            : 0.0;

        $rows = $invoices->map(fn (PmInvoice $i) => [
            $i->invoice_no,
            $i->unit->property->name,
            $i->due_date?->format('Y-m-d') ?? '—',
            PropertyMoney::kes((float) $i->amount),
            PropertyMoney::kes((float) $i->amount_paid),
            PropertyMoney::kes(max(0, (float) $i->amount - (float) $i->amount_paid)),
            ucfirst($i->status),
        ])->all();

        return property_view('property.landlord.reports.income', [
            'stats' => [
                ['label' => 'Billed', 'value' => PropertyMoney::kes((float) $invoices->sum('amount')), 'hint' => 'Due '.$month],
                ['label' => 'Collected', 'value' => PropertyMoney::kes($collected), 'hint' => 'Paid '.$month],
            ],
            'columns' => ['Invoice', 'Property', 'Due', 'Amount', 'Paid', 'Outstanding', 'Status'],
            'tableRows' => $rows,
            'selectedPropertyId' => $selectedPropertyId > 0 ? $selectedPropertyId : null,
            'month' => $month,
        ]);
    }

    public function reportExpenses(Request $request, bool $forHub = false): View|RedirectResponse
    {
        if (! $forHub) {
            return $this->redirectToReportsHub('expenses', $request);
        }

        $user = $request->user();
        $month = $request->string('month')->toString() ?: now()->format('Y-m');
        [$year, $monthNum] = array_pad(explode('-', $month), 2, null);
        $year = (int) $year;
        $monthNum = (int) $monthNum;
        if ($year < 2000 || $monthNum < 1 || $monthNum > 12) {
            $year = (int) now()->format('Y');
            $monthNum = (int) now()->format('m');
            $month = sprintf('%04d-%02d', $year, $monthNum);
        }
        $monthStart = now()->setDate($year, $monthNum, 1)->startOfMonth();
        $nextMonth = $monthStart->copy()->addMonth();
        $propIds = $user->landlordProperties()->pluck('properties.id');
        $selectedPropertyId = $request->integer('property_id');
        if ($selectedPropertyId > 0 && $propIds->contains($selectedPropertyId)) {
            $propIds = collect([$selectedPropertyId]);
        }
        $unitIds = PropertyUnit::query()->whereIn('property_id', $propIds)->pluck('id');
        $reqIds = $unitIds->isNotEmpty()
            ? PmMaintenanceRequest::query()->whereIn('property_unit_id', $unitIds)->pluck('id')
            : collect();

        $jobs = $reqIds->isNotEmpty()
            ? PmMaintenanceJob::query()
                ->with(['request.unit.property', 'vendor'])
                ->whereIn('pm_maintenance_request_id', $reqIds)
                ->where('updated_at', '>=', $monthStart)
                ->where('updated_at', '<', $nextMonth)
                ->orderByDesc('updated_at')
                ->limit(500)
                ->get()
            : collect();

        $rows = $jobs->map(fn (PmMaintenanceJob $j) => [
            $j->updated_at?->format('Y-m-d') ?? '—',
            $j->request->category,
            $j->request->unit->property->name,
            $j->vendor?->name ?? '—',
            $j->quote_amount !== null ? PropertyMoney::kes((float) $j->quote_amount) : '—',
            ucfirst(str_replace('_', ' ', $j->status)),
        ])->all();

        return property_view('property.landlord.reports.expenses', [
            'stats' => [
                ['label' => 'Maintenance booked', 'value' => PropertyMoney::kes((float) $jobs->sum(fn ($j) => (float) ($j->quote_amount ?? 0))), 'hint' => $month],
            ],
            'columns' => ['Date', 'Category', 'Property', 'Vendor', 'Amount', 'Status'],
            'tableRows' => $rows,
            'month' => $month,
            'selectedPropertyId' => $selectedPropertyId > 0 ? $selectedPropertyId : null,
        ]);
    }

    public function reportCashFlow(Request $request, bool $forHub = false): View|RedirectResponse
    {
        if (! $forHub) {
            return $this->redirectToReportsHub('cash_flow', $request);
        }

        $user = $request->user();
        $month = $request->string('month')->toString() ?: now()->format('Y-m');
        [$year, $monthNum] = array_pad(explode('-', $month), 2, null);
        $year = (int) $year;
        $monthNum = (int) $monthNum;
        if ($year < 2000 || $monthNum < 1 || $monthNum > 12) {
            $year = (int) now()->format('Y');
            $monthNum = (int) now()->format('m');
            $month = sprintf('%04d-%02d', $year, $monthNum);
        }
        $monthStart = now()->setDate($year, $monthNum, 1)->startOfMonth();
        $nextMonth = $monthStart->copy()->addMonth();
        $mtdBase = PmLandlordLedgerEntry::query()
            ->where('user_id', $user->id)
            ->where('occurred_at', '>=', $monthStart)
            ->where('occurred_at', '<', $nextMonth);
        $cashIn = (float) (clone $mtdBase)->where('direction', PmLandlordLedgerEntry::DIRECTION_CREDIT)->sum('amount');
        $cashOut = (float) (clone $mtdBase)->where('direction', PmLandlordLedgerEntry::DIRECTION_DEBIT)->sum('amount');

        $rows = PmLandlordLedgerEntry::query()
            ->where('user_id', $user->id)
            ->orderByDesc('occurred_at')
            ->limit(80)
            ->get()
            ->map(fn (PmLandlordLedgerEntry $e) => [
                $e->occurred_at->format('Y-m-d'),
                $e->description,
                $e->property?->name ?? '—',
                $e->direction === PmLandlordLedgerEntry::DIRECTION_CREDIT ? PropertyMoney::kes((float) $e->amount) : '—',
                $e->direction === PmLandlordLedgerEntry::DIRECTION_DEBIT ? PropertyMoney::kes((float) $e->amount) : '—',
                PropertyMoney::kes((float) $e->balance_after),
            ])->all();

        $monthly = PropertyChartSeries::landlordLedgerMonthlyNet($user);
        $barSeries = array_map(static fn ($m) => [
            'label' => $m['label'],
            'value' => $m['net'],
        ], $monthly);

        $cumul = PropertyChartSeries::landlordCumulativeCash($user);
        $dualSeries = [];
        foreach ($monthly as $idx => $m) {
            $dualSeries[] = [
                'label' => $m['label'],
                'a' => $m['in'],
                'b' => $m['out'],
            ];
        }

        return property_view('property.landlord.reports.cash_flow', [
            'stats' => [
                ['label' => 'Cash in', 'value' => PropertyMoney::kes($cashIn), 'hint' => $month],
                ['label' => 'Cash out', 'value' => PropertyMoney::kes($cashOut), 'hint' => $month],
                ['label' => 'Net', 'value' => PropertyMoney::kes($cashIn - $cashOut), 'hint' => $month],
                ['label' => 'Balance', 'value' => PropertyMoney::kes(LandlordLedger::balance($user)), 'hint' => 'Ledger'],
            ],
            'columns' => ['Date', 'Description', 'Property', 'In', 'Out', 'Running cash'],
            'tableRows' => $rows,
            'cashNetBars' => $barSeries,
            'cashCumulative' => $cumul,
            'cashInOutDual' => $dualSeries,
            'month' => $month,
        ]);
    }

    public function statement(Request $request, bool $forHub = false): View|RedirectResponse
    {
        if (! $forHub) {
            return $this->redirectToReportsHub('statement', $request);
        }

        $user = $request->user();
        $month = $request->string('month')->toString() ?: now()->format('Y-m');
        [$year, $monthNum] = array_pad(explode('-', $month), 2, null);
        $year = (int) $year;
        $monthNum = (int) $monthNum;
        if ($year < 2000 || $monthNum < 1 || $monthNum > 12) {
            $year = (int) now()->format('Y');
            $monthNum = (int) now()->format('m');
            $month = sprintf('%04d-%02d', $year, $monthNum);
        }
        $monthStart = now()->setDate($year, $monthNum, 1)->startOfMonth();
        $nextMonth = $monthStart->copy()->addMonth();

        $allowedProperties = $user->landlordProperties()
            ->with(['units' => fn ($q) => $q->orderBy('label')])
            ->orderBy('name')
            ->get();
        $propIds = $allowedProperties->pluck('id');
        $selectedPropertyId = $request->integer('property_id');
        if ($selectedPropertyId > 0 && $propIds->contains($selectedPropertyId)) {
            $propIds = collect([$selectedPropertyId]);
        }
        $unitIds = PropertyUnit::query()->whereIn('property_id', $propIds)->pluck('id');
        $selectedUnitId = $request->integer('unit_id');
        if ($selectedUnitId > 0 && $unitIds->contains($selectedUnitId)) {
            $unitIds = collect([$selectedUnitId]);
        } else {
            $selectedUnitId = null;
        }
        $invoices = $unitIds->isNotEmpty()
            ? PmInvoice::query()->with('unit.property')
                ->whereIn('property_unit_id', $unitIds)
                ->where('issue_date', '>=', $monthStart->toDateString())
                ->where('issue_date', '<', $nextMonth->toDateString())
                ->orderBy('issue_date')
                ->get()
            : collect();
        $collected = $unitIds->isNotEmpty()
            ? (float) DB::table('pm_payment_allocations as a')
                ->join('pm_payments as p', 'p.id', '=', 'a.pm_payment_id')
                ->join('pm_invoices as i', 'i.id', '=', 'a.pm_invoice_id')
                ->where('p.status', PmPayment::STATUS_COMPLETED)
                ->whereIn('i.property_unit_id', $unitIds)
                ->where(function ($query) use ($monthStart, $nextMonth): void {
                    $query->where(function ($query) use ($monthStart, $nextMonth): void {
                        $query->where('p.paid_at', '>=', $monthStart)
                            ->where('p.paid_at', '<', $nextMonth);
                    })->orWhere(function ($query) use ($monthStart, $nextMonth): void {
                        $query->whereNull('p.paid_at')
                            ->where('p.created_at', '>=', $monthStart)
                            ->where('p.created_at', '<', $nextMonth);
                    });
                })
                ->sum('a.amount')
            : 0.0;
        $jobs = $unitIds->isNotEmpty()
            ? PmMaintenanceJob::query()
                ->with(['request.unit.property', 'vendor'])
                ->whereHas('request', fn ($q) => $q->whereIn('property_unit_id', $unitIds))
                ->where('updated_at', '>=', $monthStart)
                ->where('updated_at', '<', $nextMonth)
                ->orderBy('updated_at')
                ->get()
            : collect();

        $ledgerBase = PmLandlordLedgerEntry::query()
            ->where('user_id', $user->id)
            ->where('occurred_at', '>=', $monthStart)
            ->where('occurred_at', '<', $nextMonth);
        $ledgerCredits = (float) (clone $ledgerBase)->where('direction', PmLandlordLedgerEntry::DIRECTION_CREDIT)->sum('amount');
        $ledgerDebits = (float) (clone $ledgerBase)->where('direction', PmLandlordLedgerEntry::DIRECTION_DEBIT)->sum('amount');
        $opening = (float) PmLandlordLedgerEntry::query()
            ->where('user_id', $user->id)
            ->where('occurred_at', '<', sprintf('%04d-%02d-01 00:00:00', $year, $monthNum))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->value('balance_after');
        $closing = $opening + $ledgerCredits - $ledgerDebits;

        return property_view('property.landlord.reports.statement', [
            'month' => $month,
            'selectedPropertyId' => $selectedPropertyId > 0 ? $selectedPropertyId : null,
            'selectedUnitId' => $selectedUnitId,
            'filterProperties' => $allowedProperties,
            'filterUnits' => ($selectedPropertyId > 0
                ? $allowedProperties->firstWhere('id', $selectedPropertyId)?->units?->values() ?? collect()
                : $allowedProperties->map(function ($property) {
                    return $property->units->map(function ($unit) use ($property) {
                        $unit->setAttribute('filter_property_name', $property->name);

                        return $unit;
                    });
                })->flatten(1)->sortBy('label')->values()
            )->map(function ($unit) use ($selectedPropertyId, $allowedProperties) {
                if (! $unit->getAttribute('filter_property_name')) {
                    $propertyName = $selectedPropertyId > 0
                        ? $allowedProperties->firstWhere('id', $selectedPropertyId)?->name
                        : null;
                    $unit->setAttribute('filter_property_name', $propertyName);
                }

                return $unit;
            }),
            'openingBalance' => PropertyMoney::kes($opening),
            'closingBalance' => PropertyMoney::kes($closing),
            'incomeBilled' => PropertyMoney::kes((float) $invoices->sum('amount')),
            'incomeCollected' => PropertyMoney::kes($collected),
            'maintenanceBooked' => PropertyMoney::kes((float) $jobs->sum(fn ($j) => (float) ($j->quote_amount ?? 0))),
            'ledgerCredits' => PropertyMoney::kes($ledgerCredits),
            'ledgerDebits' => PropertyMoney::kes($ledgerDebits),
            'invoiceRows' => $invoices,
            'jobRows' => $jobs,
        ]);
    }

    public function exportStatementCsv(Request $request): StreamedResponse
    {
        $user = $request->user();
        $month = $request->string('month')->toString() ?: now()->format('Y-m');
        [$year, $monthNum] = array_pad(explode('-', $month), 2, null);
        $year = (int) $year;
        $monthNum = (int) $monthNum;
        if ($year < 2000 || $monthNum < 1 || $monthNum > 12) {
            $year = (int) now()->format('Y');
            $monthNum = (int) now()->format('m');
        }
        $monthStart = now()->setDate($year, $monthNum, 1)->startOfMonth();
        $nextMonth = $monthStart->copy()->addMonth();

        $propIds = $this->landlordPropertyIds($user);
        $selectedPropertyId = $request->integer('property_id');
        if ($selectedPropertyId > 0 && $propIds->contains($selectedPropertyId)) {
            $propIds = collect([$selectedPropertyId]);
        }
        $unitIds = PropertyUnit::query()->whereIn('property_id', $propIds)->pluck('id');
        $selectedUnitId = $request->integer('unit_id');
        if ($selectedUnitId > 0 && $unitIds->contains($selectedUnitId)) {
            $unitIds = collect([$selectedUnitId]);
        }
        $invoices = $unitIds->isNotEmpty()
            ? PmInvoice::query()->with('unit.property')
                ->whereIn('property_unit_id', $unitIds)
                ->where('issue_date', '>=', $monthStart->toDateString())
                ->where('issue_date', '<', $nextMonth->toDateString())
                ->orderBy('issue_date')
                ->get()
            : collect();

        $rows = $invoices->map(fn (PmInvoice $i) => [
            'Invoice',
            $i->issue_date->format('Y-m-d'),
            $i->invoice_no,
            $i->unit->property->name.' / '.$i->unit->label,
            (string) $i->amount,
            (string) $i->amount_paid,
            (string) max(0, (float) $i->amount - (float) $i->amount_paid),
        ])->all();

        return $this->streamCsv('landlord-monthly-statement-'.$month.'.csv', [
            'Type', 'Date', 'Reference', 'Property / Unit', 'Amount', 'Paid', 'Outstanding',
        ], $rows);
    }

    public function documents(Request $request, bool $forHub = false): View|RedirectResponse
    {
        if (! $forHub) {
            return $this->redirectToReportsHub('documents', $request);
        }

        $user = $request->user();
        $propIds = $this->landlordPropertyIds($user);
        $unitIds = PropertyUnit::query()->whereIn('property_id', $propIds)->pluck('id');

        $latestInvoices = $unitIds->isNotEmpty()
            ? PmInvoice::query()->with('unit.property')->whereIn('property_unit_id', $unitIds)->orderByDesc('issue_date')->limit(12)->get()
            : collect();
        $latestJobs = $unitIds->isNotEmpty()
            ? PmMaintenanceJob::query()->with(['request.unit.property'])->whereHas('request', fn ($q) => $q->whereIn('property_unit_id', $unitIds))->orderByDesc('updated_at')->limit(12)->get()
            : collect();

        return property_view('property.landlord.documents', [
            'invoiceDocs' => $latestInvoices,
            'maintenanceDocs' => $latestJobs,
        ]);
    }

    public function auditTrail(Request $request): View
    {
        $user = $request->user();
        $actionKey = trim((string) $request->query('action_key', ''));
        $q = trim((string) $request->query('q', ''));

        $actionsQuery = PmPortalAction::query()
            ->where('user_id', $user->id)
            ->where('portal_role', 'landlord')
            ->orderByDesc('id');

        if ($actionKey !== '') {
            $actionsQuery->where('action_key', $actionKey);
        }

        if ($q !== '') {
            $like = '%'.$q.'%';
            $actionsQuery->where(function ($sub) use ($like) {
                $sub->where('action_key', 'like', $like)
                    ->orWhere('notes', 'like', $like)
                    ->orWhereRaw('CAST(context AS CHAR) like ?', [$like]);
            });
        }

        $actions = $actionsQuery->paginate(\App\Support\ListPageSize::resolve(request()->input('per_page'), 100))->withQueryString();
        $actionKeys = PmPortalAction::query()
            ->where('user_id', $user->id)
            ->where('portal_role', 'landlord')
            ->distinct()
            ->orderBy('action_key')
            ->pluck('action_key');

        return property_view('property.landlord.audit_trail', [
            'actions' => $actions,
            'actionKeys' => $actionKeys,
            'actionKey' => $actionKey,
            'q' => $q,
            'stats' => [
                ['label' => 'Actions logged', 'value' => (string) $actions->total(), 'hint' => 'Filtered results'],
                ['label' => 'Withdrawal requests', 'value' => (string) collect($actions->items())->where('action_key', 'landlord_withdrawal_request')->count(), 'hint' => 'This page'],
                ['label' => 'Maintenance decisions', 'value' => (string) collect($actions->items())->where('action_key', 'landlord_maintenance_approval')->count(), 'hint' => 'This page'],
            ],
        ]);
    }

    public function exportAuditTrailCsv(Request $request): StreamedResponse
    {
        $actionKey = trim((string) $request->query('action_key', ''));
        $q = trim((string) $request->query('q', ''));

        $actionsQuery = PmPortalAction::query()
            ->where('user_id', $request->user()->id)
            ->where('portal_role', 'landlord')
            ->orderByDesc('id');

        if ($actionKey !== '') {
            $actionsQuery->where('action_key', $actionKey);
        }
        if ($q !== '') {
            $like = '%'.$q.'%';
            $actionsQuery->where(function ($sub) use ($like) {
                $sub->where('action_key', 'like', $like)
                    ->orWhere('notes', 'like', $like)
                    ->orWhereRaw('CAST(context AS CHAR) like ?', [$like]);
            });
        }

        $actions = $actionsQuery->limit(5000)->get();

        return $this->streamCsv('landlord-audit-trail.csv', [
            'When', 'Action key', 'Notes', 'Context',
        ], $actions->map(fn (PmPortalAction $a) => [
            optional($a->created_at)->format('Y-m-d H:i:s') ?? '',
            $a->action_key,
            $a->notes ?? '',
            is_array($a->context) ? json_encode($a->context, JSON_UNESCAPED_SLASHES) : '',
        ])->all());
    }

    private function redirectToReportsHub(string $panel, Request $request): RedirectResponse
    {
        return redirect()->route('property.landlord.reports.index', array_merge(
            ['panel' => $panel],
            $request->query()
        ));
    }

    private function landlordPropertyIds(User $user): Collection
    {
        return $user->landlordProperties()->pluck('properties.id');
    }

    /**
     * @return array<string,mixed>
     */
    private function latestActionContext(User $user, string $actionKey): array
    {
        return (array) (PmPortalAction::query()
            ->where('user_id', $user->id)
            ->where('portal_role', 'landlord')
            ->where('action_key', $actionKey)
            ->latest('id')
            ->value('context') ?? []);
    }

    private function recordLandlordAction(Request $request, string $actionKey, ?string $notes, array $context): void
    {
        PmPortalAction::query()->create([
            'user_id' => $request->user()->id,
            'portal_role' => 'landlord',
            'action_key' => $actionKey,
            'notes' => $notes,
            'context' => $context !== [] ? $context : null,
        ]);
    }
}
