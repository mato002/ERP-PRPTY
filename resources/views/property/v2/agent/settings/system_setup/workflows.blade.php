<x-property-layout>
    <x-slot name="header">System setup · Workflows</x-slot>

    <x-property.page
        title="Workflow adjustments"
        subtitle="Manage maintenance, billing and reminder automation."
    >
        @include('property.agent.settings.system_setup.partials.hub_nav', ['active' => 'property.settings.system_setup.workflows'])
        <div class="mb-4 flex max-w-4xl flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm dark:border-slate-600 dark:bg-slate-900/40">
            <span class="font-medium text-slate-700 dark:text-slate-200">Scheduled automation</span>
            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ ($workflowAutomationEffective ?? false) ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300' }}">
                {{ ($workflowAutomationEffective ?? false) ? 'On' : 'Off' }}
            </span>
            <span class="w-full text-xs text-slate-500 dark:text-slate-400">The server scheduler must be running for scheduled jobs.</span>
        </div>

        <form method="post" action="{{ route('property.settings.system_setup.workflows.store') }}" class="max-w-4xl rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-5 shadow-sm space-y-6">
            @csrf
            <input type="hidden" name="workflow_auto_assign_tickets" value="0" />
            <input type="hidden" name="workflow_auto_reminders" value="0" />
            <input type="hidden" name="workflow_auto_rent_invoices" value="0" />
            <input type="hidden" name="workflow_auto_water_invoices" value="0" />
            <input type="hidden" name="workflow_auto_rent_reminders" value="0" />
            <input type="hidden" name="workflow_auto_water_penalties" value="0" />
            <input type="hidden" name="workflow_auto_rent_penalties" value="0" />

            <section class="space-y-3 border-b border-slate-200 pb-5 dark:border-slate-700">
                <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Maintenance</h2>
                <label class="flex items-start gap-3 text-sm text-slate-700 dark:text-slate-200">
                    <input type="checkbox" name="workflow_auto_assign_tickets" value="1" @checked(old('workflow_auto_assign_tickets', $autoAssignTickets ? '1' : '0') === '1') />
                    <span>Send unresolved new tickets to triage</span>
                </label>
                <div>
                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-200">High-value repair approval threshold</label>
                    <input type="number" name="workflow_maintenance_approval_threshold" min="0" step="0.01" value="{{ old('workflow_maintenance_approval_threshold', $maintenanceApprovalThreshold ?? '5000') }}" class="mt-1 w-full sm:max-w-xs rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                </div>
            </section>

            <section class="space-y-3 border-b border-slate-200 pb-5 dark:border-slate-700">
                <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Scheduled jobs</h2>
            <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                <input type="checkbox" name="workflow_auto_reminders" value="1" @checked(old('workflow_auto_reminders', $autoReminders ? '1' : '0') === '1') />
                Default for jobs without an individual setting
            </label>

            <div class="rounded-lg border border-slate-200 dark:border-slate-600 p-3 space-y-2">
                <p class="text-xs font-medium text-slate-600 dark:text-slate-400">Choose which jobs run automatically</p>
                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                    <input type="checkbox" name="workflow_auto_rent_invoices" value="1" @checked(old('workflow_auto_rent_invoices', $rentInvoicesAuto ? '1' : '0') === '1') />
                    Monthly rent invoices
                </label>
                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                    <input type="checkbox" name="workflow_auto_water_invoices" value="1" @checked(old('workflow_auto_water_invoices', $waterInvoicesAuto ? '1' : '0') === '1') />
                    Monthly water invoices from readings
                </label>
                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                    <input type="checkbox" name="workflow_auto_rent_reminders" value="1" @checked(old('workflow_auto_rent_reminders', $rentRemindersAuto ? '1' : '0') === '1') />
                    Rent reminder emails and SMS
                </label>
                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                    <input type="checkbox" name="workflow_auto_water_penalties" value="1" @checked(old('workflow_auto_water_penalties', $waterPenaltiesAuto ? '1' : '0') === '1') />
                    Overdue water penalties
                </label>
                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                    <input type="checkbox" name="workflow_auto_rent_penalties" value="1" @checked(old('workflow_auto_rent_penalties', $rentPenaltiesAuto ? '1' : '0') === '1') />
                    Overdue rent penalties
                </label>
            </div>
            </section>

            <section class="grid gap-4 border-b border-slate-200 pb-5 dark:border-slate-700 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-200">Default rent due day (1–31)</label>
                <input type="number" name="property_rent_due_day_default" min="1" max="31" value="{{ old('property_rent_due_day_default', $rentDueDayDefault) }}" class="mt-1 w-full sm:max-w-xs rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                @error('property_rent_due_day_default')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-200">Reminder lead days</label>
                <input type="number" name="workflow_reminder_lead_days" min="0" max="60" value="{{ old('workflow_reminder_lead_days', $reminderLeadDays) }}" class="mt-1 w-full sm:max-w-xs rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                @error('workflow_reminder_lead_days')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            </section>

            <div>
                <label class="block text-sm font-medium text-slate-700 dark:text-slate-200">Notes <span class="font-normal text-slate-500">(optional)</span></label>
                <textarea name="workflow_notes" rows="3" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">{{ old('workflow_notes', $notes) }}</textarea>
                @error('workflow_notes')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>

            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Save workflow adjustments</button>
        </form>
    </x-property.page>
</x-property-layout>
