<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\PmInvoice;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Models\PmEtimsSubmission;
use App\Models\PmInvoiceGroup;
use App\Models\PmTenantCreditBalance;
use App\Models\PmInvoiceEvent;
use App\Models\PmInvoiceItem;
use App\Models\PmLease;
use App\Models\PmPayment;
use App\Models\PmPaymentAllocation;
use App\Models\PmTenant;
use App\Models\PmWaterReading;
use App\Models\PropertyPortalSetting;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Services\Property\FinanceBalanceSnapshotService;
use App\Services\Property\InvoicePdfService;
use App\Services\Property\InvoiceTenantDeliveryService;
use App\Services\Property\PropertyAccountingPostingService;
use App\Services\Property\RentInvoiceGenerator;
use App\Services\Property\PropertyMoney;
use App\Services\Property\PropertyPaymentSettlementService;
use App\Services\Property\PropertyReversalFinalizeService;
use App\Services\Property\BadDebtWriteOffService;
use App\Support\Property\PropertyFilterCascadeCatalog;
use App\Support\Property\WorkspaceRowAlert;
use App\Exceptions\Property\UtilityPeriodClosedException;
use App\Services\Property\TenantCreditService;
use App\Services\Property\UtilityPeriodGuardService;
use App\Support\TabularExport;
use Dompdf\Dompdf;
use Dompdf\Options;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\View\View;
use App\Http\Controllers\Property\Concerns\RespondsWithPropertyFormModal;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PmInvoiceController extends Controller
{
    use RespondsWithPropertyFormModal;

    public function showGroup(PmInvoiceGroup $group): View
    {
        $group->load(['tenant', 'invoices.unit.property']);
        foreach ($group->invoices as $invoice) {
            $invoice->syncAmountPaidFromAllocations(false);
        }
        $totals = [
            'billed' => round((float) $group->invoices->sum(fn (PmInvoice $invoice) => (float) $invoice->amount), 2),
            'paid' => round((float) $group->invoices->sum(fn (PmInvoice $invoice) => (float) $invoice->amount_paid), 2),
            'due' => round((float) $group->invoices->sum(fn (PmInvoice $invoice) => $invoice->balanceFloat()), 2),
        ];

        return property_view('property.agent.revenue.invoice_group_show', [
            'group' => $group,
            'totals' => $totals,
            'sharedUrl' => route('property.invoices.group.public', ['token' => $group->ensureShareToken()]),
        ]);
    }

    public function show(PmInvoice $invoice): View
    {
        $invoice->syncAmountPaidFromAllocations();
        $invoice->loadMissing([
            'tenant:id,name,phone,email',
            'unit:id,label,property_id',
            'unit.property:id,name',
            'lease:id,start_date,end_date,monthly_rent',
            'lease.units:id',
            'items',
            'events.user:id,name',
            'allocations.payment:id,external_ref,paid_at,status,amount,channel',
            'creditNotes:id,invoice_no,amount,status,issue_date,original_invoice_id',
            'originalInvoice:id,invoice_no,amount,status',
        ]);

        $sharedUrl = null;
        if ($invoice->share_token) {
            $sharedUrl = route('property.invoices.public.show', ['token' => $invoice->share_token]);
        }

        $creditNoteInvoices = $invoice->pm_tenant_id
            ? PmInvoice::query()->where('pm_tenant_id', $invoice->pm_tenant_id)
                ->where('status', PmInvoice::STATUS_PAID)
                ->where(function ($query): void {
                    $query->whereNull('invoice_kind')->orWhere('invoice_kind', '!=', PmInvoice::KIND_CREDIT_NOTE);
                })
                ->orderByDesc('issue_date')->limit(40)->get(['id', 'invoice_no', 'amount', 'amount_paid', 'invoice_kind'])
            : collect();

        return property_view('property.agent.revenue.invoices_show', [
            'invoice' => $invoice,
            'sharedUrl' => $sharedUrl,
            'creditNoteInvoices' => $creditNoteInvoices,
        ]);
    }

    public function edit(Request $request, PmInvoice $invoice): View
    {
        $invoice->loadMissing([
            'tenant:id,name',
            'unit:id,label,property_id',
            'unit.property:id,name',
            'items',
        ]);

        return property_view('property.agent.revenue.invoices_edit', array_merge([
            'invoice' => $invoice,
        ], $this->propertyFormModalViewData($request)));
    }

    public function update(Request $request, PmInvoice $invoice): RedirectResponse|Response
    {
        if ($this->hasAcceptedEtimsSubmission($invoice)) {
            return back()->withErrors(['invoice' => 'This invoice has been accepted by eTIMS and is locked. Issue a credit note to adjust it.'])->withInput();
        }
        if ((float) ($invoice->written_off_amount ?? 0) > 0.009 || (float) ($invoice->credited_amount ?? 0) > 0.009) {
            return back()->withErrors(['invoice' => 'An invoice with a posted write-off or credit adjustment is locked. Use another credit note to make a further adjustment.'])->withInput();
        }
        // The status select on this form only exposes statuses an agent can
        // _set manually_: draft, sent, cancelled. Computed statuses
        // (partial, paid, overdue) cannot be hand-edited and the form
        // shouldn't even offer them.
        $data = $request->validate([
            'issue_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'description' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', 'in:draft,sent,cancelled'],
            'cancelled_reason' => ['nullable', 'string', 'max:255'],
            'invoice_type' => ['nullable', 'in:'.implode(',', PmInvoice::allowedTypes())],
        ]);

        if ((string) $invoice->status === PmInvoice::STATUS_PAID) {
            return back()->withErrors(['status' => 'Paid invoices cannot be edited manually.'])->withInput();
        }

        $amountPaid = (float) $invoice->amount_paid;
        if ((float) $data['amount'] < $amountPaid) {
            return back()->withErrors(['amount' => 'Amount cannot be less than already paid value (KES '.number_format($amountPaid, 2).').'])->withInput();
        }

        if ((string) $data['status'] === PmInvoice::STATUS_CANCELLED && $amountPaid > 0) {
            return back()->withErrors(['status' => 'Cannot cancel an invoice that already has payments.'])->withInput();
        }

        $overrideId = (int) $request->input('utility_override_request_id', 0) ?: null;
        try {
            $guard = app(UtilityPeriodGuardService::class);
            $action = (string) $data['status'] === PmInvoice::STATUS_CANCELLED
                ? UtilityPeriodGuardService::ACTION_REVERSE_INVOICE
                : UtilityPeriodGuardService::ACTION_EDIT_INVOICE;
            $guard->assertInvoiceMutable($invoice, $action, $request->user(), $overrideId);
        } catch (UtilityPeriodClosedException $e) {
            return $this->backWithPropertySwalError($request, $e->getMessage(), 'Utility period closed');
        }

        $previousAmount = (float) $invoice->amount;
        $previousStatus = (string) $invoice->status;
        $newAmount = (float) $data['amount'];
        $newStatus = (string) $data['status'];

        try {
            DB::transaction(function () use ($invoice, $data, $request, $previousAmount, $previousStatus, $newAmount, $newStatus) {
            $payload = [
                'issue_date' => $data['issue_date'],
                'due_date' => $data['due_date'],
                'amount' => $newAmount,
                'total_amount' => $newAmount,
                'description' => $data['description'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => $newStatus,
            ];

            if (! empty($data['invoice_type'])) {
                $payload['invoice_type'] = (string) $data['invoice_type'];
            }

            // Stamp status transitions so the audit trail and downstream
            // reports (e.g. landlord activity) have authoritative timestamps.
            if ($newStatus === PmInvoice::STATUS_SENT && $previousStatus !== PmInvoice::STATUS_SENT && empty($invoice->sent_at)) {
                $payload['sent_at'] = now();
                $payload['sent_by_user_id'] = $request->user()?->id;
            }
            if ($newStatus === PmInvoice::STATUS_CANCELLED && $previousStatus !== PmInvoice::STATUS_CANCELLED) {
                $payload['cancelled_at'] = now();
                $payload['cancelled_by_user_id'] = $request->user()?->id;
                $payload['cancelled_reason'] = $data['cancelled_reason'] ?? null;
            }
            if ($newStatus !== PmInvoice::STATUS_CANCELLED && $previousStatus === PmInvoice::STATUS_CANCELLED) {
                $payload['cancelled_at'] = null;
                $payload['cancelled_by_user_id'] = null;
                $payload['cancelled_reason'] = null;
            }

            $invoice->update($payload);

            PmInvoiceEvent::record(
                (int) $invoice->id,
                PmInvoiceEvent::EVENT_EDITED,
                $request->user()?->id,
                'Invoice edited',
                [
                    'before' => ['amount' => $previousAmount, 'status' => $previousStatus],
                    'after' => ['amount' => $newAmount, 'status' => $newStatus],
                ]
            );

            // Accounting parity: keep the GL in sync with edits.
            try {
                if ($newStatus === PmInvoice::STATUS_CANCELLED && $previousStatus !== PmInvoice::STATUS_CANCELLED) {
                    app(PropertyReversalFinalizeService::class)->reverseInvoiceFully($invoice, $request->user(), 'Edit: status moved to cancelled');
                    PmInvoiceEvent::record((int) $invoice->id, PmInvoiceEvent::EVENT_CANCELLED, $request->user()?->id, $data['cancelled_reason'] ?? null);
                } elseif ($previousStatus === PmInvoice::STATUS_CANCELLED && $newStatus !== PmInvoice::STATUS_CANCELLED) {
                    PropertyAccountingPostingService::postInvoiceIssued($invoice, $request->user());
                    PmInvoiceEvent::record((int) $invoice->id, PmInvoiceEvent::EVENT_REOPENED, $request->user()?->id);
                } elseif (round($previousAmount, 2) !== round($newAmount, 2) && $newStatus !== PmInvoice::STATUS_CANCELLED) {
                    PropertyAccountingPostingService::repostInvoiceAfterEdit($invoice, $request->user());
                }
            } catch (\Throwable $e) {
                report($e);
            }
            });
        } catch (\RuntimeException $e) {
            return $this->backWithPropertySwalError(
                $request,
                $e->getMessage(),
                $this->propertyAccountingErrorTitle($e->getMessage()),
            );
        }

        return $this->redirectOrPropertyFormModalSuccess(
            $request,
            redirect()
                ->route('property.revenue.invoices.show', $invoice)
                ->with('success', 'Invoice '.$invoice->invoice_no.' updated.'),
            'Invoice '.$invoice->invoice_no.' updated.',
        );
    }

    public function destroy(Request $request, PmInvoice $invoice): RedirectResponse
    {
        if ($this->hasAcceptedEtimsSubmission($invoice)) {
            return back()->withErrors(['invoice' => 'This invoice has been accepted by eTIMS and cannot be deleted. Issue a credit note to adjust it.']);
        }
        if ((float) $invoice->amount_paid > 0 || $invoice->allocations()->exists()) {
            return back()->withErrors([
                'invoice' => 'Cannot delete an invoice that already has payment allocations. Cancel it or issue a credit note instead.',
            ]);
        }

        $overrideId = (int) $request->input('utility_override_request_id', 0) ?: null;
        try {
            app(UtilityPeriodGuardService::class)->assertInvoiceMutable(
                $invoice,
                UtilityPeriodGuardService::ACTION_REVERSE_INVOICE,
                $request->user(),
                $overrideId,
            );
        } catch (UtilityPeriodClosedException $e) {
            return back()->withErrors(['period' => $e->getMessage()]);
        }

        $invoiceNo = (string) $invoice->invoice_no;

        try {
            DB::transaction(function () use ($invoice, $request) {
                try {
                    app(PropertyReversalFinalizeService::class)->reverseInvoiceFully($invoice, $request->user(), 'Invoice deleted');
                } catch (\Throwable $e) {
                    report($e);
                }

                PmInvoiceEvent::record(
                    (int) $invoice->id,
                    PmInvoiceEvent::EVENT_DELETED,
                    $request->user()?->id,
                    'Invoice soft-deleted'
                );

                $invoice->delete();
            });
        } catch (\RuntimeException $e) {
            return $this->backWithPropertySwalError(
                $request,
                $e->getMessage(),
                $this->propertyAccountingErrorTitle($e->getMessage()),
            );
        }

        return back()->with('success', 'Invoice '.$invoiceNo.' deleted.');
    }

    public function updateStatus(Request $request, PmInvoice $invoice): RedirectResponse
    {
        if ($this->hasAcceptedEtimsSubmission($invoice)) {
            return back()->withErrors(['invoice' => 'This invoice has been accepted by eTIMS and its status cannot be changed. Issue a credit note to adjust it.']);
        }
        $data = $request->validate([
            'status' => ['required', 'in:draft,sent,cancelled'],
            'cancelled_reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ((string) $invoice->status === PmInvoice::STATUS_PAID) {
            return back()->withErrors(['status' => 'Paid invoices cannot be changed manually.']);
        }

        $target = (string) $data['status'];
        $previous = (string) $invoice->status;
        if ($target === PmInvoice::STATUS_CANCELLED && (float) $invoice->amount_paid > 0) {
            return back()->withErrors(['status' => 'Cannot cancel an invoice that already has payments.']);
        }

        DB::transaction(function () use ($invoice, $request, $target, $previous, $data) {
            $payload = ['status' => $target];
            if ($target === PmInvoice::STATUS_SENT && empty($invoice->sent_at)) {
                $payload['sent_at'] = now();
                $payload['sent_by_user_id'] = $request->user()?->id;
            }
            if ($target === PmInvoice::STATUS_CANCELLED) {
                $payload['cancelled_at'] = now();
                $payload['cancelled_by_user_id'] = $request->user()?->id;
                $payload['cancelled_reason'] = $data['cancelled_reason'] ?? null;
            }
            if ($previous === PmInvoice::STATUS_CANCELLED && $target !== PmInvoice::STATUS_CANCELLED) {
                $payload['cancelled_at'] = null;
                $payload['cancelled_by_user_id'] = null;
                $payload['cancelled_reason'] = null;
            }
            $invoice->update($payload);

            if ($target === PmInvoice::STATUS_CANCELLED && $previous !== PmInvoice::STATUS_CANCELLED) {
                app(PropertyReversalFinalizeService::class)->reverseInvoiceFully($invoice, $request->user(), 'Status: cancelled');
                PmInvoiceEvent::record((int) $invoice->id, PmInvoiceEvent::EVENT_CANCELLED, $request->user()?->id, $data['cancelled_reason'] ?? null);
            } elseif ($previous === PmInvoice::STATUS_CANCELLED && $target !== PmInvoice::STATUS_CANCELLED) {
                PropertyAccountingPostingService::postInvoiceIssued($invoice, $request->user());
                PmInvoiceEvent::record((int) $invoice->id, PmInvoiceEvent::EVENT_REOPENED, $request->user()?->id);
            } elseif ($target === PmInvoice::STATUS_SENT && $previous === PmInvoice::STATUS_DRAFT) {
                PropertyAccountingPostingService::postInvoiceIssued($invoice, $request->user());
                PmInvoiceEvent::record((int) $invoice->id, PmInvoiceEvent::EVENT_SENT, $request->user()?->id);
            }
        });

        return back()->with('success', 'Invoice '.$invoice->invoice_no.' status updated to '.ucfirst($target).'.');
    }

    private function hasAcceptedEtimsSubmission(PmInvoice $invoice): bool
    {
        return PmEtimsSubmission::query()
            ->where('pm_invoice_id', (int) $invoice->id)
            ->where('status', PmEtimsSubmission::STATUS_SUBMITTED)
            ->exists();
    }

    public function leaseInfo(PmLease $lease)
    {
        $lease->loadMissing(['pmTenant:id,name', 'units:id,property_id,label', 'units.property:id,name']);

        $unitIds = $lease->units->pluck('id')->values()->all();
        $firstUnit = $lease->units->first();
        $response = [
            'ok' => true,
            'lease_id' => (int) $lease->id,
            'tenant' => [
                'id' => (int) $lease->pm_tenant_id,
                'name' => (string) ($lease->pmTenant?->name ?? ''),
            ],
            'unit' => $firstUnit ? [
                'id' => (int) $firstUnit->id,
                'label' => (string) ($firstUnit->label ?? ''),
                'property' => [
                    'id' => (int) ($firstUnit->property_id ?? 0),
                    'name' => (string) ($firstUnit->property?->name ?? ''),
                ],
            ] : null,
            'unit_ids' => array_map('intval', $unitIds),
            'monthly_rent' => (float) ($lease->monthly_rent ?? 0),
        ];

        return response()->json($response);
    }

    public function leaseOptions(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $selectedLeaseId = max(0, (int) $request->query('selected', 0));
        $limit = min(50, max(1, (int) $request->query('limit', 30)));
        $query = PmLease::query()
            ->with([
                'pmTenant:id,name,phone,email',
                'units:id,label,property_id',
                'units.property:id,name',
            ])
            ->when($search !== '', function ($builder) use ($search): void {
                $builder->where(function ($match) use ($search): void {
                    $match->whereHas('pmTenant', fn ($tenant) => $tenant
                        ->where('name', 'like', $search.'%')
                        ->orWhere('phone', 'like', $search.'%')
                        ->orWhere('email', 'like', $search.'%'))
                        ->orWhereHas('units', fn ($unit) => $unit
                            ->where('label', 'like', $search.'%')
                            ->orWhereHas('property', fn ($property) => $property->where('name', 'like', $search.'%')));
                });
            })
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->limit($limit);
        $leases = $query->get(['id', 'pm_tenant_id', 'monthly_rent', 'start_date']);
        if ($selectedLeaseId > 0 && ! $leases->contains('id', $selectedLeaseId)) {
            $selectedLease = PmLease::query()
                ->with(['pmTenant:id,name,phone,email', 'units:id,label,property_id', 'units.property:id,name'])
                ->find($selectedLeaseId, ['id', 'pm_tenant_id', 'monthly_rent', 'start_date']);
            if ($selectedLease) {
                $leases->prepend($selectedLease);
            }
        }

        return response()->json([
            'items' => $leases->map(function (PmLease $lease): array {
                $unitIds = $lease->units->pluck('id')->implode(',');
                $unitSummary = $lease->units
                    ->map(fn ($unit) => trim(($unit->property?->name ?? '').' / '.$unit->label, ' /'))
                    ->filter()
                    ->implode(', ');
                $tenantName = $lease->pmTenant?->name ?? 'Unknown tenant';
                $contact = trim((string) ($lease->pmTenant?->phone ?: $lease->pmTenant?->email));
                $label = $unitSummary !== '' ? $tenantName.' · '.$unitSummary : $tenantName;

                return [
                    'value' => (string) $lease->id,
                    'label' => $label,
                    'search' => mb_strtolower(trim($tenantName.' '.$unitSummary.' '.$contact)),
                    'attrs' => [
                        'data-tenant-id' => (string) ($lease->pm_tenant_id ?? ''),
                        'data-unit-ids' => $unitIds,
                        'data-rent' => (string) ($lease->monthly_rent ?? 0),
                    ],
                ];
            })->values()->all(),
        ]);
    }

    public function unitOptions(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $propertyId = max(0, (int) $request->query('property_id', 0));
        $selectedUnitId = max(0, (int) $request->query('selected', 0));
        $limit = min(50, max(1, (int) $request->query('limit', 30)));
        $query = PropertyUnit::query()
            ->with('property:id,name')
            ->when($propertyId > 0, fn ($builder) => $builder->where('property_id', $propertyId))
            ->when($search !== '', function ($builder) use ($search): void {
                $builder->where(function ($match) use ($search): void {
                    $match->where('label', 'like', $search.'%')
                        ->orWhereHas('property', fn ($property) => $property->where('name', 'like', $search.'%'));
                });
            })
            ->orderBy('property_id')
            ->orderBy('label')
            ->limit($limit);
        $units = $query->get(['id', 'label', 'property_id', 'rent_amount']);
        if ($selectedUnitId > 0 && ! $units->contains('id', $selectedUnitId)) {
            $selectedUnit = PropertyUnit::query()
                ->with('property:id,name')
                ->whereKey($selectedUnitId)
                ->when($propertyId > 0, fn ($builder) => $builder->where('property_id', $propertyId))
                ->first(['id', 'label', 'property_id', 'rent_amount']);
            if ($selectedUnit) {
                $units->prepend($selectedUnit);
            }
        }

        return response()->json([
            'items' => $units->map(fn (PropertyUnit $unit): array => [
                'value' => (string) $unit->id,
                'label' => trim(($unit->property?->name ?? 'Unknown property').' / '.$unit->label, ' /'),
                'search' => mb_strtolower(trim(($unit->property?->name ?? '').' '.$unit->label)),
                'attrs' => [
                    'data-rent' => (string) ($unit->rent_amount ?? 0),
                    'data-unit-label' => (string) $unit->label,
                ],
            ])->values()->all(),
        ]);
    }

    public function uninvoicedWaterReadingOptions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'property_unit_id' => ['required', 'integer', 'exists:property_units,id'],
        ]);

        $readings = PmWaterReading::query()
            ->where('property_unit_id', (int) $validated['property_unit_id'])
            ->whereNull('pm_invoice_id')
            ->orderByDesc('billing_month')
            ->orderByDesc('id')
            ->limit(24)
            ->get([
                'id', 'billing_month', 'previous_reading', 'current_reading',
                'units_used', 'rate_per_unit', 'fixed_charge', 'amount',
            ]);

        return response()->json([
            'items' => $readings->map(static fn (PmWaterReading $reading): array => [
                'id' => (int) $reading->id,
                'billing_month' => (string) $reading->billing_month,
                'previous_reading' => (float) $reading->previous_reading,
                'current_reading' => (float) $reading->current_reading,
                'units_used' => (float) $reading->units_used,
                'rate_per_unit' => (float) $reading->rate_per_unit,
                'fixed_charge' => (float) $reading->fixed_charge,
                'amount' => (float) $reading->amount,
            ])->values(),
        ]);
    }

    public function storeCustomType(Request $request)
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:64'],
        ]);

        try {
            $created = PmInvoice::addCustomType((string) $data['label']);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $optionRows = collect(PmInvoice::createTypeOptions())
            ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])
            ->values();

        if (! $optionRows->contains(fn ($row) => ($row['value'] ?? '') === $created['value'])) {
            $optionRows->push(['value' => $created['value'], 'label' => $created['label']]);
        }

        return response()->json([
            'ok' => true,
            'type' => $created,
            'options' => $optionRows->all(),
        ]);
    }

    public function customTypes(): \Illuminate\View\View
    {
        return property_view('property.agent.settings.invoice_types', ['customTypes' => PmInvoice::customTypeOptions()]);
    }

    public function updateCustomType(Request $request, string $type): RedirectResponse
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:64']]);
        try { PmInvoice::updateCustomType($type, (string) $data['label']); }
        catch (\InvalidArgumentException $e) { return back()->withErrors(['label' => $e->getMessage()])->withInput(); }
        return back()->with('success', 'Invoice charge type updated. Existing invoices retain the same type key.');
    }

    public function archiveCustomType(string $type): RedirectResponse
    {
        if (! PmInvoice::archiveCustomType($type)) return back()->withErrors(['type' => 'Custom invoice type was not found.']);
        return back()->with('success', 'Invoice charge type archived from new invoice forms. Existing invoices are unchanged.');
    }

    public function store(Request $request, InvoiceTenantDeliveryService $delivery): RedirectResponse
    {
        if ((string) $request->input('creation_mode', 'single') === 'bulk') {
            return $this->storeBulkTenantInvoices($request, $delivery);
        }

        $itemTypes = implode(',', array_keys(PmInvoice::createTypeOptions()));
        $data = $request->validate([
            'pm_lease_id' => ['nullable', 'exists:pm_leases,id'],
            'property_unit_id' => ['required', 'exists:property_units,id'],
            'pm_tenant_id' => ['required', 'exists:pm_tenants,id'],
            'issue_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
            'amount' => ['nullable', 'required_without:items', 'numeric', 'min:0.01'],
            'items' => ['nullable', 'array', 'min:1', 'max:30'],
            'items.*.type' => ['required_with:items', 'string', 'in:'.$itemTypes],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required_with:items', 'numeric', 'gt:0', 'max:1000000'],
            'items.*.unit_price' => ['required_with:items', 'numeric', 'min:0', 'max:1000000000'],
            'items.*.water_reading_id' => ['nullable', 'integer', 'distinct', 'exists:pm_water_readings,id'],
            'items.*.tax_type' => ['nullable', 'in:vat_16,exempt,zero_rated,pass_through'],
            'description' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', 'in:draft,sent'],
            'delivery_channel' => ['nullable', 'in:none,email,sms,both'],
            'invoice_type' => ['nullable', 'in:'.implode(',', PmInvoice::allowedTypes())],
            'billing_period' => ['nullable', 'date_format:Y-m'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        $deliveryChannel = (string) ($data['delivery_channel'] ?? 'none');
        if ($data['status'] === PmInvoice::STATUS_DRAFT && $deliveryChannel !== 'none') {
            return back()->withErrors(['delivery_channel' => 'Issue the invoice before sending it to the tenant.'])->withInput();
        }

        $invoiceItems = [];
        $waterReadings = [];
        $rentAmount = 0.0;
        $lineSubtotal = 0.0;
        if (! empty($data['items'])) {
            foreach (array_values($data['items']) as $index => $line) {
                $type = (string) $line['type'];
                $quantity = (float) $line['quantity'];
                $unitPrice = (float) $line['unit_price'];
                $description = trim((string) ($line['description'] ?? ''));
                $readingId = (int) ($line['water_reading_id'] ?? 0);

                if ($readingId > 0) {
                    if ($type !== PmInvoice::TYPE_WATER) {
                        return back()->withErrors(['items.'.$index.'.water_reading_id' => 'Meter readings can only be attached to a water charge.'])->withInput();
                    }
                    if ((string) $data['status'] !== PmInvoice::STATUS_SENT) {
                        return back()->withErrors(['items.'.$index.'.water_reading_id' => 'Issue the invoice now to reserve a meter reading. Draft invoices cannot reserve readings.'])->withInput();
                    }

                    $reading = PmWaterReading::query()
                        ->where('property_unit_id', (int) $data['property_unit_id'])
                        ->whereNull('pm_invoice_id')
                        ->whereKey($readingId)
                        ->first();
                    if (! $reading) {
                        return back()->withErrors(['items.'.$index.'.water_reading_id' => 'That reading is already invoiced or does not belong to the selected unit.'])->withInput();
                    }

                    $waterReadings[] = $reading;
                    if (empty($data['billing_period'])) {
                        $data['billing_period'] = (string) $reading->billing_month;
                    } elseif ((string) $data['billing_period'] !== (string) $reading->billing_month) {
                        return back()->withErrors(['billing_period' => 'All meter readings on one invoice must use the same billing month.'])->withInput();
                    }
                    $quantity = 1.0;
                    $unitPrice = round((float) $reading->amount, 2);
                    $description = sprintf(
                        'Water %s: previous %s, current %s, %s units × KES %s%s',
                        $reading->billing_month,
                        number_format((float) $reading->previous_reading, 3),
                        number_format((float) $reading->current_reading, 3),
                        number_format((float) $reading->units_used, 3),
                        number_format((float) $reading->rate_per_unit, 2),
                        (float) $reading->fixed_charge > 0 ? ' + fixed KES '.number_format((float) $reading->fixed_charge, 2) : '',
                    );
                    $lineAmount = $unitPrice;
                } else {
                    $lineAmount = round($quantity * $unitPrice, 2);
                    $description = $description !== '' ? $description : (PmInvoice::createTypeOptions()[$type] ?? ucfirst(str_replace('_', ' ', $type)));
                }

                if ($lineAmount <= 0) {
                    return back()->withErrors(['items.'.$index.'.unit_price' => 'Each charge line must have an amount greater than zero.'])->withInput();
                }

                $taxType = (string) ($line['tax_type'] ?? ($readingId > 0
                    ? ($reading?->tax_type ?: 'pass_through')
                    : (\App\Models\ExpenseDefinition::query()->where('property_id', (int) $unit->property_id)->where('charge_key', $type)->where('is_active', true)->value('tax_type') ?: 'pass_through')));
                $taxPct = $taxType === 'vat_16' ? 16.0 : 0.0;
                $taxAmount = round($lineAmount * $taxPct / 100, 2);
                $lineTotal = round($lineAmount + $taxAmount, 2);
                $invoiceItems[] = [
                    'line_no' => $index + 1,
                    'type' => $type,
                    'description' => $description,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'line_subtotal' => $lineAmount,
                    'discount_pct' => 0,
                    'discount_amount' => 0,
                    'tax_pct' => in_array($taxType, ['exempt', 'pass_through'], true) ? null : $taxPct,
                    'tax_amount' => $taxAmount,
                    'line_total' => $lineTotal,
                    'source_type' => $readingId > 0 ? 'pm_water_reading' : $type,
                    'tax_type' => $taxType,
                    'source_id' => $readingId > 0 ? $readingId : null,
                    'amount' => $lineTotal,
                ];
                $lineSubtotal += $lineAmount;
                if ($type === PmInvoice::TYPE_RENT) {
                    $rentAmount += $lineAmount;
                }
            }

            $data['amount'] = round(array_sum(array_column($invoiceItems, 'line_total')), 2);
            $data['tax_amount'] = round(array_sum(array_column($invoiceItems, 'tax_amount')), 2);
            $data['invoice_type'] = count(array_unique(array_column($invoiceItems, 'type'))) > 1
                ? PmInvoice::TYPE_MIXED
                : (string) $invoiceItems[0]['type'];
        } else {
            $invoiceItems = [];
            $rentAmount = ($data['invoice_type'] ?? PmInvoice::TYPE_RENT) === PmInvoice::TYPE_RENT
                ? (float) $data['amount']
                : 0.0;
            $lineSubtotal = (float) $data['amount'];
        }

        // C2: cross-validate tenant + unit + (optional) lease.
        $unit = PropertyUnit::query()->find($data['property_unit_id']);
        if (! $unit) {
            return back()->withErrors(['property_unit_id' => 'Unit not found.'])->withInput();
        }

        if ($unit->property) {
            app(\App\Services\Property\PropertyManagementGuardService::class)
                ->assertCanCreateInvoice($unit->property);
        }

        if (! empty($data['pm_lease_id'])) {
            $lease = PmLease::query()->with(['units:id', 'pmTenant:id'])->find($data['pm_lease_id']);
            if ($lease) {
                if ((int) $lease->pm_tenant_id !== (int) $data['pm_tenant_id']) {
                    return back()->withErrors(['pm_tenant_id' => 'Tenant does not match the lease selected.'])->withInput();
                }
                $leaseUnitIds = $lease->units->pluck('id')->map(fn ($v) => (int) $v)->all();
                if ($leaseUnitIds && ! in_array((int) $data['property_unit_id'], $leaseUnitIds, true)) {
                    return back()->withErrors(['property_unit_id' => 'Unit is not attached to the selected lease.'])->withInput();
                }
            }
        }

        $invoiceType = $data['invoice_type'] ?? PmInvoice::TYPE_RENT;
        $leaseForRent = null;
        if ($rentAmount > 0) {
            if (empty($data['pm_lease_id'])) {
                return back()->withErrors([
                    'pm_lease_id' => 'Select the lease for rent invoices so billing matches automated rent generation.',
                ])->withInput();
            }

            if (empty($data['billing_period'])) {
                $data['billing_period'] = Carbon::parse($data['issue_date'])->format('Y-m');
            }

            $billingYm = (string) $data['billing_period'];
            $leaseForRent = PmLease::query()->with('units:id')->find($data['pm_lease_id']);
            $expectedPerUnit = 0.0;
            if ($leaseForRent) {
                $unitCount = max(1, $leaseForRent->units->count());
                $expectedPerUnit = round((float) $leaseForRent->monthly_rent / $unitCount, 2);
            }

            if (app(RentInvoiceGenerator::class)->isFullyInvoicedForLeaseUnitBillingMonth(
                (int) $data['pm_lease_id'],
                (int) $data['property_unit_id'],
                $billingYm,
                $expectedPerUnit,
            )) {
                return back()->withErrors([
                    'issue_date' => 'Rent for this lease and unit is already fully invoiced for billing month '.$billingYm.'. Use Uninvoiced leases → Rent increase due to bill the difference, or edit the existing invoice.',
                ])->withInput();
            }

            if (app(RentInvoiceGenerator::class)->invoicedRentTotalForLeaseUnitBillingMonth(
                (int) $data['pm_lease_id'],
                (int) $data['property_unit_id'],
                $billingYm,
            ) > 0.009) {
                return back()->withErrors([
                    'issue_date' => 'A rent invoice already exists for this lease and unit in billing month '.$billingYm.'. Bill the increase from Revenue → Uninvoiced leases (Rent increase due).',
                ])->withInput();
            }
        }

        // C2: idempotency. If the caller provided an idempotency_key OR if we
        // already have a recent invoice (within ~10 seconds) with identical
        // tenant + unit + amount + type, return that one rather than
        // double-creating. Mostly catches accidental double form submits.
        $idemKey = trim((string) ($data['idempotency_key'] ?? ''));
        if ($idemKey !== '') {
            $cacheKey = 'pm_invoice_idem:'.$request->user()?->id.':'.$idemKey;
            $existingId = Cache::get($cacheKey);
            if ($existingId) {
                $existing = PmInvoice::query()->find($existingId);
                if ($existing) {
                    return back()->with('success', 'Invoice '.$existing->invoice_no.' already created.');
                }
            }
        }
        $recent = PmInvoice::query()
            ->where('pm_tenant_id', $data['pm_tenant_id'])
            ->where('property_unit_id', $data['property_unit_id'])
            ->where('issue_date', $data['issue_date'])
            ->where('due_date', $data['due_date'])
            ->where('amount', $data['amount'])
            ->where('invoice_type', $invoiceType)
            ->where('created_at', '>=', now()->subSeconds(10))
            ->first();
        if ($recent) {
            return back()->with('success', 'Invoice '.$recent->invoice_no.' already created.');
        }

        $invoice = DB::transaction(function () use ($data, $request, $unit, $invoiceType, $invoiceItems, $waterReadings, $lineSubtotal) {
            if ($waterReadings !== []) {
                $lockedReadings = PmWaterReading::query()
                    ->where('property_unit_id', (int) $data['property_unit_id'])
                    ->whereNull('pm_invoice_id')
                    ->whereIn('id', collect($waterReadings)->pluck('id'))
                    ->lockForUpdate()
                    ->get();
                if ($lockedReadings->count() !== count($waterReadings)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'items' => 'One of the selected meter readings has just been invoiced. Refresh the form and choose a remaining reading.',
                    ]);
                }
                $waterReadings = $lockedReadings;
            }
            $invoiceNo = PmInvoice::nextInvoiceNumber();
            $amount = (float) $data['amount'];

            $invoice = PmInvoice::query()->create([
                'pm_lease_id' => $data['pm_lease_id'] ?? null,
                'property_unit_id' => $data['property_unit_id'],
                'pm_tenant_id' => $data['pm_tenant_id'],
                'agent_user_id' => optional($unit->property)->agent_user_id ?? $request->user()?->id,
                'created_by_user_id' => $request->user()?->id,
                'issue_date' => $data['issue_date'],
                'due_date' => $data['due_date'],
                'amount' => $amount,
                'subtotal_amount' => round($lineSubtotal, 2),
                'tax_amount' => round(array_sum(array_column($invoiceItems, 'tax_amount')), 2),
                'total_amount' => $amount,
                'amount_paid' => 0,
                'invoice_no' => $invoiceNo,
                'status' => $data['status'],
                'sent_at' => $data['status'] === PmInvoice::STATUS_SENT ? now() : null,
                'sent_by_user_id' => $data['status'] === PmInvoice::STATUS_SENT ? $request->user()?->id : null,
                'invoice_type' => $invoiceType,
                'billing_period' => $data['billing_period'] ?? null,
                'description' => $data['description'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($invoiceItems !== []) {
                foreach ($invoiceItems as $itemData) {
                    if (! Schema::hasColumn('pm_invoice_items', 'type')) {
                        unset($itemData['type']);
                    }
                    if (! Schema::hasColumn('pm_invoice_items', 'amount')) {
                        unset($itemData['amount']);
                    }
                    $invoice->items()->create($itemData);
                }
                foreach ($waterReadings as $reading) {
                    $reading->update([
                        'pm_invoice_id' => $invoice->id,
                        'status' => 'invoiced',
                    ]);
                }
            } elseif ($invoiceType === PmInvoice::TYPE_RENT) {
                $invoice->ensureDefaultRentLineItem($amount);
            }

            return $invoice;
        });

        if ($idemKey !== '') {
            Cache::put('pm_invoice_idem:'.$request->user()?->id.':'.$idemKey, $invoice->id, now()->addMinutes(10));
        }

        $invoice->syncAmountPaidFromAllocations();
        $invoice->loadMissing('unit.property');

        // Only post to GL once the invoice is "sent" — drafts stay off-ledger.
        if ((string) $invoice->status !== PmInvoice::STATUS_DRAFT) {
            try {
                PropertyAccountingPostingService::postInvoiceIssued($invoice, $request->user());
                if ($invoice->pm_tenant_id) {
                    app(TenantCreditService::class)->autoApplyForTenant(
                        (int) $invoice->pm_tenant_id,
                        $request->user(),
                    );
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        PmInvoiceEvent::record(
            (int) $invoice->id,
            PmInvoiceEvent::EVENT_ISSUED,
            $request->user()?->id,
            'Invoice manually issued',
            array_merge(
                ['source' => 'manual', 'amount' => (float) $invoice->amount, 'status' => (string) $invoice->status],
                ! empty($data['pm_lease_id']) && ($leaseForRent ?? null)
                    ? PmInvoice::rentBillingEventPayload($leaseForRent, (float) $invoice->amount, 'manual')
                    : [],
            )
        );

        $successMessage = 'Invoice '.$invoice->invoice_no.' created.';
        if ($deliveryChannel !== 'none' && (string) $invoice->status !== PmInvoice::STATUS_DRAFT) {
            try {
                $deliveryResult = $delivery->deliver($invoice, $request->user(), ['channel' => $deliveryChannel]);
                $successMessage .= ' '.$deliveryResult->summaryMessage((string) $invoice->invoice_no);
            } catch (\Throwable $e) {
                report($e);
                $successMessage .= ' The invoice was created, but delivery could not be completed. You can retry from the invoice page.';
            }
        }

        $hubRedirect = \App\Support\Property\TenantHubRedirect::toShow(
            $request,
            (int) ($invoice->pm_tenant_id ?? 0),
            'invoices',
            $successMessage
        );
        if ($hubRedirect) {
            return $hubRedirect;
        }

        return redirect()
            ->route('property.revenue.invoices.show', $invoice)
            ->with('success', $successMessage);
    }

    private function storeBulkTenantInvoices(Request $request, InvoiceTenantDeliveryService $delivery): RedirectResponse
    {
        $itemTypes = array_keys(PmInvoice::createTypeOptions());
        $data = $request->validate([
            'targets' => ['required', 'array', 'min:1', 'max:100'],
            'targets.*' => ['required', 'string', 'distinct', 'regex:/^\d+:\d+$/'],
            'issue_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.type' => ['required', 'string', 'in:'.implode(',', $itemTypes)],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'items.*.water_reading_id' => ['nullable'],
            'items.*.tax_type' => ['nullable', 'in:vat_16,exempt,zero_rated,pass_through'],
            'description' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', 'in:draft,sent'],
            'delivery_channel' => ['nullable', 'in:none,email,sms,both'],
            'billing_period' => ['nullable', 'date_format:Y-m'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        $deliveryChannel = (string) ($data['delivery_channel'] ?? 'none');
        if ($data['status'] === PmInvoice::STATUS_DRAFT && $deliveryChannel !== 'none') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'delivery_channel' => 'Issue the invoices before sending them to tenants.',
            ]);
        }

        $targets = collect($data['targets'])->map(function (string $value): array {
            [$leaseId, $unitId] = array_map('intval', explode(':', $value, 2));
            return ['lease_id' => $leaseId, 'unit_id' => $unitId];
        });
        $leaseIds = $targets->pluck('lease_id')->unique()->values();
        $leases = PmLease::query()
            ->where('status', PmLease::STATUS_ACTIVE)
            ->whereIn('id', $leaseIds)
            ->with(['pmTenant:id,name', 'units.property:id,name,agent_user_id'])
            ->get()
            ->keyBy('id');

        if ($leases->count() !== $leaseIds->count()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'targets' => 'One or more selected tenancies are no longer active or are outside your workspace. Refresh and try again.',
            ]);
        }

        $tenantIds = [];
        foreach ($targets as $target) {
            $lease = $leases->get($target['lease_id']);
            $unit = $lease?->units->firstWhere('id', $target['unit_id']);
            if (! $lease?->pmTenant || ! $unit) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'targets' => 'A selected tenant/unit is no longer linked to an active tenancy. Refresh and try again.',
                ]);
            }
            if (in_array((int) $lease->pm_tenant_id, $tenantIds, true)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'targets' => 'Select only one unit per tenant in a bulk invoice batch.',
                ]);
            }
            $tenantIds[] = (int) $lease->pm_tenant_id;
            if ($unit->property) {
                app(\App\Services\Property\PropertyManagementGuardService::class)
                    ->assertCanCreateInvoice($unit->property);
            }
        }

        $lineItems = [];
        $subtotal = 0.0;
        $taxTotal = 0.0;
        foreach (array_values($data['items']) as $index => $line) {
            $type = (string) $line['type'];
            if ($type === PmInvoice::TYPE_RENT) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'items.'.$index.'.type' => 'Bulk mode is for one-off charges. Create rent invoices from the rent billing workflow.',
                ]);
            }
            if (! empty($line['water_reading_id'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'items.'.$index.'.water_reading_id' => 'Meter readings must be invoiced from the utility billing workflow.',
                ]);
            }

            $quantity = (float) $line['quantity'];
            $unitPrice = (float) $line['unit_price'];
            $lineSubtotal = round($quantity * $unitPrice, 2);
            $taxType = (string) ($line['tax_type'] ?? 'pass_through');
            $taxPct = $taxType === 'vat_16' ? 16.0 : 0.0;
            $taxAmount = round($lineSubtotal * $taxPct / 100, 2);
            $lineTotal = round($lineSubtotal + $taxAmount, 2);
            if ($lineTotal <= 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'items.'.$index.'.unit_price' => 'Each bulk charge line must have an amount greater than zero.',
                ]);
            }
            $lineItems[] = [
                'line_no' => $index + 1,
                'type' => $type,
                'description' => trim((string) ($line['description'] ?? '')) ?: (PmInvoice::createTypeOptions()[$type] ?? ucfirst(str_replace('_', ' ', $type))),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'line_subtotal' => $lineSubtotal,
                'discount_pct' => 0,
                'discount_amount' => 0,
                'tax_pct' => in_array($taxType, ['exempt', 'pass_through'], true) ? null : $taxPct,
                'tax_amount' => $taxAmount,
                'line_total' => $lineTotal,
                'source_type' => $type,
                'tax_type' => $taxType,
                'source_id' => null,
                'amount' => $lineTotal,
            ];
            $subtotal += $lineSubtotal;
            $taxTotal += $taxAmount;
        }
        $invoiceTotal = round($subtotal + $taxTotal, 2);
        $invoiceType = count(array_unique(array_column($lineItems, 'type'))) === 1
            ? (string) $lineItems[0]['type']
            : PmInvoice::TYPE_MIXED;

        $userId = (int) ($request->user()?->id ?? 0);
        $idempotencyKey = trim((string) ($data['idempotency_key'] ?? ''));
        $cacheKey = $idempotencyKey !== '' ? 'pm_invoice_bulk_idem:'.$userId.':'.$idempotencyKey : '';
        if ($cacheKey !== '') {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && (int) ($cached['count'] ?? 0) > 0) {
                return redirect()->route('property.revenue.invoices')
                    ->with('success', 'This bulk batch was already created ('.$cached['count'].' invoice(s)); no duplicates were added.');
            }
            if (! Cache::add($cacheKey.':processing', true, now()->addMinutes(5))) {
                return back()->with('info', 'This bulk invoice batch is already being processed. Wait a moment and refresh the invoice list.');
            }
        }

        $invoices = DB::transaction(function () use ($targets, $leases, $lineItems, $invoiceTotal, $subtotal, $taxTotal, $invoiceType, $data, $request): array {
            $created = [];
            foreach ($targets as $target) {
                $lease = $leases->get($target['lease_id']);
                $unit = $lease->units->firstWhere('id', $target['unit_id']);
                $property = $unit->property;
                $status = (string) $data['status'];
                $invoice = PmInvoice::query()->create([
                    'pm_lease_id' => $lease->id,
                    'property_unit_id' => $unit->id,
                    'pm_tenant_id' => $lease->pm_tenant_id,
                    'agent_user_id' => $property?->agent_user_id ?? $request->user()?->id,
                    'created_by_user_id' => $request->user()?->id,
                    'issue_date' => $data['issue_date'],
                    'due_date' => $data['due_date'],
                    'amount' => $invoiceTotal,
                    'subtotal_amount' => round($subtotal, 2),
                    'tax_amount' => round($taxTotal, 2),
                    'total_amount' => $invoiceTotal,
                    'amount_paid' => 0,
                    'invoice_no' => PmInvoice::nextInvoiceNumber(),
                    'status' => $status,
                    'sent_at' => $status === PmInvoice::STATUS_SENT ? now() : null,
                    'sent_by_user_id' => $status === PmInvoice::STATUS_SENT ? $request->user()?->id : null,
                    'invoice_type' => $invoiceType,
                    'billing_period' => $data['billing_period'] ?? null,
                    'description' => $data['description'] ?? null,
                    'notes' => $data['notes'] ?? null,
                ]);
                foreach ($lineItems as $itemData) {
                    if (! Schema::hasColumn('pm_invoice_items', 'type')) {
                        unset($itemData['type']);
                    }
                    if (! Schema::hasColumn('pm_invoice_items', 'amount')) {
                        unset($itemData['amount']);
                    }
                    $invoice->items()->create($itemData);
                }
                $created[] = $invoice;
            }
            return $created;
        });

        $deliveryFailures = 0;
        foreach ($invoices as $invoice) {
            $invoice->syncAmountPaidFromAllocations();
            if ((string) $invoice->status === PmInvoice::STATUS_SENT) {
                try {
                    PropertyAccountingPostingService::postInvoiceIssued($invoice, $request->user());
                    app(TenantCreditService::class)->autoApplyForTenant((int) $invoice->pm_tenant_id, $request->user());
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
            PmInvoiceEvent::record((int) $invoice->id, PmInvoiceEvent::EVENT_ISSUED, $request->user()?->id, 'Bulk one-off invoice created', [
                'source' => 'bulk_manual', 'amount' => (float) $invoice->amount, 'status' => (string) $invoice->status,
            ]);
            if ($deliveryChannel !== 'none' && (string) $invoice->status === PmInvoice::STATUS_SENT) {
                try {
                    $deliveryResult = $delivery->deliver($invoice, $request->user(), ['channel' => $deliveryChannel]);
                    if ($deliveryResult->errors !== []) {
                        $deliveryFailures++;
                    }
                } catch (\Throwable $exception) {
                    report($exception);
                    $deliveryFailures++;
                }
            }
        }

        if ($cacheKey !== '') {
            Cache::forget($cacheKey.':processing');
            Cache::put($cacheKey, ['count' => count($invoices)], now()->addMinutes(30));
        }

        $message = count($invoices).' separate invoice(s) created, one for each selected tenant. Total billed: '.PropertyMoney::kes($invoiceTotal * count($invoices)).'.';
        if ($deliveryFailures > 0) {
            $message .= ' '.$deliveryFailures.' invoice(s) could not be sent; open them individually to retry delivery.';
        }
        return redirect()->route('property.revenue.invoices')->with('success', $message);
    }

    public function invoices(Request $request): View|StreamedResponse
    {
        [$rangeMonths, $rangeEndYm, $rangeFrom, $rangeTo, $billingRangeLabel] = $this->resolveInvoiceBillingRange($request);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => strtolower(trim((string) $request->query('status', ''))),
            'type' => strtolower(trim((string) $request->query('type', ''))),
            'property_id' => (int) $request->query('property_id', 0),
            'tenant_id' => (int) $request->query('tenant_id', 0),
            'unit_id' => (int) $request->query('unit_id', 0),
            'period' => trim((string) $request->query('period', '')),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
            'due_from' => (string) $request->query('due_from', ''),
            'due_to' => (string) $request->query('due_to', ''),
            'range_months' => (string) $rangeMonths,
            'range_end' => $rangeEndYm,
            'sort' => strtolower(trim((string) $request->query('sort', 'issue_date'))),
            'dir' => strtolower(trim((string) $request->query('dir', 'desc'))),
        ];
        if ($filters['from'] === '' || $filters['to'] === '') {
            if ($rangeMonths > 0) {
                $filters['from'] = $rangeFrom->toDateString();
                $filters['to'] = $rangeTo->toDateString();
            }
        }
        $perPage = min(50, \App\Support\ListPageSize::resolve($request->query('per_page'), 30));

        $baseQuery = $this->applyInvoiceListFilters(
            PmInvoice::query()->with([
                'tenant:id,name,phone,email,account_number',
                'unit:id,label,property_id',
                'unit.property:id,name,code',
                'lease:id,monthly_rent,start_date,status',
                'lease.units:id,label,property_id',
                'items',
            ]),
            $filters
        );
        $sortMap = [
            'issue_date' => 'issue_date',
            'due_date' => 'due_date',
            'amount' => 'amount',
            'balance' => DB::raw('(amount - amount_paid)'),
            'status' => 'status',
            'invoice_no' => 'invoice_no',
            'id' => 'id',
        ];
        $sortBy = $sortMap[$filters['sort']] ?? 'issue_date';
        $dir = in_array($filters['dir'], ['asc', 'desc'], true) ? $filters['dir'] : 'desc';
        $baseQuery->orderBy($sortBy, $dir)->orderByDesc('id');

        $export = strtolower((string) $request->query('export', ''));
        if (in_array($export, ['csv', 'xls', 'pdf', 'word'], true)) {
            $items = (clone $baseQuery)->limit(5000)->get();
            PmInvoice::prefetchAllocatedAmounts($items);
            foreach ($items as $invoice) {
                $invoice->syncAmountPaidFromAllocations(false);
            }
            $this->applyStoredCreditToListedInvoices($items);

            return TabularExport::stream(
                'invoices-'.now()->format('Ymd_His'),
                ['Invoice #', 'Charge', 'Tenant', 'Unit', 'Period', 'Amount', 'Paid', 'Unpaid', 'Issued', 'Due', 'Status'],
                function () use ($items) {
                    foreach ($items as $i) {
                        $charge = (string) $i->chargeCategoryLabel();
                        $detail = trim((string) ($i->chargeDetailHint() ?? ''));
                        if ($detail !== '') {
                            $charge .= ' — '.$detail;
                        }
                        $paid = round((float) $i->amount_paid, 2);
                        $unpaid = max(0, round((float) $i->amount - $paid, 2));
                        yield [
                            (string) $i->invoice_no,
                            $charge,
                            (string) ($i->tenant->name ?? ''),
                            (string) (($i->unit->property->name ?? '').'/'.($i->unit->label ?? '')),
                            $i->billing_period ?: ($i->issue_date?->format('Y-m') ?? ''),
                            number_format((float) $i->amount, 2, '.', ''),
                            number_format($paid, 2, '.', ''),
                            number_format($unpaid, 2, '.', ''),
                            $i->issue_date?->format('Y-m-d') ?? '',
                            $i->due_date?->format('Y-m-d') ?? '',
                            $this->invoicePaidUnpaidLabel($i, $paid, $unpaid),
                        ];
                    }
                },
                $export,
                ['title' => 'Invoices'],
            );
        }

        $invoices = (clone $baseQuery)->paginate($perPage)->withQueryString();
        PmInvoice::prefetchAllocatedAmounts($invoices->getCollection());
        foreach ($invoices->getCollection() as $invoice) {
            $invoice->syncAmountPaidFromAllocations(false);
        }
        $this->applyStoredCreditToListedInvoices($invoices->getCollection());

        $summaryQuery = $this->applyInvoiceListFilters(
            PmInvoice::query(),
            array_merge($filters, ['status' => '', 'q' => ''])
        );
        $summary = $this->aggregateInvoiceSummary($summaryQuery);
        $activeTenantCount = (int) PmLease::query()
            ->where('status', PmLease::STATUS_ACTIVE)
            ->whereNotNull('pm_tenant_id')
            ->distinct()
            ->count('pm_tenant_id');

        $invoiceCount = max(0, (int) ($summary->invoice_count ?? 0));
        $paidCount = max(0, (int) ($summary->paid_count ?? 0));
        $paidPct = $invoiceCount > 0 ? round(($paidCount / $invoiceCount) * 100) : 0;

        $stats = [
            [
                'label' => 'Active tenants',
                'value' => (string) $activeTenantCount,
                'hint' => 'On active leases (portfolio)',
            ],
            [
                'label' => 'Tenants billed',
                'value' => (string) max(0, (int) ($summary->tenant_count ?? 0)),
                'hint' => $billingRangeLabel,
            ],
            [
                'label' => 'Invoices issued',
                'value' => (string) $invoiceCount,
                'hint' => 'Excludes cancelled · '.$billingRangeLabel,
            ],
            [
                'label' => 'Paid in full',
                'value' => (string) $paidCount,
                'hint' => $invoiceCount > 0 ? $paidPct.'% of invoices in period' : $billingRangeLabel,
            ],
            [
                'label' => 'Open / unpaid',
                'value' => (string) max(0, (int) ($summary->open_count ?? 0)),
                'hint' => 'Sent, partial, or overdue',
            ],
            [
                'label' => 'Draft bills',
                'value' => (string) max(0, (int) ($summary->draft_count ?? 0)),
                'hint' => 'Not yet sent',
            ],
            [
                'label' => 'Total billed',
                'value' => PropertyMoney::kes((float) ($summary->total_billed ?? 0)),
                'hint' => $billingRangeLabel,
            ],
            [
                'label' => 'Collections',
                'value' => PropertyMoney::kes((float) ($summary->total_collected ?? 0)),
                'hint' => 'Allocated on period invoices',
            ],
            [
                'label' => 'Tenant arrears',
                'value' => PropertyMoney::kes((float) ($summary->total_outstanding ?? 0)),
                'hint' => 'Billable open balance on period invoices',
            ],
        ];

        $deliverySummaries = PmInvoice::prefetchTenantDeliverySummaries($invoices->getCollection());

        $tableRowTones = [];
        $rows = $invoices->getCollection()->map(function (PmInvoice $i) use ($deliverySummaries, &$tableRowTones) {
            $showAction = route('property.revenue.invoices.show', $i, false);
            $paid = round(min((float) $i->amount_paid, (float) $i->amount), 2);
            $balance = max(0, round((float) $i->amount - $paid, 2));
            $pastDue = $balance > 0.009
                && $i->due_date
                && $i->due_date->endOfDay()->isPast();
            $tableRowTones[] = WorkspaceRowAlert::forInvoice((string) $i->status, $balance, $pastDue);

            $actions = new HtmlString(view('property.agent.partials.invoice_row_actions', ['invoice' => $i])->render());

            $chargeLabel = e($i->chargeCategoryLabel());
            $chargeHint = $i->chargeDetailHint();
            $chargeCell = $chargeHint
                ? new HtmlString(
                    '<div class="min-w-[12rem] max-w-xs">'
                    .'<p class="font-medium text-slate-800">'.$chargeLabel.'</p>'
                    .'<p class="mt-0.5 text-[11px] leading-snug text-slate-500">'.e($chargeHint).'</p>'
                    .'</div>'
                )
                : $chargeLabel;
            $statusLabel = $this->invoicePaidUnpaidLabel($i, $paid, $balance);
            $statusBadge = '<span class="rounded-full px-2 py-0.5 text-[11px] font-semibold '.self::statusBadgeClasses((string) $i->status).'">'.e($statusLabel).'</span>';
            $deliverySummary = $i->tenantDeliverySummary($deliverySummaries[(int) $i->id] ?? null);
            if ($deliverySummary !== null) {
                $statusBadge .= '<p class="mt-0.5 text-[10px] font-medium text-emerald-700">'.e($deliverySummary).'</p>';
            } elseif ($i->tenantDeliveryPending($deliverySummaries[(int) $i->id] ?? null)) {
                $statusBadge .= '<p class="mt-0.5 text-[10px] font-medium text-amber-700">Not sent to tenant</p>';
            }

            return [
                new HtmlString('<label class="inline-flex items-center" data-row-ignore-click><input type="checkbox" name="ids[]" value="'.$i->id.'" form="property-invoices-bulk-form" class="property-bulk-row-checkbox h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"><span class="sr-only">Select</span></label>'),
                new HtmlString('<a href="'.$showAction.'" class="font-semibold text-blue-700 hover:underline">'.$i->invoice_no.'</a>'),
                $chargeCell,
                $i->tenant->name ?? '—',
                ($i->unit->property->name ?? '—').'/'.($i->unit->label ?? '—'),
                $i->billing_period ?: ($i->issue_date?->format('Y-m') ?? '—'),
                number_format((float) $i->amount, 2),
                number_format($paid, 2),
                number_format($balance, 2),
                $i->issue_date?->format('Y-m-d') ?? '—',
                $i->due_date?->format('Y-m-d') ?? '—',
                new HtmlString($statusBadge),
                $actions,
            ];
        })->all();

        $propertyId = (int) $filters['property_id'];
        $unitId = (int) $filters['unit_id'];
        $tenantId = (int) $filters['tenant_id'];
        $cascade = app(PropertyFilterCascadeCatalog::class);

        return property_view('property.agent.revenue.invoices', [
            'stats' => $stats,
            'billingRangeLabel' => $billingRangeLabel,
            'columns' => ['Select', 'Invoice #', 'Charge', 'Tenant', 'Unit', 'Period', 'Amount', 'Paid', 'Unpaid', 'Issued', 'Due', 'Status', 'Actions'],
            'tableRows' => $rows,
            'tableRowTones' => $tableRowTones,
            'paginator' => $invoices,
            'filters' => [
                ...$filters,
                'sort' => is_string($sortBy) ? $sortBy : 'issue_date',
                'dir' => $dir,
                'per_page' => (string) $perPage,
            ],
            'leases' => PmLease::query()
                ->when((int) old('pm_lease_id') > 0, fn ($query) => $query->whereKey((int) old('pm_lease_id')))
                ->when((int) old('pm_lease_id') <= 0, fn ($query) => $query->whereRaw('1 = 0'))
                ->with([
                    'pmTenant:id,name,phone,email',
                    'units:id,label,property_id',
                    'units.property:id,name',
                ])
                ->get(['id', 'pm_tenant_id', 'monthly_rent', 'start_date']),
            'bulkInvoiceTargets' => PmLease::query()
                ->where('status', PmLease::STATUS_ACTIVE)
                ->whereNotNull('pm_tenant_id')
                ->with(['pmTenant:id,name,phone,email', 'units:id,label,property_id', 'units.property:id,name'])
                ->orderByDesc('start_date')
                ->limit(500)
                ->get(['id', 'pm_tenant_id', 'start_date']),
            'invoiceFormUnits' => PropertyUnit::query()
                ->when((int) old('property_unit_id') > 0, fn ($query) => $query->whereKey((int) old('property_unit_id')))
                ->when((int) old('property_unit_id') <= 0, fn ($query) => $query->whereRaw('1 = 0'))
                ->with('property:id,name')
                ->get(['id', 'label', 'property_id', 'rent_amount']),
            'units' => $cascade->unitsForProperty($propertyId, 250, $unitId),
            'properties' => $cascade->properties(),
            'tenants' => PmTenant::query()
                ->when((int) old('pm_tenant_id') > 0, fn ($query) => $query->whereKey((int) old('pm_tenant_id')))
                ->limit(1)
                ->get(['id', 'name', 'phone', 'email', 'account_number']),
            'leaseOptionsUrl' => route('property.invoices.lease_options', absolute: false),
            'unitOptionsUrl' => route('property.invoices.unit_options', absolute: false),
            'tenantOptionsUrl' => route('property.revenue.payments.tenant_options', absolute: false),
            'tenantsForFilter' => $cascade->invoiceTenantsForFilter($tenantId, $propertyId, $unitId, 250),
        ]);
    }

    /**
     * B1: explicit Mark Sent action (separate from edit/status-change so it
     * has clear audit semantics and stamps sent_at + sent_by).
     */
    public function markSent(Request $request, PmInvoice $invoice): RedirectResponse
    {
        if (! in_array((string) $invoice->status, [PmInvoice::STATUS_DRAFT, PmInvoice::STATUS_CANCELLED], true)) {
            return back()->with('info', 'Invoice is already sent.');
        }

        $previous = (string) $invoice->status;
        DB::transaction(function () use ($invoice, $request) {
            $invoice->update([
                'status' => PmInvoice::STATUS_SENT,
                'sent_at' => now(),
                'sent_by_user_id' => $request->user()?->id,
                'cancelled_at' => null,
                'cancelled_by_user_id' => null,
                'cancelled_reason' => null,
            ]);
            $invoice->syncAmountPaidFromAllocations();

            PropertyAccountingPostingService::postInvoiceIssued($invoice, $request->user());
            PmInvoiceEvent::record((int) $invoice->id, PmInvoiceEvent::EVENT_SENT, $request->user()?->id);
        });

        if ($previous === PmInvoice::STATUS_CANCELLED) {
            PmInvoiceEvent::record((int) $invoice->id, PmInvoiceEvent::EVENT_REOPENED, $request->user()?->id, 'Reopened from cancelled → sent');
        }

        return back()->with('success', 'Invoice '.$invoice->invoice_no.' marked as sent.');
    }

    public function cancel(Request $request, PmInvoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'cancelled_reason' => ['nullable', 'string', 'max:255'],
        ]);
        if ((float) $invoice->amount_paid > 0) {
            return back()->withErrors(['status' => 'Cannot cancel an invoice that already has payments. Issue a credit note instead.']);
        }
        if ((string) $invoice->status === PmInvoice::STATUS_CANCELLED) {
            return back()->with('info', 'Invoice is already cancelled.');
        }

        $overrideId = (int) $request->input('utility_override_request_id', 0) ?: null;
        try {
            app(UtilityPeriodGuardService::class)->assertInvoiceMutable(
                $invoice,
                UtilityPeriodGuardService::ACTION_REVERSE_INVOICE,
                $request->user(),
                $overrideId,
            );
        } catch (UtilityPeriodClosedException $e) {
            return back()->withErrors(['period' => $e->getMessage()]);
        }

        DB::transaction(function () use ($invoice, $request, $data) {
            $invoice->update([
                'status' => PmInvoice::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by_user_id' => $request->user()?->id,
                'cancelled_reason' => $data['cancelled_reason'] ?? null,
            ]);
            app(PropertyReversalFinalizeService::class)->reverseInvoiceFully($invoice, $request->user(), $data['cancelled_reason'] ?? 'Invoice cancelled');
            PmInvoiceEvent::record((int) $invoice->id, PmInvoiceEvent::EVENT_CANCELLED, $request->user()?->id, $data['cancelled_reason'] ?? null);
        });

        return back()->with('success', 'Invoice '.$invoice->invoice_no.' cancelled.');
    }

    public function reopen(Request $request, PmInvoice $invoice): RedirectResponse
    {
        if ((string) $invoice->status !== PmInvoice::STATUS_CANCELLED) {
            return back()->with('info', 'Invoice is not cancelled.');
        }

        DB::transaction(function () use ($invoice, $request) {
            $invoice->update([
                'status' => PmInvoice::STATUS_SENT,
                'cancelled_at' => null,
                'cancelled_by_user_id' => null,
                'cancelled_reason' => null,
            ]);
            $invoice->syncAmountPaidFromAllocations();
            PropertyAccountingPostingService::postInvoiceIssued($invoice, $request->user());
            PmInvoiceEvent::record((int) $invoice->id, PmInvoiceEvent::EVENT_REOPENED, $request->user()?->id);
        });

        return back()->with('success', 'Invoice '.$invoice->invoice_no.' reopened.');
    }

    /**
     * B3: Quick record-payment-against-this-invoice. Bypasses the full
     * payments form so an agent can settle from the invoice page.
     */
    public function recordPayment(Request $request, PmInvoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'channel' => ['required', 'in:mpesa,bank,cash,card,cheque'],
            'external_ref' => ['nullable', 'string', 'max:128'],
            'paid_at' => ['nullable', 'date'],
        ]);

        if ((string) $invoice->status === PmInvoice::STATUS_CANCELLED) {
            return back()->withErrors(['amount' => 'Cannot record payment on a cancelled invoice.']);
        }

        $remaining = (float) $invoice->amount - (float) $invoice->amount_paid;
        if ((float) $data['amount'] > $remaining + 0.0001) {
            return back()->withErrors(['amount' => 'Amount exceeds open balance on invoice (KES '.number_format($remaining, 2).').'])->withInput();
        }
        if ($data['channel'] !== 'cash' && blank($data['external_ref'] ?? null)) {
            return back()->withErrors(['external_ref' => 'Reference is required for non-cash payments.'])->withInput();
        }

        $agentUserId = null;
        if (Schema::hasColumn('pm_payments', 'agent_user_id')) {
            $agentUserId = (int) ($invoice->agent_user_id ?? 0);
            if ($agentUserId <= 0) {
                $invoice->loadMissing('unit.property');
                $agentUserId = (int) ($invoice->unit?->property?->agent_user_id ?? 0);
            }
        }

        $payment = app(PropertyPaymentSettlementService::class)->recordPaymentToInvoice(
            $invoice,
            (float) $data['amount'],
            (string) $data['channel'],
            $data['external_ref'] ?? null,
            $data['paid_at'] ?? now(),
            $request->user(),
            null,
            $agentUserId > 0 ? $agentUserId : null,
        );

        PmInvoiceEvent::record(
            (int) $invoice->id,
            PmInvoiceEvent::EVENT_PARTIALLY_PAID,
            $request->user()?->id,
            'Payment recorded: KES '.number_format((float) $data['amount'], 2).' via '.$data['channel'],
            [
                'payment_id' => (int) $payment->id,
                'amount' => (float) $data['amount'],
                'channel' => $data['channel'],
            ]
        );

        return back()->with('success', 'Payment recorded for invoice '.$invoice->invoice_no.'.');
    }

    /**
     * B2: streamed PDF download for a single invoice (agent or tenant-authed
     * caller). Public-share variant lives at `publicPdf`.
     */
    public function downloadPdf(PmInvoice $invoice): StreamedResponse|Response
    {
        abort_unless(auth()->user()?->hasPmPermission('invoices.manage'), 403);
        abort_unless(AgentWorkspaceScope::shouldApply() && $invoice->exists, 404);
        return $this->renderInvoicePdf($invoice, 'attachment');
    }

    public function printable(PmInvoice $invoice): View
    {
        abort_unless(auth()->user()?->hasPmPermission('invoices.manage'), 403);
        $invoice->loadMissing(['tenant', 'unit.property', 'items']);

        return property_view('property.agent.revenue.invoice_print', array_merge(
            $this->invoicePrintViewData($invoice),
            ['previewMode' => true],
        ));
    }

    /**
     * B4: send invoice to tenant via email and/or SMS. Email gets the PDF
     * attached. SMS gets a short summary + the public share link.
     */
    public function sendToTenant(Request $request, PmInvoice $invoice, InvoiceTenantDeliveryService $delivery): RedirectResponse
    {
        $data = $request->validate([
            'channel' => ['required', 'in:email,sms,both'],
            'override_email' => ['nullable', 'email'],
            'override_phone' => ['nullable', 'string', 'max:32'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        $result = $delivery->deliver($invoice, $request->user(), [
            'channel' => $data['channel'],
            'override_email' => $data['override_email'] ?? null,
            'override_phone' => $data['override_phone'] ?? null,
            'message' => $data['message'] ?? null,
        ]);

        if (! $result->succeeded() && $result->errors !== []) {
            return back()->withErrors(['channel' => implode(' ', $result->errors)]);
        }

        return back()->with('success', $result->summaryMessage((string) $invoice->invoice_no));
    }

    /**
     * Issue a credit note that offsets a (paid or partially-paid) invoice.
     * Creates a linked invoice row with kind=credit_note and posts a credit_memo_issued journal.
     */
    public function createCreditNote(Request $request, PmInvoice $invoice): RedirectResponse
    {
        if ($request->has('allocations')) {
            $data = $request->validate([
                'allocations' => ['required', 'array', 'min:1', 'max:40'],
                'allocations.*.invoice_id' => ['required', 'integer', 'exists:pm_invoices,id'],
                'allocations.*.amount' => ['nullable', 'numeric', 'min:0.01'],
                'reason' => ['required', 'string', 'min:3', 'max:500'],
            ]);
            $allocations = collect($data['allocations'])
                ->filter(fn ($row) => is_numeric($row['amount'] ?? null) && (float) $row['amount'] > 0)->values();
            if ($allocations->isEmpty()) {
                return back()->withErrors(['allocations' => 'Enter an amount for at least one invoice.'])->withInput();
            }
            $invoiceIds = $allocations->pluck('invoice_id')->map(fn ($id) => (int) $id);
            if ($invoiceIds->unique()->count() !== $invoiceIds->count()) {
                return back()->withErrors(['allocations' => 'Each invoice can only appear once.'])->withInput();
            }
            $originals = PmInvoice::query()->where('pm_tenant_id', $invoice->pm_tenant_id)
                ->whereIn('id', $invoiceIds)->get()->keyBy('id');
            if ($originals->count() !== $invoiceIds->count()) {
                return back()->withErrors(['allocations' => 'Credit notes can only be split across this tenant’s invoices.'])->withInput();
            }
            foreach ($allocations as $allocation) {
                $original = $originals->get((int) $allocation['invoice_id']);
                if (! $original || $original->isCreditNote() || $original->status !== PmInvoice::STATUS_PAID) {
                    return back()->withErrors(['allocations' => 'Each selected invoice must be paid and cannot itself be a credit note.'])->withInput();
                }
                $issued = abs((float) PmInvoice::query()->where('original_invoice_id', $original->id)
                    ->where('invoice_kind', PmInvoice::KIND_CREDIT_NOTE)->sum('amount'));
                $remaining = max(0, (float) $original->amount - $issued);
                if ((float) $allocation['amount'] > $remaining + 0.0001) {
                    return back()->withErrors(['allocations' => 'Credit allocation exceeds the remaining creditable amount on invoice '.$original->invoice_no.'.'])->withInput();
                }
            }

            $reason = trim((string) $data['reason']);
            $creditNotes = DB::transaction(function () use ($allocations, $originals, $reason, $request) {
                $created = collect();
                foreach ($allocations as $allocation) {
                    $original = $originals->get((int) $allocation['invoice_id']);
                    $amount = -1 * abs((float) $allocation['amount']);
                    $creditNote = PmInvoice::query()->create([
                        'pm_lease_id' => $original->pm_lease_id,
                        'property_unit_id' => $original->property_unit_id,
                        'pm_tenant_id' => $original->pm_tenant_id,
                        'agent_user_id' => $original->agent_user_id,
                        'created_by_user_id' => $request->user()?->id,
                        'invoice_no' => PmInvoice::nextInvoiceNumber(),
                        'issue_date' => now()->toDateString(),
                        'due_date' => now()->toDateString(),
                        'amount' => $amount,
                        'subtotal_amount' => $amount,
                        'total_amount' => $amount,
                        'amount_paid' => 0,
                        'status' => PmInvoice::STATUS_SENT,
                        'sent_at' => now(),
                        'sent_by_user_id' => $request->user()?->id,
                        'invoice_type' => $original->invoice_type,
                        'invoice_kind' => PmInvoice::KIND_CREDIT_NOTE,
                        'original_invoice_id' => $original->id,
                        'description' => 'Credit note for '.$original->invoice_no.($reason !== '' ? ' — '.$reason : ''),
                    ]);
                    PmInvoiceEvent::record((int) $original->id, PmInvoiceEvent::EVENT_CREDIT_NOTE_ISSUED, $request->user()?->id,
                        'Credit note '.$creditNote->invoice_no.' issued for KES '.number_format(abs($amount), 2),
                        ['credit_note_id' => (int) $creditNote->id, 'reason' => $reason ?: null]);
                    PmInvoiceEvent::record((int) $creditNote->id, PmInvoiceEvent::EVENT_ISSUED, $request->user()?->id,
                        'Credit note issued against '.$original->invoice_no);
                    $created->push($creditNote);
                }
                return $created;
            });

            foreach ($creditNotes as $creditNote) {
                app(PropertyReversalFinalizeService::class)->issueCreditMemo($creditNote, $request->user());
            }
            $first = $creditNotes->first();
            return redirect()->route('property.revenue.invoices.show', $first)
                ->with('success', $creditNotes->count().' credit note(s) issued across tenant invoices.');
        }

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        if ($invoice->isCreditNote()) {
            return back()->withErrors(['amount' => 'You cannot issue a credit note against a credit note.']);
        }
        $invoice->syncAmountPaidFromAllocations();
        $alreadyCredited = abs((float) PmInvoice::query()
            ->where('original_invoice_id', (int) $invoice->id)
            ->where('invoice_kind', PmInvoice::KIND_CREDIT_NOTE)->sum('amount'));
        $maxRefundable = max(0.0, round((float) $invoice->amount - $alreadyCredited, 2));
        if (in_array((string) $invoice->status, [PmInvoice::STATUS_SENT, PmInvoice::STATUS_PARTIAL, PmInvoice::STATUS_WRITTEN_OFF], true)) {
            $maxRefundable = min($maxRefundable, $invoice->balanceFloat());
        }
        if ((float) $data['amount'] > $maxRefundable + 0.0001) {
            return back()->withErrors(['amount' => 'Credit note amount cannot exceed the invoice amount.']);
        }

        $creditNote = DB::transaction(function () use ($invoice, $data, $request) {
            $invoiceNo = PmInvoice::nextInvoiceNumber();
            $amount = -1 * abs((float) $data['amount']); // negative for clarity in reports

            $cn = PmInvoice::query()->create([
                'pm_lease_id' => $invoice->pm_lease_id,
                'property_unit_id' => $invoice->property_unit_id,
                'pm_tenant_id' => $invoice->pm_tenant_id,
                'agent_user_id' => $invoice->agent_user_id,
                'created_by_user_id' => $request->user()?->id,
                'invoice_no' => $invoiceNo,
                'issue_date' => now()->toDateString(),
                'due_date' => now()->toDateString(),
                'amount' => $amount,
                'subtotal_amount' => $amount,
                'total_amount' => $amount,
                'amount_paid' => 0,
                'status' => PmInvoice::STATUS_SENT,
                'sent_at' => now(),
                'sent_by_user_id' => $request->user()?->id,
                'invoice_type' => $invoice->invoice_type,
                'invoice_kind' => PmInvoice::KIND_CREDIT_NOTE,
                'original_invoice_id' => $invoice->id,
                'description' => 'Credit note for '.$invoice->invoice_no.' — '.trim((string) $data['reason']),
            ]);

            if (in_array((string) $invoice->status, [PmInvoice::STATUS_SENT, PmInvoice::STATUS_PARTIAL, PmInvoice::STATUS_WRITTEN_OFF], true)) {
                $invoice->forceFill([
                    'credited_amount' => round((float) ($invoice->credited_amount ?? 0) + abs($amount), 2),
                ])->save();
                $invoice->syncAmountPaidFromAllocations();
            }

            PmInvoiceEvent::record(
                (int) $invoice->id,
                PmInvoiceEvent::EVENT_CREDIT_NOTE_ISSUED,
                $request->user()?->id,
                'Credit note '.$cn->invoice_no.' issued for KES '.number_format(abs($amount), 2),
                ['credit_note_id' => (int) $cn->id, 'reason' => trim((string) $data['reason'])]
            );
            PmInvoiceEvent::record(
                (int) $cn->id,
                PmInvoiceEvent::EVENT_ISSUED,
                $request->user()?->id,
                'Credit note issued against '.$invoice->invoice_no
            );

            return $cn;
        });

        app(PropertyReversalFinalizeService::class)->issueCreditMemo($creditNote, $request->user());

        return redirect()
            ->route('property.revenue.invoices.show', $creditNote)
            ->with('success', 'Credit note '.$creditNote->invoice_no.' issued.');
    }

    public function writeOffBadDebt(Request $request, PmInvoice $invoice, BadDebtWriteOffService $writeOffs): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        try {
            $amount = $writeOffs->writeOff($invoice, (float) $data['amount'], trim((string) $data['reason']), $request->user());
        } catch (\RuntimeException $exception) {
            return back()->withErrors(['write_off' => $exception->getMessage()])->withInput();
        }

        return redirect()->route('property.revenue.invoices.show', $invoice)
            ->with('success', 'KES '.number_format($amount, 2).' written off as bad debt. The original invoice and audit history remain available.');
    }

    /**
     * Public, no-auth invoice view (used by tenants when they receive the
     * SMS / email link). Token-based; bypasses agent scope.
     */
    public function publicShow(string $token): View
    {
        $invoice = $this->resolvePublic($token);
        $invoice->loadMissing(['tenant', 'unit.property', 'items']);
        return property_view('property.public.invoice_show', [
            'invoice' => $invoice,
            'branding' => app(InvoicePdfService::class)->branding(
                $invoice->unit?->property?->agent_user_id
                    ? (int) $invoice->unit->property->agent_user_id
                    : null
            ),
        ]);
    }

    public function publicGroup(string $token): View
    {
        $group = PmInvoiceGroup::withoutGlobalScopes()
            ->where('share_token', $token)
            ->firstOrFail();
        $group->load('tenant');
        $group->setRelation('invoices', PmInvoice::withoutGlobalScopes()
            ->where('pm_invoice_group_id', $group->id)
            ->with(['unit.property'])
            ->get());
        foreach ($group->invoices as $invoice) {
            $invoice->syncAmountPaidFromAllocations(false);
        }

        return view('property.public.invoice_group_show', [
            'group' => $group,
            'totals' => [
                'billed' => round((float) $group->invoices->sum(fn (PmInvoice $invoice) => (float) $invoice->amount), 2),
                'paid' => round((float) $group->invoices->sum(fn (PmInvoice $invoice) => (float) $invoice->amount_paid), 2),
                'due' => round((float) $group->invoices->sum(fn (PmInvoice $invoice) => $invoice->balanceFloat()), 2),
            ],
            'branding' => app(InvoicePdfService::class)->branding(
                $group->agent_user_id ? (int) $group->agent_user_id : null
            ),
        ]);
    }

    public function publicPdf(string $token): StreamedResponse|Response
    {
        $invoice = $this->resolvePublic($token);
        return $this->renderInvoicePdf($invoice, 'inline');
    }

    /**
     * Render the configured invoice view to a streamed PDF (Dompdf).
     */
    private function renderInvoicePdf(PmInvoice $invoice, string $disposition = 'attachment'): StreamedResponse|Response
    {
        $invoice->loadMissing(['tenant', 'unit.property', 'items']);
        $pdfService = app(InvoicePdfService::class);
        $html = view('property.agent.revenue.invoice_print', $pdfService->printViewData($invoice))->render();

        try {
            $options = new Options();
            $options->set('isRemoteEnabled', true);
            $options->set('defaultFont', 'DejaVu Sans');

            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();
            $binary = $dompdf->output();
        } catch (\Throwable $e) {
            report($e);
            // Fall back to HTML so the agent at least gets something.
            return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        }

        $filename = 'invoice-'.$invoice->invoice_no.'.pdf';
        return response()->streamDownload(function () use ($binary) {
            echo $binary;
        }, $filename, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
        ]);
    }

    private function buildPdfBinary(PmInvoice $invoice): string
    {
        return app(InvoicePdfService::class)->buildBinary($invoice);
    }

    /**
     * @return array{invoice: PmInvoice, branding: array<string, mixed>, payments: array<string, string>}
     */
    private function invoicePrintViewData(PmInvoice $invoice): array
    {
        return app(InvoicePdfService::class)->printViewData($invoice);
    }

    private function resolvePublic(string $token): PmInvoice
    {
        $invoice = PmInvoice::query()
            ->withoutGlobalScope('agent_workspace')
            ->where('share_token', $token)
            ->first();

        if (! $invoice) {
            abort(404);
        }
        return $invoice;
    }

    /**
     * Move parked tenant credit onto open invoices before the list is shown,
     * so a partly paid charge is not listed as unpaid for the full amount.
     *
     * @param  iterable<int, PmInvoice>  $invoices
     */
    private function applyStoredCreditToListedInvoices(iterable $invoices): void
    {
        $credits = app(TenantCreditService::class);
        if (! $credits->isEnabled()) {
            return;
        }

        $tenantIds = collect($invoices)
            ->pluck('pm_tenant_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->filter(fn (int $id) => $id > 0)
            ->values();
        if ($tenantIds->isEmpty()) {
            return;
        }

        $withCredit = PmTenantCreditBalance::query()
            ->whereIn('pm_tenant_id', $tenantIds)
            ->where('balance', '>', 0)
            ->pluck('pm_tenant_id');
        if ($withCredit->isEmpty()) {
            return;
        }

        foreach ($withCredit as $tenantId) {
            $credits->reconcileBalanceToStatement((int) $tenantId);
        }

        foreach ($invoices as $invoice) {
            if ($withCredit->contains((int) $invoice->pm_tenant_id)) {
                $invoice->refresh();
            }
        }
    }

    private function invoicePaidUnpaidLabel(PmInvoice $invoice, float $paid, float $unpaid): string
    {
        return match (true) {
            (string) $invoice->status === PmInvoice::STATUS_CANCELLED => 'Cancelled',
            (string) $invoice->status === PmInvoice::STATUS_DRAFT => 'Draft',
            $unpaid <= 0.009 => 'Paid',
            $paid > 0.009 => 'Partially paid',
            default => 'Unpaid',
        };
    }

    private static function statusBadgeClasses(string $status): string
    {
        return match ($status) {
            PmInvoice::STATUS_PAID => 'bg-emerald-100 text-emerald-700',
            PmInvoice::STATUS_PARTIAL => 'bg-amber-100 text-amber-700',
            PmInvoice::STATUS_OVERDUE => 'bg-red-100 text-red-700',
            PmInvoice::STATUS_CANCELLED => 'bg-slate-200 text-slate-600',
            PmInvoice::STATUS_DRAFT => 'bg-slate-100 text-slate-700',
            default => 'bg-blue-100 text-blue-700',
        };
    }

    /**
     * @return array{0: int, 1: string, 2: Carbon, 3: Carbon, 4: string}
     */
    private function resolveInvoiceBillingRange(Request $request): array
    {
        $allowed = [0, 1, 2, 3, 6, 12];
        $hasExplicitDateFilter = collect(['from', 'to', 'due_from', 'due_to', 'period'])
            ->contains(fn (string $key): bool => trim((string) $request->query($key, '')) !== '');
        // An omitted range means the current billing month. `range_months=0`
        // remains the explicit way to browse all historical invoices.
        $rangeMonths = (int) $request->query('range_months', $hasExplicitDateFilter ? 0 : 1);
        if (! in_array($rangeMonths, $allowed, true)) {
            $rangeMonths = 0;
        }

        $rangeEndYm = trim((string) $request->query('range_end', now()->format('Y-m')));
        if (preg_match('/^\d{4}\-\d{2}$/', $rangeEndYm) !== 1) {
            $rangeEndYm = now()->format('Y-m');
        }

        $rangeTo = Carbon::createFromFormat('Y-m', $rangeEndYm)->endOfMonth()->startOfDay();
        $rangeFrom = $rangeTo->copy()->subMonths(max(0, $rangeMonths - 1))->startOfMonth()->startOfDay();

        $billingRangeLabel = match ($rangeMonths) {
            0 => 'All dates',
            1 => $rangeFrom->format('M Y'),
            default => $rangeFrom->format('M Y').' – '.$rangeTo->format('M Y').' ('.$rangeMonths.' mo)',
        };

        return [$rangeMonths, $rangeEndYm, $rangeFrom, $rangeTo, $billingRangeLabel];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyInvoiceListFilters(\Illuminate\Database\Eloquent\Builder $query, array $filters): \Illuminate\Database\Eloquent\Builder
    {
        if (($filters['q'] ?? '') !== '') {
            $q = (string) $filters['q'];
            $query->where(function ($inner) use ($q) {
                $inner->where('invoice_no', 'like', '%'.$q.'%')
                    ->orWhere('description', 'like', '%'.$q.'%')
                    ->orWhere('notes', 'like', '%'.$q.'%')
                    ->orWhereHas('tenant', fn ($tq) => $tq
                        ->where('name', 'like', '%'.$q.'%')
                        ->orWhere('phone', 'like', '%'.$q.'%'))
                    ->orWhereHas('unit', fn ($uq) => $uq
                        ->where('label', 'like', '%'.$q.'%')
                        ->orWhereHas('property', fn ($pq) => $pq->where('name', 'like', '%'.$q.'%')));
            });
        }
        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if ($status === PmInvoice::STATUS_OVERDUE) {
            $query->pastDueOpen();
        } elseif ($status !== '' && in_array($status, [
            PmInvoice::STATUS_DRAFT,
            PmInvoice::STATUS_SENT,
            PmInvoice::STATUS_PARTIAL,
            PmInvoice::STATUS_PAID,
            PmInvoice::STATUS_CANCELLED,
        ], true)) {
            $query->where('status', $status);
        }
        $type = strtolower(trim((string) ($filters['type'] ?? '')));
        if (in_array($type, PmInvoice::allowedTypes(), true)) {
            $query->where('invoice_type', $type);
        }
        if ((int) ($filters['tenant_id'] ?? 0) > 0) {
            $query->where('pm_tenant_id', (int) $filters['tenant_id']);
        }
        if ((int) ($filters['property_id'] ?? 0) > 0) {
            $query->whereHas('unit', fn ($uq) => $uq->where('property_id', (int) $filters['property_id']));
        }
        if ((int) ($filters['unit_id'] ?? 0) > 0) {
            $query->where('property_unit_id', (int) $filters['unit_id']);
        }
        $period = trim((string) ($filters['period'] ?? ''));
        if ($period !== '' && preg_match('/^\d{4}\-\d{2}$/', $period) === 1) {
            $query->where('billing_period', $period);
        }

        $from = (string) ($filters['from'] ?? '');
        $to = (string) ($filters['to'] ?? '');
        $searchQ = trim((string) ($filters['q'] ?? ''));
        $tenantId = (int) ($filters['tenant_id'] ?? 0);
        $unitId = (int) ($filters['unit_id'] ?? 0);
        $propertyId = (int) ($filters['property_id'] ?? 0);
        $scopedToEntity = $tenantId > 0 || $unitId > 0 || $propertyId > 0 || $searchQ !== '';

        // Carry-forward invoices are issued on historical dates — hide them only during month browsing.
        if (($from !== '' || $to !== '') && ! $scopedToEntity) {
            // issue_date is a DATE column; direct comparisons preserve index use.
            if ($from !== '') {
                $query->where('issue_date', '>=', $from);
            }
            if ($to !== '') {
                $query->where('issue_date', '<=', $to);
            }
        }
        if (($filters['due_from'] ?? '') !== '') {
            $query->where('due_date', '>=', (string) $filters['due_from']);
        }
        if (($filters['due_to'] ?? '') !== '') {
            $query->where('due_date', '<=', (string) $filters['due_to']);
        }

        return $query;
    }

    private function aggregateInvoiceSummary(\Illuminate\Database\Eloquent\Builder $query): object
    {
        $paid = PmInvoice::STATUS_PAID;
        $draft = PmInvoice::STATUS_DRAFT;
        $cancelled = PmInvoice::STATUS_CANCELLED;
        $balanceSnapshot = app(FinanceBalanceSnapshotService::class);

        $summary = (clone $query)
            ->selectRaw(
                'COUNT(*) as invoice_count,
                COUNT(DISTINCT pm_tenant_id) as tenant_count,
                COALESCE(SUM(amount), 0) as total_billed,
                COALESCE(SUM(amount_paid), 0) as total_collected,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as paid_count,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as draft_count',
                [$paid, $draft]
            )
            ->first() ?? (object) [];

        $billableQuery = $balanceSnapshot->billableArQuery(clone $query);
        $summary->total_outstanding = $balanceSnapshot->outstandingSum($billableQuery);
        $summary->open_count = (int) $balanceSnapshot->withPositiveBalance(clone $billableQuery)->count();

        return $summary;
    }
}
