<x-property.workspace
    :title="$property->name"
    back-route="property.landlord.properties"
    :columns="$columns"
    :table-rows="$tableRows"
    empty-title="No units"
    empty-hint=""
>
    @if ($management)
        <div class="mb-4 grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-2 dark:border-slate-700 dark:bg-gray-800/70">
            <div>
                <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Managing company</p>
                <p class="mt-1 break-words text-sm font-semibold text-slate-900 dark:text-white">{{ $management['company'] }}</p>
            </div>
            <div>
                <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Managing agent</p>
                <p class="mt-1 break-words text-sm text-slate-800 dark:text-slate-200">{{ $management['agent'] }}</p>
            </div>
        </div>
    @endif

    <x-slot name="actions">
        <a
            href="{{ route('property.landlord.reports.income', ['property_id' => $property->id]) }}"
            class="inline-flex items-center justify-center rounded-xl border border-slate-200 dark:border-slate-600 px-3 py-2 text-sm text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50 w-full sm:w-auto"
        >Income</a>
        <a
            href="{{ route('property.landlord.maintenance', ['property_id' => $property->id]) }}"
            class="inline-flex items-center justify-center rounded-xl border border-slate-200 dark:border-slate-600 px-3 py-2 text-sm text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50 w-full sm:w-auto"
        >Maintenance</a>
        <a
            href="{{ route('property.landlord.reports.statement', ['property_id' => $property->id]) }}"
            class="inline-flex items-center justify-center rounded-xl border border-slate-200 dark:border-slate-600 px-3 py-2 text-sm text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50 w-full sm:w-auto"
        >Statement</a>
    </x-slot>
</x-property.workspace>
