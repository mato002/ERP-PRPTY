<x-property.workspace
    :title="($isFieldOfficerList ?? false) ? (auth()->user()?->isSelfManagedLandlordWorkspace() ? 'Caretakers' : 'Field officers') : 'Employees'"
    :subtitle="($isFieldOfficerList ?? false) ? (auth()->user()?->isSelfManagedLandlordWorkspace() ? 'Add caretakers and assign each one to the properties they look after.' : 'Employees with a field officer role and their assigned property portfolios.') : 'HR directory for property staff — field officers, leasing, maintenance, finance, and admin roles.'"
    :back-route="auth()->user()?->isSelfManagedLandlordWorkspace() ? 'property.field_officers.index' : 'property.hr.index'"
    :stats="$stats"
    :columns="$columns"
    :table-rows="$tableRows"
    :table-row-filters="$tableRowFilters"
    :column-config="$columnConfig"
    :responsive-cards="false"
    :legacy-toolbar="false"
    :show-search="false"
    table-min-width="1100px"
    empty-title="{{ ($isFieldOfficerList ?? false) ? (auth()->user()?->isSelfManagedLandlordWorkspace() ? 'No caretakers added yet' : 'No field officers yet') : 'No employees yet' }}"
    empty-hint="{{ ($isFieldOfficerList ?? false) ? (auth()->user()?->isSelfManagedLandlordWorkspace() ? 'Add a caretaker, then select the property or properties they manage.' : 'Add an employee and enable the field officer role, then assign properties from their portfolio tab.') : 'Add staff here first. Mark field officers to link them to the property portfolio workspace.' }}"
>
    <x-slot name="actions">
        @if (\App\Support\Property\PropertyHrAccess::canManage(auth()->user()))
            <x-property.form-modal-link :href="route('property.hr.employees.create', ($isFieldOfficerList ?? false) ? ['field_officer' => 1, 'job_title' => auth()->user()?->isSelfManagedLandlordWorkspace() ? 'Caretaker' : 'Field Officer'] : [], false)" :title="($isFieldOfficerList ?? false) ? (auth()->user()?->isSelfManagedLandlordWorkspace() ? 'Add caretaker' : 'Add field officer') : 'Add employee'" class="inline-flex min-h-[44px] items-center justify-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-emerald-800">{{ ($isFieldOfficerList ?? false) ? (auth()->user()?->isSelfManagedLandlordWorkspace() ? 'Add caretaker' : 'Add field officer') : 'Add employee' }}</x-property.form-modal-link>
        @endif
    </x-slot>

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-900">{{ session('error') }}</div>
    @endif
    @if (is_array(session('hr_user_created')))
        <div class="mb-4 rounded-xl border border-blue-200 bg-blue-50 p-3 text-sm text-blue-900">
            Portal login for <strong>{{ session('hr_user_created.name') }}</strong>:
            email <code>{{ session('hr_user_created.email') }}</code>,
            temporary password <code>{{ session('hr_user_created.temporary_password') }}</code>.
            @if (! empty(session('hr_user_created.login_url')))
                Sign-in: <a href="{{ session('hr_user_created.login_url') }}" class="underline font-semibold" target="_blank" rel="noopener">{{ session('hr_user_created.login_url') }}</a>.
            @endif
            Copy this now if email delivery is delayed. They should change the password after first sign-in.
        </div>
    @endif

    @if (! auth()->user()?->isSelfManagedLandlordWorkspace() && ($bulkAgentId ?? 0) > 0 && ($bulkEmployees ?? collect())->isNotEmpty() && ($bulkProperties ?? collect())->isNotEmpty())
        <section class="mb-5 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-gray-800/80">
            <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Bulk assign properties to employees</h2>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Every selected property will be linked to every selected employee in this company workspace.</p>
            <form method="post" action="{{ route('property.hr.employees.bulk_properties.assign', absolute: false) }}" class="mt-3 grid gap-4 lg:grid-cols-2" data-property-bulk-assign>
                @csrf
                <input type="hidden" name="agent_user_id" value="{{ $bulkAgentId }}">
                <fieldset class="min-w-0">
                    <legend class="mb-2 text-xs font-semibold uppercase text-slate-600 dark:text-slate-300">Employees</legend>
                    <label class="mb-2 inline-flex min-h-9 items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-200">
                        <input type="checkbox" data-property-select-all class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        Select all {{ $bulkEmployees->count() }} employees shown
                    </label>
                    <div class="max-h-56 overflow-y-auto rounded-lg border border-slate-200 divide-y divide-slate-100 dark:border-slate-700 dark:divide-slate-700">
                        @foreach ($bulkEmployees as $bulkEmployee)
                            <label class="flex min-h-10 cursor-pointer items-center gap-2 px-3 py-2 text-sm hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700/40">
                                <input type="checkbox" name="employee_ids[]" value="{{ $bulkEmployee->id }}" data-property-option class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                <span>{{ $bulkEmployee->full_name }} <span class="text-xs text-slate-500">{{ $bulkEmployee->employee_number }}</span></span>
                            </label>
                        @endforeach
                    </div>
                    @error('employee_ids')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    @error('employee_ids.*')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </fieldset>
                <fieldset class="min-w-0">
                    <legend class="mb-2 text-xs font-semibold uppercase text-slate-600 dark:text-slate-300">Properties to assign</legend>
                    <label class="mb-2 inline-flex min-h-9 items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-200">
                        <input type="checkbox" data-property-select-all class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        Select all {{ $bulkProperties->count() }} operational properties
                    </label>
                    <div class="max-h-56 overflow-y-auto rounded-lg border border-slate-200 divide-y divide-slate-100 dark:border-slate-700 dark:divide-slate-700">
                        @foreach ($bulkProperties as $bulkProperty)
                            <label class="flex min-h-10 cursor-pointer items-center gap-2 px-3 py-2 text-sm hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-700/40">
                                <input type="checkbox" name="property_ids[]" value="{{ $bulkProperty->id }}" data-property-option class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                <span>{{ $bulkProperty->name }}@if($bulkProperty->city) <span class="text-xs text-slate-500">— {{ $bulkProperty->city }}</span>@endif</span>
                            </label>
                        @endforeach
                    </div>
                    @error('property_ids')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    @error('property_ids.*')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </fieldset>
                <div class="lg:col-span-2"><button type="submit" class="min-h-10 rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Assign selected properties to selected employees</button></div>
            </form>
        </section>
    @elseif (($bulkAgentId ?? 0) <= 0 && auth()->user()?->is_super_admin)
        <p class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">Choose a company workspace in the filters to use bulk property assignment.</p>
    @endif

    <x-slot name="toolbar">
        @include('property.agent.partials.filter_toolbars.hr_employees')
    </x-slot>
</x-property.workspace>
