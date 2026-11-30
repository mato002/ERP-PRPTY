<?php

namespace App\Http\Controllers\Property\Landlord;

use App\Http\Controllers\Controller;
use App\Models\PmInvoice;
use App\Models\PmLandlordLedgerEntry;
use App\Models\PmLandlordPortalProfile;
use App\Models\PmLandlordRemittanceRequest;
use App\Models\PmMaintenanceJob;
use App\Models\PmMaintenanceRequest;
use App\Models\PmPortalAction;
use App\Models\PropertyUnit;
use App\Services\Property\LandlordPortalAccess;
use App\Services\Property\LandlordPortalInvoicePdfService;
use App\Services\Property\LandlordPortalSnapshotService;
use App\Services\Property\LandlordReportsHubService;
use App\Support\TabularExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LandlordPortalWorkspaceController extends Controller
{
    public function __construct(
        private LandlordPortalSnapshotService $snapshot,
        private LandlordPortalInvoicePdfService $invoicePdf,
    ) {}

    public function reportsIndex(Request $request, LandlordReportsHubService $hub): View
    {
        if ($request->filled('saved_report')) {
            $savedReport = \Illuminate\Support\Facades\DB::table('pm_landlord_saved_reports')->where('id', (int) $request->query('saved_report'))->where('landlord_user_id', $request->user()->id)->first();
            abort_unless($savedReport, 404);
            if ($savedReport->panel === 'custom') return redirect()->route('property.landlord.reports.custom', ['saved_report' => $savedReport->id]);
            return redirect()->route('property.landlord.reports.index', ['panel' => $savedReport->panel] + (array) json_decode((string) $savedReport->filters, true));
        }
        if (! $request->query('panel')) {
            $savedReports = \Illuminate\Support\Facades\DB::table('pm_landlord_saved_reports')->where('landlord_user_id', $request->user()->id)->orderBy('name')->get();
            return property_view('property.landlord.reports.start', compact('savedReports'));
        }
        $activePanel = LandlordReportsHubService::resolvePanel($request->query('panel'));

        return property_view('property.landlord.reports.index', array_merge(
            $hub->dataFor($activePanel, $request),
            [
                'activePanel' => $activePanel,
                'activeGroup' => LandlordReportsHubService::groupForPanel($activePanel),
                'panels' => LandlordReportsHubService::panels(),
                'panelGroups' => LandlordReportsHubService::panelGroups(),
            ]
        ));
    }

    public function storeSavedReport(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'panel' => ['required', 'string', 'in:owner_statement,leases,rent_roll,arrears,income,expenses,cash_flow,water,statement,documents'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $filters = array_filter(['month' => $data['month'] ?? null]);
        \Illuminate\Support\Facades\DB::table('pm_landlord_saved_reports')->insert([
            'landlord_user_id' => $request->user()->id,
            'name' => trim($data['name']),
            'panel' => $data['panel'],
            'filters' => json_encode($filters, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('property.landlord.reports.index')->with('success', 'Saved report added to your private reports hub.');
    }

    public function destroySavedReport(Request $request, int $savedReport): RedirectResponse
    {
        $deleted = \Illuminate\Support\Facades\DB::table('pm_landlord_saved_reports')->where('id', $savedReport)->where('landlord_user_id', $request->user()->id)->delete();
        abort_unless($deleted, 404);
        return redirect()->route('property.landlord.reports.index')->with('success', 'Saved report removed.');
    }

    public function exportWaterReadings(Request $request, LandlordReportsHubService $hub): StreamedResponse
    {
        $data = $hub->dataFor('water', $request);
        return TabularExport::stream('landlord-water-billing', ['Property','Unit','Previous reading','Current reading','Units used','Rate (KES)','Billed (KES)','Status','Estimated','Meter reset'], function () use ($data): iterable {
            foreach ($data['waterReadings'] as $row) yield [$row->property,$row->unit,$row->previous_reading,$row->current_reading,$row->units_used,$row->rate_per_unit,$row->amount,$row->status,$row->is_estimated ? 'Yes' : 'No',$row->is_meter_reset ? 'Yes' : 'No'];
        }, 'csv', ['title' => 'Water billing summary · '.$data['waterMonth']]);
    }

    public function leases(Request $request, bool $forHub = false): View|RedirectResponse
    {
        if (! $forHub) {
            return $this->redirectToReportsHub('leases', $request);
        }

        $data = $this->snapshot->leasesIndex($request->user());

        return property_view('property.landlord.reports.leases', $data);
    }

    public function rentRoll(Request $request, bool $forHub = false): View|RedirectResponse
    {
        if (! $forHub) {
            return $this->redirectToReportsHub('rent_roll', $request);
        }

        $data = $this->snapshot->rentRoll($request->user());

        return property_view('property.landlord.reports.rent_roll', array_merge($data, [
            'title' => 'Rent roll',
        ]));
    }

    public function arrears(Request $request, bool $forHub = false): View|RedirectResponse
    {
        if (! $forHub) {
            return $this->redirectToReportsHub('arrears', $request);
        }

        $data = $this->snapshot->arrearsAging($request->user());

        return property_view('property.landlord.reports.arrears', $data);
    }

    public function ownerStatement(Request $request, bool $forHub = false): View|RedirectResponse
    {
        if (! $forHub) {
            return $this->redirectToReportsHub('owner_statement', $request);
        }

        $user = $request->user();
        $month = (string) $request->query('month', $request->filled('fy') ? '' : now()->format('Y-m'));
        $fy = (int) $request->query('fy', now()->year);
        $snap = $this->snapshot->buildSnapshot($user, $month, $fy);
        $profile = PmLandlordPortalProfile::forUser($user);
        $commissionRates = collect($snap['propertyBreakdown'])
            ->mapWithKeys(fn (array $row) => [(int) $row['property_id'] => (float) $row['commission_percent']])
            ->all();
        $collectionRows = $this->snapshot
            ->collectionAllocationsQuery($user, $snap['periodStart'], $snap['periodEnd'])
            ->orderByDesc('pay.paid_at')
            ->orderByDesc('pay.id')
            ->simplePaginate(25, ['*'], 'collections_page')
            ->withQueryString();
        $collectionRows->setCollection($collectionRows->getCollection()->map(
            fn (object $row) => $this->snapshot->decorateCollectionAllocation($row, $commissionRates)
        ));
        $moneyTrail = PmLandlordLedgerEntry::query()
            ->where('user_id', $user->id)
            ->whereBetween('occurred_at', [$snap['periodStart'], $snap['periodEnd']])
            ->with('property:id,name')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(250)
            ->get();
        $remittanceRequests = PmLandlordRemittanceRequest::query()
            ->where('user_id', $user->id)
            ->where(function ($query) use ($snap): void {
                $query->whereBetween('created_at', [$snap['periodStart'], $snap['periodEnd']])
                    ->orWhereBetween('paid_at', [$snap['periodStart'], $snap['periodEnd']]);
            })
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();
        $periodTotals = PmLandlordLedgerEntry::query()
            ->where('user_id', $user->id)
            ->whereBetween('occurred_at', [$snap['periodStart'], $snap['periodEnd']])
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN direction = ? THEN amount ELSE 0 END), 0) as credits, COALESCE(SUM(CASE WHEN direction = ? THEN amount ELSE 0 END), 0) as debits',
                [PmLandlordLedgerEntry::DIRECTION_CREDIT, PmLandlordLedgerEntry::DIRECTION_DEBIT]
            )
            ->first();
        $periodCredits = (float) ($periodTotals->credits ?? 0);
        $periodDebits = (float) ($periodTotals->debits ?? 0);
        $openingBalance = (float) (PmLandlordLedgerEntry::query()
            ->where('user_id', $user->id)
            ->where('occurred_at', '<', $snap['periodStart'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->value('balance_after') ?? 0);
        $periodClosingBalance = $openingBalance + $periodCredits - $periodDebits;

        return property_view('property.landlord.reports.owner_statement', [
            'snapshot' => $snap,
            'month' => $month,
            'fy' => $fy,
            'profile' => $profile,
            'ledgerBalance' => \App\Services\Property\PropertyMoney::kes(\App\Services\Property\LandlordLedger::balance($user)),
            'collectionRows' => $collectionRows,
            'moneyTrail' => $moneyTrail,
            'remittanceRequests' => $remittanceRequests,
            'ledgerReconciliation' => [
                'opening' => $openingBalance,
                'credits' => $periodCredits,
                'debits' => $periodDebits,
                'closing' => $periodClosingBalance,
                'current' => \App\Services\Property\LandlordLedger::balance($user),
            ],
        ]);
    }

    public function exportOwnerMoneyTrail(Request $request): StreamedResponse
    {
        $user = $request->user();
        $month = (string) $request->query('month', $request->filled('fy') ? '' : now()->format('Y-m'));
        $fy = (int) $request->query('fy', now()->year);
        $snapshot = $this->snapshot->buildSnapshot($user, $month, $fy);
        $commissionRates = collect($snapshot['propertyBreakdown'])
            ->mapWithKeys(fn (array $row) => [(int) $row['property_id'] => (float) $row['commission_percent']])
            ->all();
        $ledgerEntries = PmLandlordLedgerEntry::query()
            ->where('user_id', $user->id)
            ->whereBetween('occurred_at', [$snapshot['periodStart'], $snapshot['periodEnd']])
            ->with('property:id,name')
            ->orderBy('occurred_at')
            ->orderBy('id');
        $collectionQuery = $this->snapshot->collectionAllocationsQuery($user, $snapshot['periodStart'], $snapshot['periodEnd'])
            ->orderBy('pay.paid_at')
            ->orderBy('pay.id');
        $remittances = PmLandlordRemittanceRequest::query()
            ->where('user_id', $user->id)
            ->where(function ($query) use ($snapshot): void {
                $query->whereBetween('created_at', [$snapshot['periodStart'], $snapshot['periodEnd']])
                    ->orWhereBetween('paid_at', [$snapshot['periodStart'], $snapshot['periodEnd']]);
            })
            ->orderBy('created_at');

        return TabularExport::stream(
            'owner-money-trail-'.$user->id.'-'.($snapshot['monthValue'] ?: 'fy'.$snapshot['fyValue']),
            ['Date', 'Record type', 'Description / reference', 'Property', 'Debit (KSh)', 'Credit (KSh)', 'Balance (KSh)', 'Gross allocation (KSh)', 'Ownership %', 'Owner gross share (KSh)', 'Management fee (KSh)', 'Expected owner net (KSh)', 'Ledger net credit (KSh)', 'Ledger difference (KSh)', 'Payout request (KSh)', 'Payout status'],
            function () use ($ledgerEntries, $collectionQuery, $remittances, $commissionRates): iterable {
                foreach ($ledgerEntries->cursor() as $entry) {
                    yield [
                        $entry->occurred_at?->format('Y-m-d H:i'), 'Ledger '.$entry->direction,
                        $entry->description.($entry->reference_type ? ' · Source '.$entry->reference_type.($entry->reference_id ? ' #'.$entry->reference_id : '') : ''),
                        $entry->property?->name ?? 'Portfolio',
                        $entry->direction === PmLandlordLedgerEntry::DIRECTION_DEBIT ? (string) $entry->amount : '',
                        $entry->direction === PmLandlordLedgerEntry::DIRECTION_CREDIT ? (string) $entry->amount : '',
                        (string) $entry->balance_after, '', '', '', '', '', '', '', '', '',
                    ];
                }
                foreach ($collectionQuery->cursor() as $collection) {
                    $collection = $this->snapshot->decorateCollectionAllocation($collection, $commissionRates);
                    yield [
                        $collection->paid_at ? \Illuminate\Support\Carbon::parse($collection->paid_at)->format('Y-m-d H:i') : '',
                        'Rent collection',
                        trim(($collection->external_ref ?: 'Payment #'.$collection->payment_id).' · Invoice(s) '.$collection->invoice_numbers.' · '.$collection->tenant_name.' · '.ucfirst((string) $collection->channel)),
                        $collection->property_name.' / '.$collection->unit_labels,
                        '', '', '',
                        (string) $collection->allocated_amount,
                        (string) $collection->ownership_percent,
                        (string) $collection->owner_gross_share,
                        (string) $collection->owner_management_fee,
                        (string) $collection->expected_owner_net,
                        (string) $collection->ledger_net_credit,
                        (string) $collection->ledger_difference,
                        '', $collection->ledger_match_status,
                    ];
                }
                foreach ($remittances->cursor() as $remittance) {
                    yield [
                        ($remittance->paid_at ?? $remittance->created_at)?->format('Y-m-d H:i'),
                        'Payout request',
                        strtoupper($remittance->destination).' · '.$remittance->destination_detail.($remittance->paid_reference ? ' · Ref '.$remittance->paid_reference : '').($remittance->receipt_path ? ' · Proof: '.($remittance->receipt_original_name ?: 'attached') : '').($remittance->agency_notes ? ' · '.$remittance->agency_notes : ''),
                        'Portfolio', '', '', '', '', '', '', '', '', '', '',
                        (string) $remittance->amount, $remittance->statusLabel(),
                    ];
                }
            },
            TabularExport::FORMAT_CSV,
        );
    }

    public function exportOwnerStatementPdf(Request $request): StreamedResponse
    {
        $user = $request->user();
        $month = (string) $request->query('month', $request->filled('fy') ? '' : now()->format('Y-m'));
        $fy = (int) $request->query('fy', now()->year);
        $snap = $this->snapshot->buildSnapshot($user, $month, $fy);

        $rows = $snap['propertyBreakdown']->map(fn (array $row) => [
            (string) $row['property_name'],
            number_format((float) $row['ownership_percent'], 2).'%',
            number_format((float) $row['gross_collected'], 2, '.', ''),
            number_format((float) $row['management_fee'], 2, '.', ''),
            number_format((float) $row['net_to_owner'], 2, '.', ''),
            number_format((float) $row['pending_share'], 2, '.', ''),
        ])->all();

        return TabularExport::stream(
            'owner-statement-'.$user->id.'-'.($month !== '' ? $month : 'fy'.$fy),
            ['Property', 'Ownership %', 'Collected', 'Mgmt fee', 'Net to owner', 'Pending AR'],
            fn () => $rows,
            TabularExport::FORMAT_PDF,
            [
                'title' => 'Owner statement — '.$snap['periodLabel'],
                'subtitle' => (string) $user->name,
            ]
        );
    }

    public function acknowledgeStatement(Request $request): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'regex:/^\d{4}-\d{2}$/']]);
        $profile = PmLandlordPortalProfile::forUser($request->user());
        $profile->update(['last_acknowledged_statement_month' => $data['month']]);

        PmPortalAction::query()->create([
            'user_id' => $request->user()->id,
            'portal_role' => 'landlord',
            'action_key' => 'landlord_statement_acknowledged',
            'notes' => 'Acknowledged statement '.$data['month'],
            'context' => ['month' => $data['month']],
        ]);

        return redirect()
            ->route('property.landlord.reports.index', ['panel' => 'owner_statement', 'month' => $data['month']])
            ->with('success', 'Statement acknowledged for '.$data['month'].'.');
    }

    private function redirectToReportsHub(string $panel, Request $request): RedirectResponse
    {
        return redirect()->route('property.landlord.reports.index', array_merge(
            ['panel' => $panel],
            $request->query()
        ));
    }

    public function vacancies(Request $request): RedirectResponse
    {
        return redirect()->route('property.landlord.properties', array_merge(
            ['view' => 'vacancies'],
            $request->query()
        ));
    }

    public function settings(Request $request): View
    {
        $user = $request->user();

        return property_view('property.landlord.settings.index', [
            'profile' => PmLandlordPortalProfile::forUser($user),
            'payoutPrefs' => LandlordPortalAccess::latestPreferenceContext($user, 'landlord_payout_preferences'),
            'notificationPrefs' => LandlordPortalAccess::latestPreferenceContext($user, 'landlord_notification_preferences'),
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kra_pin' => ['nullable', 'string', 'max:32'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_branch' => ['nullable', 'string', 'max:120'],
            'bank_account_name' => ['nullable', 'string', 'max:120'],
            'bank_account' => ['nullable', 'string', 'max:64'],
            'mpesa_phone' => ['nullable', 'string', 'max:32'],
            'notify_email' => ['nullable', 'boolean'],
            'notify_sms' => ['nullable', 'boolean'],
        ]);

        $profile = PmLandlordPortalProfile::forUser($request->user());
        $profile->update([
            'kra_pin' => $data['kra_pin'] ?? null,
            'bank_name' => $data['bank_name'] ?? null,
            'bank_branch' => $data['bank_branch'] ?? null,
            'bank_account_name' => $data['bank_account_name'] ?? null,
            'bank_account' => $data['bank_account'] ?? null,
            'mpesa_phone' => $data['mpesa_phone'] ?? null,
            'notify_email' => $request->boolean('notify_email'),
            'notify_sms' => $request->boolean('notify_sms'),
        ]);

        return back()->with('success', 'Profile saved.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::defaults()],
        ]);

        $request->user()->update(['password' => Hash::make($data['password'])]);

        return back()->with('success', 'Password updated.');
    }

    public function contactAgency(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        PmPortalAction::query()->create([
            'user_id' => $request->user()->id,
            'portal_role' => 'landlord',
            'action_key' => 'landlord_agency_message',
            'notes' => $data['subject'],
            'context' => ['message' => $data['message']],
        ]);

        return back()->with('success', 'Message sent to your property manager.');
    }

    public function maintenanceShow(Request $request, PmMaintenanceJob $job): View
    {
        $job->load(['request.unit.property', 'vendor']);
        LandlordPortalAccess::authorizeMaintenanceJob($request->user(), $job);

        return property_view('property.landlord.maintenance.show', [
            'job' => $job,
            'approvalThreshold' => (float) ($this->latestActionContext($request->user(), 'landlord_maintenance_threshold')['approval_threshold'] ?? 0),
        ]);
    }

    public function maintenanceStore(Request $request): RedirectResponse
    {
        $unit = PropertyUnit::query()->with('property')->find($request->integer('property_unit_id'));
        $workspaceId = (int) ($unit?->property?->agent_user_id ?? 0);
        $data = $request->validate([
            'property_unit_id' => ['required', 'integer'],
            'category' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys(app(\App\Services\Property\PropertyWorkspaceCatalogService::class)->activeMaintenanceCategories($workspaceId)))],
            'description' => ['required', 'string', 'max:2000'],
            'urgency' => ['nullable', 'in:low,normal,high,urgent'],
        ]);

        if (! LandlordPortalAccess::ownsUnit($request->user(), (int) $data['property_unit_id'])) {
            abort(403);
        }

        $maint = PmMaintenanceRequest::query()->create([
            'property_unit_id' => (int) $data['property_unit_id'],
            'reported_by_user_id' => $request->user()->id,
            'category' => $data['category'],
            'description' => $data['description'],
            'urgency' => $data['urgency'] ?? 'normal',
            'status' => 'open',
            ...app(\App\Services\Property\PropertyWorkspaceCatalogService::class)->maintenanceDeadlines((string) $data['category'], $workspaceId),
        ]);
        app(\App\Services\Property\PropertyHrWorkflowService::class)->routeMaintenanceRequest($maint);

        PmPortalAction::query()->create([
            'user_id' => $request->user()->id,
            'portal_role' => 'landlord',
            'action_key' => 'landlord_maintenance_request',
            'notes' => 'Maintenance request #'.$maint->id,
            'context' => ['request_id' => $maint->id],
        ]);

        return redirect()->route('property.landlord.maintenance')->with('success', 'Maintenance request submitted.');
    }

    public function invoicePdf(Request $request, PmInvoice $invoice): StreamedResponse|\Illuminate\Http\Response
    {
        LandlordPortalAccess::authorizeInvoice($request->user(), $invoice);

        return $this->invoicePdf->stream($invoice);
    }

    public function remittances(Request $request): View
    {
        $user = $request->user();
        $remittanceService = app(\App\Services\Property\LandlordPortalRemittanceService::class);

        return property_view('property.landlord.earnings.remittances', [
            'requests' => $remittanceService->recentRequests($user),
            'ledgerBalance' => \App\Services\Property\PropertyMoney::kes($remittanceService->ledgerBalance($user)),
            'pendingTotal' => \App\Services\Property\PropertyMoney::kes($remittanceService->pendingRemittanceTotal($user)),
            'available' => \App\Services\Property\PropertyMoney::kes($remittanceService->availableForRequest($user)),
        ]);
    }

    public function downloadRemittanceProof(Request $request, int $remittance): StreamedResponse
    {
        $record = PmLandlordRemittanceRequest::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($remittance);
        abort_unless($record->receipt_path && Storage::disk('local')->exists($record->receipt_path), 404);

        return Storage::disk('local')->download($record->receipt_path, $record->receipt_original_name ?: basename($record->receipt_path));
    }

    /** @return array<string, mixed> */
    private function latestActionContext(\App\Models\User $user, string $actionKey): array
    {
        return (array) (PmPortalAction::query()
            ->where('user_id', $user->id)
            ->where('portal_role', 'landlord')
            ->where('action_key', $actionKey)
            ->latest('id')
            ->value('context') ?? []);
    }
}
