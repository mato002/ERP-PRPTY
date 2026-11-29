<div class="flex items-center gap-2 whitespace-nowrap">
    <a href="{{ route('property.landlord.properties.show', $propertyId) }}" data-turbo-frame="property-main" class="inline-flex min-h-[38px] items-center justify-center rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800">View</a>
    <x-property.action-menu label="More" width="w-44">
        <a href="{{ route('property.landlord.reports.index', ['panel' => 'income', 'property_id' => $propertyId]) }}" data-turbo-frame="property-main" class="block px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700/50">Income report</a>
        <a href="{{ route('property.landlord.reports.index', ['panel' => 'statement', 'property_id' => $propertyId]) }}" data-turbo-frame="property-main" class="block px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700/50">Ledger</a>
        <a href="{{ route('property.landlord.maintenance', ['property_id' => $propertyId]) }}" data-turbo-frame="property-main" class="block px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700/50">Maintenance</a>
    </x-property.action-menu>
</div>
