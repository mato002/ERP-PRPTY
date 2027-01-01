@php
    $utilityActiveTab = (string) ($filters['ops_tab'] ?? '');
    if (! in_array($utilityActiveTab, ['readings', 'billing', 'standing', 'charges'], true)) {
        $utilityActiveTab = 'readings';
    }
    $waterReadingErrors = collect($errors->keys());
    $singleWaterReadingHasErrors = old('reading_form') === 'single'
        || (old('reading_form') !== 'bulk' && $waterReadingErrors->contains(static fn ($key) => in_array($key, ['property_id', 'property_unit_id', 'billing_month', 'previous_reading', 'current_reading', 'rate_per_unit', 'fixed_charge'], true)));
    $bulkWaterReadingHasErrors = old('reading_form') === 'bulk'
        || (old('reading_form') !== 'single' && $waterReadingErrors->contains(static fn ($key) => $key === 'current_readings' || str_starts_with($key, 'current_readings.') || str_starts_with($key, 'previous_readings.')));
    $utilityChargeFormHasErrors = old('utility_charge_form') === '1';
@endphp
<div
            x-data="{
                activeTab: @js($utilityActiveTab),
                showAddChargeForm: @js($utilityChargeFormHasErrors),
                showWaterReadingForm: @js($singleWaterReadingHasErrors),
                showBulkWaterReadingForm: @js($bulkWaterReadingHasErrors),
                penaltyModalOpen: false,
                penaltyLoading: false,
                penaltyRows: [],
                penaltyWarnings: [],
                penaltyTotal: 0,
                penaltyTotalDisplay: '',
                penaltyError: null,
                bulkFilter: '',
                bulkFilledCount: 0,
                bulkPrevious: {},
                bulkCurrent: {},
                bulkReset: {},
                bulkCsvText: '',
                bulkCsvMessage: '',
                penaltyPreviewUrl: @js(route('property.revenue.utilities.water_penalties.preview', [], true)),
                allUnits: @js($unitOptions),
                properties: @js($propertyOptions),
                waterUnits: @js($waterUnitOptions),
                waterProperties: @js($waterPropertyOptions),
                waterTemplatesByUnit: @js($waterTemplateByUnit ?? []),
                utilityTemplatesByUnit: @js($utilityTemplateByUnit ?? []),
                waterReadingUnitIdsByMonth: @js($waterReadingUnitIdsByMonth ?? []),
                selectedChargePropertyId: @js($oldChargePropertyId),
                selectedChargeUnitId: @js($oldChargeUnitId),
                selectedWaterPropertyId: @js($oldWaterPropertyId),
                selectedReadingUnitId: @js($oldWaterUnitId),
                selectedWaterMonth: @js(old('billing_month', now()->format('Y-m'))),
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
                    const tpl = this.waterTemplatesByUnit[unitId] || this.utilityTemplatesByUnit?.[unitId]?.water || null;
                    if (!tpl) return;
                    const singleRate = this.$refs.singleRatePerUnit;
                    const singleFixed = this.$refs.singleFixedCharge;
                    const bulkRate = this.$refs.bulkRatePerUnit;
                    const bulkFixed = this.$refs.bulkFixedCharge;
                    if (singleRate) singleRate.value = Number(tpl.rate_per_unit || 0).toFixed(2);
                    if (singleFixed && singleFixed.value === '') singleFixed.value = Number(tpl.fixed_charge || 0).toFixed(2);
                    if (bulkRate) bulkRate.value = Number(tpl.rate_per_unit || 0).toFixed(2);
                    if (bulkFixed && bulkFixed.value === '') bulkFixed.value = Number(tpl.fixed_charge || 0).toFixed(2);
                },
                hasSelectedWaterTemplate() {
                    const unitId = String(this.selectedReadingUnitId || '');
                    if (!unitId) return false;
                    return !!(this.waterTemplatesByUnit[unitId] || this.utilityTemplatesByUnit?.[unitId]?.water);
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
                    try {
                        const res = await fetch(url.toString(), {
                            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        if (token !== this._prevFetchToken) return;
                        const map = data.previous_by_unit || {};
                        const next = {};
                        Object.keys(map).forEach((uid) => { next[String(uid)] = this.formatWaterPreviousReading(map[uid]); });
                        this.bulkPrevious = next;
                        const singleEl = this.$refs.singlePreviousReadingInput;
                        if (singleEl instanceof HTMLInputElement) {
                            const uid = String(this.selectedReadingUnitId || '');
                            if (uid && Object.prototype.hasOwnProperty.call(map, uid)) {
                                singleEl.value = this.formatWaterPreviousReading(map[uid]);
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
                bulkRowFlagged(unitId) {
                    const id = String(unitId);
                    const prevRaw = this.bulkPrevious[id];
                    const curRaw = this.bulkCurrent[id];
                    if (prevRaw === '' || prevRaw === undefined || prevRaw === null) return false;
                    if (curRaw === '' || curRaw === undefined || curRaw === null) return false;
                    const prev = Number(prevRaw);
                    const cur = Number(curRaw);
                    if (!Number.isFinite(prev) || !Number.isFinite(cur)) return false;
                    return cur < prev && !this.bulkReset[id];
                },
                bulkFlaggedCount() {
                    const pid = Number(this.selectedWaterPropertyId || 0);
                    if (!pid) return 0;
                    return this.waterUnits.filter((unit) => Number(unit.property_id) === pid && this.bulkRowFlagged(unit.id)).length;
                },
                applyBulkCsv() {
                    const root = this.$refs.bulkReadingsRoot;
                    const pid = Number(this.selectedWaterPropertyId || 0);
                    if (!root || !pid) { this.bulkCsvMessage = 'Select a property first.'; return; }
                    const units = this.waterUnits.filter((unit) => Number(unit.property_id) === pid);
                    const byLabel = {};
                    units.forEach((unit) => { byLabel[String(unit.label || '').trim().toLowerCase()] = unit; });
                    const lines = String(this.bulkCsvText || '').split(/\r?\n/);
                    let filled = 0;
                    const missed = [];
                    lines.forEach((line, index) => {
                        const trimmed = line.trim();
                        if (trimmed === '') return;
                        const parts = trimmed.split(/[\t,;]+/).map((part) => part.trim());
                        if (parts.length < 2) return;
                        let label = parts[0];
                        let current = parts[1];
                        if (index === 0 && /^unit$/i.test(label)) return;
                        if (!Number.isFinite(Number(current)) || Number(current) < 0) return;
                        const unit = byLabel[label.toLowerCase()];
                        if (!unit) { missed.push(label); return; }
                        const id = Number(unit.id);
                        if (this.isReadingRecorded(id)) return;
                        const el = root.querySelector('[data-bulk-current][data-unit-id="' + id + '"]');
                        this.bulkCurrent[String(id)] = String(current);
                        if (el instanceof HTMLInputElement) el.value = String(current);
                        filled++;
                    });
                    this.updateBulkFilledCount();
                    this.bulkCsvMessage = filled + ' reading(s) filled' + (missed.length ? ', ' + missed.length + ' unit(s) not matched: ' + missed.slice(0, 5).join(', ') : '') + '.';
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
                isReadingRecorded(unitId) {
                    const month = String(this.selectedWaterMonth || '');
                    if (!month) return false;
                    const ids = Array.isArray(this.waterReadingUnitIdsByMonth[month]) ? this.waterReadingUnitIdsByMonth[month] : [];
                    return ids.includes(Number(unitId));
                },
            }"
            x-init="try { const allowed = ['readings','billing','standing','charges']; const q = @js($filters['ops_tab'] ?? ''); if (q && allowed.includes(q)) activeTab = q; } catch (e) {} $watch('selectedReadingUnitId', () => { autofillWaterRates(); scheduleFetchWaterPrevious(); }); $watch('selectedWaterMonth', () => scheduleFetchWaterPrevious()); $watch('selectedChargeUnitId', () => syncChargeDefaults()); if (this.waterPrevAutofillOnMount) { $nextTick(() => scheduleFetchWaterPrevious()); }"
            class="utility-ops-shell space-y-4"
        >
            @if ($utilityActiveTab === 'readings')
            <div class="space-y-4">
                <div class="flex flex-wrap items-end justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-gray-800/80">
                    <div class="min-w-[16rem] flex-1">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Property</label>
                        <select x-model.number="selectedWaterPropertyId" @change="syncUnitSelection('reading')" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">
                            <option value="">Select property...</option>
                            <template x-for="property in waterProperties" :key="'water-property-' + property.id">
                                <option :value="property.id" x-text="property.name"></option>
                            </template>
                        </select>
                        @error('property_id')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" @click="showWaterReadingForm = true" class="inline-flex min-h-[44px] items-center gap-2 rounded-lg bg-cyan-700 px-4 py-2 text-sm font-semibold text-white hover:bg-cyan-800">
                            <i class="fa-solid fa-gauge" aria-hidden="true"></i> Record reading
                        </button>
                        <button type="button" @click="showBulkWaterReadingForm = true" class="inline-flex min-h-[44px] items-center gap-2 rounded-lg bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800">
                            <i class="fa-solid fa-list-check" aria-hidden="true"></i> Bulk readings
                        </button>
                    </div>
                </div>

                <x-property.modal show="showWaterReadingForm" close="showWaterReadingForm = false" name="utility-water-reading-single" title="Record water meter reading" max-width="3xl">
                    <form method="post" action="{{ route('property.revenue.utilities.water_readings.store') }}" class="space-y-4">
                        @csrf
                        <input type="hidden" name="reading_form" value="single" />
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Unit <span class="text-rose-600">*</span></label>
                            <select name="property_unit_id" x-model.number="selectedReadingUnitId" required class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">
                                <option value="">Select unit...</option>
                                <template x-for="unit in filteredWaterUnits()" :key="'reading-unit-' + unit.id">
                                    <option :value="unit.id" :disabled="isReadingRecorded(unit.id)" x-text="isReadingRecorded(unit.id) ? `${unit.label} (already recorded)` : unit.label"></option>
                                </template>
                            </select>
                            @error('property_unit_id')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Month <span class="text-rose-600">*</span><input type="month" x-model="selectedWaterMonth" name="billing_month" required class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900" />@error('billing_month')<span class="mt-1 block text-xs text-rose-600">{{ $message }}</span>@enderror</label>
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Previous reading<input type="number" step="0.001" min="0" name="previous_reading" x-ref="singlePreviousReadingInput" value="{{ old('previous_reading') }}" readonly class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm read-only:bg-slate-100 dark:border-slate-600 dark:bg-gray-900" />@error('previous_reading')<span class="mt-1 block text-xs text-rose-600">{{ $message }}</span>@enderror</label>
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Current reading <span class="text-rose-600">*</span><input type="number" step="0.001" min="0" name="current_reading" value="{{ old('current_reading') }}" required class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900" />@error('current_reading')<span class="mt-1 block text-xs text-rose-600">{{ $message }}</span>@enderror</label>
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Rate / unit <span class="text-rose-600">*</span><input x-ref="singleRatePerUnit" type="number" step="0.01" min="0" name="rate_per_unit" value="{{ old('rate_per_unit') }}" required :readonly="hasSelectedWaterTemplate()" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm read-only:bg-slate-100 dark:border-slate-600 dark:bg-gray-900" />@error('rate_per_unit')<span class="mt-1 block text-xs text-rose-600">{{ $message }}</span>@enderror</label>
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Fixed charge<input x-ref="singleFixedCharge" type="number" step="0.01" min="0" name="fixed_charge" :disabled="selectedWaterTemplateMode() === 'rate_only'" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm disabled:bg-slate-100 dark:border-slate-600 dark:bg-gray-900" />@error('fixed_charge')<span class="mt-1 block text-xs text-rose-600">{{ $message }}</span>@enderror</label>
                            <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 dark:text-slate-300 sm:col-span-2"><input type="checkbox" name="is_meter_reset" value="1" class="h-4 w-4 rounded" /> Meter reset (meter replaced or dial rolled over)</label>
                        </div>
                        <div class="flex justify-end border-t border-slate-100 pt-3 dark:border-slate-700">
                            <button type="submit" :disabled="!hasSelectedWaterProperty()" class="min-h-[44px] rounded-lg bg-cyan-700 px-4 py-2 text-sm font-semibold text-white hover:bg-cyan-800 disabled:cursor-not-allowed disabled:bg-slate-400">Save reading</button>
                        </div>
                    </form>
                </x-property.modal>

                <x-property.modal show="showBulkWaterReadingForm" close="showBulkWaterReadingForm = false" name="utility-water-reading-bulk" title="Record bulk water readings" max-width="4xl">
                    <form method="post" action="{{ route('property.revenue.utilities.water_readings.bulk') }}" class="space-y-4">
                        @csrf
                        <input type="hidden" name="reading_form" value="bulk" />
                        <input type="hidden" name="property_id" :value="selectedWaterPropertyId || ''" />
                        <div class="grid gap-3 sm:grid-cols-3">
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Month <span class="text-rose-600">*</span><input type="month" name="billing_month" x-model="selectedWaterMonth" required class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900" /></label>
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Rate / unit <span class="text-rose-600">*</span><input x-ref="bulkRatePerUnit" type="number" name="rate_per_unit" value="{{ old('rate_per_unit') }}" step="0.01" min="0" required :readonly="hasSelectedWaterTemplate()" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm read-only:bg-slate-100 dark:border-slate-600 dark:bg-gray-900" />@error('rate_per_unit')<span class="mt-1 block text-xs text-rose-600">{{ $message }}</span>@enderror</label>
                            <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Fixed charge<input x-ref="bulkFixedCharge" type="number" name="fixed_charge" value="{{ old('fixed_charge') }}" step="0.01" min="0" :disabled="selectedWaterTemplateMode() === 'rate_only'" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm disabled:bg-slate-100 dark:border-slate-600 dark:bg-gray-900" /></label>
                        </div>
                        @error('current_readings')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                        @error('property_id')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <input type="search" x-model="bulkFilter" placeholder="Filter units..." class="min-h-[44px] min-w-[12rem] flex-1 rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900" />
                            <span class="text-xs font-semibold tabular-nums text-teal-800" x-text="`${bulkFilledCount} filled`"></span>
                        </div>
                        <details class="rounded-lg border border-slate-200 bg-slate-50 p-3 text-sm dark:border-slate-700 dark:bg-slate-800/60">
                            <summary class="cursor-pointer text-xs font-semibold text-indigo-700 dark:text-indigo-300">Paste CSV (unit, current reading)</summary>
                            <p class="mt-2 text-xs text-slate-600 dark:text-slate-300">One row per unit. Example: <code>A1, 132.5</code>. Unit labels must match the list below.</p>
                            <textarea x-model="bulkCsvText" rows="4" placeholder="A1, 132.5&#10;B2, 88.0" class="mt-2 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900"></textarea>
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <button type="button" @click="applyBulkCsv()" class="rounded-lg bg-slate-800 px-3 py-2 text-xs font-semibold text-white hover:bg-slate-900">Fill from CSV</button>
                                <span class="text-xs text-slate-600 dark:text-slate-300" x-show="bulkCsvMessage" x-text="bulkCsvMessage"></span>
                            </div>
                        </details>
                        <p class="text-sm font-semibold text-rose-600" x-show="bulkFlaggedCount() > 0" x-cloak>Flagged: <span x-text="bulkFlaggedCount()"></span> unit(s) have a current reading lower than the previous reading. Fix the reading or tick "Meter reset" for that unit.</p>
                        <div x-ref="bulkReadingsRoot" x-init="$nextTick(() => updateBulkFilledCount())" class="max-h-[48vh] overflow-auto rounded-xl border border-slate-200 dark:border-slate-700">
                            <table class="w-full min-w-[720px] border-collapse text-sm [&_th]:border-b [&_th]:border-slate-200 [&_td]:border-b [&_td]:border-slate-100 dark:[&_th]:border-slate-700 dark:[&_td]:border-slate-700">
                                <thead class="sticky top-0 z-10 bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-800 dark:text-slate-300"><tr><th class="px-3 py-2">Unit</th><th class="px-3 py-2">Previous</th><th class="px-3 py-2">Current reading</th><th class="px-3 py-2">Meter reset</th></tr></thead>
                                <tbody>
                                    @foreach ($waterUnitOptions as $unit)
                                        <tr x-show="Number(selectedWaterPropertyId) === {{ (int) $unit['property_id'] }} && bulkRowVisible(@js($unit['label']))" x-cloak :class="{ 'bg-emerald-50/60 dark:bg-emerald-900/10': isReadingRecorded({{ (int) $unit['id'] }}) && !bulkRowFlagged({{ (int) $unit['id'] }}), 'bg-rose-50 dark:bg-rose-900/20': bulkRowFlagged({{ (int) $unit['id'] }}) }">
                                            <td class="px-3 py-2 font-medium text-slate-700 dark:text-slate-200">{{ $unit['label'] }}<span x-show="isReadingRecorded({{ (int) $unit['id'] }})" class="ml-1 text-[10px] font-semibold uppercase text-emerald-700">recorded</span></td>
                                            <td class="px-3 py-2"><input type="number" step="0.001" min="0" name="previous_readings[{{ (int) $unit['id'] }}]" data-water-bulk-prev="{{ (int) $unit['id'] }}" x-model="bulkPrevious['{{ (int) $unit['id'] }}']" value="{{ old('previous_readings.'.(int) $unit['id']) }}" readonly class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm read-only:bg-slate-100 dark:border-slate-600 dark:bg-gray-900" />@error('previous_readings.'.(int) $unit['id'])<span class="mt-1 block text-xs text-rose-600">{{ $message }}</span>@enderror</td>
                                            <td class="px-3 py-2"><input type="number" step="0.001" min="0" name="current_readings[{{ (int) $unit['id'] }}]" data-bulk-current data-unit-id="{{ (int) $unit['id'] }}" x-model="bulkCurrent['{{ (int) $unit['id'] }}']" value="{{ old('current_readings.'.(int) $unit['id']) }}" @input="updateBulkFilledCount()" :disabled="isReadingRecorded({{ (int) $unit['id'] }})" :class="{ 'border-rose-400 bg-rose-50': bulkRowFlagged({{ (int) $unit['id'] }}) }" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm disabled:bg-slate-100 dark:border-slate-600 dark:bg-gray-900" placeholder="Reading" />@error('current_readings.'.(int) $unit['id'])<span class="mt-1 block text-xs text-rose-600">{{ $message }}</span>@enderror<span x-show="bulkRowFlagged({{ (int) $unit['id'] }})" x-cloak class="mt-1 block text-xs font-semibold text-rose-600">Lower than previous. Fix the reading or tick Meter reset.</span></td>
                                            <td class="px-3 py-2 text-center"><input type="checkbox" name="is_meter_reset[{{ (int) $unit['id'] }}]" value="1" x-model="bulkReset['{{ (int) $unit['id'] }}']" :disabled="isReadingRecorded({{ (int) $unit['id'] }})" class="h-4 w-4 rounded" aria-label="Meter reset for {{ $unit['label'] }}" /></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-100 pt-3 dark:border-slate-700">
                            <span class="text-xs font-semibold text-rose-600" x-show="bulkFlaggedCount() > 0" x-cloak x-text="`${bulkFlaggedCount()} flagged`"></span>
                            <button type="submit" :disabled="!hasSelectedWaterProperty() || bulkFlaggedCount() > 0" class="min-h-[44px] rounded-lg bg-indigo-700 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-800 disabled:cursor-not-allowed disabled:bg-slate-400">Save bulk readings</button>
                        </div>
                    </form>
                </x-property.modal>
                @include('property.agent.revenue.utilities._readings_list')
            </div>
            @endif
            @if ($utilityActiveTab === 'billing')
            <div class="space-y-4">
    @if (! empty($opsKpis))
        <x-property.utility.compact-kpi-strip :items="$opsKpis" />
    @endif
    @include('property.v2.agent.revenue.utilities._tab_overview')
    <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-3">
        <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Create utility bills</h3>
        <div class="grid gap-3 lg:grid-cols-3">
            <form method="post" action="{{ route('property.revenue.utilities.water_invoices.generate') }}" class="flex flex-wrap items-end gap-2 rounded-xl border border-slate-200 p-3">
                @csrf
                <div><label class="block text-xs text-slate-500">Billing month</label><input type="month" name="billing_month" required class="mt-1 rounded-lg border border-slate-200 text-sm px-3 py-2" /></div>
                <div><label class="block text-xs text-slate-500">Due date</label><input type="date" name="due_date" required class="mt-1 rounded-lg border border-slate-200 text-sm px-3 py-2" /></div>
                <button type="submit" class="rounded-lg bg-emerald-600 px-3 py-2 text-sm font-medium text-white hover:bg-emerald-700">Generate water invoices</button>
            </form>
            <form method="post" action="{{ route('property.revenue.utilities.invoices.generate') }}" class="flex flex-wrap items-end gap-2 rounded-xl border border-slate-200 p-3">
                @csrf
                <div><label class="block text-xs text-slate-500">Billing month</label><input type="month" name="billing_month" required class="mt-1 rounded-lg border border-slate-200 text-sm px-3 py-2" /></div>
                <div><label class="block text-xs text-slate-500">Due date</label><input type="date" name="due_date" required class="mt-1 rounded-lg border border-slate-200 text-sm px-3 py-2" /></div>
                <button type="submit" class="rounded-lg bg-violet-600 px-3 py-2 text-sm font-medium text-white hover:bg-violet-700">Generate utility invoices</button>
            </form>
            <form method="post" action="{{ route('property.revenue.utilities.water_penalties.apply') }}" class="flex items-end rounded-xl border border-slate-200 p-3">
                @csrf
                <button type="button" @click="openPenaltyPreview()" class="rounded-lg bg-amber-100 border border-amber-300 px-3 py-2 text-sm font-semibold text-amber-900 hover:bg-amber-200 min-h-[44px]">Preview penalties</button>
                <button type="submit" class="rounded-lg bg-amber-600 px-3 py-2 text-sm font-semibold text-white hover:bg-amber-700 min-h-[44px]" data-swal-confirm="Apply overdue water penalties now?">Apply penalties</button>
            </form>
        </div>
    </div>
    @include('property.agent.revenue.utilities._water_rate_adjustments')
            </div>
            @endif
            @if ($utilityActiveTab === 'standing')
            <div class="space-y-4">
                @include('property.agent.revenue.utilities._standing_register')
            </div>
            @endif
            @if ($utilityActiveTab === 'charges')
            <div class="space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Utility charges</h3>
                    <button type="button" @click="showAddChargeForm = true" class="inline-flex min-h-[44px] items-center gap-2 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i> Add utility charge
                    </button>
                </div>
                <x-property.modal show="showAddChargeForm" close="showAddChargeForm = false" name="utility-charge-create" title="Add utility charge" max-width="2xl">
                <form method="post" action="{{ route('property.revenue.utilities.store') }}" x-ref="addChargeForm" class="space-y-3">
            @csrf
            <input type="hidden" name="utility_charge_form" value="1" />
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Charge type</label>
                    <select name="charge_type" @change="syncChargeDefaults()" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                        <option value="other" @selected(old('charge_type') === 'other')>Other</option>
                        <option value="water" @selected(old('charge_type') === 'water')>Water</option>
                        <option value="electricity" @selected(old('charge_type') === 'electricity')>Electricity</option>
                        <option value="service" @selected(old('charge_type') === 'service')>Service</option>
                        <option value="garbage" @selected(old('charge_type') === 'garbage')>Garbage</option>
                    </select>
                    @error('charge_type')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Billing month</label>
                    <input type="month" name="billing_month" value="{{ old('billing_month') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Property</label>
                <select x-model.number="selectedChargePropertyId" @change="syncUnitSelection('charge')" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    <option value="">Select property...</option>
                    <template x-for="property in properties" :key="'charge-property-' + property.id">
                        <option :value="property.id" x-text="property.name"></option>
                    </template>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Unit</label>
                <select name="property_unit_id" x-model.number="selectedChargeUnitId" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    <option value="">Select unit...</option>
                    <template x-for="unit in filteredUnits(selectedChargePropertyId)" :key="'charge-unit-' + unit.id">
                        <option :value="unit.id" x-text="unit.label"></option>
                    </template>
                </select>
                @error('property_unit_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Label</label>
                <input type="text" name="label" value="{{ old('label') }}" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="e.g. Water / Service charge" />
                @error('label')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div class="grid gap-3 sm:grid-cols-3">
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Units consumed</label>
                    <input type="number" name="units_consumed" value="{{ old('units_consumed') }}" step="0.001" min="0" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Usage units" />
                    @error('units_consumed')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Rate / unit</label>
                    <input type="number" name="rate_per_unit" value="{{ old('rate_per_unit') }}" step="0.01" min="0" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    @error('rate_per_unit')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Fixed charge</label>
                    <input
                        type="number"
                        name="fixed_charge"
                        value="{{ old('fixed_charge') }}"
                        step="0.01"
                        min="0"
                        :disabled="selectedChargeTemplateMode() === 'rate_only'"
                        class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white disabled:bg-slate-100 dark:bg-gray-900 text-sm px-3 py-2"
                    />
                    @error('fixed_charge')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400" x-text="fixedChargeHelpText()"></p>
                </div>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Amount ({{ $workspaceCurrency }})</label>
                <input type="number" name="amount" value="{{ old('amount') }}" step="0.01" min="0" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">If usage/rate is entered, amount is calculated as (units × rate) + fixed.</p>
                @error('amount')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Notes</label>
                <input type="text" name="notes" value="{{ old('notes') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                @error('notes')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Save charge</button>
        </form>
                </x-property.modal>
                @include('property.agent.revenue.utilities._charges_list')
            </div>
            @endif
            <x-property.utility.penalty-preview-modal />
        </div>
