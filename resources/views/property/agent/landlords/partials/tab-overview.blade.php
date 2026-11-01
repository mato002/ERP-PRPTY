@php
    use App\Support\Property\ResponsiveTableColumns;
@endphp

@include('property.agent.landlords.partials.portal-credentials-banner', [
    'landlord' => $landlord,
    'portalCredentials' => $portalCredentials ?? null,
])

<div class="profile-beside-cards">
    <div class="profile-beside-cards__aside auto-fit-cards">
    <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-3">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Active tenants</p>
        <p class="text-lg font-semibold text-slate-900 dark:text-white tabular-nums">{{ $totals['active_tenants'] ?? 0 }}</p>
    </div>
    <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-3">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Still to pay</p>
        <p class="text-sm sm:text-lg font-semibold text-slate-900 dark:text-white tabular-nums">{{ \App\Services\Property\PropertyMoney::kes((float) (($shareToDate['pending_share'] ?? 0) > 0.009 ? $shareToDate['pending_share'] : ($totals['pending_share'] ?? 0))) }}</p>
    </div>
    <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-3">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Ledger payable</p>
        <p class="text-sm sm:text-lg font-semibold text-slate-900 dark:text-white tabular-nums">{{ \App\Services\Property\PropertyMoney::kes((float) ($portal['ledger_payable'] ?? 0)) }}</p>
    </div>
    <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-3">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Vacant units</p>
        <p class="text-lg font-semibold text-slate-900 dark:text-white tabular-nums">{{ $totals['units_vacant'] ?? 0 }}</p>
    </div>
    <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-3 col-span-2 sm:col-span-1">
        <p class="text-[11px] uppercase tracking-wide text-slate-500">Owner occupied</p>
        <p class="text-lg font-semibold text-slate-900 dark:text-white tabular-nums">{{ $totals['units_owner_occupied'] ?? 0 }}</p>
    </div>
    </div>
    <div class="profile-beside-cards__main property-compact-panel rounded-xl sm:rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 shadow-sm">
        <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Profile</h3>
        <dl class="mt-3 space-y-2 text-sm">
            <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5"><dt class="text-slate-500">Name</dt><dd class="text-slate-900 dark:text-white font-medium">{{ $landlord->name }}</dd></div>
            <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5"><dt class="text-slate-500">Email</dt><dd class="text-slate-900 dark:text-white break-all">{{ $landlord->email ?: '—' }}</dd></div>
            <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5"><dt class="text-slate-500">Phone</dt><dd class="text-slate-900 dark:text-white"><x-phone-link :value="$landlord->phone" /></dd></div>
            @php $landlordProfileCard = $landlordProfile ?? null; @endphp
            <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5"><dt class="text-slate-500">Type</dt><dd class="text-slate-900 dark:text-white">{{ $landlordProfileCard?->landlordTypeLabel() ?? '—' }}</dd></div>
            <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5"><dt class="text-slate-500">Code</dt><dd class="text-slate-900 dark:text-white">{{ $landlordProfileCard?->legacy_landlord_code ?: '—' }}</dd></div>
            <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5"><dt class="text-slate-500">ID / registration</dt><dd class="text-slate-900 dark:text-white">{{ $landlordProfileCard?->id_number ?: '—' }}</dd></div>
            <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5"><dt class="text-slate-500">KRA PIN</dt><dd class="text-slate-900 dark:text-white">{{ $landlordProfileCard?->kra_pin ?: '—' }}</dd></div>
            <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5"><dt class="text-slate-500">Address</dt><dd class="text-slate-900 dark:text-white">{{ $landlordProfileCard?->address_line ?: '—' }}</dd></div>
            <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5"><dt class="text-slate-500">Location</dt><dd class="text-slate-900 dark:text-white">{{ $landlordProfileCard?->location ?: '—' }}</dd></div>
            <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5"><dt class="text-slate-500">Bank / branch</dt><dd class="text-slate-900 dark:text-white">{{ $landlordProfileCard?->bank_name ?: '—' }}{{ $landlordProfileCard?->bank_branch ? ' · '.$landlordProfileCard->bank_branch : '' }}</dd></div>
            <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5"><dt class="text-slate-500">Account name</dt><dd class="text-slate-900 dark:text-white">{{ $landlordProfileCard?->bank_account_name ?: '—' }}</dd></div>
            <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5"><dt class="text-slate-500">Account number</dt><dd class="text-slate-900 dark:text-white">{{ $landlordProfileCard?->bank_account ?: '—' }}</dd></div>
            <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5"><dt class="text-slate-500">M-Pesa payout</dt><dd class="text-slate-900 dark:text-white"><x-phone-link :value="$landlordProfileCard?->mpesa_phone" /></dd></div>
            <div class="flex flex-col sm:flex-row sm:justify-between gap-0.5"><dt class="text-slate-500">Ownership total</dt><dd class="text-slate-900 dark:text-white tabular-nums">{{ number_format((float) ($totals['ownership_sum'] ?? 0), 2) }}%</dd></div>
        </dl>
    </div>
    <div class="property-compact-panel rounded-xl sm:rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 shadow-sm">
        <h3 class="text-sm font-semibold text-slate-900 dark:text-white">At a glance</h3>
        <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">Use the workspace tabs above to drill into properties, units, commission, settlements, ledger, and printable statements — all scoped to this landlord.</p>
        <div class="mt-3 flex flex-wrap gap-2">
            <a href="{{ route('property.landlords.show', ['landlord' => $landlord->id, 'tab' => 'properties'] + array_filter(['month' => $monthValue ?? '', 'fy' => $fyValue ?? '']), false) }}" data-turbo-frame="property-main" class="text-xs font-semibold text-indigo-700 hover:underline">Properties →</a>
            <a href="{{ route('property.landlords.show', ['landlord' => $landlord->id, 'tab' => 'units'] + array_filter(['month' => $monthValue ?? '', 'fy' => $fyValue ?? '']), false) }}" data-turbo-frame="property-main" class="text-xs font-semibold text-indigo-700 hover:underline">Units →</a>
            <a href="{{ route('property.landlords.show', ['landlord' => $landlord->id, 'tab' => 'settlements'] + array_filter(['month' => $monthValue ?? '', 'fy' => $fyValue ?? '']), false) }}" data-turbo-frame="property-main" class="text-xs font-semibold text-indigo-700 hover:underline">Settlements →</a>
        </div>
    </div>
</div>

@include('property.agent.landlords.partials.responsive-table-section', [
    'title' => 'Portfolio snapshot ('.$sharePeriodHint.')',
    'columns' => $portfolioColumns,
    'rows' => array_slice($portfolioRows, 0, 5),
    'rowExpansions' => array_slice($portfolioExpansions ?? [], 0, 5),
    'columnConfig' => ResponsiveTableColumns::landlordPortfolio(),
    'emptyTitle' => 'No linked properties',
    'emptyHint' => 'Attach this landlord from the property list.',
    'tableMinWidth' => '960px',
])

@if (count($portfolioRows) > 5)
    <p class="text-sm text-slate-600"><a href="{{ route('property.landlords.show', ['landlord' => $landlord->id, 'tab' => 'properties'] + array_filter(['month' => $monthValue ?? '', 'fy' => $fyValue ?? '']), false) }}" data-turbo-frame="property-main" class="font-medium text-indigo-700 hover:underline">View all {{ count($portfolioRows) }} properties →</a></p>
@endif

<section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div><h3 class="text-sm font-semibold text-slate-900 dark:text-white">Recent portfolio collections</h3><p class="mt-1 text-xs text-slate-500">{{ $periodLabel ?? $sharePeriodHint }} · {{ \App\Services\Property\PropertyMoney::kes((float) ($collectionsTotal ?? 0)) }} collected</p></div>
        <a href="{{ route('property.landlords.show', ['landlord' => $landlord->id, 'tab' => 'collections'] + array_filter(['month' => $monthValue ?? '', 'fy' => $fyValue ?? '']), false) }}" data-turbo-frame="property-main" class="text-xs font-semibold text-indigo-700 hover:underline">All collections →</a>
    </div>
    <div class="mt-3 overflow-x-auto">
        <table class="min-w-full text-left text-sm">
            <thead class="text-xs uppercase tracking-wide text-slate-500"><tr><th class="py-2 pr-3">Date</th><th class="py-2 pr-3">Property / unit</th><th class="py-2 pr-3">Tenant</th><th class="py-2 pr-3">Channel / reference</th><th class="py-2 text-right">Amount</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse (($recentCollections ?? collect())->take(8) as $collection)
                    <tr><td class="py-2 pr-3 whitespace-nowrap">{{ $collection->paid_at ? \Illuminate\Support\Carbon::parse($collection->paid_at)->format('Y-m-d H:i') : '—' }}</td><td class="py-2 pr-3">{{ $collection->property_name }}<span class="block text-xs text-slate-500">{{ $collection->unit_label }}</span></td><td class="py-2 pr-3">{{ $collection->tenant_name ?: '—' }}</td><td class="py-2 pr-3">{{ strtoupper((string) ($collection->channel ?? '—')) }}<span class="block font-mono text-xs text-slate-500">{{ $collection->external_ref ?: '—' }}</span></td><td class="py-2 text-right tabular-nums font-medium">{{ \App\Services\Property\PropertyMoney::kes((float) $collection->amount) }}</td></tr>
                @empty
                    <tr><td colspan="5" class="py-5 text-center text-slate-500">No collections recorded in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
