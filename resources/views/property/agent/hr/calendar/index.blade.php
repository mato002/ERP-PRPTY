<x-property.workspace title="HR holiday calendar" subtitle="Maintain agency and Kenyan public holiday dates used by leave and payroll calculations." back-route="property.hr.leaves.index" :stats="$holidayStats" :columns="[]" :table-rows="[]">
    <x-slot name="above">
        <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-gray-800/80">
                <div class="flex flex-wrap items-end justify-between gap-3">
                <div><h2 class="font-semibold">Calendar dates · {{ $year }}</h2><p class="mt-1 text-sm text-slate-500">Saturdays, Sundays, and enabled workspace-wide holiday dates are excluded from working-day calculations. County is recorded for reference.</p></div>
                    <form method="get" class="flex items-end gap-2"><label class="text-xs font-medium">Year<input type="number" min="2000" max="2100" name="year" value="{{ $year }}" class="mt-1 block min-h-10 w-28 rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900"></label><button class="min-h-10 rounded-lg border px-3 text-sm">View</button></form>
                </div>
                <div class="mt-4 overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-700">
                    <table class="min-w-full text-sm"><thead class="bg-slate-50 text-left text-xs uppercase dark:bg-gray-900"><tr><th class="p-3">Date</th><th class="p-3">Holiday</th><th class="p-3">Type</th><th class="p-3">County / note</th><th class="p-3">Action</th></tr></thead><tbody>
                        @forelse($holidays as $holiday)
                            <tr class="border-t border-slate-200 dark:border-slate-700"><td class="p-3 whitespace-nowrap">{{ $holiday->holiday_date->format('D, d M Y') }}</td><td class="p-3 font-medium">{{ $holiday->name }}</td><td class="p-3 capitalize">{{ $holiday->holiday_type === 'public' ? 'Public' : 'Agency' }}</td><td class="p-3">{{ $holiday->county ?: 'All locations' }}</td><td class="p-3"><form method="post" action="{{ route('property.hr.calendar.destroy', $holiday, false) }}" onsubmit="return confirm('Remove this holiday from the HR calendar?')">@csrf @method('DELETE')<button class="text-sm font-medium text-rose-700 hover:underline">Remove</button></form></td></tr>
                        @empty<tr><td colspan="5" class="p-8 text-center text-slate-500">No holidays recorded for {{ $year }}. Add dates to make leave day counts and balances exclude them.</td></tr>@endforelse
                    </tbody></table>
                </div>
            </section>
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-gray-800/80">
                <h2 class="font-semibold">Add a holiday</h2><p class="mt-1 text-sm text-slate-500">Add gazetted public holidays and agency closure days. A date applies across the workspace.</p>
                <form method="post" action="{{ route('property.hr.calendar.store', false) }}" class="mt-4 space-y-3">@csrf
                    <label class="block text-xs font-medium">Date<input type="date" name="holiday_date" value="{{ old('holiday_date') }}" required class="mt-1 min-h-11 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900">@error('holiday_date')<span class="mt-1 block text-red-600">{{ $message }}</span>@enderror</label>
                    <label class="block text-xs font-medium">Holiday name<input name="name" value="{{ old('name') }}" maxlength="160" required placeholder="e.g. Mashujaa Day" class="mt-1 min-h-11 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900">@error('name')<span class="mt-1 block text-red-600">{{ $message }}</span>@enderror</label>
                    <label class="block text-xs font-medium">Type<select name="holiday_type" required class="mt-1 min-h-11 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900"><option value="public" @selected(old('holiday_type', 'public') === 'public')>Kenyan public holiday</option><option value="company" @selected(old('holiday_type') === 'company')>Agency closure</option></select></label>
                    <label class="block text-xs font-medium">County / note <span class="font-normal text-slate-500">(informational)</span><input name="county" value="{{ old('county') }}" maxlength="100" placeholder="e.g. Kisumu County or agency closure" class="mt-1 min-h-11 w-full rounded-lg border-slate-300 dark:border-slate-600 dark:bg-gray-900"></label>
                    <button class="min-h-11 w-full rounded-lg bg-emerald-700 px-4 py-2 font-semibold text-white hover:bg-emerald-800">Add holiday</button>
                </form>
            </section>
        </div>
    </x-slot>
</x-property.workspace>
