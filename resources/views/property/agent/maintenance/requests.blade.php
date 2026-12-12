@php
    $showRequestFormByDefault = $errors->hasAny(['property_id', 'property_unit_id', 'property_unit_ids', 'category', 'urgency', 'description', 'assigned_user_id', 'estimated_cost', 'cost_bearer', 'report_source', 'access_instructions', 'attachments']);
    $maintenanceErrorKeys = collect($errors->keys());
    $maintenanceHasAssignmentErrors = $errors->hasAny(['assigned_user_id', 'estimated_cost', 'cost_bearer', 'access_instructions', 'attachments'])
        || $maintenanceErrorKeys->contains(fn ($key) => \Illuminate\Support\Str::startsWith((string) $key, ['attachments.', 'custom_fields.']));
    $maintenanceInitialTab = $errors->hasAny(['property_id', 'property_unit_id', 'property_unit_ids']) ? 'location' : ($maintenanceHasAssignmentErrors ? 'assignment' : 'request');
    $showRequestFormByDefault = $showRequestFormByDefault || $maintenanceErrorKeys->contains(fn ($key) => \Illuminate\Support\Str::startsWith((string) $key, ['attachments.', 'custom_fields.']));
    $oldSelectedUnitIds = array_values(array_unique(array_filter(array_map('intval', (array) old('property_unit_ids', old('property_unit_id') ? [old('property_unit_id')] : [])))));
@endphp
<x-property.workspace
    :legacy-toolbar="false"
    :show-search="false"
    title="Maintenance requests"
    subtitle="Intake from agents — urgency, property or unit, and description."
    back-route="property.maintenance.index"
    :stats="$stats"
    :columns="$columns"
    :table-rows="$tableRows"
    empty-title="No maintenance requests"
    empty-hint="Log a request below; create a job from the Jobs screen once scoped."
>
    <x-slot name="pageModalsAttributes" x-data="{!! \Illuminate\Support\Js::from([
        'showRequestForm' => $showRequestFormByDefault,
        'showAssignStaff' => false,
        'assignStaffAction' => '',
        'assignStaffLabel' => '',
        'assignableStaff' => [],
        'assignedStaffId' => '',
        'showCreateJob' => false,
        'showRequestUrgency' => false,
        'showRequestStatus' => false,
        'showDeleteRequest' => false,
        'maintenanceActionUrl' => '',
        'maintenanceActionLabel' => '',
        'maintenanceUrgency' => 'normal',
        'maintenanceRequestStatus' => '',
    ]) !!}" ></x-slot>

        <x-slot name="actions">
            @if ($maintenanceEnabled)
            <button
                type="button"
                class="inline-flex items-center justify-center gap-2 rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700"
                data-property-modal-open="showRequestForm" @click="showRequestForm = true"
            >
                <i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i>
                <span>Add maintenance request</span>
            </button>
            @endif
        </x-slot>

        <x-slot name="modals">
            @if ($maintenanceEnabled)
            @if ($canManageRequests)
                <x-property.modal
                    show="showAssignStaff"
                    close="showAssignStaff = false"
                    name="maintenance-request-assign-staff"
                    title="Assign staff"
                    max-width="md"
                >
                    <form method="post" :action="assignStaffAction" class="space-y-4">
                        @csrf
                        <p class="text-sm text-slate-600 dark:text-slate-300">
                            Select an eligible staff member for <span class="font-semibold text-slate-900 dark:text-white" x-text="assignStaffLabel"></span>.
                        </p>
                        <div>
                            <label for="maintenance-request-assignee" class="block text-xs font-semibold uppercase text-slate-500">Staff member</label>
                            <select id="maintenance-request-assignee" name="assigned_user_id" x-model="assignedStaffId" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">
                                <option value="">Unassigned</option>
                                <template x-for="staff in assignableStaff" :key="staff.id">
                                    <option :value="String(staff.id)" x-text="staff.name"></option>
                                </template>
                            </select>
                            <p x-show="assignableStaff.length === 0" class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                No eligible staff are assigned to this property. Add a staff member to the property team and grant maintenance resolve access.
                            </p>
                        </div>
                        <div class="flex justify-end gap-2">
                            <button type="button" @click="showAssignStaff = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700">Cancel</button>
                            <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save assignment</button>
                        </div>
                    </form>
                </x-property.modal>

                <x-property.modal show="showCreateJob" close="showCreateJob = false" name="maintenance-request-create-job" title="Create maintenance job" max-width="md">
                    <form method="post" :action="maintenanceActionUrl" class="space-y-4">
                        @csrf
                        <p class="text-sm text-slate-600 dark:text-slate-300">Create a job from <span class="font-semibold text-slate-900 dark:text-white" x-text="maintenanceActionLabel"></span>? You can add a vendor and quote on the job screen.</p>
                        <div class="flex justify-end gap-2"><button type="button" @click="showCreateJob = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm">Cancel</button><button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Create job</button></div>
                    </form>
                </x-property.modal>

                <x-property.modal show="showDeleteRequest" close="showDeleteRequest = false" name="maintenance-request-delete" title="Delete maintenance request" max-width="md">
                    <form method="post" :action="maintenanceActionUrl" class="space-y-4">
                        @csrf @method('DELETE')
                        <p class="text-sm text-slate-600 dark:text-slate-300">Delete <span class="font-semibold text-slate-900 dark:text-white" x-text="maintenanceActionLabel"></span>? Any linked jobs will also be removed.</p>
                        <div class="flex justify-end gap-2"><button type="button" @click="showDeleteRequest = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm">Cancel</button><button type="submit" class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white">Delete request</button></div>
                    </form>
                </x-property.modal>

                <x-property.modal show="showRequestUrgency" close="showRequestUrgency = false" name="maintenance-request-priority" title="Update request priority" max-width="md">
                    <form method="post" :action="maintenanceActionUrl" class="space-y-4">
                        @csrf
                        <p class="text-sm text-slate-600 dark:text-slate-300">Set priority for <span class="font-semibold text-slate-900 dark:text-white" x-text="maintenanceActionLabel"></span>.</p>
                        <div><label class="block text-xs font-semibold uppercase text-slate-500">Priority</label><select name="urgency" x-model="maintenanceUrgency" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900"><option value="normal">Normal</option><option value="urgent">Urgent</option><option value="emergency">Emergency</option></select></div>
                        <div class="flex justify-end gap-2"><button type="button" @click="showRequestUrgency = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm">Cancel</button><button type="submit" class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white">Save priority</button></div>
                    </form>
                </x-property.modal>

                <x-property.modal show="showRequestStatus" close="showRequestStatus = false" name="maintenance-request-status" title="Update maintenance request" max-width="md">
                    <form method="post" :action="maintenanceActionUrl" class="space-y-4">
                        @csrf
                        <input type="hidden" name="status" :value="maintenanceRequestStatus" />
                        <p class="text-sm text-slate-600 dark:text-slate-300"><span x-text="maintenanceActionLabel"></span> will be <strong x-text="maintenanceRequestStatus === 'in_progress' ? 'moved to in progress' : (maintenanceRequestStatus === 'done' ? 'marked resolved' : 'reopened')"></strong>.</p>
                        <div x-show="maintenanceRequestStatus === 'done'"><label class="block text-xs font-semibold uppercase text-slate-500">Resolution notes <span class="font-normal normal-case">(optional)</span></label><textarea name="resolution_notes" rows="4" maxlength="2000" placeholder="What was done?" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900"></textarea></div>
                        <div class="flex justify-end gap-2"><button type="button" @click="showRequestStatus = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm">Cancel</button><button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white" x-text="maintenanceRequestStatus === 'in_progress' ? 'Start triage' : (maintenanceRequestStatus === 'done' ? 'Resolve request' : 'Reopen request')"></button></div>
                    </form>
                </x-property.modal>
            @endif
            <x-property.modal
                show="showRequestForm"
                close="showRequestForm = false"
                name="maintenance-request-create"
                title="New maintenance request"
                max-width="2xl"
            >
            <form
                method="post"
                action="{{ route('property.maintenance.requests.store') }}"
                enctype="multipart/form-data"
                class="space-y-3"
                x-data="{
                    propertyId: @js((string) old('property_id')),
                    selectedUnitIds: @js($oldSelectedUnitIds),
                    selectedUnits: [],
                    unitSearch: '',
                    units: [],
                    staffOptions: [],
                    requestTab: @js($maintenanceInitialTab),
                    selectRequestTab(event) { const panel = event.target.closest('[data-request-tab-panel]'); if (panel) this.requestTab = panel.dataset.requestTabPanel; },
                    assignedStaffId: @js((string) old('assigned_user_id', '')),
                    loadingUnits: false,
                    unitsUrl: @js($unitOptionsUrl),
                    isSelected(unitId) {
                        return this.selectedUnitIds.includes(Number(unitId));
                    },
                    toggleUnit(unit) {
                        const id = Number(unit.id);
                        if (this.isSelected(id)) {
                            this.selectedUnitIds = this.selectedUnitIds.filter(selectedId => selectedId !== id);
                            this.selectedUnits = this.selectedUnits.filter(selected => Number(selected.id) !== id);
                        } else {
                            this.selectedUnitIds.push(id);
                            this.selectedUnits.push({ id, label: unit.label });
                        }
                    },
                    async loadUnits(resetSelection = false) {
                        if (resetSelection) {
                            this.selectedUnitIds = [];
                            this.selectedUnits = [];
                        }
                        this.units = [];
                        this.staffOptions = [];
                        if (!this.propertyId) return;
                        this.loadingUnits = true;
                        try {
                            const url = new URL(this.unitsUrl, window.location.origin);
                            url.searchParams.set('property_id', this.propertyId);
                            url.searchParams.set('q', this.unitSearch.trim());
                            url.searchParams.set('limit', '250');
                            this.selectedUnitIds.forEach(id => url.searchParams.append('selected_unit_ids[]', id));
                            const response = await fetch(url.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                            if (response.ok) {
                                const payload = await response.json();
                                this.units = payload.units || [];
                                this.staffOptions = payload.staff || [];
                                this.selectedUnits = this.selectedUnitIds.map(id => {
                                    const match = this.units.find(unit => Number(unit.id) === Number(id));
                                    return match ? { id: Number(match.id), label: match.label } : this.selectedUnits.find(selected => Number(selected.id) === Number(id));
                                }).filter(Boolean);
                            }
                        } finally {
                            this.loadingUnits = false;
                        }
                    }
                }"
                @invalid.capture="selectRequestTab($event)"
                x-init="if (propertyId) loadUnits(false)"
            >
                <input type="hidden" name="_token" value="{{ csrf_token() }}" />
                <div class="flex gap-2 overflow-x-auto border-b border-slate-200 dark:border-slate-700" role="tablist" aria-label="Maintenance request details">
                    <button type="button" role="tab" @click="requestTab = 'location'" :aria-selected="requestTab === 'location'" :class="requestTab === 'location' ? 'border-blue-600 text-blue-700 dark:text-blue-300' : 'border-transparent text-slate-600 dark:text-slate-300'" class="shrink-0 border-b-2 px-3 py-2 text-sm font-semibold">Location</button>
                    <button type="button" role="tab" @click="requestTab = 'request'" :aria-selected="requestTab === 'request'" :class="requestTab === 'request' ? 'border-blue-600 text-blue-700 dark:text-blue-300' : 'border-transparent text-slate-600 dark:text-slate-300'" class="shrink-0 border-b-2 px-3 py-2 text-sm font-semibold">Request details</button>
                    <button type="button" role="tab" @click="requestTab = 'assignment'" :aria-selected="requestTab === 'assignment'" :class="requestTab === 'assignment' ? 'border-blue-600 text-blue-700 dark:text-blue-300' : 'border-transparent text-slate-600 dark:text-slate-300'" class="shrink-0 border-b-2 px-3 py-2 text-sm font-semibold">Assignment &amp; access</button>
                </div>
                <section data-request-tab-panel="location" x-show="requestTab === 'location'" x-cloak class="space-y-3">
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Property</label>
                    <select
                        name="property_id"
                        x-model="propertyId"
                        @change="unitSearch = ''; assignedStaffId = ''; loadUnits(true)"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2"
                    >
                        <option value="">Select property...</option>
                        {!! $propertyOptions !!}
                    </select>
                    <p class="empty:hidden text-xs text-red-600 mt-1">{{ $errors->first('property_id') }}</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Units <span class="font-normal text-slate-400">(optional)</span></label>
                    <input
                        type="search"
                        x-model="unitSearch"
                        @input.debounce.300ms="loadUnits()"
                        :disabled="!propertyId"
                        placeholder="Search unit label…"
                        class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2 disabled:bg-slate-100"
                    />
                    <div class="mt-2 max-h-48 overflow-y-auto rounded-lg border border-slate-200 bg-white p-2 dark:border-slate-600 dark:bg-gray-900" role="group" aria-label="Select affected units">
                        <p x-show="!loadingUnits && units.length === 0" class="px-2 py-2 text-sm text-slate-500">No matching units.</p>
                        <template x-for="unit in units" :key="unit.id">
                            <label class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-2 text-sm hover:bg-slate-50 dark:hover:bg-slate-800">
                                <input type="checkbox" :checked="isSelected(unit.id)" @change="toggleUnit(unit)" :disabled="!propertyId" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500" />
                                <span x-text="unit.label"></span>
                            </label>
                        </template>
                    </div>
                    <template x-for="unitId in selectedUnitIds" :key="unitId">
                        <input type="hidden" name="property_unit_ids[]" :value="unitId" />
                    </template>
                    <div x-show="selectedUnits.length" class="mt-2 flex flex-wrap gap-1">
                        <template x-for="unit in selectedUnits" :key="unit.id">
                            <span class="rounded-full bg-emerald-50 px-2 py-1 text-xs font-medium text-emerald-800" x-text="unit.label"></span>
                        </template>
                    </div>
                    <p x-show="loadingUnits" class="mt-1 text-xs text-slate-500">Loading units…</p>
                    <p class="empty:hidden mt-1 text-xs text-red-600">{{ $errors->first('property_unit_ids') }}</p>
                </div>
                </section>
                <section data-request-tab-panel="request" x-show="requestTab === 'request'" x-cloak class="space-y-3">
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Category</label>
                    <select name="category" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">@foreach (($maintenanceCategories ?? config('property_maintenance.categories', [])) as $key => $label)<option value="{{ $key }}" @selected(old('category', 'other') === $key)>{{ $label }}</option>@endforeach</select>
                        <p class="empty:hidden text-xs text-red-600 mt-1">{{ $errors->first('category') }}</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Urgency</label>
                    <select name="urgency" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                        <option value="normal" @selected(old('urgency', 'normal') === 'normal')>Normal</option>
                        <option value="urgent" @selected(old('urgency') === 'urgent')>Urgent</option>
                        <option value="emergency" @selected(old('urgency') === 'emergency')>Emergency</option>
                    </select>
                    <p class="empty:hidden text-xs text-red-600 mt-1">{{ $errors->first('urgency') }}</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Description</label>
                    <textarea name="description" rows="3" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">{{ old('description') }}</textarea>
                    <p class="empty:hidden text-xs text-red-600 mt-1">{{ $errors->first('description') }}</p>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Reported by</label>
                        <select name="report_source" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                            <option value="">Select…</option>
                            <option value="tenant" @selected(old('report_source') === 'tenant')>Tenant</option>
                            <option value="caretaker" @selected(old('report_source') === 'caretaker')>Caretaker</option>
                            <option value="staff" @selected(old('report_source') === 'staff')>Other staff member</option>
                            <option value="inspection" @selected(old('report_source') === 'inspection')>Routine inspection</option>
                            <option value="other" @selected(old('report_source') === 'other')>Other</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Who should pay?</label>
                        <select name="cost_bearer" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                            <option value="">Decide later</option>
                            <option value="landlord" @selected(old('cost_bearer') === 'landlord')>Landlord</option>
                            <option value="tenant" @selected(old('cost_bearer') === 'tenant')>Tenant</option>
                            <option value="agency" @selected(old('cost_bearer') === 'agency')>Agency / service charge</option>
                        </select>
                    </div>
                </div>
                </section>
                <section data-request-tab-panel="assignment" x-show="requestTab === 'assignment'" x-cloak class="space-y-3">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Assign to staff <span class="font-normal text-slate-400">(optional)</span></label>
                        <select name="assigned_user_id" x-model="assignedStaffId" :disabled="!propertyId || staffOptions.length === 0" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2 disabled:bg-slate-100">
                            <option value="">Unassigned</option>
                            <template x-for="staff in staffOptions" :key="staff.id"><option :value="staff.id" x-text="staff.name"></option></template>
                        </select>
                        <p x-show="propertyId && staffOptions.length === 0" class="mt-1 text-xs text-slate-500">No eligible maintenance staff are assigned to this property yet.</p>
                        <p class="empty:hidden text-xs text-red-600 mt-1">{{ $errors->first('assigned_user_id') }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Estimated cost (KES) <span class="font-normal text-slate-400">(optional)</span></label>
                        <input type="number" name="estimated_cost" min="0" step="0.01" value="{{ old('estimated_cost') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                        <p class="empty:hidden text-xs text-red-600 mt-1">{{ $errors->first('estimated_cost') }}</p>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Access instructions / best time to visit <span class="font-normal text-slate-400">(optional)</span></label>
                        <textarea name="access_instructions" rows="2" maxlength="2000" placeholder="For example: call the tenant before entering; best time is after 2 pm." class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">{{ old('access_instructions') }}</textarea>
                        <p class="empty:hidden text-xs text-red-600 mt-1">{{ $errors->first('access_instructions') }}</p>
                    </div>
                </div>
                @include('property.partials.maintenance_attachments_field')
                @include('property.agent.settings.system_setup.partials.record_custom_fields', ['module' => 'maintenance'])
                </section>
                <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Submit request</button>
            </form>
            </x-property.modal>
            @endif
        </x-slot>

        <x-slot name="secondary">
            @if ($workflowAutoAssignTickets)
                <p class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800 dark:border-emerald-500/40 dark:bg-emerald-500/10 dark:text-emerald-200 max-w-2xl">
                    Workflow automation is ON: new requests are auto-routed to triage.
                </p>
            @endif
            @if (! $maintenanceEnabled)
                <div class="rounded-xl border border-amber-200 bg-amber-50/80 px-4 py-3 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200 max-w-2xl">
                    Maintenance request form is currently disabled in System setup.
                </div>
            @endif
        </x-slot>

    <x-slot name="toolbar">
        @include('property.agent.partials.filter_toolbars.maintenance_requests', ['filters' => $filters])
    </x-slot>

        <x-slot name="footer">
            @if (isset($requestPager))
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-xs text-slate-500">
                    Showing {{ $requestPager->firstItem() ?? 0 }}-{{ $requestPager->lastItem() ?? 0 }} of {{ $requestPager->total() }} requests.
                </p>
                <div>
                    {{ $requestPager->onEachSide(1)->links() }}
                </div>
            </div>
            @endif
        </x-slot>
</x-property.workspace>
