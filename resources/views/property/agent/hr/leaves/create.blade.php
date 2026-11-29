<x-property.crud-shell
    :in-property-form-modal="$inPropertyFormModal ?? false"
    title="New leave request"
    subtitle="Submit leave for a property employee."
    back-route="property.hr.leaves.index"
    :stats="[]"
    :columns="[]"
>
    <form method="post" enctype="multipart/form-data" action="{{ route('property.hr.leaves.store', absolute: false) }}" data-leave-balance-map='@json($leaveBalanceMap ?? [])' class="property-compact-panel rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 sm:p-5 shadow-sm space-y-4 max-w-2xl">
        @csrf
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Employee</label>
            <select name="employee_id" required @disabled(!($canManage ?? false)) class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                <option value="">Select employee…</option>
                @foreach ($employees as $employee)
                    <option value="{{ $employee->id }}" @selected((int) old('employee_id', $defaultEmployeeId ?? 0) === (int) $employee->id)>{{ $employee->full_name }} ({{ $employee->employee_number }})</option>
                @endforeach
            </select>
            @if (!($canManage ?? false))<input type="hidden" name="employee_id" value="{{ $defaultEmployeeId }}">@endif
            @error('employee_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Leave type</label>
            <select name="leave_type" required class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                @foreach ($leaveTypes as $type)
                    <option value="{{ $type }}" @selected(old('leave_type') === $type)>{{ $type }}</option>
                @endforeach
            </select>
            <p data-leave-balance class="mt-1 text-xs text-slate-500">Choose an employee and leave type to see their configured balance.</p>
            @error('leave_type')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        @if (($canManage ?? false) && ($coverEmployees ?? collect())->isNotEmpty())
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Relieving / cover staff <span class="font-normal">(optional)</span></label>
                <select name="cover_employee_id" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    <option value="">No cover assigned</option>
                    @foreach ($coverEmployees as $coverEmployee)
                        <option value="{{ $coverEmployee->id }}" @selected((int) old('cover_employee_id') === (int) $coverEmployee->id)>{{ $coverEmployee->full_name }} ({{ $coverEmployee->employee_number }})</option>
                    @endforeach
                </select>
                @error('cover_employee_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
        @endif
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Start date</label>
                <input type="date" name="start_date" value="{{ old('start_date') }}" required data-leave-start class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                @error('start_date')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">End date</label>
                <input type="date" name="end_date" value="{{ old('end_date') }}" required data-leave-end class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                @error('end_date')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
        <p data-leave-working-days class="text-xs text-slate-500">Working day estimate will exclude weekends and configured HR calendar holidays.</p>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Supporting document <span class="font-normal">(optional, PDF/JPG/PNG up to 5 MB)</span></label>
            <input type="file" name="supporting_document" accept=".pdf,.jpg,.jpeg,.png" class="mt-1 block w-full text-sm" />
            @error('supporting_document')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Notes</label>
            <textarea name="notes" rows="3" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">{{ old('notes') }}</textarea>
            @error('notes')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div data-property-modal-actions class="flex justify-end gap-2 border-t border-slate-200 dark:border-slate-700 pt-3">
            <a href="{{ route('property.hr.leaves.index', absolute: false) }}" data-turbo-frame="property-main" class="inline-flex min-h-[44px] items-center justify-center rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">Cancel</a>
            <button type="submit" class="inline-flex min-h-[44px] items-center justify-center rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-emerald-800">Submit leave</button>
        </div>
    </form>
    <script>
        (() => {
            const form = document.currentScript?.previousElementSibling;
            if (!(form instanceof HTMLFormElement) || form.dataset.leaveControlsReady) return;
            form.dataset.leaveControlsReady = '1';
            const balances = JSON.parse(form.dataset.leaveBalanceMap || '{}');
            const employee = form.querySelector('[name="employee_id"]');
            const type = form.querySelector('[name="leave_type"]');
            const balance = form.querySelector('[data-leave-balance]');
            const start = form.querySelector('[data-leave-start]');
            const end = form.querySelector('[data-leave-end]');
            const days = form.querySelector('[data-leave-working-days]');
            let holidayDates = new Set();
            let requestToken = 0;
            const updateBalance = () => {
                const remaining = balances[employee?.value]?.[type?.value];
                balance.textContent = remaining === undefined ? 'No leave entitlement is configured for this employee and leave type.' : `Configured balance remaining: ${Number(remaining).toFixed(1)} working day(s).`;
            };
            const updateDays = async () => {
                const token = ++requestToken;
                if (!start?.value || !end?.value || end.value < start.value) {
                    days.textContent = 'Working day estimate will exclude weekends and configured HR calendar holidays.';
                    return;
                }
                let fetchedHolidayDates = new Set();
                try {
                    const url = new URL(@json(route('property.hr.leaves.holiday_dates')), window.location.origin);
                    url.searchParams.set('from', start.value);
                    url.searchParams.set('to', end.value);
                    const response = await fetch(url, { headers: { Accept: 'application/json' } });
                    if (response.ok) fetchedHolidayDates = new Set(Object.keys(await response.json()));
                } catch { /* The server will still calculate the correct date count on submit. */ }
                if (token !== requestToken) return;
                holidayDates = fetchedHolidayDates;
                const cursor = new Date(`${start.value}T12:00:00`);
                const last = new Date(`${end.value}T12:00:00`);
                let count = 0;
                while (cursor <= last) {
                    const dateKey = `${cursor.getFullYear()}-${String(cursor.getMonth() + 1).padStart(2, '0')}-${String(cursor.getDate()).padStart(2, '0')}`;
                    if (cursor.getDay() !== 0 && cursor.getDay() !== 6 && !holidayDates.has(dateKey)) count += 1;
                    cursor.setDate(cursor.getDate() + 1);
                }
                days.textContent = `Requested working days: ${count} (weekends and configured HR calendar dates excluded).`;
            };
            employee?.addEventListener('change', updateBalance);
            type?.addEventListener('change', updateBalance);
            start?.addEventListener('change', updateDays);
            end?.addEventListener('change', updateDays);
            updateBalance();
            updateDays();
        })();
    </script>
</x-property.crud-shell>
