<x-property.crud-shell :in-property-form-modal="$inPropertyFormModal ?? false"
    title="Edit maintenance request"
    subtitle="Update ticket details, urgency, and status for an existing maintenance request."
    back-route="property.maintenance.requests"
    :stats="[
        ['label' => 'Request ID', 'value' => '#'.$requestItem->id, 'hint' => $requestItem->created_at->format('Y-m-d')],
        ['label' => 'Reported by', 'value' => $requestItem->reportedBy?->name ?? '—', 'hint' => 'Request owner'],
    ]"
    :columns="[]"
>
    <form method="post" action="{{ route('property.maintenance.requests.update', $requestItem) }}" enctype="multipart/form-data" class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-5 shadow-sm space-y-3 max-w-2xl">
        @csrf
        @method('PUT')
        <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Request details</h3>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Unit</label>
            <x-property.quick-create-select
                name="property_unit_id"
                :required="false"
                :options="collect([['value' => '', 'label' => 'Whole property (all units)', 'selected' => (string) old('property_unit_id', $requestItem->property_unit_id) === '']])->merge(collect($units)->map(fn($u) => ['value' => $u->id, 'label' => $u->property->name.' / '.$u->label, 'selected' => (string) old('property_unit_id', $requestItem->property_unit_id) === (string) $u->id]))->all()"
                :create="\App\Support\Property\PmUnitQuickCreateFields::config(collect($units)->map(fn($u) => ['value' => $u->property_id, 'label' => $u->property->name])->unique('value')->values()->all())"
            />
            @error('property_unit_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Category</label>
            <select name="category" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">@foreach (($maintenanceCategories ?? config('property_maintenance.categories', [])) as $key => $label)<option value="{{ $key }}" @selected(old('category', $requestItem->category) === $key)>{{ $label }}</option>@endforeach</select>
            @error('category')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Urgency</label>
                <select name="urgency" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    <option value="normal" @selected(old('urgency', $requestItem->urgency) === 'normal')>Normal</option>
                    <option value="urgent" @selected(old('urgency', $requestItem->urgency) === 'urgent')>Urgent</option>
                    <option value="emergency" @selected(old('urgency', $requestItem->urgency) === 'emergency')>Emergency</option>
                </select>
                @error('urgency')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Status</label>
                <select name="status" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    <option value="open" @selected(old('status', $requestItem->status) === 'open')>Open</option>
                    <option value="in_progress" @selected(old('status', $requestItem->status) === 'in_progress')>In progress</option>
                    <option value="done" @selected(old('status', $requestItem->status) === 'done')>Done</option>
                    <option value="closed" @selected(old('status', $requestItem->status) === 'closed')>Closed</option>
                </select>
                @error('status')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Description</label>
            <textarea name="description" rows="4" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">{{ old('description', $requestItem->description) }}</textarea>
            @error('description')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
            <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Reported by</label><select name="report_source" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2"><option value="">Not specified</option><option value="tenant" @selected(old('report_source', $requestItem->report_source) === 'tenant')>Tenant</option><option value="caretaker" @selected(old('report_source', $requestItem->report_source) === 'caretaker')>Caretaker</option><option value="staff" @selected(old('report_source', $requestItem->report_source) === 'staff')>Other staff member</option><option value="inspection" @selected(old('report_source', $requestItem->report_source) === 'inspection')>Routine inspection</option><option value="other" @selected(old('report_source', $requestItem->report_source) === 'other')>Other</option></select></div>
            <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Who should pay?</label><select name="cost_bearer" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2"><option value="">Decide later</option><option value="landlord" @selected(old('cost_bearer', $requestItem->cost_bearer) === 'landlord')>Landlord</option><option value="tenant" @selected(old('cost_bearer', $requestItem->cost_bearer) === 'tenant')>Tenant</option><option value="agency" @selected(old('cost_bearer', $requestItem->cost_bearer) === 'agency')>Agency / service charge</option></select></div>
            <div><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Estimated cost (KES)</label><input type="number" name="estimated_cost" min="0" step="0.01" value="{{ old('estimated_cost', $requestItem->estimated_cost) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />@error('estimated_cost')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Access instructions / best time to visit</label><textarea name="access_instructions" rows="2" maxlength="2000" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">{{ old('access_instructions', $requestItem->access_instructions) }}</textarea>@error('access_instructions')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
        </div>
        @include('property.agent.maintenance.partials.existing_attachments', ['requestItem' => $requestItem])
        @include('property.partials.maintenance_attachments_field')
        <div class="flex gap-2">
            @include('property.agent.settings.system_setup.partials.record_custom_fields', ['module' => 'maintenance', 'record' => $requestItem])
            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Save changes</button>
            <a href="{{ route('property.maintenance.requests') }}" class="rounded-xl border border-slate-300 dark:border-slate-600 px-4 py-2 text-sm font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50">Back</a>
        </div>
    </form>
</x-property.crud-shell>

