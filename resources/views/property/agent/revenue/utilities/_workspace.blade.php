@php
    $utilityActiveTab = (string) ($filters['ops_tab'] ?? '');
    if (! in_array($utilityActiveTab, ['readings', 'billing', 'standing', 'charges'], true)) {
        $utilityActiveTab = 'readings';
    }
@endphp
<div
            x-data="{
                activeTab: @js($utilityActiveTab),
                penaltyModalOpen: false,
                penaltyLoading: false,
                penaltyRows: [],
                penaltyWarnings: [],
                penaltyTotal: 0,
                penaltyTotalDisplay: '',
                penaltyError: null,
                bulkFilter: '',
                bulkFilledCount: 0,
                penaltyPreviewUrl: @js(route('property.revenue.utilities.water_penalties.preview', [], true)),
                allUnits: @js($unitOptions),
                properties: @js($propertyOptions),
                waterUnits: @js($waterUnitOptions),
                waterProperties: @js($waterPropertyOptions),
                waterTemplatesByUnit: @js($waterTemplateByUnit ?? []),
                utilityTemplatesByUnit: @js($utilityTemplateByUnit ?? []),
                waterReadingUnitIdsByMonth: @js($waterReadingUnitIdsByMonth ?? []),
                utilityMeterAssignmentsByUnit: @js($utilityMeterAssignmentsByUnit ?? []),
                selectedChargePropertyId: @js($oldChargePropertyId),
                selectedChargeUnitId: @js($oldChargeUnitId),
                selectedWaterPropertyId: @js($oldWaterPropertyId),
                selectedReadingUnitId: @js($oldWaterUnitId),
                selectedWaterMeterAssignmentId: @js(old('utility_meter_assignment_id', '')),
                selectedWaterMonth: @js(old('billing_month', now()->format('Y-m'))),
                selectedWaterPreviousReading: @js(old('previous_reading', '')),
                singleWaterCurrentReading: @js(old('current_reading', '')),
                selectedWaterRate: @js(old('rate_per_unit', '')),
                selectedWaterFixedCharge: @js(old('fixed_charge', '')),
                selectedElectricPropertyId: 0,
                selectedElectricUnitId: 0,
                electricMonth: @js(old('billing_month', now()->format('Y-m'))),
                electricUnits: '',
                electricRate: '',
                defaultPreviousUrl: @js(route('property.revenue.utilities.water_readings.default_previous', [], true)),
                waterPrevAutofillOnMount: @json(! $skipWaterPrevAutofill),
                _prevFetchTimer: null,
                _prevFetchToken: 0,
                filteredUnits(propertyId) {
                    const pid = Number(propertyId || 0);
                    if (!pid) return [];
                    return this.allUnits.filter((unit) => Number(unit.property_id) === pid);
                },
                filteredWaterUnits() {
                    const pid = Number(this.selectedWaterPropertyId || 0);
                    if (!pid) return [];
                    return this.waterUnits.filter((unit) => Number(unit.property_id) === pid);
                },
                waterAssignmentsForSelectedUnit() {
                    const rows = this.utilityMeterAssignmentsByUnit[String(this.selectedReadingUnitId || '')] || [];
                    const monthStart = String(this.selectedWaterMonth || '') + '-01';
                    const monthEnd = monthStart ? new Date(monthStart.slice(0, 4), Number(monthStart.slice(5, 7)), 0).toISOString().slice(0, 10) : '';
                    return rows.filter((row) => row.from <= monthEnd && (!row.to || row.to >= monthStart));
                },
                selectedWaterAssignment() {
                    const rows = this.utilityMeterAssignmentsByUnit[String(this.selectedReadingUnitId || '')] || [];
                    return rows.find((row) => String(row.id) === String(this.selectedWaterMeterAssignmentId || '')) || this.waterAssignmentsForSelectedUnit()[0] || null;
                },
                waterReadingPreview() {
                    const current = Number(this.singleWaterCurrentReading);
                    const previous = Number(this.selectedWaterPreviousReading || 0);
                    const rate = Number(this.selectedWaterRate || 0);
                    const fixed = Number(this.selectedWaterFixedCharge || 0);
                    if (!Number.isFinite(current) || current < previous) return null;
                    const usage = current - previous;
                    return { usage: usage.toFixed(3), amount: (usage * rate + fixed).toFixed(2) };
                },
                hasSelectedWaterProperty() {
                    return Number(this.selectedWaterPropertyId || 0) > 0;
                },
                syncUnitSelection(scope) {
                    if (scope === 'charge') {
                        const units = this.filteredUnits(this.selectedChargePropertyId);
                        const exists = units.some((unit) => Number(unit.id) === Number(this.selectedChargeUnitId));
                        if (!exists) this.selectedChargeUnitId = Number(units[0]?.id || 0);
                        this.syncChargeDefaults();
                        return;
                    }
                    const waterUnits = this.filteredWaterUnits();
                    const exists = waterUnits.some((unit) => Number(unit.id) === Number(this.selectedReadingUnitId));
                    if (!exists) this.selectedReadingUnitId = Number(waterUnits[0]?.id || 0);
                    this.autofillWaterRates();
                    this.scheduleFetchWaterPrevious();
                },
                syncChargeDefaults() {
                    const unitId = String(this.selectedChargeUnitId || '');
                    const form = this.$refs.addChargeForm;
                    if (!unitId || !form) return;
                    const typeEl = form.querySelector('select[name=charge_type]');
                    const rateEl = form.querySelector('input[name=rate_per_unit]');
                    const unitsEl = form.querySelector('input[name=units_consumed]');
                    const fixedEl = form.querySelector('input[name=fixed_charge]');
                    const amountEl = form.querySelector('input[name=amount]');
                    if (!(typeEl instanceof HTMLSelectElement)) return;
                    const type = String(typeEl.value || '').toLowerCase();
                    const byType = this.utilityTemplatesByUnit[unitId] || {};
                    const tpl = byType[type];
                    if (!tpl) return;
                    if (rateEl && (rateEl.value === '' || Number(rateEl.value) === 0)) rateEl.value = Number(tpl.rate_per_unit || 0).toFixed(2);
                    if (fixedEl) {
                        const mode = this.selectedChargeTemplateMode();
                        if (mode === 'rate_only') {
                            fixedEl.value = '';
                        } else if (fixedEl.value === '') {
                            fixedEl.value = Number(tpl.fixed_charge || 0).toFixed(2);
                        }
                    }
                    if (amountEl && (amountEl.value === '' || Number(amountEl.value) === 0)) {
                        const units = unitsEl ? Number(unitsEl.value || 0) : 0;
                        const rate = Number(rateEl?.value || 0);
                        const fixed = Number(fixedEl?.value || 0);
                        const calc = (units > 0 && rate > 0) ? ((units * rate) + fixed) : fixed;
                        if (calc > 0) amountEl.value = Number(calc).toFixed(2);
                    }
                },
                selectedChargeTemplate() {
                    const unitId = String(this.selectedChargeUnitId || '');
                    const form = this.$refs.addChargeForm;
                    if (!unitId || !form) return null;
                    const typeEl = form.querySelector('select[name=charge_type]');
                    if (!(typeEl instanceof HTMLSelectElement)) return null;
                    const type = String(typeEl.value || '').toLowerCase();
                    const byType = this.utilityTemplatesByUnit[unitId] || {};
                    return byType[type] || null;
                },
                selectedChargeTemplateMode() {
                    const tpl = this.selectedChargeTemplate();
                    if (!tpl) return 'mixed';
                    const rate = Number(tpl.rate_per_unit || 0);
                    const fixed = Number(tpl.fixed_charge || 0);
                    if (rate > 0 && fixed <= 0) return 'rate_only';
                    if (fixed > 0 && rate <= 0) return 'fixed_only';
                    return 'mixed';
                },
                fixedChargeHelpText() {
                    const mode = this.selectedChargeTemplateMode();
                    if (mode === 'rate_only') return 'This utility is configured as rate per unit only.';
                    if (mode === 'fixed_only') return 'This utility includes a fixed component.';
                    return 'Use this when the utility has a fixed component.';
                },
                autofillWaterRates() {
                    const unitId = String(this.selectedReadingUnitId || '');
                    if (!unitId) return;
                    const assignment = this.selectedWaterAssignment();
                    const tpl = this.waterTemplatesByUnit[unitId] || this.utilityTemplatesByUnit?.[unitId]?.water || null;
                    const singleRate = this.$refs.singleRatePerUnit;
                    const singleFixed = this.$refs.singleFixedCharge;
                    const bulkRate = this.$refs.bulkRatePerUnit;
                    const bulkFixed = this.$refs.bulkFixedCharge;
                    if (assignment && assignment.rate !== null && assignment.rate !== undefined) {
                        this.selectedWaterRate = Number(assignment.rate).toFixed(2);
                        this.selectedWaterFixedCharge = Number(assignment.fixed_charge || 0).toFixed(2);
                        if (singleRate) singleRate.value = this.selectedWaterRate;
                        if (singleFixed) singleFixed.value = this.selectedWaterFixedCharge;
                        return;
                    }
                    if (!tpl) return;
                    this.selectedWaterRate = Number(tpl.rate_per_unit || 0).toFixed(2);
                    this.selectedWaterFixedCharge = Number(tpl.fixed_charge || 0).toFixed(2);
                    if (singleRate) singleRate.value = this.selectedWaterRate;
                    if (singleFixed && singleFixed.value === '') singleFixed.value = this.selectedWaterFixedCharge;
                    if (bulkRate) bulkRate.value = Number(tpl.rate_per_unit || 0).toFixed(2);
                    if (bulkFixed && bulkFixed.value === '') bulkFixed.value = Number(tpl.fixed_charge || 0).toFixed(2);
                },
                hasSelectedWaterTemplate() {
                    const unitId = String(this.selectedReadingUnitId || '');
                    if (!unitId) return false;
                    return !!(this.waterTemplatesByUnit[unitId] || this.utilityTemplatesByUnit?.[unitId]?.water);
                },
                waterRateIsSystemSet() {
                    const assignment = this.selectedWaterAssignment();
                    return (assignment && assignment.rate !== null && assignment.rate !== undefined)
                        || this.hasSelectedWaterTemplate();
                },
                selectedWaterTemplateMode() {
                    const unitId = String(this.selectedReadingUnitId || '');
                    const tpl = unitId ? (this.waterTemplatesByUnit[unitId] || this.utilityTemplatesByUnit?.[unitId]?.water) : null;
                    if (!tpl) return 'mixed';
                    const rate = Number(tpl.rate_per_unit || 0);
                    const fixed = Number(tpl.fixed_charge || 0);
                    if (rate > 0 && fixed <= 0) return 'rate_only';
                    if (fixed > 0 && rate <= 0) return 'fixed_only';
                    return 'mixed';
                },
                waterFixedChargeHelpText() {
                    const mode = this.selectedWaterTemplateMode();
                    if (mode === 'rate_only') return 'This unit water rule is rate-per-unit only.';
                    if (mode === 'fixed_only') return 'This unit water rule includes only fixed charge.';
                    return 'Rate/fixed auto-fill from property water template when available.';
                },
                formatWaterPreviousReading(n) {
                    const x = Number(n);
                    if (!Number.isFinite(x)) return '';
                    return String(Number(x.toFixed(3)));
                },
                scheduleFetchWaterPrevious() {
                    clearTimeout(this._prevFetchTimer);
                    this._prevFetchTimer = setTimeout(() => this.fetchWaterPreviousDefaults(), 220);
                },
                async fetchWaterPreviousDefaults() {
                    const pid = Number(this.selectedWaterPropertyId || 0);
                    const month = String(this.selectedWaterMonth || '');
                    if (!pid || !month || !this.defaultPreviousUrl) return;
                    const token = ++this._prevFetchToken;
                    const url = new URL(this.defaultPreviousUrl, window.location.origin);
                    url.searchParams.set('property_id', String(pid));
                    url.searchParams.set('billing_month', month);
                    if (this.selectedWaterMeterAssignmentId) url.searchParams.set('utility_meter_assignment_id', String(this.selectedWaterMeterAssignmentId));
                    try {
                        const res = await fetch(url.toString(), {
                            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        if (token !== this._prevFetchToken) return;
                        const map = data.previous_by_unit || {};
                        const singleEl = this.$refs.singlePreviousReadingInput;
                        if (singleEl instanceof HTMLInputElement) {
                            if (data.assignment_previous !== null && data.assignment_previous !== undefined) {
                                this.selectedWaterPreviousReading = this.formatWaterPreviousReading(data.assignment_previous);
                            } else {
                                const uid = String(this.selectedReadingUnitId || '');
                                if (uid && Object.prototype.hasOwnProperty.call(map, uid)) this.selectedWaterPreviousReading = this.formatWaterPreviousReading(map[uid]);
                            }
                        }
                        document.querySelectorAll('[data-water-bulk-prev]').forEach((el) => {
                                if (!(el instanceof HTMLInputElement)) return;
                                const uid = el.getAttribute('data-water-bulk-prev');
                                if (!uid || !Object.prototype.hasOwnProperty.call(map, uid)) return;
                                el.value = this.formatWaterPreviousReading(map[uid]);
                            });
                    } catch (e) {
                        if (window?.console?.debug) console.debug('Water previous reading autofill failed', e);
                    }
                },

                setTab(tab) {
                    this.activeTab = tab;
                    try { sessionStorage.setItem('utility_ops_tab', tab); } catch (e) {}
                },
                updateBulkFilledCount() {
                    const root = this.$refs.bulkReadingsRoot;
                    if (!root) { this.bulkFilledCount = 0; return; }
                    let n = 0;
                    root.querySelectorAll('[data-bulk-current]').forEach((el) => {
                        if (el instanceof HTMLInputElement && el.value !== '' && Number(el.value) >= 0) n++;
                    });
                    this.bulkFilledCount = n;
                },
                bulkRowVisible(label) {
                    const q = String(this.bulkFilter || '').trim().toLowerCase();
                    return !q || String(label || '').toLowerCase().includes(q);
                },
                async openPenaltyPreview() {
                    if (!this.penaltyPreviewUrl) return;
                    this.penaltyModalOpen = true;
                    this.penaltyLoading = true;
                    this.penaltyError = null;
                    this.penaltyRows = [];
                    this.penaltyWarnings = [];
                    this.penaltyTotal = 0;
                    try {
                        const res = await fetch(this.penaltyPreviewUrl, {
                            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                        });
                        if (!res.ok) throw new Error('Preview failed');
                        const data = await res.json();
                        this.penaltyRows = data.rows || [];
                        this.penaltyWarnings = data.warnings || [];
                        this.penaltyTotal = Number(data.total_penalty || 0);
                        this.penaltyTotalDisplay = String(data.total_penalty_display || '');
                    } catch (e) {
                        this.penaltyError = e?.message || 'Could not load preview';
                    } finally {
                        this.penaltyLoading = false;
                    }
                },
                closePenaltyModal() { this.penaltyModalOpen = false; },
                electricityTemplate() {
                    const unitId = String(this.selectedElectricUnitId || '');
                    return (this.utilityTemplatesByUnit?.[unitId] || {}).electricity || null;
                },
                syncElectricityUnit() {
                    const units = this.filteredUnits(this.selectedElectricPropertyId);
                    const exists = units.some((unit) => Number(unit.id) === Number(this.selectedElectricUnitId));
                    if (!exists) this.selectedElectricUnitId = Number(units[0]?.id || 0);
                    const tpl = this.electricityTemplate();
                    if (tpl && Number(tpl.rate_per_unit || 0) > 0) {
                        this.electricRate = Number(tpl.rate_per_unit).toFixed(2);
                    }
                },
                electricityBill() {
                    const units = Number(this.electricUnits || 0);
                    const rate = Number(this.electricRate || 0);
                    if (!(units > 0) || !(rate > 0)) return '';
                    return (units * rate).toFixed(2);
                },
                isReadingRecorded(unitId) {
                    const month = String(this.selectedWaterMonth || '');
                    if (!month) return false;
                    const ids = Array.isArray(this.waterReadingUnitIdsByMonth[month]) ? this.waterReadingUnitIdsByMonth[month] : [];
                    return ids.includes(Number(unitId));
                },
            }"
            x-init="try { const allowed = ['readings','billing','standing','charges']; const q = @js($filters['ops_tab'] ?? ''); if (q && allowed.includes(q)) activeTab = q; } catch (e) {} $watch('selectedReadingUnitId', () => { selectedWaterMeterAssignmentId = ''; autofillWaterRates(); scheduleFetchWaterPrevious(); }); $watch('selectedWaterMeterAssignmentId', () => { autofillWaterRates(); scheduleFetchWaterPrevious(); }); $watch('selectedWaterMonth', () => scheduleFetchWaterPrevious()); $watch('selectedChargeUnitId', () => syncChargeDefaults()); if (this.waterPrevAutofillOnMount) { $nextTick(() => scheduleFetchWaterPrevious()); }"
            class="utility-ops-shell space-y-4"
        >
            @if ($utilityActiveTab === 'readings')
            <div class="space-y-4">
                <div class="flex justify-end"><a href="{{ route('property.revenue.meters') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Manage utility meters</a></div>
                @include('property.agent.partials.filter_toolbars.utilities', get_defined_vars())
                <form method="post" action="{{ route('property.revenue.utilities.store') }}" class="rounded-2xl border border-amber-200 bg-white p-4 shadow-sm space-y-3">
                    @csrf
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900">Electricity units</h3>
                    </div>
                    <input type="hidden" name="charge_type" value="electricity" />
                    <input type="hidden" name="label" value="Electricity" />
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-600">Property</label>
                            <select x-model.number="selectedElectricPropertyId" @change="syncElectricityUnit()" class="mt-1 w-full rounded-lg border border-slate-200 bg-white text-sm px-3 py-2">
                                <option value="0">Select property...</option>
                                <template x-for="property in properties" :key="'elec-property-' + property.id">
                                    <option :value="property.id" x-text="property.name"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600">Unit</label>
                            <select name="property_unit_id" x-model.number="selectedElectricUnitId" @change="syncElectricityUnit()" required class="mt-1 w-full rounded-lg border border-slate-200 bg-white text-sm px-3 py-2">
                                <option value="0">Select unit...</option>
                                <template x-for="unit in filteredUnits(selectedElectricPropertyId)" :key="'elec-unit-' + unit.id">
                                    <option :value="unit.id" x-text="unit.label"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600">Month</label>
                            <input type="month" name="billing_month" x-model="electricMonth" required class="mt-1 w-full rounded-lg border border-slate-200 bg-white text-sm px-3 py-2" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600">Units used</label>
                            <input type="number" name="units_consumed" x-model="electricUnits" step="0.001" min="0.001" required class="mt-1 w-full rounded-lg border border-slate-200 bg-white text-sm px-3 py-2" />
                        </div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 items-end">
                        <div>
                            <label class="block text-xs font-medium text-slate-600">Charge per unit</label>
                            <input type="number" name="rate_per_unit" x-model="electricRate" step="0.01" min="0.01" required class="mt-1 w-full rounded-lg border border-slate-200 bg-white text-sm px-3 py-2" />
                        </div>
                        <p class="text-sm tabular-nums text-slate-700 lg:col-span-2" x-show="electricityBill()" x-cloak>
                            <span x-text="Number(electricUnits || 0).toFixed(3)"></span>
                            ×
                            <span x-text="Number(electricRate || 0).toFixed(2)"></span>
                            =
                            <span class="font-semibold">{{ $workspaceCurrency }} <span x-text="electricityBill()"></span></span>
                        </p>
                        <button type="submit" class="rounded-lg bg-amber-600 px-3 py-2 text-sm font-semibold text-white hover:bg-amber-700">Save electricity bill</button>
                    </div>
                </form>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Recorded readings</h3>
                    <button type="button" data-property-modal-open="showWaterReadingForm" @click="showWaterReadingForm = true" class="inline-flex items-center justify-center rounded-lg bg-cyan-600 px-3 py-2 text-sm font-semibold text-white hover:bg-cyan-700 min-h-[44px]">Capture reading</button>
                </div>
                @include('property.agent.revenue.utilities._readings_list')
            </div>
            @endif
            @if ($utilityActiveTab === 'billing')
            <div class="space-y-4">
                @if (! empty($opsKpis))
                    <x-property.utility.compact-kpi-strip :items="$opsKpis" />
                @endif
                @include('property.agent.revenue.utilities._tab_overview')
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-3">
                    <h3 class="text-sm font-semibold text-slate-900">Billing</h3>
                    <p class="text-sm text-slate-600">Create charge lines and generate invoices from a modal. This tab stays a workspace, not a long form.</p>
                    <button type="button" data-property-modal-open="showBillingActionsForm" @click="showBillingActionsForm = true" class="inline-flex items-center justify-center rounded-lg bg-violet-600 px-3 py-2 text-sm font-semibold text-white hover:bg-violet-700 min-h-[44px]">Open billing actions</button>
                </div>
                <form method="post" action="{{ route('property.revenue.utilities.shared.store') }}" class="rounded-2xl border border-indigo-200 bg-indigo-50/60 p-4 shadow-sm space-y-3">
                    @csrf
                    <div>
                        <h3 class="text-sm font-semibold text-indigo-950">Allocate a shared tenant charge</h3>
                        <p class="text-xs text-indigo-800">Splits one property bill equally among units with active leases, to the cent. It creates charge lines only; use Generate utility invoices after review.</p>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <label class="text-xs font-medium text-slate-700">Property
                            <select name="property_id" required class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                                <option value="">Select property</option>
                                @foreach(($properties ?? collect()) as $property)<option value="{{ $property->id }}" @selected((string) old('property_id') === (string) $property->id)>{{ $property->name }}</option>@endforeach
                            </select>
                        </label>
                        <label class="text-xs font-medium text-slate-700">Charge type
                            <select name="charge_type" required class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                                @foreach(['service' => 'Service charge', 'garbage' => 'Garbage', 'water' => 'Water', 'electricity' => 'Electricity', 'other' => 'Other'] as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                            </select>
                        </label>
                        <label class="text-xs font-medium text-slate-700">Billing month
                            <input type="month" name="billing_month" value="{{ old('billing_month', now()->format('Y-m')) }}" required class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm" />
                        </label>
                        <label class="text-xs font-medium text-slate-700">Charge label
                            <input name="label" maxlength="128" required value="{{ old('label') }}" placeholder="Shared water delivery" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm" />
                        </label>
                        <label class="text-xs font-medium text-slate-700">Total bill ({{ $workspaceCurrency }})
                            <input type="number" name="total_amount" min="0.01" step="0.01" required value="{{ old('total_amount') }}" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm" />
                        </label>
                        <label class="text-xs font-medium text-slate-700">Notes
                            <input name="notes" maxlength="500" value="{{ old('notes') }}" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm" />
                        </label>
                    </div>
                    @error('property_id')<p class="text-xs text-rose-700">{{ $message }}</p>@enderror
                    @error('charge_type')<p class="text-xs text-rose-700">{{ $message }}</p>@enderror
                    @error('billing_month')<p class="text-xs text-rose-700">{{ $message }}</p>@enderror
                    <button type="submit" class="rounded-lg bg-indigo-700 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-800">Allocate across occupied units</button>
                </form>
            </div>
            @endif
            @if ($utilityActiveTab === 'charges')
            <div class="space-y-4">
                <div x-if="activeTab === 'charges'">
                    @include('property.agent.partials.filter_toolbars.utilities', get_defined_vars())
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Utility charges</h3>
                    <button type="button" data-property-modal-open="showAddChargeForm" @click="showAddChargeForm = true" class="inline-flex items-center justify-center rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700 min-h-[44px]">Add utility charge</button>
                </div>
                @include('property.agent.revenue.utilities._charges_list')
            </div>
            @endif
            @if ($utilityActiveTab === 'standing')
            <div class="space-y-4">
                <div x-if="activeTab === 'standing'">
                    @include('property.agent.partials.filter_toolbars.utilities', get_defined_vars())
                </div>
                @include('property.agent.revenue.utilities._standing_register')
            </div>
            @endif
            <x-property.utility.penalty-preview-modal />
        </div>
