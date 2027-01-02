@props([
    'agreedPayDay' => null,
    'agreedPayNotes' => null,
    'settlementBasis' => 'collected',
    'commissionBasis' => \App\Models\PropertyPortalSetting::getWorkspaceValue('commission_default_basis', 'rent_only'),
    'providerCostPayer' => 'agency',
    'advancesAllowed' => true,
    'remitRent' => true,
    'remitWater' => true,
    'remitGarbage' => true,
    'remitServiceCharge' => true,
    'commissionRent' => true,
    'commissionWater' => true,
    'commissionGarbage' => true,
    'commissionServiceCharge' => true,
    'repairPolicy' => 'landlord_auto_deduct',
    'collectionMode' => 'agency_collects',
    'commissionType' => 'percentage',
    'fixedCommissionAmount' => 0,
    'compact' => false,
])

<div @class(['space-y-3', 'sm:grid sm:grid-cols-2 sm:gap-3 sm:space-y-0' => ! $compact])>
    @if ($compact)
        <input type="hidden" name="agreed_pay_notes" value="{{ old('agreed_pay_notes', $agreedPayNotes) }}" />
    @endif
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Landlord payment basis</label>
        <select name="settlement_basis" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
            <option value="collected" @selected(old('settlement_basis', $settlementBasis) === 'collected')>Rent and charges collected</option>
            <option value="guaranteed_rent" @selected(old('settlement_basis', $settlementBasis) === 'guaranteed_rent')>Agreed rent, including vacant units</option>
        </select>
    </div>
    <div class="sm:col-span-2 rounded-lg border border-slate-200 p-3">
        <p class="mb-2 text-xs font-semibold">Charge routing</p>
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach ([['rent', 'Rent', $remitRent, $commissionRent], ['water', 'Water', $remitWater, $commissionWater], ['garbage', 'Garbage', $remitGarbage, $commissionGarbage], ['service_charge', 'Service charge', $remitServiceCharge, $commissionServiceCharge]] as [$key, $label, $remitted, $commissioned])
                <div class="grid grid-cols-2 gap-2 text-xs">
                    <label class="flex items-center gap-2"><input type="hidden" name="remit_{{ $key }}" value="0"><input type="checkbox" name="remit_{{ $key }}" value="1" @checked((bool) old('remit_'.$key, $remitted))> Remit {{ strtolower($label) }}</label>
                    <label class="flex items-center gap-2"><input type="hidden" name="commission_{{ $key }}" value="0"><input type="checkbox" name="commission_{{ $key }}" value="1" @checked((bool) old('commission_'.$key, $commissioned))> Commission {{ strtolower($label) }}</label>
                </div>
            @endforeach
        </div>
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Repair policy</label>
        <select name="repair_policy" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
            <option value="landlord_auto_deduct" @selected(old('repair_policy', $repairPolicy) === 'landlord_auto_deduct')>Landlord bears repairs; auto-deduct</option>
            <option value="landlord_requires_approval" @selected(old('repair_policy', $repairPolicy) === 'landlord_requires_approval')>Landlord bears repairs after approval</option>
            <option value="agency_absorbs" @selected(old('repair_policy', $repairPolicy) === 'agency_absorbs')>Agency absorbs repairs</option>
        </select>
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Collection mode</label>
        <select name="collection_mode" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
            <option value="agency_collects" @selected(old('collection_mode', $collectionMode) === 'agency_collects')>Agency collects rent</option>
            <option value="landlord_collects" @selected(old('collection_mode', $collectionMode) === 'landlord_collects')>Landlord collects directly</option>
        </select>
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Commission type</label>
        <select name="commission_type" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
            <option value="percentage" @selected(old('commission_type', $commissionType) === 'percentage')>Percentage</option>
            <option value="fixed_amount" @selected(old('commission_type', $commissionType) === 'fixed_amount')>Fixed monthly amount</option>
        </select>
        <input type="number" min="0" step="0.01" name="fixed_commission_amount" value="{{ old('fixed_commission_amount', $fixedCommissionAmount) }}" placeholder="Monthly amount in KES" class="mt-2 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm" />
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Service provider costs</label>
        <select name="provider_cost_payer" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
            <option value="agency" @selected(old('provider_cost_payer', $providerCostPayer) === 'agency')>Agency pays and deducts costs</option>
            <option value="landlord" @selected(old('provider_cost_payer', $providerCostPayer) === 'landlord')>Landlord pays providers</option>
        </select>
    </div>
    <div>
        <input type="hidden" name="advances_allowed" value="0" />
        <label class="mt-5 flex items-center gap-2 text-xs font-medium text-slate-600 dark:text-slate-400">
            <input type="checkbox" name="advances_allowed" value="1" @checked((bool) old('advances_allowed', $advancesAllowed)) class="rounded border-slate-300" />
            Allow advance payments
        </label>
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Agreed pay day</label>
        <select name="agreed_pay_day" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
            <option value="">Not set</option>
            @for ($day = 1; $day <= 28; $day++)
                <option value="{{ $day }}" @selected((int) old('agreed_pay_day', $agreedPayDay ?? 0) === $day)>
                    {{ $day }}{{ in_array($day % 10, [1, 2, 3], true) && ! in_array($day, [11, 12, 13], true) ? match ($day % 10) { 1 => 'st', 2 => 'nd', 3 => 'rd' } : 'th' }} of month
                </option>
            @endfor
        </select>
        @error('agreed_pay_day')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
    @unless ($compact)
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Pay schedule notes</label>
            <input
                type="text"
                name="agreed_pay_notes"
                value="{{ old('agreed_pay_notes', $agreedPayNotes) }}"
                placeholder="e.g. Pay after rent collected"
                class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2"
            />
            @error('agreed_pay_notes')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
    @endunless
</div>
