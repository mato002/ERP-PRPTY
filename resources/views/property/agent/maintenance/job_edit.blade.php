<x-property.crud-shell :in-property-form-modal="$inPropertyFormModal ?? false"
    title="Edit maintenance job"
    subtitle="Update vendor, quote, schedule, completion details, and notes."
    back-route="property.maintenance.jobs"
    :stats="[
        ['label' => 'Job ID', 'value' => '#'.$job->id, 'hint' => $job->created_at->format('Y-m-d')],
        ['label' => 'Status', 'value' => ucfirst(str_replace('_', ' ', $job->status)), 'hint' => 'Maintenance job'],
    ]"
    :columns="[]"
>
        <form method="post" action="{{ route('property.maintenance.jobs.update', $job) }}" class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-5 shadow-sm space-y-3 max-w-3xl">
            @csrf
            @method('PUT')

            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Request</label>
                <select name="pm_maintenance_request_id" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    @foreach ($requests as $r)
                        <option value="{{ $r->id }}" @selected((int) old('pm_maintenance_request_id', $job->pm_maintenance_request_id) === (int) $r->id)>
                            #{{ $r->id }}  -  {{ $r->locationLabel() }}  -  {{ $r->category }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Vendor</label>
                    <x-property.quick-create-select
                        name="pm_vendor_id"
                        :required="false"
                        placeholder="—"
                        :options="collect($vendors)->map(fn($v) => ['value' => $v->id, 'label' => $v->name, 'selected' => (string) old('pm_vendor_id', $job->pm_vendor_id) === (string) $v->id])->all()"
                        :create="[
                            'mode' => 'ajax',
                            'title' => 'Create vendor',
                            'endpoint' => route('property.vendors.store_json'),
                            'fields' => [
                                ['name' => 'name', 'label' => 'Vendor name', 'required' => true, 'span' => '2', 'placeholder' => 'e.g. Acme Plumbing'],
                                ['name' => 'category', 'label' => 'Category (optional)', 'required' => false, 'span' => '2', 'placeholder' => 'Plumbing, Electrical…'],
                                ['name' => 'phone', 'label' => 'Phone (optional)', 'required' => false, 'span' => '2', 'placeholder' => '+2547…'],
                                ['name' => 'email', 'label' => 'Email (optional)', 'type' => 'email', 'required' => false, 'span' => '2', 'placeholder' => 'vendor@example.com'],
                            ],
                        ]"
                    />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Quote ({{ $workspaceCurrency }})</label>
                    <input type="number" name="quote_amount" value="{{ old('quote_amount', $job->quote_amount) }}" step="0.01" min="0" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2"><div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Scheduled visit</label><input type="date" name="scheduled_for" value="{{ old('scheduled_for', $job->scheduled_for?->format('Y-m-d')) }}" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm dark:bg-gray-900" /></div><div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Final actual cost ({{ $workspaceCurrency }})</label><input type="number" name="actual_amount" value="{{ old('actual_amount', $job->actual_amount) }}" step="0.01" min="0" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm dark:bg-gray-900" />@error('actual_amount')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div></div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Status</label>
                <select name="status" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    @foreach (['quoted' => 'Quoted', 'approved' => 'Approved', 'in_progress' => 'In progress', 'done' => 'Done', 'cancelled' => 'Cancelled'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $job->status) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                    <input type="checkbox" name="recoverable" value="1" @checked(old('recoverable', $job->recoverable)) class="rounded border-slate-300" />
                    Bill this maintenance cost to the tenant when the job is completed
                </label>
                @error('recoverable')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Notes</label>
                <textarea name="notes" rows="3" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">{{ old('notes', $job->notes) }}</textarea>
            </div>

            <div class="grid gap-3 sm:grid-cols-2"><div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Labor time (minutes)</label><input type="number" min="0" name="labor_minutes" value="{{ old('labor_minutes', $job->labor_minutes) }}" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm dark:bg-gray-900" /></div><div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Materials used</label><textarea name="materials_used" rows="2" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm dark:bg-gray-900">{{ old('materials_used', $job->materials_used) }}</textarea></div></div>
            <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Completion notes</label><textarea name="completion_notes" rows="2" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm dark:bg-gray-900">{{ old('completion_notes', $job->completion_notes) }}</textarea></div>
            <fieldset class="rounded-lg border p-3"><legend class="px-1 text-xs font-semibold">Completion checklist</legend>@foreach (['work_completed' => 'Work completed', 'site_cleaned' => 'Site cleaned', 'tenant_informed' => 'Tenant informed'] as $key => $label)<label class="mr-4 inline-flex items-center gap-2 text-sm"><input type="checkbox" name="completion_checklist[]" value="{{ $key }}" @checked(in_array($key, old('completion_checklist', $job->completion_checklist ?? []), true)) />{{ $label }}</label>@endforeach</fieldset>
            <section class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm dark:border-slate-700 dark:bg-slate-900/40">
                <h3 class="font-semibold text-slate-800 dark:text-slate-100">Accounting and completion</h3>
                <dl class="mt-2 grid gap-2 sm:grid-cols-2">
                    <div><dt class="text-xs text-slate-500">Cost borne by</dt><dd>{{ ucfirst((string) ($job->expense_borne_by ?: 'landlord')) }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Deduct from landlord</dt><dd>{{ $job->deduct_from_landlord ? 'Yes' : 'No' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Completed at</dt><dd>{{ $job->completed_at?->format('Y-m-d H:i') ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Tenant recovery invoice</dt><dd>
                        @if ($job->tenant_charge_invoice_id)
                            <a href="{{ route('property.revenue.invoices.show', $job->tenant_charge_invoice_id) }}" data-turbo-frame="property-main" class="font-medium text-indigo-700 hover:underline">Invoice #{{ $job->tenant_charge_invoice_id }}</a>
                        @else
                            —
                        @endif
                    </dd></div>
                </dl>
            </section>

            <div class="flex gap-2">
                @include('property.agent.settings.system_setup.partials.record_custom_fields', ['module' => 'maintenance', 'record' => $job])
                <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Save changes</button>
                <a href="{{ route('property.maintenance.jobs') }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Back</a>
            </div>
        </form>
</x-property.crud-shell>
