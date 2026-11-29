<x-property.workspace
    title="Payroll settings"
    subtitle="Configure payroll posting accounts and reviewable attendance-based pay rules."
    back-route="property.accounting.payroll"
    :stats="[]"
    :columns="[]"
    :table-rows="[]"
>
    @php($showPayrollSettingsModal = $errors->any())
    <x-slot name="pageModalsAttributes" x-data="{!! \Illuminate\Support\Js::from(['showPayrollSettingsModal' => $showPayrollSettingsModal]) !!}"></x-slot>
    <x-slot name="above">
        <div class="max-w-3xl rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-5 shadow-sm">
            <p class="text-sm text-slate-600">Payroll expense, payable, deductions, and period-lock settings.</p>
            <button type="button" data-property-modal-open="showPayrollSettingsModal" @click="showPayrollSettingsModal = true" class="mt-4 rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Edit payroll settings</button>
        </div>
        <x-property.modal show="showPayrollSettingsModal" close="showPayrollSettingsModal = false" name="payroll-settings" title="Edit payroll settings" max-width="3xl">
        <form method="post" action="{{ route('property.accounting.payroll.settings.save') }}" class="space-y-3">
            @csrf
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Expense account</label>
                    <input type="text" name="expense_account" value="{{ old('expense_account', $settings['expense_account'] ?? 'Payroll Expense') }}" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    @error('expense_account')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Payable account</label>
                    <input type="text" name="payable_account" value="{{ old('payable_account', $settings['payable_account'] ?? 'Payroll Payable') }}" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    @error('payable_account')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Deductions payable account</label>
                    <input type="text" name="deductions_payable_account" value="{{ old('deductions_payable_account', $settings['deductions_payable_account'] ?? 'Payroll Deductions Payable') }}" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    @error('deductions_payable_account')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Default posting day</label>
                    <input type="number" min="1" max="28" name="default_posting_day" value="{{ old('default_posting_day', $settings['default_posting_day'] ?? 28) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    @error('default_posting_day')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label class="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300 mt-1">
                        <input type="checkbox" name="lock_processed_periods" value="1" class="rounded border-slate-300" @checked((bool) old('lock_processed_periods', $settings['lock_processed_periods'] ?? false)) />
                        Lock processed periods (disallow back-posting edits after processing)
                    </label>
                </div>
                <div class="sm:col-span-2 rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-950/20">
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Attendance and pay adjustments</h3>
                    <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">These rules are opt-in per payroll line. Confirm the employee contract and company policy before enabling them.</p>
                    <label class="mt-3 flex items-start gap-2 text-sm"><input type="checkbox" name="attendance_hourly_pay_enabled" value="1" class="mt-1 rounded border-slate-300" @checked((bool) old('attendance_hourly_pay_enabled', $settings['attendance_hourly_pay_enabled'] ?? false))><span><b>Allow recorded-hour pay for hourly staff</b><span class="block text-xs text-slate-500">Uses approved present attendance hours multiplied by the employee hourly rate.</span></span></label>
                    <label class="mt-3 flex items-start gap-2 text-sm"><input type="checkbox" name="absence_proration_enabled" value="1" class="mt-1 rounded border-slate-300" @checked((bool) old('absence_proration_enabled', $settings['absence_proration_enabled'] ?? false))><span><b>Allow absence proration</b><span class="block text-xs text-slate-500">Monthly salary: basic pay ÷ working weekdays × recorded absent days. Weekly salary: period basic pay ÷ planned shifts × missed shifts.</span></span></label>
                    <label class="mt-3 block text-xs font-medium">Overtime multiplier<input type="number" name="overtime_multiplier" min="1" max="3" step="0.05" value="{{ old('overtime_multiplier', $settings['overtime_multiplier'] ?? 1.5) }}" class="mt-1 min-h-10 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900"><span class="mt-1 block font-normal text-slate-500">Applied only to recorded hours above a linked shift’s scheduled duration, when hourly attendance pay is selected.</span></label>
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                <button type="button" @click="showPayrollSettingsModal = false" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium">Cancel</button>
                <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Save settings</button>
            </div>
        </form>
        </x-property.modal>
    </x-slot>
</x-property.workspace>
