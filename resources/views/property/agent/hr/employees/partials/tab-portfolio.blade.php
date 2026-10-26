@if ($canManage ?? false)
    <div class="property-compact-panel rounded-xl sm:rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 sm:p-5 shadow-sm max-w-3xl">
        <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Assign properties</h3>
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Select one or more properties for this employee. Use Select all to assign the full available portfolio.</p>
        @if (($unassignedProperties ?? []) === [])
            <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">Every property in this company is already linked to this employee.</p>
        @else
            <form method="post" action="{{ route('property.hr.employees.properties.assign', $employee, false) }}" class="mt-3 space-y-3" data-property-bulk-assign>
                @csrf
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label class="inline-flex min-h-[40px] items-center gap-2 text-sm font-semibold text-slate-700 dark:text-slate-200">
                        <input type="checkbox" data-property-select-all class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        Select all available properties ({{ count($unassignedProperties) }})
                    </label>
                    <span class="text-xs text-slate-500 dark:text-slate-400">You can choose specific properties below.</span>
                </div>
                <div class="max-h-64 overflow-y-auto rounded-lg border border-slate-200 dark:border-slate-700 divide-y divide-slate-100 dark:divide-slate-700">
                    @foreach ($unassignedProperties as $property)
                        <label class="flex min-h-[44px] cursor-pointer items-center gap-3 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700/40">
                            <input type="checkbox" name="property_ids[]" value="{{ $property['id'] }}" data-property-option class="rounded border-slate-300 text-blue-600 focus:ring-blue-500" @checked(in_array((string) $property['id'], (array) old('property_ids', []), true))>
                            <span>{{ $property['name'] }}@if ($property['city'] !== '—') <span class="text-slate-500 dark:text-slate-400">— {{ $property['city'] }}</span>@endif</span>
                        </label>
                    @endforeach
                </div>
                @error('property_ids')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                @error('property_ids.*')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                @error('property_id')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                <button type="submit" class="inline-flex min-h-[44px] items-center justify-center rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-blue-700">Assign selected</button>
            </form>
        @endif
    </div>
@endif

<div class="overflow-x-auto w-full min-w-0 property-compact-panel rounded-xl sm:rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 shadow-sm">
    <table class="min-w-full border-collapse text-sm [&_th]:border [&_th]:border-slate-200 [&_td]:border [&_td]:border-slate-200 dark:[&_th]:border-slate-700 dark:[&_td]:border-slate-700">
        <thead class="bg-slate-50 dark:bg-slate-900/60 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">
            <tr>
                <th class="px-3 sm:px-4 py-3 whitespace-nowrap">Property</th>
                <th class="px-3 sm:px-4 py-3 whitespace-nowrap">City</th>
                <th class="px-3 sm:px-4 py-3 whitespace-nowrap">Units</th>
                <th class="px-3 sm:px-4 py-3 whitespace-nowrap">Tenants</th>
                <th class="px-3 sm:px-4 py-3 whitespace-nowrap">Rent portfolio</th>
                <th class="px-3 sm:px-4 py-3 whitespace-nowrap">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($assignedProperties as $property)
                <tr class="border-t border-slate-100 dark:border-slate-700/80">
                    <td class="px-3 sm:px-4 py-3">
                        <a href="{{ $property['show_url'] }}" data-turbo-frame="property-main" class="font-medium text-slate-900 dark:text-white hover:text-blue-700 dark:hover:text-blue-400 break-words">{{ $property['name'] }}</a>
                    </td>
                    <td class="px-3 sm:px-4 py-3 text-slate-600 dark:text-slate-300">{{ $property['city'] }}</td>
                    <td class="px-3 sm:px-4 py-3">{{ $property['units'] }}</td>
                    <td class="px-3 sm:px-4 py-3">{{ $property['tenants'] }}</td>
                    <td class="px-3 sm:px-4 py-3">{{ \App\Services\Property\PropertyMoney::kes((float) $property['rent']) }}</td>
                    <td class="px-3 sm:px-4 py-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ $property['show_url'] }}" data-turbo-frame="property-main" class="text-xs font-medium text-blue-600 dark:text-blue-400 hover:underline">View</a>
                            @if ($canManage ?? false)
                                <form
                                    method="post"
                                    action="{{ route('property.hr.employees.properties.detach', $employee, false) }}"
                                    data-swal-title="Unassign property?"
                                    data-swal-confirm="Remove this property from {{ $employee->full_name }}?"
                                    data-swal-confirm-text="Yes, unassign"
                                    class="inline"
                                >
                                    @csrf
                                    <input type="hidden" name="property_id" value="{{ $property['id'] }}" />
                                    <button type="submit" class="text-xs font-medium text-red-600 dark:text-red-400 hover:underline">Unassign</button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">No properties assigned yet.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
