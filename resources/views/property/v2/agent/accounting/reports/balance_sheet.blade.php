<x-property.workspace
    title="Balance sheet"
    subtitle="Assets, liabilities, and equity as at selected date."
    back-route="property.accounting.index"
    :stats="[
        ['label' => 'Assets', 'value' => \App\Services\Property\PropertyMoney::kes((float) $assets), 'hint' => 'As at '.$asAt],
        ['label' => 'Liabilities', 'value' => \App\Services\Property\PropertyMoney::kes((float) $liabilities), 'hint' => 'As at '.$asAt],
        ['label' => 'Equity', 'value' => \App\Services\Property\PropertyMoney::kes((float) $equity), 'hint' => 'As at '.$asAt],
    ]"
    :columns="[]"
    :table-rows="[]"
>
    <x-slot name="toolbar">
        <form method="get" action="{{ route('property.accounting.reports.balance_sheet') }}" class="flex gap-2">
            <input type="date" name="as_at" value="{{ $asAt }}" class="rounded-lg border border-slate-200 px-3 py-2 text-sm" />
            <button type="submit" class="rounded-lg border border-slate-200 px-3 py-2 text-sm">Apply</button>
        </form>
    </x-slot>
    <div class="grid gap-4 md:grid-cols-3">
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs text-slate-500">Assets</p>
            <p class="mt-1 text-xl font-semibold text-slate-900">{{ \App\Services\Property\PropertyMoney::kes((float) $assets) }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs text-slate-500">Liabilities</p>
            <p class="mt-1 text-xl font-semibold text-slate-900">{{ \App\Services\Property\PropertyMoney::kes((float) $liabilities) }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <p class="text-xs text-slate-500">Equity</p>
            <p class="mt-1 text-xl font-semibold text-slate-900">{{ \App\Services\Property\PropertyMoney::kes((float) $equity) }}</p>
        </div>
    </div>
    @if (isset($trustBalances))
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border border-indigo-200 bg-indigo-50 p-4"><p class="text-xs font-semibold text-indigo-800">Landlord payable liability</p><p class="mt-1 text-xl font-bold text-indigo-950">{{ \App\Services\Property\PropertyMoney::kes((float) $trustBalances['landlord_payable']) }}</p></div>
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4"><p class="text-xs font-semibold text-amber-800">Tenant deposit liability</p><p class="mt-1 text-xl font-bold text-amber-950">{{ \App\Services\Property\PropertyMoney::kes((float) $trustBalances['tenant_deposit_liability']) }}</p></div>
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4"><p class="text-xs font-semibold text-emerald-800">Agency earned revenue · month</p><p class="mt-1 text-xl font-bold text-emerald-950">{{ \App\Services\Property\PropertyMoney::kes((float) $trustBalances['agency_earned_revenue']) }}</p></div>
            <div class="rounded-xl border border-sky-200 bg-sky-50 p-4"><p class="text-xs font-semibold text-sky-800">Trust cash available after deposits</p><p class="mt-1 text-xl font-bold text-sky-950">{{ \App\Services\Property\PropertyMoney::kes((float) $trustBalances['cash_available_after_deposits']) }}</p></div>
        </div>
    @endif
    <div class="rounded-xl border border-blue-200 bg-blue-50 p-3 text-sm text-blue-900">
        What is happening: accounting position as at selected date. What needs action: investigate large swings via trial balance and journal entries.
    </div>
</x-property.workspace>

