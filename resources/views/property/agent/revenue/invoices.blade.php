            @php
                $showInvoiceFormByDefault = $errors->any();
                $invoiceErrorKeys = collect($errors->keys());
                $invoiceHasChargeErrors = $errors->hasAny(['issue_date', 'due_date', 'items', 'amount']) || $invoiceErrorKeys->contains(fn ($key) => \Illuminate\Support\Str::startsWith((string) $key, 'items.'));
                $invoiceInitialTab = $invoiceHasChargeErrors ? 'charges' : ($errors->hasAny(['status', 'delivery_channel', 'billing_period', 'description', 'notes']) ? 'issue' : 'recipients');
            @endphp
<x-property.workspace
    title="Invoices & billing"
    subtitle="Rent and charges — draft or sent; allocations update status when payments post."
    back-route="property.revenue.index"
    :legacy-toolbar="false"
    :show-search="false"
    :stats="[]"
    :columns="$columns"
    :table-rows="$tableRows"
    :table-row-tones="$tableRowTones ?? []"
    row-alert-legend="invoices"
    empty-title="No invoices"
    empty-hint="Create an invoice for a unit and tenant; record payments from the Payments screen."
>
    <x-slot name="pageModalsAttributes" x-data="{!! \Illuminate\Support\Js::from(['showInvoiceForm' => $showInvoiceFormByDefault]) !!}" ></x-slot>

    <x-slot name="above">
        @if (count($stats ?? []) > 0)
            <details class="group rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-gray-800/80">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-3 py-2.5 text-sm font-semibold text-slate-800 marker:content-none dark:text-slate-100 [&::-webkit-details-marker]:hidden">
                    <span>Summary cards</span>
                    <i class="fa-solid fa-chevron-down text-xs text-slate-400 transition-transform group-open:rotate-180" aria-hidden="true"></i>
                </summary>
                <div class="border-t border-slate-100 px-3 py-3 dark:border-slate-700">
                    <x-property.compact-stat-strip :stats="$stats" />
                </div>
            </details>
        @endif
    </x-slot>

    <x-slot name="actions">
        <button
            type="button"
            class="inline-flex items-center justify-center gap-2 rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700"
            data-property-modal-open="showInvoiceForm" @click="showInvoiceForm = true"
        >
            <i class="fa-solid fa-file-invoice" aria-hidden="true"></i>
            <span>Create invoice</span>
        </button>
    </x-slot>

    <x-slot name="modals">
        <x-property.modal
            show="showInvoiceForm"
            close="showInvoiceForm = false"
            name="invoice-create"
            title="Create invoice"
            max-width="full"
        >
        <form method="post" action="{{ route('property.invoices.store') }}" x-data="{ invoiceTab: @js($invoiceInitialTab), selectInvoiceTab(event) { const panel = event.target.closest('[data-invoice-tab-panel]'); if (panel) this.invoiceTab = panel.dataset.invoiceTabPanel; } }" @invalid.capture="selectInvoiceTab($event)" class="space-y-3" data-lease-info-url="{{ route('property.invoices.lease_info', ['lease' => 'LEASE_ID'], false) }}" data-initial-tenant-id="{{ old('pm_tenant_id') }}">
            @csrf
            @if($errors->any())
                <div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-200">
                    @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
                </div>
            @endif
            <div class="flex gap-2 overflow-x-auto border-b border-slate-200 dark:border-slate-700" role="tablist" aria-label="Invoice details">
                <button type="button" role="tab" @click="invoiceTab = 'recipients'" :aria-selected="invoiceTab === 'recipients'" :class="invoiceTab === 'recipients' ? 'border-blue-600 text-blue-700 dark:text-blue-300' : 'border-transparent text-slate-600 dark:text-slate-300'" class="shrink-0 border-b-2 px-3 py-2 text-sm font-semibold">Recipients</button>
                <button type="button" role="tab" @click="invoiceTab = 'charges'" :aria-selected="invoiceTab === 'charges'" :class="invoiceTab === 'charges' ? 'border-blue-600 text-blue-700 dark:text-blue-300' : 'border-transparent text-slate-600 dark:text-slate-300'" class="shrink-0 border-b-2 px-3 py-2 text-sm font-semibold">Charges</button>
                <button type="button" role="tab" @click="invoiceTab = 'issue'" :aria-selected="invoiceTab === 'issue'" :class="invoiceTab === 'issue' ? 'border-blue-600 text-blue-700 dark:text-blue-300' : 'border-transparent text-slate-600 dark:text-slate-300'" class="shrink-0 border-b-2 px-3 py-2 text-sm font-semibold">Issue &amp; notes</button>
            </div>
            <section data-invoice-tab-panel="recipients" x-show="invoiceTab === 'recipients'" x-cloak class="space-y-3">
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-gray-900">
                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-200" for="invoice-creation-mode">Create invoices for</label>
                <select id="invoice-creation-mode" name="creation_mode" data-invoice-creation-mode class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-800">
                    <option value="single" @selected(old('creation_mode', 'single') !== 'bulk')>One tenant</option>
                    <option value="bulk" @selected(old('creation_mode') === 'bulk')>Selected tenants — same charge for each</option>
                </select>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Bulk mode creates a separate invoice for each selected tenant, using the same charge lines and dates.</p>
            </div>
            <div data-bulk-invoice-targets class="hidden rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 dark:border-emerald-900 dark:bg-emerald-950/20">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div><h4 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Select active tenant accounts</h4><p class="text-xs text-slate-600 dark:text-slate-300">Choose one unit per tenant. Each selected tenant gets their own invoice.</p></div>
                    <input type="search" data-bulk-target-search placeholder="Filter tenants or units…" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900" />
                </div>
                <div class="mt-3 max-h-56 space-y-1 overflow-y-auto rounded-lg border border-emerald-100 bg-white p-2 dark:border-slate-700 dark:bg-gray-900" data-bulk-target-list>
                    @forelse(($bulkInvoiceTargets ?? collect()) as $lease)
                        @foreach($lease->units as $targetUnit)
                            @php
                                $targetValue = $lease->id.':'.$targetUnit->id;
                            @endphp
                            <label data-bulk-target-row data-search="{{ mb_strtolower(($lease->pmTenant?->name ?? 'Unknown tenant').' '.($lease->pmTenant?->phone ?? '').' '.($lease->pmTenant?->email ?? '').' '.($targetUnit->property?->name ?? '').' '.$targetUnit->label) }}" class="flex cursor-pointer items-start gap-2 rounded-md px-2 py-2 text-sm hover:bg-slate-50 dark:hover:bg-gray-800">
                                <input type="checkbox" name="targets[]" value="{{ $targetValue }}" @checked(in_array($targetValue, (array) old('targets', []), true)) class="mt-0.5 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600" />
                                <span><strong>{{ $lease->pmTenant?->name ?? 'Unknown tenant' }}</strong><span class="block text-xs text-slate-500">{{ $targetUnit->property?->name ?? 'Property' }} / {{ $targetUnit->label }}{{ $lease->pmTenant?->phone ? ' · '.$lease->pmTenant->phone : '' }}</span></span>
                            </label>
                        @endforeach
                    @empty
                        <p class="p-2 text-sm text-slate-500">No active tenant leases are available for bulk invoicing.</p>
                    @endforelse
                </div>
                @error('targets')<p class="mt-2 text-xs text-rose-700">{{ $message }}</p>@enderror
                <p class="mt-2 text-xs text-slate-600 dark:text-slate-300"><span data-bulk-target-count>0</span> tenant(s) selected.</p>
            </div>
            @php
                $invoiceDefaultIssueDate = (string) old('issue_date', now()->startOfMonth()->toDateString());
                $invoiceDefaultDueDate = old('due_date');
                if (! $invoiceDefaultDueDate) {
                    try {
                        $invoiceDefaultDueDate = \Illuminate\Support\Carbon::parse($invoiceDefaultIssueDate)->addDays(14)->toDateString();
                    } catch (\Throwable) {
                        $invoiceDefaultDueDate = now()->startOfMonth()->addDays(14)->toDateString();
                    }
                }
            @endphp
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="sm:col-span-2" data-single-target>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Lease (required when billing Rent)</label>
                    @php
                        $leaseSelectOptions = collect($leases)->map(function ($l) {
                            $unitIds = $l->units->pluck('id')->implode(',');
                            $rent = (float) ($l->monthly_rent ?? 0);
                            $leaseTenantId = $l->pmTenant?->id;
                            $leaseTenantName = $l->pmTenant?->name ?? 'Unknown tenant';
                            $unitSummary = $l->units
                                ->map(fn ($u) => trim(($u->property?->name ?? '').' / '.$u->label, ' /'))
                                ->filter()
                                ->implode(', ');
                            $contact = trim((string) ($l->pmTenant?->phone ?? ''));
                            if ($contact === '') {
                                $contact = trim((string) ($l->pmTenant?->email ?? ''));
                            }

                            return [
                                'value' => $l->id,
                                'label' => $unitSummary !== ''
                                    ? "{$leaseTenantName} · {$unitSummary}"
                                    : $leaseTenantName,
                                'search' => mb_strtolower(trim("{$leaseTenantName} {$unitSummary} {$contact}")),
                                'selected' => (string) old('pm_lease_id') === (string) $l->id,
                                'attrs' => [
                                    'data-tenant-id' => (string) ($leaseTenantId ?? ''),
                                    'data-unit-ids' => $unitIds,
                                    'data-rent' => (string) $rent,
                                ],
                            ];
                        })->all();
                    @endphp
                    <x-property.quick-create-select
                        selectId="invoice-lease"
                        name="pm_lease_id"
                        placeholder="—"
                        :searchable="true"
                        searchPlaceholder="Search name, phone, or email…"
                        :search-endpoint="$leaseOptionsUrl ?? null"
                        :options="$leaseSelectOptions"
                        :create="['mode' => 'none']"
                    />
                    @error('pm_lease_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div data-single-target>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Unit</label>
                    <x-property.quick-create-select
                        selectId="invoice-unit"
                        name="property_unit_id"
                        :required="true"
                        :searchable="true"
                        searchPlaceholder="Search property or unit…"
                        :search-endpoint="$unitOptionsUrl ?? null"
                        :options="collect($invoiceFormUnits ?? [])->map(fn($u) => ['value' => $u->id, 'label' => (($u->property?->name ?? 'Unknown property').' / '.$u->label), 'selected' => (string) old('property_unit_id') === (string) $u->id, 'attrs' => ['data-rent' => (string) ($u->rent_amount ?? 0), 'data-unit-label' => $u->label]])->all()"
                        :create="\App\Support\Property\PmUnitQuickCreateFields::config(collect($properties)->map(fn($p) => ['value' => $p->id, 'label' => $p->name])->all())"
                    />
                    @error('property_unit_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div data-single-target>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Tenant</label>
                    <x-property.quick-create-select
                        selectId="invoice-tenant"
                        name="pm_tenant_id"
                        :required="true"
                        :searchable="true"
                        searchPlaceholder="Search name, phone, or email…"
                        :search-endpoint="$tenantOptionsUrl ?? null"
                        :options="\App\Support\Property\PmTenantSelectOptions::fromCollection($tenants, old('pm_tenant_id'))"
                        :create="\App\Support\Property\PmTenantQuickCreateFields::quickCreateConfig()"
                    />
                    @error('pm_tenant_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
            </section>
            <section data-invoice-tab-panel="charges" x-show="invoiceTab === 'charges'" x-cloak class="space-y-3">
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Issue date</label>
                    <input id="invoice-issue-date" type="date" lang="en-GB" name="issue_date" value="{{ $invoiceDefaultIssueDate }}" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    @error('issue_date')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Due date <span class="text-slate-400">(auto-fills +14 days)</span></label>
                    <input id="invoice-due-date" type="date" lang="en-GB" name="due_date" value="{{ $invoiceDefaultDueDate }}" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    @error('due_date')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <script>
                    (function () {
                        const issue = document.getElementById('invoice-issue-date');
                        const due = document.getElementById('invoice-due-date');
                        if (!issue || !due) return;
                        let userTouchedDue = false;
                        due.addEventListener('change', () => { userTouchedDue = true; });
                        issue.addEventListener('change', () => {
                            if (userTouchedDue) return;
                            const d = new Date(issue.value);
                            if (Number.isNaN(d.getTime())) return;
                            d.setDate(d.getDate() + 14);
                            const yyyy = d.getFullYear();
                            const mm = String(d.getMonth() + 1).padStart(2, '0');
                            const dd = String(d.getDate()).padStart(2, '0');
                            due.value = `${yyyy}-${mm}-${dd}`;
                        });
                    })();
                </script>
                <div class="sm:col-span-2 rounded-xl border border-slate-200 p-3 dark:border-slate-700" data-invoice-lines data-reading-url="{{ route('property.invoices.water_reading_options', [], false) }}">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div><h4 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Charge lines</h4><p class="text-xs text-slate-500">Add each rent, utility, or service charge separately.</p></div>
                        <button type="button" data-add-invoice-line class="rounded-lg border border-blue-200 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-50">+ Add charge line</button>
                    </div>
                    @php($invoiceLineRows = old('items', [['type' => old('invoice_type', 'rent'), 'description' => '', 'quantity' => 1, 'unit_price' => old('amount', ''), 'water_reading_id' => '']]))
                    <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-700">
                        <table class="w-full min-w-[880px] text-left text-xs" data-invoice-line-table>
                            <thead class="bg-slate-50 text-slate-600 dark:bg-gray-900 dark:text-slate-300"><tr><th class="px-3 py-2 font-semibold">Charge type</th><th class="px-3 py-2 font-semibold">Description / meter reading</th><th class="px-3 py-2 font-semibold">Quantity</th><th class="px-3 py-2 font-semibold">Rate ({{ $workspaceCurrency }})</th><th class="px-3 py-2 text-right font-semibold">Line total</th><th class="px-3 py-2"></th></tr></thead>
                            <tbody data-invoice-line-list class="divide-y divide-slate-200 dark:divide-slate-700">
                                @foreach ($invoiceLineRows as $lineIndex => $line)
                                    <tr class="align-top" data-invoice-line>
                                        <td class="px-2 py-2"><select name="items[{{ $lineIndex }}][type]" data-line-type data-invoice-type-select required class="w-40 rounded-lg border border-slate-200 bg-white px-2 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">@foreach (\App\Models\PmInvoice::createTypeOptions() as $typeValue => $typeLabel)<option value="{{ $typeValue }}" @selected(($line['type'] ?? 'rent') === $typeValue)>{{ $typeLabel }}</option>@endforeach</select><button type="button" data-invoice-type-add data-endpoint="{{ route('property.invoices.types.store') }}" class="mt-1 block text-[11px] font-semibold text-blue-700">+ New type</button></td>
                                        <td class="px-2 py-2"><input name="items[{{ $lineIndex }}][description]" value="{{ $line['description'] ?? '' }}" maxlength="255" placeholder="e.g. Monthly rent" class="w-full min-w-48 rounded-lg border border-slate-200 bg-white px-2 py-2 text-sm dark:border-slate-600 dark:bg-gray-900"><label class="mt-2 hidden text-[11px] text-slate-600" data-reading-field>Attach water reading<select name="items[{{ $lineIndex }}][water_reading_id]" data-reading-select data-selected-reading="{{ $line['water_reading_id'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-gray-900"><option value="">Manual amount (no meter reading)</option></select><span class="mt-1 block text-[11px] text-slate-500" data-reading-detail></span></label></td>
                                        <td class="px-2 py-2"><input name="items[{{ $lineIndex }}][quantity]" data-line-quantity value="{{ $line['quantity'] ?? 1 }}" type="number" min="0.001" step="0.001" required class="w-24 rounded-lg border border-slate-200 bg-white px-2 py-2 text-sm dark:border-slate-600 dark:bg-gray-900"></td>
                                        <td class="px-2 py-2"><input name="items[{{ $lineIndex }}][unit_price]" data-line-price value="{{ $line['unit_price'] ?? '' }}" type="number" min="0.01" step="0.01" required class="w-32 rounded-lg border border-slate-200 bg-white px-2 py-2 text-sm dark:border-slate-600 dark:bg-gray-900"></td>
                                        <td class="px-3 py-2 text-right font-semibold tabular-nums">{{ $workspaceCurrency }} <span data-line-total>0.00</span></td>
                                        <td class="px-2 py-2 text-right"><button type="button" data-remove-invoice-line class="rounded-lg px-2 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50" aria-label="Remove charge line">Remove</button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-3 flex flex-wrap justify-end gap-5 border-t border-slate-200 pt-3 text-sm dark:border-slate-700"><span>Subtotal: <strong>{{ $workspaceCurrency }} <span data-invoice-subtotal>0.00</span></strong></span><span>Invoice total: <strong>{{ $workspaceCurrency }} <span data-invoice-total>0.00</span></strong></span></div>
                    <p class="mt-1 text-right text-[11px] text-slate-500">Totals are recalculated and validated when you save.</p>
                    @error('items')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    @error('amount')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            </div>
            </section>
            <section data-invoice-tab-panel="issue" x-show="invoiceTab === 'issue'" x-cloak class="space-y-3">
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">When to issue</label>
                    <select name="status" data-invoice-status required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                        <option value="draft" @selected(old('status', 'draft') === 'draft')>Draft — save only (not on ledger)</option>
                        <option value="sent" @selected(old('status') === 'sent')>Issue now — open bill (posts to ledger)</option>
                    </select>
                    <p class="mt-1 text-[11px] leading-snug text-slate-500">A draft is not sent. When issued, you can send it now or use the automatic delivery workflow.</p>
                    @error('status')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Send to tenant after issuing</label>
                    <select name="delivery_channel" data-invoice-delivery class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                        <option value="none" @selected(old('delivery_channel', 'none') === 'none')>Do not send now</option>
                        <option value="sms" @selected(old('delivery_channel') === 'sms')>SMS</option>
                        <option value="email" @selected(old('delivery_channel') === 'email')>Email</option>
                        <option value="both" @selected(old('delivery_channel') === 'both')>SMS and email</option>
                    </select>
                    <p class="mt-1 text-[11px] leading-snug text-slate-500">Messages are sent only when the invoice is issued. WhatsApp delivery is not available for invoices yet.</p>
                    @error('delivery_channel')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Billing period (YYYY-MM, optional)</label>
                    <input type="month" name="billing_period" value="{{ old('billing_period') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Description</label>
                <input id="invoice-description" type="text" name="description" value="{{ old('description') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                @error('description')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Notes (internal, optional)</label>
                <textarea name="notes" rows="2" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">{{ old('notes') }}</textarea>
                @error('notes')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            @include('property.agent.settings.system_setup.partials.record_custom_fields', ['module' => 'invoice'])
            </section>
            <script>
                (() => {
                    const form = document.querySelector('[data-lease-info-url]');
                    const mode = form?.querySelector('[data-invoice-creation-mode]');
                    const bulkPanel = form?.querySelector('[data-bulk-invoice-targets]');
                    const selectedCount = form?.querySelector('[data-bulk-target-count]');
                    const submitButton = form?.querySelector('[data-invoice-submit]');
                    const syncMode = () => {
                        const bulk = mode?.value === 'bulk';
                        if (bulkPanel) bulkPanel.classList.toggle('hidden', !bulk);
                        form?.querySelectorAll('[data-single-target]').forEach((section) => {
                            section.classList.toggle('hidden', bulk);
                            section.querySelectorAll('input,select,textarea').forEach((control) => { control.disabled = bulk; });
                        });
                        if (bulk) {
                            form?.querySelectorAll('[data-line-type]').forEach((select) => {
                                if (select.value === 'rent' && select.querySelector('option[value="service"]')) {
                                    select.value = 'service';
                                    select.dispatchEvent(new Event('change', { bubbles: true }));
                                }
                            });
                        }
                        if (submitButton) submitButton.textContent = bulk ? 'Create invoices for selected tenants' : 'Create invoice';
                    };
                    const syncBulkCount = () => {
                        if (selectedCount) selectedCount.textContent = String(form?.querySelectorAll('[data-bulk-invoice-targets] input[name="targets[]"]:checked').length ?? 0);
                    };
                    mode?.addEventListener('change', syncMode);
                    form?.querySelectorAll('[data-bulk-invoice-targets] input[name="targets[]"]').forEach((checkbox) => checkbox.addEventListener('change', syncBulkCount));
                    const search = form?.querySelector('[data-bulk-target-search]');
                    search?.addEventListener('input', () => {
                        const term = search.value.trim().toLocaleLowerCase();
                        form.querySelectorAll('[data-bulk-target-row]').forEach((row) => { row.hidden = term !== '' && !row.dataset.search.includes(term); });
                    });
                    syncMode();
                    syncBulkCount();
                })();
            </script>
            <script>
                (() => {
                    const form = document.querySelector('[data-lease-info-url]');
                    const status = form?.querySelector('[data-invoice-status]');
                    const delivery = form?.querySelector('[data-invoice-delivery]');
                    if (!status || !delivery) return;
                    const syncDeliveryAvailability = () => {
                        const draft = status.value === 'draft';
                        delivery.disabled = draft;
                        if (draft) delivery.value = 'none';
                    };
                    status.addEventListener('change', syncDeliveryAvailability);
                    syncDeliveryAvailability();
                })();

                (() => {
                    const initializeInvoiceLines = () => {
                        const root = document.querySelector('[data-invoice-lines]');
                        if (!root || root.dataset.initialized === '1') return;
                        root.dataset.initialized = '1';
                        const list = root.querySelector('[data-invoice-line-list]');
                        const unitSelect = document.getElementById('invoice-unit');
                        const leaseSelect = document.getElementById('invoice-lease');
                        let nextIndex = list.querySelectorAll('[data-invoice-line]').length;
                        const typeOptions = @json(\App\Models\PmInvoice::createTypeOptions());
                        const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char]));
                        const updateTotal = () => {
                            let total = 0;
                            list.querySelectorAll('[data-invoice-line]').forEach((line) => {
                                const qty = Math.max(0, Number(line.querySelector('[data-line-quantity]').value) || 0);
                                const rate = Math.max(0, Number(line.querySelector('[data-line-price]').value) || 0);
                                const lineTotal = Math.round(qty * rate * 100) / 100;
                                line.querySelector('[data-line-total]').textContent = lineTotal.toLocaleString(@js($operatingRegion['locale']), { minimumFractionDigits: {{ $operatingRegion['fraction_digits'] }}, maximumFractionDigits: {{ $operatingRegion['fraction_digits'] }} });
                                total += lineTotal;
                            });
                            root.querySelector('[data-invoice-subtotal]').textContent = total.toLocaleString(@js($operatingRegion['locale']), { minimumFractionDigits: {{ $operatingRegion['fraction_digits'] }}, maximumFractionDigits: {{ $operatingRegion['fraction_digits'] }} });
                            root.querySelector('[data-invoice-total]').textContent = total.toLocaleString(@js($operatingRegion['locale']), { minimumFractionDigits: {{ $operatingRegion['fraction_digits'] }}, maximumFractionDigits: {{ $operatingRegion['fraction_digits'] }} });
                        };
                        const fillRentDefault = (rent, divisor = 1) => {
                            const firstRentLine = [...list.querySelectorAll('[data-invoice-line]')].find((line) => line.querySelector('[data-line-type]').value === 'rent');
                            const price = firstRentLine?.querySelector('[data-line-price]');
                            if (price && (!price.value || Number(price.value) <= 0) && Number(rent) > 0) {
                                price.value = (Number(rent) / Math.max(1, Number(divisor) || 1)).toFixed(2);
                                updateTotal();
                            }
                        };
                        const loadReadings = async (line) => {
                            const select = line.querySelector('[data-reading-select]');
                            const readingField = line.querySelector('[data-reading-field]');
                            const isWater = line.querySelector('[data-line-type]').value === 'water';
                            readingField.classList.toggle('hidden', !isWater);
                            select.replaceChildren(new Option('Manual amount (no meter reading)', ''));
                            line.querySelector('[data-reading-detail]').textContent = '';
                            if (!isWater || !unitSelect?.value) return;
                            try {
                                const url = new URL(root.dataset.readingUrl, window.location.origin);
                                url.searchParams.set('property_unit_id', unitSelect.value);
                                const response = await fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
                                if (!response.ok) return;
                                const payload = await response.json();
                                payload.items.forEach((reading) => {
                                    const option = new Option(`${reading.billing_month} · ${reading.units_used} units · {{ $workspaceCurrency }} ${Number(reading.amount).toLocaleString(@js($operatingRegion['locale']), { minimumFractionDigits: {{ $operatingRegion['fraction_digits'] }} })}`, String(reading.id));
                                    option.dataset.reading = JSON.stringify(reading);
                                    select.add(option);
                                });
                                const wanted = select.dataset.selectedReading;
                                if (wanted && [...select.options].some((option) => option.value === wanted)) select.value = wanted;
                                select.dispatchEvent(new Event('change', { bubbles: true }));
                            } catch (error) {
                                line.querySelector('[data-reading-detail]').textContent = 'Could not load readings. You can enter the water amount manually.';
                            }
                        };
                        const renumber = () => list.querySelectorAll('[data-invoice-line]').forEach((line, index) => {
                            line.querySelectorAll('[name]').forEach((field) => { field.name = field.name.replace(/items\[\d+\]/, `items[${index}]`); });
                        });
                        const bindLine = (line) => {
                            line.querySelector('[data-line-type]').addEventListener('change', () => loadReadings(line));
                            line.querySelector('[data-reading-select]').addEventListener('change', (event) => {
                                const option = event.target.selectedOptions[0];
                                if (!option?.dataset.reading) { updateTotal(); return; }
                                const reading = JSON.parse(option.dataset.reading);
                                line.querySelector('[data-line-quantity]').value = '1';
                                line.querySelector('[data-line-price]').value = Number(reading.amount).toFixed(2);
                                line.querySelector('[data-reading-detail]').textContent = `Previous ${reading.previous_reading} · Current ${reading.current_reading} · ${reading.units_used} units × {{ $workspaceCurrency }} ${Number(reading.rate_per_unit).toFixed(2)}${Number(reading.fixed_charge) ? ` + {{ $workspaceCurrency }} ${Number(reading.fixed_charge).toFixed(2)} fixed charge` : ''}`;
                                const description = line.querySelector('input[name$="[description]"]');
                                if (description && !description.value.trim()) description.value = `Water ${reading.billing_month} — previous ${reading.previous_reading}, current ${reading.current_reading}, ${reading.units_used} units at {{ $workspaceCurrency }} ${Number(reading.rate_per_unit).toFixed(2)}${Number(reading.fixed_charge) ? ` + fixed {{ $workspaceCurrency }} ${Number(reading.fixed_charge).toFixed(2)}` : ''}`;
                                updateTotal();
                            });
                            line.querySelectorAll('[data-line-quantity], [data-line-price]').forEach((field) => field.addEventListener('input', updateTotal));
                            line.querySelector('[data-remove-invoice-line]').addEventListener('click', () => {
                                if (list.querySelectorAll('[data-invoice-line]').length <= 1) return;
                                line.remove(); renumber(); updateTotal();
                            });
                            loadReadings(line);
                        };
                        list.querySelectorAll('[data-invoice-line]').forEach(bindLine);
                        root.querySelector('[data-add-invoice-line]').addEventListener('click', () => {
                            const index = nextIndex++;
                            const options = Object.entries(typeOptions).map(([value, label]) => `<option value="${escapeHtml(value)}">${escapeHtml(label)}</option>`).join('');
                            const line = document.createElement('tr');
                            line.className = 'align-top';
                            line.setAttribute('data-invoice-line', '');
                            line.innerHTML = `<td class="px-2 py-2"><select name="items[${index}][type]" data-line-type data-invoice-type-select required class="w-40 rounded-lg border border-slate-200 bg-white px-2 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">${options}</select><button type="button" data-invoice-type-add data-endpoint="{{ route('property.invoices.types.store') }}" class="mt-1 block text-[11px] font-semibold text-blue-700">+ New type</button></td><td class="px-2 py-2"><input name="items[${index}][description]" maxlength="255" placeholder="e.g. Monthly rent" class="w-full min-w-48 rounded-lg border border-slate-200 bg-white px-2 py-2 text-sm dark:border-slate-600 dark:bg-gray-900"><label class="mt-2 hidden text-[11px] text-slate-600" data-reading-field>Attach water reading<select name="items[${index}][water_reading_id]" data-reading-select class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-gray-900"><option value="">Manual amount (no meter reading)</option></select><span class="mt-1 block text-[11px] text-slate-500" data-reading-detail></span></label></td><td class="px-2 py-2"><input name="items[${index}][quantity]" data-line-quantity value="1" type="number" min="0.001" step="0.001" required class="w-24 rounded-lg border border-slate-200 bg-white px-2 py-2 text-sm dark:border-slate-600 dark:bg-gray-900"></td><td class="px-2 py-2"><input name="items[${index}][unit_price]" data-line-price type="number" min="0.01" step="0.01" required class="w-32 rounded-lg border border-slate-200 bg-white px-2 py-2 text-sm dark:border-slate-600 dark:bg-gray-900"></td><td class="px-3 py-2 text-right font-semibold tabular-nums">{{ $workspaceCurrency }} <span data-line-total>0.00</span></td><td class="px-2 py-2 text-right"><button type="button" data-remove-invoice-line class="rounded-lg px-2 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50">Remove</button></td>`;
                            list.append(line); bindLine(line); updateTotal();
                        });
                        unitSelect?.addEventListener('change', () => {
                            list.querySelectorAll('[data-invoice-line]').forEach(loadReadings);
                            const option = unitSelect.options?.[unitSelect.selectedIndex];
                            fillRentDefault(option?.dataset.rent || 0);
                        });
                        leaseSelect?.addEventListener('change', () => {
                            const option = leaseSelect.options?.[leaseSelect.selectedIndex];
                            const unitCount = String(option?.dataset.unitIds || '').split(',').filter(Boolean).length || 1;
                            fillRentDefault(option?.dataset.rent || 0, unitCount);
                        });
                        const selectedUnit = unitSelect?.options?.[unitSelect.selectedIndex];
                        fillRentDefault(selectedUnit?.dataset.rent || 0);
                        updateTotal();
                    };
                    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeInvoiceLines, { once: true });
                    else initializeInvoiceLines();
                    document.addEventListener('turbo:load', initializeInvoiceLines);
                })();
            </script>
            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
            <button type="submit" data-invoice-submit class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Create invoice</button>
        </form>
        </x-property.modal>
    </x-slot>

    <x-slot name="toolbar">
        @include('property.agent.partials.filter_toolbars.invoices', get_defined_vars())
        @if (trim((string) ($filters['q'] ?? '')) !== '' || (int) ($filters['tenant_id'] ?? 0) > 0)
            <p class="mt-2 text-xs text-slate-500">Tenant search shows all matching invoices, including carry-forward from earlier periods. The <span class="font-medium">Charge</span> column explains monthly rent vs opening balances, utilities, and rent supplements.</p>
        @endif
    </x-slot>
    <x-slot name="footer">
        @isset($paginator)
            <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-600">
                    Showing {{ $paginator->firstItem() ?? 0 }}-{{ $paginator->lastItem() ?? 0 }} of {{ $paginator->total() }} invoice(s)
                </p>
                {{ $paginator->links() }}
            </div>
        @endisset
    </x-slot>
    <x-slot name="table_actions">
        @if (!empty($tableRows))
            <form id="property-invoices-bulk-form" method="post" action="{{ route('property.revenue.invoices.bulk') }}" class="flex items-center gap-2" data-swal-confirm="Apply bulk action to selected invoices?">
                @csrf
                <select name="action" class="rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs text-slate-700">
                    <option value="">Bulk action</option>
                    <option value="mark_sent">Mark draft as sent</option>
                    <option value="cancel">Cancel (skip paid)</option>
                    <option value="consolidate">Create consolidated bill (same tenant and month)</option>
                </select>
                <button type="submit" class="rounded-lg bg-amber-600 text-white px-3 py-1.5 text-xs font-semibold">Apply</button>
            </form>
        @endif
    </x-slot>
</x-property.workspace>
