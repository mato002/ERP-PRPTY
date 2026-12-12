@php
    $showPenaltyFormByDefault = $errors->any() || old('editing_rule_id') !== null;
    $defaultPenaltyForm = [
        'name' => old('name', 'Late payment penalty'),
        'propertyId' => old('property_id', ''),
        'unitId' => old('unit_id', ''),
        'graceDays' => old('grace_days', 5),
        'formula' => old('formula', 'percent_of_rent'),
        'baseScope' => old('base_scope', 'rent_only'),
        'percent' => old('percent', 10),
        'amount' => old('amount', ''),
        'compoundingMode' => old('compounding_mode', 'simple'),
        'cap' => old('cap', ''),
        'minimumBalance' => old('minimum_balance', ''),
        'cumulativeCap' => old('cumulative_cap', ''),
        'effectiveFrom' => old('effective_from', ''),
        'isActive' => (bool) old('is_active', true),
    ];
$penaltyModalState = [
    'showPenaltyForm' => $showPenaltyFormByDefault,
    'editingPenaltyRuleId' => old('editing_rule_id'),
    'penaltyForm' => $defaultPenaltyForm,
];
@endphp
<x-property.workspace
    :legacy-toolbar="false"
    :show-search="false"
    title="Late payment penalties"
    subtitle="Set how much to charge when rent is paid after the due date, with optional property or unit scope."
    back-route="property.revenue.index"
    :stats="$stats"
    :columns="$columns"
    :table-rows="$tableRows"
    empty-title="No late payment rules yet"
    empty-hint="Add a rule to say how much to charge after the rent due date."
>
    <x-slot name="pageModalsAttributes" x-data="{!! \Illuminate\Support\Js::from($penaltyModalState) !!}"></x-slot>

    <x-slot name="actions">
        <button
            type="button"
            class="inline-flex items-center justify-center gap-2 rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700"
            data-property-modal-open="showPenaltyForm" @click="editingPenaltyRuleId = null; penaltyForm = @js($defaultPenaltyForm); showPenaltyForm = true"
        >
            <i class="fa-solid fa-percent" aria-hidden="true"></i>
            <span>Add late payment rule</span>
        </button>
    </x-slot>

    <x-slot name="modals">
        <x-property.modal
            show="showPenaltyForm"
            close="showPenaltyForm = false"
            name="penalty-rule-create"
            title="Penalty rule"
            max-width="3xl"
        >
        <form
            method="post"
            :action="editingPenaltyRuleId ? @js(route('property.revenue.penalties.update', ['penalty_rule' => '__RULE__'])).replace('__RULE__', editingPenaltyRuleId) : @js(route('property.revenue.penalties.store'))"
            class="space-y-4"
        >
            @if ($errors->any())
                <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800" role="alert">{{ $errors->first() }}</div>
            @endif
            @csrf
            <input type="hidden" name="_method" value="PUT" :disabled="!editingPenaltyRuleId" />
            <input type="hidden" name="editing_rule_id" x-model="editingPenaltyRuleId" :disabled="!editingPenaltyRuleId" />
            <input type="hidden" name="scope" value="global" />
            <input type="hidden" name="trigger_event" value="days_after_due" />
            <p class="text-sm text-slate-600 dark:text-slate-300 sm:col-span-2">Choose where the rule applies. The lease grace period overrides this rule when set.</p>
            <p class="text-sm text-slate-600 dark:text-slate-300 sm:col-span-2">Penalty income is credited to the agency Penalty Income account (4400). It appears separately on landlord statements and is excluded from landlord settlement totals.</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Property (optional)</label>
                    <select name="property_id" x-ref="penaltyProperty" x-model="penaltyForm.propertyId" @change="penaltyForm.unitId = ''; $refs.penaltyUnit.value = ''; $refs.penaltyUnit.dispatchEvent(new Event('change', { bubbles: true }))" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                        <option value="">All properties</option>
                        @foreach ($properties as $property)
                            <option value="{{ $property->id }}">{{ $property->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Unit (optional)</label>
                    <select name="unit_id" x-ref="penaltyUnit" x-model="penaltyForm.unitId" x-effect="$refs.penaltyUnit.querySelectorAll('option[data-property-id]').forEach(option => option.hidden = !!penaltyForm.propertyId && option.dataset.propertyId !== String(penaltyForm.propertyId))" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                        <option value="">All units in selected property</option>
                        @foreach ($penaltyUnits as $unit)
                            <option value="{{ $unit->id }}" data-property-id="{{ $unit->property_id }}" @selected((string) old('unit_id') === (string) $unit->id)>{{ $unit->property?->name }} / {{ $unit->label }}</option>
                        @endforeach
                    </select>
                    @error('unit_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Rule name</label>
                    <input type="text" name="name" x-model="penaltyForm.name" required placeholder="Late payment penalty" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Days to wait after the due date</label>
                    <input type="number" name="grace_days" x-model="penaltyForm.graceDays" required min="0" max="365" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    <p class="mt-1 text-[11px] text-slate-500">5 days means a rent payment due on the 5th can be charged from the 10th.</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">How to calculate</label>
                    <select name="formula" x-model="penaltyForm.formula" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                        @foreach (\App\Models\PmPenaltyRule::formulaOptions() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="penaltyForm.formula !== 'flat'" x-cloak>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Percentage applies to</label>
                    <select name="base_scope" x-model="penaltyForm.baseScope" :required="penaltyForm.formula !== 'flat'" :disabled="penaltyForm.formula === 'flat'" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                        @foreach (\App\Models\PmPenaltyRule::baseScopeOptions() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div x-show="penaltyForm.formula !== 'flat'" x-cloak>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400" x-text="penaltyForm.baseScope === 'invoice_balance' ? 'Percent of total unpaid invoice' : 'Percent of unpaid rent'"></label>
                    <input type="number" name="percent" x-model="penaltyForm.percent" :required="penaltyForm.formula !== 'flat'" :disabled="penaltyForm.formula === 'flat'" step="0.01" min="0" max="100" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    <p class="mt-1 text-[11px] text-slate-500">The calculation uses the remaining unpaid balance after payments.</p>
                </div>
                <div x-show="penaltyForm.formula === 'flat' || penaltyForm.formula === 'percent_plus_flat'" x-cloak>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Fixed amount ({{ $workspaceCurrency }})</label>
                    <input type="number" name="amount" x-model="penaltyForm.amount" :required="penaltyForm.formula === 'flat' || penaltyForm.formula === 'percent_plus_flat'" step="0.01" min="0" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">When to charge</label>
                    <select name="compounding_mode" x-model="penaltyForm.compoundingMode" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                        @foreach (\App\Models\PmPenaltyRule::compoundingOptions() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-[11px] text-slate-500" x-text="penaltyForm.compoundingMode === 'daily_compound' ? 'Adds a charge each overdue day; the amount can grow quickly.' : (penaltyForm.compoundingMode === 'one_shot' ? 'Applies once to this invoice, even if it stays overdue.' : 'Applies one time after the grace period; it does not repeat.')"></p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Don't charge more than ({{ $workspaceCurrency }}) (optional)</label>
                    <input type="number" name="cap" x-model="penaltyForm.cap" step="0.01" min="0" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    <p class="mt-1 text-[11px] text-slate-500">Leave blank for no limit on one charge.</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Ignore balances below ({{ $workspaceCurrency }}) (optional)</label>
                    <input type="number" name="minimum_balance" x-model="penaltyForm.minimumBalance" step="0.01" min="0" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Total limit on one bill ({{ $workspaceCurrency }}) (optional)</label>
                    <input type="number" name="cumulative_cap" x-model="penaltyForm.cumulativeCap" step="0.01" min="0" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    <p class="mt-1 text-[11px] text-slate-500">Leave blank if later charges on the same bill can keep adding up.</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Start using this rule from (optional)</label>
                    <input type="date" name="effective_from" x-model="penaltyForm.effectiveFrom" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                </div>
                <div class="flex items-center gap-2 pt-6">
                    <input type="hidden" name="is_active" value="0" />
                    <input type="checkbox" name="is_active" value="1" x-model="penaltyForm.isActive" class="rounded border-slate-300 text-blue-600" />
                    <span class="text-sm text-slate-700 dark:text-slate-300">Use this rule</span>
                </div>
            </div>
            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700" x-text="editingPenaltyRuleId ? 'Update rule' : 'Save rule'"></button>
        </form>
        </x-property.modal>
    </x-slot>

    <x-slot name="toolbar">
        @include('property.agent.partials.filter_toolbars.penalties', [
            'filters' => $filters,
            'scopes' => $scopes ?? [],
        ])
    </x-slot>

    <div class="space-y-2">
        <p class="text-xs font-medium text-slate-600 dark:text-slate-400">Manage rules</p>
        <ul class="flex flex-wrap gap-2">
            @foreach ($penaltyRules as $rule)
                <li class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white p-1">
                    <button type="button" class="rounded-md px-2 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-50" @click="editingPenaltyRuleId = {{ (int) $rule->id }}; penaltyForm = @js(['name' => $rule->name, 'propertyId' => (string) ($rule->property_id ?? ''), 'unitId' => (string) ($rule->unit_id ?? ''), 'graceDays' => (int) $rule->grace_days, 'formula' => $rule->formula, 'baseScope' => $rule->base_scope ?? 'rent_only', 'percent' => $rule->percent, 'amount' => $rule->amount, 'compoundingMode' => $rule->compounding_mode, 'cap' => $rule->cap, 'minimumBalance' => $rule->minimum_balance, 'cumulativeCap' => $rule->cumulative_cap, 'effectiveFrom' => $rule->effective_from?->format('Y-m-d') ?? '', 'isActive' => (bool) $rule->is_active]); showPenaltyForm = true">Edit {{ $rule->name }}</button>
                    <form method="post" action="{{ route('property.revenue.penalties.destroy', $rule) }}" data-swal-confirm="Delete this rule?" class="inline">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rounded-lg border border-red-200 dark:border-red-900/50 px-2 py-1 text-xs text-red-700 dark:text-red-300 hover:bg-red-50 dark:hover:bg-red-950/30">{{ $rule->name }} ×</button>
                    </form>
                </li>
            @endforeach
        </ul>
    </div>
    <section class="mt-5 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
        <h2 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Recent rent penalties</h2>
        <div class="mt-3 divide-y divide-slate-100 dark:divide-slate-800">
            @forelse (($penaltyApplications ?? collect()) as $application)
                <div class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                    <div>
                        <span class="font-medium">{{ $application->invoice?->invoice_no ?? 'Invoice' }}</span>
                        <span class="ml-2 text-slate-500">{{ $workspaceCurrency }} {{ number_format((float) $application->amount, 2) }} · {{ optional($application->applied_at)->format('Y-m-d') }}</span>
                        @if ($application->reversed_at)
                            <span class="ml-2 text-amber-700">Waived: {{ $application->reversal_reason }}</span>
                        @endif
                    </div>
                    @if (! $application->reversed_at)
                        <form method="post" action="{{ route('property.revenue.rent_penalties.reverse') }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <input type="hidden" name="application_id" value="{{ $application->id }}" />
                            <input type="text" name="reason" required minlength="5" maxlength="500" placeholder="Reason for waiver" class="rounded-lg border border-slate-200 px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-950" />
                            <button type="submit" class="rounded-lg border border-amber-300 px-2 py-1 text-xs font-medium text-amber-800 hover:bg-amber-50">Waive</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="py-3 text-sm text-slate-500">No rent penalties have been applied.</p>
            @endforelse
        </div>
    </section>
    <x-slot name="footer">
        @isset($paginator)
            <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-600">
                    Showing {{ $paginator->firstItem() ?? 0 }}-{{ $paginator->lastItem() ?? 0 }} of {{ $paginator->total() }} rule(s)
                </p>
                {{ $paginator->links() }}
            </div>
        @endisset
    </x-slot>
</x-property.workspace>
