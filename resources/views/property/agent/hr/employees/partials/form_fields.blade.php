@php
    $employeeModel = $employee ?? null;
    $isEdit = $employeeModel !== null;
@endphp

<div>
    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Employee details</h3>
</div>

@if (($agents ?? []) !== [])
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Company / agency <span class="text-rose-600">*</span></label>
        <select name="agent_user_id" required data-property-searchable="false" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
            <option value="">Select company</option>
            @foreach ($agents as $agent)
                <option value="{{ $agent['id'] }}" @selected((int) old('agent_user_id', $employeeModel->agent_user_id ?? $defaultAgentUserId ?? 0) === (int) $agent['id'])>{{ $agent['name'] }}</option>
            @endforeach
        </select>
        @error('agent_user_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
@endif

<div class="grid gap-3 sm:grid-cols-2">
    <div class="sm:col-span-2">
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Employee number</label>
        <input type="text" name="employee_number" value="{{ old('employee_number', $employeeModel->employee_number ?? $suggestedEmployeeNumber ?? '') }}" readonly class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-slate-900/60 text-sm px-3 py-2" />
        @error('employee_number')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">First name</label>
        <input type="text" name="first_name" value="{{ old('first_name', $employeeModel->first_name ?? '') }}" required autofocus class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
        @error('first_name')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Last name</label>
        <input type="text" name="last_name" value="{{ old('last_name', $employeeModel->last_name ?? '') }}" required class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
        @error('last_name')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Work email</label>
        <input type="email" name="email" value="{{ old('email', $employeeModel->email ?? '') }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
        @error('email')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Phone</label>
        <input type="text" name="phone" value="{{ old('phone', $employeeModel->phone ?? '') }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
        @error('phone')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Department</label>
        <input type="text" name="department" value="{{ old('department', $employeeModel->department ?? '') }}" placeholder="Leave blank if you do not use departments" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
        @error('department')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Job title</label>
        <input type="text" name="job_title" value="{{ old('job_title', $employeeModel->job_title ?? $defaultJobTitle ?? '') }}" placeholder="Optional" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
        @error('job_title')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        @if ($employeeModel?->employment_status === 'terminated')
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Employment status</label>
            <p class="mt-1 min-h-[44px] rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-900">Offboarded — use Re-activate on the profile to bring them back.</p>
        @else
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Employment status</label>
            <select name="employment_status" data-property-searchable="false" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                @foreach (['onboarding' => 'Onboarding', 'active' => 'Active', 'on_leave' => 'On leave'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('employment_status', $employeeModel->employment_status ?? 'onboarding') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('employment_status')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            @if (! $isEdit)
            @endif
        @endif
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Hire date</label>
        <input type="date" name="hire_date" value="{{ old('hire_date', optional($employeeModel?->hire_date)->format('Y-m-d')) }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
        @error('hire_date')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Probation ends</label>
        <input type="date" name="probation_ends_on" value="{{ old('probation_ends_on', optional($employeeModel?->probation_ends_on)->format('Y-m-d')) }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
        @error('probation_ends_on')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Work type</label>
        <select name="work_type" data-property-searchable="false" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
            <option value="">Select…</option>
            @foreach (['full_time' => 'Full time', 'part_time' => 'Part time', 'contract' => 'Contract', 'intern' => 'Intern'] as $value => $label)
                <option value="{{ $value }}" @selected(old('work_type', $employeeModel->work_type ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Gender</label>
        <select name="gender" data-property-searchable="false" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
            <option value="">Select…</option>
            @foreach (['female' => 'Female', 'male' => 'Male', 'other' => 'Other'] as $value => $label)
                <option value="{{ $value }}" @selected(old('gender', $employeeModel->gender ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">National ID</label>
        <input type="text" name="national_id" value="{{ old('national_id', $employeeModel->national_id ?? '') }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
        @error('national_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Personal email</label>
        <input type="email" name="personal_email" value="{{ old('personal_email', $employeeModel->personal_email ?? '') }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Next of kin</label>
        <input type="text" name="next_of_kin_name" value="{{ old('next_of_kin_name', $employeeModel->next_of_kin_name ?? '') }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Next of kin phone</label>
        <input type="text" name="next_of_kin_phone" value="{{ old('next_of_kin_phone', $employeeModel->next_of_kin_phone ?? '') }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Next of kin relationship</label>
        <select name="next_of_kin_relationship" data-property-searchable="false" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
            <option value="">Select…</option>
            @foreach (['Spouse', 'Parent', 'Sibling', 'Child', 'Relative', 'Friend', 'Other'] as $relationship)
                <option value="{{ $relationship }}" @selected(old('next_of_kin_relationship', $employeeModel->next_of_kin_relationship ?? '') === $relationship)>{{ $relationship }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">KRA PIN</label>
        <input type="text" name="kra_pin" value="{{ old('kra_pin', $employeeModel->kra_pin ?? '') }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Bank name</label>
        <input type="text" name="bank_name" value="{{ old('bank_name', $employeeModel->bank_name ?? '') }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Bank account number</label>
        <input type="text" name="bank_account_number" value="{{ old('bank_account_number', $employeeModel->bank_account_number ?? '') }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">NHIF number</label>
        <input type="text" name="nhif_number" value="{{ old('nhif_number', $employeeModel->nhif_number ?? '') }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">NSSF number</label>
        <input type="text" name="nssf_number" value="{{ old('nssf_number', $employeeModel->nssf_number ?? '') }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
    </div>
    <div class="sm:col-span-2 rounded-xl border border-slate-200 dark:border-slate-700 p-4 space-y-3">
        <h4 class="text-sm font-semibold text-slate-900 dark:text-white">PAYE declarations (monthly)</h4>
        <div class="grid gap-3 sm:grid-cols-3">
            <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Tax residency</label><select name="tax_residency" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2"><option value="resident" @selected(old('tax_residency', $employeeModel->tax_residency ?? 'resident') === 'resident')>Resident</option><option value="non_resident" @selected(old('tax_residency', $employeeModel->tax_residency ?? 'resident') === 'non_resident')>Non-resident</option></select></div>
            <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Additional registered pension (KES)</label><input type="number" min="0" step="0.01" name="additional_pension_contribution" value="{{ old('additional_pension_contribution', $employeeModel->additional_pension_contribution ?? 0) }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" /></div>
            <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Post-retirement medical fund (KES)</label><input type="number" min="0" step="0.01" name="post_retirement_medical_fund" value="{{ old('post_retirement_medical_fund', $employeeModel->post_retirement_medical_fund ?? 0) }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" /></div>
            <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Eligible mortgage interest (KES)</label><input type="number" min="0" step="0.01" name="mortgage_interest" value="{{ old('mortgage_interest', $employeeModel->mortgage_interest ?? 0) }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" /></div>
            <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Insurance premiums (KES)</label><input type="number" min="0" step="0.01" name="insurance_premiums" value="{{ old('insurance_premiums', $employeeModel->insurance_premiums ?? 0) }}" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" /></div>
        </div>
        <p class="text-xs text-slate-500">Enter amounts only after collecting supporting documents. Monthly statutory limits are applied by payroll.</p>
    </div>
    <div class="sm:col-span-2 rounded-xl border border-slate-200 dark:border-slate-700 p-4 space-y-3">
        <h4 class="text-sm font-semibold text-slate-900 dark:text-white">Compensation</h4>
        <div class="grid gap-3 sm:grid-cols-3">
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Pay basis</label>
                <select name="pay_basis" data-property-searchable="false" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    <option value="">Not set</option>
                    @foreach (['salary' => 'Basic salary', 'hourly' => 'Hourly rate', 'commission_only' => 'Commission only'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('pay_basis', $employeeModel->pay_basis ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('pay_basis')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Amount ({{ $workspaceCurrency }})</label>
                <input type="number" name="pay_rate" min="0" step="0.01" value="{{ old('pay_rate', $employeeModel->pay_rate ?? '') }}" placeholder="Salary or hourly rate" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                @error('pay_rate')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Payment frequency</label>
                <select name="pay_frequency" data-property-searchable="false" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    <option value="">Not set</option>
                    @foreach (['monthly' => 'Monthly', 'biweekly' => 'Bi-weekly', 'weekly' => 'Weekly'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('pay_frequency', $employeeModel->pay_frequency ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('pay_frequency')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
    </div>
    <div class="sm:col-span-2">
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Assigned tools / assets</label>
        <textarea name="assigned_tools" rows="2" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">{{ old('assigned_tools', $employeeModel->assigned_tools ?? '') }}</textarea>
    </div>
</div>

@if (($propertiesForForm ?? collect())->isNotEmpty())
    @php
        $selectedPropertyIds = collect(old('property_ids', $employeeModel?->assignedProperties?->pluck('id')->all() ?? []))
            ->map(fn ($id) => (int) $id)
            ->all();
    @endphp
    <fieldset class="rounded-xl border border-slate-200 dark:border-slate-700 p-4">
        <legend class="px-1 text-sm font-semibold text-slate-900 dark:text-white">Assigned properties</legend>
        <input type="hidden" name="property_ids_present" value="1" />
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach ($propertiesForForm as $property)
                <label class="flex min-h-[42px] items-center gap-2 rounded-lg border border-slate-200 dark:border-slate-700 px-3 py-2 text-sm">
                    <input type="checkbox" name="property_ids[]" value="{{ $property->id }}" @checked(in_array((int) $property->id, $selectedPropertyIds, true)) class="rounded border-slate-300 text-emerald-700" />
                    <span>{{ $property->name }}{{ $property->city ? ' · '.$property->city : '' }}</span>
                </label>
            @endforeach
        </div>
        @error('property_ids')<p class="text-xs text-red-600 mt-2">{{ $message }}</p>@enderror
        @error('property_ids.*')<p class="text-xs text-red-600 mt-2">{{ $message }}</p>@enderror
    </fieldset>
@endif

<fieldset class="rounded-xl border border-slate-200 dark:border-slate-700 p-4 space-y-3">
    <legend class="px-1 text-sm font-semibold text-slate-900 dark:text-white">Contracts and identity documents</legend>
    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Document type</label>
    <select name="document_category" data-property-searchable="false" class="w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
        @foreach (['contract' => 'Employment contract', 'identity' => 'National ID / Passport', 'certificate' => 'Code of conduct / Certificate', 'other' => 'Other'] as $value => $label)
            <option value="{{ $value }}" @selected(old('document_category', 'contract') === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <input type="file" name="documents[]" multiple accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="block w-full text-sm text-slate-700 dark:text-slate-200" />
    @error('documents')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
    @error('documents.*')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
</fieldset>

@php
    $propertyRoles = $propertyRoles ?? collect();
    $oldRoleIds = old('role_ids');
    $selectedRoleId = 0;
    if (is_array($oldRoleIds) && $oldRoleIds !== []) {
        $selectedRoleId = (int) ($oldRoleIds[0] ?? 0);
    } elseif ($oldRoleIds !== null && $oldRoleIds !== '') {
        $selectedRoleId = (int) $oldRoleIds;
    } elseif (! empty($linkedRoleIds ?? [])) {
        $selectedRoleId = (int) ($linkedRoleIds[0] ?? 0);
    }
    if ($selectedRoleId === 0 && ($defaultIsFieldOfficer ?? $isFieldOfficer ?? false)) {
        foreach ($propertyRoles as $role) {
            $roleSlug = strtolower(str_replace('_', '-', (string) $role->slug));
            $roleName = strtolower((string) $role->name);
            if (in_array($roleSlug, ['field-officer', 'fieldofficer'], true) || str_contains($roleName, 'field officer')) {
                $selectedRoleId = (int) $role->id;
                break;
            }
        }
    }
@endphp
<div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/40 p-4 space-y-3">
        <h4 class="text-sm font-semibold text-slate-900 dark:text-white">Property portal login</h4>
        <?php if ($employeeModel?->user_id): ?>
            <p class="text-sm text-emerald-700 dark:text-emerald-300">Linked login: {{ $employeeModel->user?->email ?? $employeeModel->email }}</p>
        <?php else: ?>
            <?php if (! $isEdit && ($linkableAgentAccount ?? null)): ?>
                <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-200">
                    <input type="checkbox" name="link_agent_account" value="1" @checked(old('link_agent_account')) class="mt-1 rounded border-slate-300" />
                    <span>
                        <?php if (($linkableAgentAccount->is_super_admin ?? false) === true): ?>
                            Link my existing super admin login to this employee profile
                        <?php else: ?>
                            Link the selected company’s existing agent account to this employee profile
                        <?php endif; ?>
                    </span>
                </label>
                @error('link_agent_account')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            <?php endif; ?>
            <label class="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                <input type="checkbox" name="provision_login" value="1" @checked(old('provision_login')) class="rounded border-slate-300" />
                Create property portal login and email credentials (requires work email)
            </label>
            @error('provision_login')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        <?php endif; ?>
        <fieldset>
            <legend class="block text-xs font-medium text-slate-600 dark:text-slate-400">Property role</legend>
            <div class="mt-1 max-h-52 overflow-y-auto rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900">
                <label class="flex min-h-[44px] cursor-pointer items-center gap-2 px-3 py-2 text-sm text-slate-700 dark:text-slate-200">
                    <input type="radio" name="role_ids[]" value="" @checked($selectedRoleId === 0) class="border-slate-300 text-emerald-700 focus:ring-emerald-600" />
                    No property role yet
                </label>
                @foreach ($propertyRoles as $role)
                    <label class="flex min-h-[44px] cursor-pointer items-center gap-2 border-t border-slate-100 px-3 py-2 text-sm text-slate-800 dark:border-slate-700 dark:text-slate-100">
                        <input type="radio" name="role_ids[]" value="{{ $role->id }}" @checked($selectedRoleId === (int) $role->id) class="border-slate-300 text-emerald-700 focus:ring-emerald-600" />
                        <span>{{ $role->name }}</span>
                    </label>
                @endforeach
            </div>
            @if ($propertyRoles->isEmpty())
                <p class="mt-2 text-xs text-amber-700 dark:text-amber-300">No property roles are configured yet. You can save this employee without assigning a role.</p>
            @endif
            <?php if ($errors->has('role_ids')): ?>
                <p class="text-xs text-red-600 mt-1">{{ $errors->first('role_ids') }}</p>
            <?php endif; ?>
        </fieldset>
</div>
