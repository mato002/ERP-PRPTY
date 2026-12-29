        @php
            $leaseCfg = $leaseFields ?? [];
            $leaseRequired = fn (string $k, bool $d = false) => (bool) (($leaseCfg[$k]['required'] ?? $d) && ($leaseCfg[$k]['enabled'] ?? true));
            $leaseCreateAlpineConfig = \App\Support\Property\LeaseCreateAlpineConfig::build($errors ?? null, $openingArrearsTypeOptions ?? []);
            $additionalDeposits = old('additional_deposits', []);
            $openingArrearsRows = old('opening_arrears', []);
            $openingDepositArrearsRows = old('opening_deposit_arrears', []);
            $selectedUnitId = (int) ($leaseFormSelectedUnitId ?? 0);
            $selectedPropertyId = (string) old('property_id', request('property_id', $leaseFormSelectedPropertyId ?? ''));
            $leaseFormAlpineOnParent = (bool) ($leaseFormAlpineOnParent ?? false);
        @endphp
        @if (! $leaseFormAlpineOnParent)
            <div
                data-lease-form-root
                x-data="leaseCreateFormAlpineState(@js($leaseCreateAlpineConfig))"
            >
        @endif
        <form
            method="post"
            action="{{ route('property.leases.store') }}"
            enctype="multipart/form-data"
            id="lease-form-wrapper"
            data-turbo-frame="{{ $leaseFormTurboFrame ?? 'property-main' }}"
            novalidate
            class="w-full max-w-none rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 sm:p-5 shadow-sm space-y-3"
        >
            @csrf
            <div data-lease-form-error-summary @class([
                'rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800',
                'hidden' => ! (($errors ?? null)?->any()),
            ]) role="alert" aria-live="polite">
                @if (($errors ?? null)?->any())
                    <p class="font-semibold">The lease was not saved. Please fix these items and try again:</p>
                    <ul class="mt-1 list-inside list-disc space-y-0.5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
            @if (request('return_to') === 'tenant_show' || old('return_to') === 'tenant_show')
                <input type="hidden" name="return_to" value="tenant_show" />
                <input type="hidden" name="return_tenant_id" value="{{ old('return_tenant_id', request('return_tenant_id', $leaseFormSelectedTenantId ?? '')) }}" />
                <input type="hidden" name="return_tab" value="{{ old('return_tab', request('return_tab', 'leases')) }}" />
            @elseif (request('return_to') === 'property_show' || old('return_to') === 'property_show')
                <input type="hidden" name="return_to" value="property_show" />
                <input type="hidden" name="return_property_id" value="{{ old('return_property_id', request('return_property_id', request('property_id'))) }}" />
                <input type="hidden" name="return_tab" value="{{ old('return_tab', request('return_tab', 'occupancy')) }}" />
            @endif
            <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Lease details</h3>
            <div class="grid gap-x-4 gap-y-3 md:grid-cols-3">
                <div class="md:col-span-3">
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Tenant</label>
                    <x-property.quick-create-select
                        name="pm_tenant_id"
                        :required="$leaseRequired('tenant_id', true)"
                        :options="[]"
                        placeholder="Loading tenants…"
                        :create="\App\Support\Property\PmTenantQuickCreateFields::quickCreateConfig()"
                        :searchable="true"
                    />
                    @error('pm_tenant_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div class="md:col-span-3 grid gap-3 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Property</label>
                        <select id="lease-property-select" data-property-searchable="true" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                            <option value="">All properties</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Units <span class="font-normal text-slate-400">(select all that belong to this lease)</span></label>
                        <select id="lease-unit-select" name="property_unit_ids[]" multiple class="hidden" aria-hidden="true" tabindex="-1"></select>
                        <div id="lease-unit-options" class="mt-1 max-h-40 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white p-2 dark:border-slate-600 dark:bg-gray-900" role="group" aria-label="Select lease units">
                            <p class="text-sm text-slate-500">Loading units…</p>
                        </div>
                        <p id="lease-unit-selection-error" class="mt-1 hidden text-xs text-red-600" role="alert"></p>
                        <p class="mt-1 text-[11px] text-slate-500">Choose multiple units in the same property. Monthly rent will start as the sum of their unit rents; you can adjust it.</p>
                        @error('property_unit_ids')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                        @error('property_unit_ids.*')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Start</label>
                    <input type="date" name="start_date" value="{{ old('start_date') }}" @required($leaseRequired('start_date', true)) class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    @error('start_date')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">End <span class="font-normal text-slate-400">(optional)</span></label>
                    <input type="date" name="end_date" value="{{ old('end_date') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    @error('end_date')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Monthly rent</label>
                    <input id="lease-monthly-rent" type="number" name="monthly_rent" value="{{ old('monthly_rent') }}" step="0.01" min="0" @required($leaseRequired('rent_amount', true)) class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    @error('monthly_rent')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Rent due day <span class="font-normal text-slate-400">(optional)</span></label>
                    <input type="number" name="rent_due_day" value="{{ old('rent_due_day') }}" min="1" max="31" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Property default" />
                    @error('rent_due_day')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Penalty grace days <span class="font-normal text-slate-400">(optional)</span></label>
                    <input type="number" name="penalty_grace_days" value="{{ old('penalty_grace_days') }}" min="0" max="365" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Use rule default" />
                    @error('penalty_grace_days')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Status</label>
                    <select name="status" @required($leaseRequired('status', true)) class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                        <option value="draft" @selected(old('status', 'active') === 'draft')>Draft</option>
                        <option value="active" @selected(old('status', 'active') === 'active')>Active</option>
                        <option value="expired" @selected(old('status', 'active') === 'expired')>Expired</option>
                        <option value="terminated" @selected(old('status', 'active') === 'terminated')>Terminated</option>
                    </select>
                    @error('status')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                @include('property.agent.tenants.partials.lease_register_fields', ['registerGridSpan' => 'md:col-span-3'])
                <div class="md:col-span-3">
                    <button type="button" id="open-optional-fields-create-modal" class="inline-flex items-center gap-2 rounded-lg border border-emerald-700 bg-emerald-600 px-3 py-2 text-xs font-semibold text-white shadow-sm hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:border-emerald-300 disabled:bg-emerald-400/90 disabled:text-white/95 disabled:shadow-none dark:border-emerald-600 dark:bg-emerald-600 dark:hover:bg-emerald-500 dark:disabled:bg-emerald-800/80" disabled>
                        <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>
                        Utilities, deposits &amp; terms
                    </button>
                </div>
            </div>
            <div id="deposit-rules-section" class="hidden space-y-3">
                <h4 class="text-xs font-semibold text-slate-700 dark:text-slate-300">Deposits</h4>
                <div id="deposit-rules-container" class="grid gap-3 sm:grid-cols-2"></div>
            </div>
            <div class="rounded-xl border border-amber-200 bg-amber-50/40 dark:border-amber-700/40 dark:bg-amber-900/10 p-3 space-y-2">
                <button type="button" id="toggle-opening-arrears-create" class="inline-flex items-center gap-2 rounded-lg border border-amber-300 dark:border-amber-700 px-3 py-2 text-xs font-medium text-amber-800 dark:text-amber-300 hover:bg-amber-100/70 dark:hover:bg-amber-800/20">
                    <i class="fa-solid fa-receipt" aria-hidden="true"></i>
                    <span>Add previous carry-forward details for this tenant</span>
                </button>
            </div>

            <div data-lease-carry-forward-sync class="hidden" aria-hidden="true"></div>
            <input type="hidden" name="carry_forward_submitted" value="0" />
            <input type="hidden" name="carry_forward_touched" value="0" />

            <div class="rounded-xl border border-slate-200 dark:border-slate-700 p-3">
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-300">Signed lease or supporting document <span class="font-normal text-slate-400">(optional, max 15 MB)</span></label>
                <input type="file" name="document" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="mt-2 block w-full text-xs text-slate-600 dark:text-slate-300" />
                @error('document')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            @include('property.agent.settings.system_setup.partials.record_custom_fields', ['module' => 'lease'])
            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Save lease</button>
        </form>

        @include('property.agent.partials.lease_create_modals', [
            'formId' => 'lease-form-wrapper',
            'additionalDeposits' => $additionalDeposits,
            'openingArrearsRows' => $openingArrearsRows,
        ])

        @if (! $leaseFormAlpineOnParent)
            </div>
        @endif
