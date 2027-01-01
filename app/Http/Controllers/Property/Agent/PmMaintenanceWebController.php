<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\PmMaintenanceJob;
use App\Models\PmLease;
use App\Models\PmMaintenanceRequest;
use App\Models\PmMaintenanceRequestFile;
use App\Models\PmMaintenanceJobFile;
use App\Models\PmMessageLog;
use App\Models\PmVendor;
use App\Models\Property;
use App\Models\PropertyPortalSetting;
use App\Models\PropertyUnit;
use App\Support\CsvExport;
use App\Support\TabularExport;
use App\Support\Property\MaintenanceAttachmentType;
use App\Services\Property\PropertyAccountingPostingService;
use App\Services\Property\PropertyHrWorkflowService;
use App\Services\Property\PropertyMoney;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use App\Http\Controllers\Property\Concerns\RespondsWithPropertyFormModal;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PmMaintenanceWebController extends Controller
{
    use RespondsWithPropertyFormModal;

    private function notifyTenantProgress(PmMaintenanceRequest $requestItem, string $subject, string $body): void
    {
        $requestItem->loadMissing(['reportedBy', 'unit.property']);
        $userId = (int) ($requestItem->reported_by_user_id ?? 0);
        if ($userId <= 0) {
            return;
        }

        PmMessageLog::query()->create([
            'user_id' => $userId,
            'channel' => 'system',
            'to_address' => (string) ($requestItem->reportedBy?->email ?? ('user:'.$userId)),
            'subject' => $subject,
            'body' => $body,
            'delivery_status' => 'sent',
            'delivery_error' => null,
            'sent_at' => now(),
        ]);
    }

    public function requests(Request $request): View
    {
        $maintenanceEnabled = PropertyPortalSetting::getWorkspaceValue('form_maintenance_enabled', '1') === '1';
        $workflowAutoAssignTickets = PropertyPortalSetting::getValue('workflow_auto_assign_tickets', '0') === '1';
        $filters = $request->only(['q', 'status', 'urgency', 'unit_id', 'from', 'to', 'sort', 'dir', 'per_page']);
        $requestQuery = $this->requestsQuery($filters);
        $requestStats = (clone $requestQuery)
            ->reorder()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $perPage = $this->listPerPage($filters);
        $requests = $requestQuery->paginate($perPage)->withQueryString();

        $stats = [
            ['label' => 'Open', 'value' => (string) ($requestStats['open'] ?? 0), 'hint' => ''],
            ['label' => 'In progress', 'value' => (string) ($requestStats['in_progress'] ?? 0), 'hint' => ''],
            ['label' => 'Done', 'value' => (string) ($requestStats['done'] ?? 0), 'hint' => ''],
            ['label' => 'Total', 'value' => (string) $requests->total(), 'hint' => 'Filtered'],
        ];
        if (Schema::hasColumn('pm_maintenance_requests', 'sla_resolution_due_at')) {
            $overdue = PmMaintenanceRequest::query()->whereNotIn('status', ['done', 'closed', 'cancelled'])
                ->where(function (Builder $query): void {
                    $query->where('sla_response_due_at', '<', now())->orWhere('sla_resolution_due_at', '<', now());
                })->count();
            $stats[] = ['label' => 'SLA overdue', 'value' => (string) $overdue, 'hint' => 'Open requests past target'];
        }

        $canManageRequests = (bool) $request->user()?->hasPmPermission('maintenance.manage');
        $hrWorkflow = app(PropertyHrWorkflowService::class);
        $staffByProperty = [];
        foreach ($requests->getCollection() as $requestRow) {
            $propertyId = (int) ($requestRow->property_id ?: $requestRow->unit?->property_id ?: 0);
            if ($propertyId > 0 && ! array_key_exists($propertyId, $staffByProperty)) {
                $staffByProperty[$propertyId] = $hrWorkflow
                    ->usersHolding($hrWorkflow->assignedEmployees($propertyId), 'maintenance.resolve')
                    ->map(fn ($staff) => ['id' => (int) $staff->id, 'name' => (string) $staff->name])
                    ->all();
            }
        }
        $rows = $requests->getCollection()->map(function (PmMaintenanceRequest $r) use ($canManageRequests, $staffByProperty) {
            $actionsBody = '<a href="'.route('property.maintenance.requests.show', $r).'" data-turbo-frame="property-main" data-turbo-prefetch="false" class="block px-3 py-2 text-xs text-blue-700 hover:bg-blue-50">View</a>'
                .'<a href="'.route('property.maintenance.requests.edit', $r).'" data-turbo-frame="property-main" data-turbo-prefetch="false" class="block px-3 py-2 text-xs text-slate-700 hover:bg-slate-50">Edit</a>';
            $propertyId = (int) ($r->property_id ?: $r->unit?->property_id ?: 0);
            $staffOptions = $staffByProperty[$propertyId] ?? [];
            if ($canManageRequests) {
                $staffPayload = json_encode($staffOptions, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP);
                $actionsBody .= '<button type="button" data-property-modal-open="showAssignStaff" data-assign-url="'.e(route('property.maintenance.requests.assignee', $r)).'" data-assign-label="'.e('#'.$r->id.' · '.$r->locationLabel()).'" data-staff-options="'.e($staffPayload ?: '[]').'" data-assigned-user-id="'.(int) ($r->assigned_user_id ?? 0).'" class="block w-full border-t border-slate-100 px-3 py-2 text-left text-xs font-medium text-indigo-700 hover:bg-indigo-50">'.($r->assigned_user_id ? 'Change staff assignment' : 'Assign staff').'</button>';
            }

            $activeJob = $r->jobs->sortByDesc('id')->first(fn (PmMaintenanceJob $job) => in_array($job->status, ['quoted', 'approved', 'in_progress'], true));
            $vendorJob = ($activeJob && $activeJob->vendor)
                ? $activeJob
                : $r->jobs->sortByDesc('id')->first(fn (PmMaintenanceJob $job) => $job->vendor !== null);
            if ($activeJob) {
                $actionsBody .= '<a href="'.route('property.maintenance.jobs.edit', $activeJob).'" data-turbo-frame="property-main" class="block border-t border-slate-100 px-3 py-2 text-xs font-medium text-indigo-700 hover:bg-indigo-50">Open job #'.$activeJob->id.'</a>';
            } elseif ($canManageRequests && ! in_array($r->status, ['done', 'closed'], true)) {
                $actionsBody .= '<button type="button" data-property-modal-open="showCreateJob" data-action-url="'.e(route('property.maintenance.requests.create_job', $r)).'" data-action-label="'.e('#'.$r->id.' · '.$r->locationLabel()).'" class="block w-full border-t border-slate-100 px-3 py-2 text-left text-xs font-medium text-indigo-700 hover:bg-indigo-50">Create job</button>';
            }

            if ($canManageRequests && ! in_array($r->status, ['done', 'closed'], true)) {
                $actionsBody .= '<button type="button" data-property-modal-open="showRequestUrgency" data-action-url="'.e(route('property.maintenance.requests.urgency', $r)).'" data-action-label="'.e('#'.$r->id.' · '.$r->locationLabel()).'" data-current-urgency="'.e((string) $r->urgency).'" class="block w-full border-t border-slate-100 px-3 py-2 text-left text-xs font-medium text-amber-800 hover:bg-amber-50">Update priority</button>';
            }
            if ($canManageRequests && ! in_array($r->status, ['done', 'closed'], true)) {
                $statusUrl = e(route('property.maintenance.requests.status', ['requestItem' => $r]));
                $actionLabel = e('#'.$r->id.' · '.$r->locationLabel());
                $actionsBody .= '<button type="button" data-property-modal-open="showRequestStatus" data-action-url="'.$statusUrl.'" data-action-label="'.$actionLabel.'" data-request-status="in_progress" class="block w-full px-3 py-2 text-left text-xs text-slate-700 hover:bg-slate-50">Triage</button>';
                $actionsBody .= '<button type="button" data-property-modal-open="showRequestStatus" data-action-url="'.$statusUrl.'" data-action-label="'.$actionLabel.'" data-request-status="done" class="block w-full border-t border-slate-100 px-3 py-2 text-left text-xs text-emerald-700 hover:bg-emerald-50">Resolve request</button>';
            } elseif ($canManageRequests) {
                $actionsBody .= '<button type="button" data-property-modal-open="showRequestStatus" data-action-url="'.e(route('property.maintenance.requests.status', ['requestItem' => $r])).'" data-action-label="'.e('#'.$r->id.' · '.$r->locationLabel()).'" data-request-status="open" class="block w-full border-t border-slate-100 px-3 py-2 text-left text-xs font-medium text-amber-700 hover:bg-amber-50">Reopen request</button>';
            }
            if ($canManageRequests) {
                $actionsBody .= '<button type="button" data-property-modal-open="showDeleteRequest" data-action-url="'.e(route('property.maintenance.requests.destroy', $r)).'" data-action-label="'.e('#'.$r->id.' · '.$r->locationLabel()).'" class="block w-full border-t border-slate-100 px-3 py-2 text-left text-xs text-rose-700 hover:bg-rose-50">Delete</button>';
            }

            $actions = new HtmlString(
                '<div class="relative inline-block text-left" data-row-ignore-click>'.
                '<details data-property-dropdown-root>'.
                '<summary class="list-none cursor-pointer rounded border border-slate-300 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Actions <span class="text-slate-400">▼</span></summary>'.
                '<div data-property-dropdown-menu class="absolute right-0 z-30 mt-1 w-40 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-lg">'.
                $actionsBody.
                '</div>'.
                '</details>'.
                '</div>'
            );

            $sla = ! Schema::hasColumn('pm_maintenance_requests', 'sla_resolution_due_at')
                ? 'SLA migration required'
                : (in_array($r->status, ['done', 'closed', 'cancelled'], true)
                    ? 'Closed'
                    : ((($r->sla_response_due_at && $r->sla_response_due_at->isPast()) || ($r->sla_resolution_due_at && $r->sla_resolution_due_at->isPast()))
                        ? 'OVERDUE'
                        : 'On track'));
            return [
                new HtmlString('<a href="'.route('property.maintenance.requests.show', $r).'" data-turbo-frame="property-main" class="font-medium text-blue-700 hover:underline">#'.$r->id.'</a>'),
                $r->locationLabel(),
                $r->category,
                Str::limit($r->description, 40),
                $r->created_at->format('Y-m-d'),
                ucfirst($r->urgency),
                ucfirst(str_replace('_', ' ', $r->status)),
                new HtmlString(
                    '<span class="block"><span class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Staff</span> '.e($r->assignedUser?->name ?? 'Unassigned').'</span>'
                    .'<span class="mt-1 block"><span class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Vendor</span> '.e($vendorJob?->vendor?->name ?? 'Not assigned').'</span>'
                ),
                $sla,
                $actions,
            ];
        })->all();

        return property_view('property.agent.maintenance.requests', [
            'stats' => $stats,
            'columns' => ['ID', 'Unit', 'Category', 'Summary', 'Reported', 'Priority', 'Status', 'Assigned staff / vendor', 'SLA', 'Actions'],
            'tableRows' => $rows,
            'propertyOptions' => new HtmlString(Property::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (Property $property): string => '<option value="'.e($property->id).'">'.e($property->name).'</option>')
                ->implode('')),
            'unitOptionsUrl' => route('property.maintenance.unit_options', absolute: false),
            'maintenanceEnabled' => $maintenanceEnabled,
            'workflowAutoAssignTickets' => $workflowAutoAssignTickets,
            'canManageRequests' => $canManageRequests,
            'filters' => [...$filters, 'per_page' => $perPage],
            'requestPager' => $requests,
            'maintenanceCategories' => app(\App\Services\Property\PropertyWorkspaceCatalogService::class)->activeMaintenanceCategories(),
        ]);
    }

    public function unitOptions(Request $request): JsonResponse
    {
        $propertyId = max(0, (int) $request->query('property_id', 0));
        if ($propertyId <= 0) {
            return response()->json(['units' => [], 'has_more' => false]);
        }

        Property::query()->findOrFail($propertyId);
        $limit = min(250, max(1, (int) $request->query('limit', 100)));
        $query = PropertyUnit::query()
            ->where('property_id', $propertyId)
            ->orderBy('label');
        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where('label', 'like', $search.'%');
        }

        $units = $query->limit($limit)->get(['id', 'label']);
        $selectedUnitIds = collect((array) $request->query('selected_unit_ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->take(100)
            ->all();
        if ($selectedUnitIds !== []) {
            $selectedUnits = PropertyUnit::query()
                ->where('property_id', $propertyId)
                ->whereIn('id', $selectedUnitIds)
                ->get(['id', 'label']);
            $units = $selectedUnits->concat($units)->unique('id')->values();
        }

        return response()->json([
            'units' => $units->map(fn (PropertyUnit $unit): array => [
                'id' => (string) $unit->id,
                'label' => (string) $unit->label,
            ])->all(),
            'has_more' => $units->count() >= $limit,
            'staff' => app(PropertyHrWorkflowService::class)
                ->usersHolding(app(PropertyHrWorkflowService::class)->assignedEmployees($propertyId), 'maintenance.resolve')
                ->map(fn ($staff) => ['id' => (string) $staff->id, 'name' => (string) $staff->name])
                ->values(),
        ]);
    }

    public function requestsExport(Request $request)
    {
        $filters = $request->only(['q', 'status', 'urgency', 'unit_id', 'from', 'to', 'sort', 'dir']);
        $rows = $this->requestsQuery($filters)->get();
        $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));

        return TabularExport::stream(
            'maintenance_requests_'.now()->format('Ymd_His'),
            ['ID', 'Unit', 'Category', 'Summary', 'Reported', 'Priority', 'Status', 'Assignee'],
            function () use ($rows) {
                foreach ($rows as $r) {
                    yield [
                        '#'.$r->id,
                        $r->locationLabel(),
                        $r->category,
                        $r->description,
                        optional($r->created_at)->format('Y-m-d'),
                        ucfirst((string) $r->urgency),
                        ucfirst(str_replace('_', ' ', (string) $r->status)),
                        $r->assignedUser?->name ?? '',
                    ];
                }
            },
            $format,
            ['title' => 'Maintenance requests'],
        );
    }

    public function storeRequest(Request $request): RedirectResponse
    {
        if (PropertyPortalSetting::getWorkspaceValue('form_maintenance_enabled', '1') !== '1') {
            return back()->with('error', __('Maintenance request form is disabled in System setup.'));
        }
        $workflowAutoAssignTickets = PropertyPortalSetting::getValue('workflow_auto_assign_tickets', '0') === '1';

        $data = $request->validate([
            'property_id' => ['required', 'exists:properties,id'],
            'property_unit_ids' => ['nullable', 'array', 'max:100'],
            'property_unit_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('property_units', 'id')->where(fn ($q) => $q->where('property_id', (int) $request->input('property_id'))),
            ],
            'category' => ['required', 'string', Rule::in(array_keys(app(\App\Services\Property\PropertyWorkspaceCatalogService::class)->activeMaintenanceCategories()))],
            'description' => ['required', 'string', 'max:5000'],
            'urgency' => ['required', 'in:normal,urgent,emergency'],
            'assigned_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'report_source' => ['nullable', 'in:tenant,caretaker,staff,inspection,other'],
            'cost_bearer' => ['nullable', 'in:landlord,tenant,agency'],
            'access_instructions' => ['nullable', 'string', 'max:2000'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
        ]);
        $this->prepareMaintenanceAttachments($request);

        $unitIds = collect($data['property_unit_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->unique()->values();
        $unitId = (int) $unitIds->first();
        if ($unitIds->count() > 1 && ! Schema::hasTable('pm_maintenance_request_units')) {
            return back()->withErrors(['property_unit_ids' => 'Run the latest migrations to link one maintenance request to multiple units.'])->withInput();
        }
        if ($unitId <= 0 && ! \Illuminate\Support\Facades\Schema::hasColumn('pm_maintenance_requests', 'property_id')) {
            return back()->withErrors(['property_unit_ids' => 'Choose at least one unit, or run the latest migrations before logging a whole-property request.'])->withInput();
        }
        $tenantIds = $unitIds->map(fn (int $id) => $this->resolveTenantIdForMaintenanceUnit($id))->filter()->unique()->values();
        $pmTenantId = $tenantIds->count() === 1 ? (int) $tenantIds->first() : null;

        $property = Property::query()->findOrFail((int) $data['property_id']);
        app(\App\Services\Property\PropertyManagementGuardService::class)->assertCanCreateMaintenance($property);
        $hrWorkflow = app(PropertyHrWorkflowService::class);
        $eligibleStaffIds = $hrWorkflow
            ->usersHolding($hrWorkflow->assignedEmployees((int) $property->id), 'maintenance.resolve')
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        $assigneeId = (int) ($data['assigned_user_id'] ?? 0);
        if ($assigneeId > 0 && ! in_array($assigneeId, $eligibleStaffIds, true)) {
            throw ValidationException::withMessages(['assigned_user_id' => 'Choose a staff member assigned to this property with maintenance access.']);
        }

        $attributes = [
            'property_unit_id' => $unitId > 0 ? $unitId : null,
            'pm_tenant_id' => $pmTenantId,
            'reported_by_user_id' => $request->user()->id,
            'assigned_user_id' => $assigneeId > 0 ? $assigneeId : null,
            'status' => $workflowAutoAssignTickets ? 'in_progress' : 'open',
            'category' => (string) $data['category'],
            'description' => (string) $data['description'],
            'urgency' => (string) $data['urgency'],
            ...app(\App\Services\Property\PropertyWorkspaceCatalogService::class)->maintenanceDeadlines((string) $data['category'], (int) $property->agent_user_id),
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('pm_maintenance_requests', 'property_id')) {
            $attributes['property_id'] = (int) $data['property_id'];
        }
        foreach (['report_source', 'cost_bearer', 'access_instructions', 'estimated_cost'] as $field) {
            if (Schema::hasColumn('pm_maintenance_requests', $field)) {
                $attributes[$field] = $data[$field] ?? null;
            }
        }

        $ticket = PmMaintenanceRequest::query()->create($attributes);
        if (Schema::hasTable('pm_maintenance_request_units')) {
            $ticket->units()->sync($unitIds->all());
        }
        $this->storeMaintenanceAttachments($request, $ticket);
        $routedTo = app(PropertyHrWorkflowService::class)->routeMaintenanceRequest($ticket);

        $success = $routedTo
            ? 'Maintenance request logged and sent to '.$routedTo.'.'
            : ($workflowAutoAssignTickets
                ? 'Maintenance request logged and auto-routed to triage.'
                : 'Maintenance request logged.');

        $hubRedirect = \App\Support\Property\TenantHubRedirect::toShow(
            $request,
            $pmTenantId ?: (int) $request->input('return_tenant_id'),
            'maintenance',
            $success
        );
        if ($hubRedirect) {
            return $hubRedirect;
        }

        $propertyHubRedirect = \App\Support\Property\PropertyHubRedirect::toShow(
            $request,
            (int) ($data['property_id'] ?? 0),
            'maintenance',
            $success
        );
        if ($propertyHubRedirect) {
            return $propertyHubRedirect;
        }

        return back()->with('success', $success);
    }

    public function updateRequestStatus(Request $request, PmMaintenanceRequest $requestItem): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:open,in_progress,done,closed'],
            'resolution_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $oldStatus = (string) $requestItem->status;
        $requestItem->update([
            'status' => $data['status'],
            'resolution_notes' => $data['status'] === 'done' || $data['status'] === 'closed'
                ? ($data['resolution_notes'] ?? $requestItem->resolution_notes)
                : $requestItem->resolution_notes,
            'resolved_at' => in_array($data['status'], ['done', 'closed'], true) ? now() : null,
        ]);
        $newStatus = (string) $data['status'];
        if ($oldStatus !== $newStatus) {
            $unitLabel = $requestItem->locationLabel();
            $this->notifyTenantProgress(
                $requestItem,
                'Maintenance request #'.$requestItem->id.' update',
                'Your request at '.$unitLabel.' moved from '
                .str_replace('_', ' ', $oldStatus)
                .' to '
                .str_replace('_', ' ', $newStatus)
                .'.'
            );
        }

        return back()->with('success', 'Request status updated.');
    }

    public function assignRequest(Request $request, PmMaintenanceRequest $requestItem): RedirectResponse
    {
        $data = $request->validate([
            'assigned_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $propertyId = (int) ($requestItem->property_id ?: $requestItem->unit?->property_id ?: 0);
        $eligibleIds = app(PropertyHrWorkflowService::class)
            ->usersHolding(app(PropertyHrWorkflowService::class)->assignedEmployees($propertyId), 'maintenance.resolve')
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        $assigneeId = (int) ($data['assigned_user_id'] ?? 0);
        if ($assigneeId > 0 && ! in_array($assigneeId, $eligibleIds, true)) {
            throw ValidationException::withMessages(['assigned_user_id' => 'Choose an active staff member assigned to this property with maintenance resolve access.']);
        }

        $previousAssigneeId = (int) ($requestItem->assigned_user_id ?? 0);
        $requestItem->update(['assigned_user_id' => $assigneeId > 0 ? $assigneeId : null]);
        if ($assigneeId > 0 && $assigneeId !== $previousAssigneeId && Schema::hasTable('pm_message_logs')) {
            $assignee = \App\Models\User::query()->find($assigneeId);
            if ($assignee) {
                PmMessageLog::query()->create([
                    'user_id' => $assigneeId,
                    'channel' => 'system',
                    'to_address' => (string) ($assignee->email ?: 'user:'.$assigneeId),
                    'subject' => 'Maintenance request #'.$requestItem->id.' assigned',
                    'body' => 'You have been assigned maintenance request #'.$requestItem->id.' at '.$requestItem->locationLabel().'.',
                    'delivery_status' => 'sent',
                    'sent_at' => now(),
                ]);
            }
        }

        return back()->with('success', $assigneeId > 0 ? 'Maintenance request assigned.' : 'Maintenance request unassigned.');
    }

    public function updateRequestUrgency(Request $request, PmMaintenanceRequest $requestItem): RedirectResponse
    {
        $data = $request->validate(['urgency' => ['required', 'in:normal,urgent,emergency']]);
        $requestItem->update(['urgency' => $data['urgency']]);

        return back()->with('success', 'Maintenance request priority updated to '.ucfirst($data['urgency']).'.');
    }

    public function createJobFromRequest(PmMaintenanceRequest $requestItem): RedirectResponse
    {
        [$job, $created] = \Illuminate\Support\Facades\DB::transaction(function () use ($requestItem): array {
            $lockedRequest = PmMaintenanceRequest::query()->lockForUpdate()->findOrFail($requestItem->id);
            abort_if(in_array($lockedRequest->status, ['done', 'closed'], true), 422, 'Reopen the request before creating a new job.');

            $existingJob = $lockedRequest->jobs()
                ->whereIn('status', ['quoted', 'approved', 'in_progress'])
                ->orderByDesc('id')
                ->first();
            if ($existingJob) {
                return [$existingJob, false];
            }

            return [$lockedRequest->jobs()->create([
                'status' => 'quoted',
                'quote_amount' => $lockedRequest->estimated_cost,
                'notes' => 'Created from maintenance request #'.$lockedRequest->id,
            ]), true];
        });

        if (! $created) {
            return redirect()->route('property.maintenance.jobs.edit', $job)
                ->with('status', 'An active job already exists for this request.');
        }

        return redirect()->route('property.maintenance.jobs.edit', $job)
            ->with('success', 'Job created from request #'.$requestItem->id.'. Assign a vendor and add the quote.');
    }

    public function showRequest(PmMaintenanceRequest $requestItem): View
    {
        $requestItem->load(['unit.property', 'property', 'reportedBy', 'assignedUser', 'pmTenant', 'jobs.vendor']);
        $this->loadRequestFiles($requestItem);

        return property_view('property.agent.maintenance.request_show', [
            'requestItem' => $requestItem,
            'canManage' => (bool) auth()->user()?->hasPmPermission('maintenance.manage'),
        ]);
    }

    public function destroyRequest(PmMaintenanceRequest $requestItem): RedirectResponse
    {
        if ($requestItem->jobs()->exists()) {
            throw ValidationException::withMessages([
                'request' => 'Delete eligible maintenance jobs before deleting this request. Completed or financially linked jobs must remain in the maintenance history.',
            ]);
        }

        $showUrl = route('property.maintenance.requests.show', $requestItem);
        $requestItem->delete();
        $previous = url()->previous();
        if ($previous === '' || str_starts_with($previous, $showUrl)) {
            return redirect()->route('property.maintenance.requests')->with('success', 'Maintenance request deleted.');
        }

        return back()->with('success', 'Maintenance request deleted.');
    }

    public function editRequest(Request $request, PmMaintenanceRequest $requestItem): View
    {
        $requestItem->load(['unit.property', 'reportedBy']);
        $this->loadRequestFiles($requestItem);

        return property_view('property.agent.maintenance.request_edit', array_merge([
            'requestItem' => $requestItem,
            'units' => PropertyUnit::query()->with('property')->orderBy('property_id')->orderBy('label')->get(),
            'maintenanceCategories' => app(\App\Services\Property\PropertyWorkspaceCatalogService::class)->activeMaintenanceCategories(),
        ], $this->propertyFormModalViewData($request)));
    }

    public function updateRequest(Request $request, PmMaintenanceRequest $requestItem): RedirectResponse|Response
    {
        try {
            return $this->performUpdateRequest($request, $requestItem);
        } catch (ValidationException $e) {
            if (! \App\Support\Property\PropertyFormModal::fromModal($request)) {
                throw $e;
            }

            $request->flash();
            $requestItem->load(['unit.property', 'reportedBy']);
            $this->loadRequestFiles($requestItem);
            $errors = new \Illuminate\Support\ViewErrorBag;
            $errors->put('default', $e->validator->getMessageBag());

            return response(property_view('property.agent.maintenance.request_edit', array_merge([
                'requestItem' => $requestItem,
                'units' => PropertyUnit::query()->with('property')->orderBy('property_id')->orderBy('label')->get(),
                'maintenanceCategories' => app(\App\Services\Property\PropertyWorkspaceCatalogService::class)->activeMaintenanceCategories(),
                'errors' => $errors,
            ], $this->propertyFormModalViewData($request))), 422);
        }
    }

    private function performUpdateRequest(Request $request, PmMaintenanceRequest $requestItem): RedirectResponse|Response
    {
        $data = $request->validate([
            'property_unit_id' => ['nullable', 'exists:property_units,id'],
            'category' => ['required', 'string', Rule::in(array_keys(app(\App\Services\Property\PropertyWorkspaceCatalogService::class)->activeMaintenanceCategories()))],
            'description' => ['required', 'string', 'max:5000'],
            'urgency' => ['required', 'in:normal,urgent,emergency'],
            'status' => ['required', 'in:open,in_progress,done,closed'],
            'report_source' => ['nullable', 'in:tenant,caretaker,staff,inspection,other'],
            'cost_bearer' => ['nullable', 'in:landlord,tenant,agency'],
            'access_instructions' => ['nullable', 'string', 'max:2000'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0', 'max:1000000000'],
        ]);
        $this->prepareMaintenanceAttachments($request, $requestItem);

        $oldStatus = (string) $requestItem->status;
        $unitId = (int) ($data['property_unit_id'] ?? 0);
        if ($unitId > 0) {
            $unit = PropertyUnit::query()->findOrFail($unitId);
            $data['property_unit_id'] = (int) $unit->id;
            $data['property_id'] = (int) $unit->property_id;
            $data['pm_tenant_id'] = $this->resolveTenantIdForMaintenanceUnit((int) $unit->id);
        } else {
            $requestItem->loadMissing('unit');
            $data['property_unit_id'] = null;
            $data['pm_tenant_id'] = null;
            $data['property_id'] = (int) ($requestItem->property_id ?: $requestItem->unit?->property_id);
            if ($data['property_id'] <= 0 || ! \Illuminate\Support\Facades\Schema::hasColumn('pm_maintenance_requests', 'property_id')) {
                unset($data['property_id']);
            }
        }
        if (! \Illuminate\Support\Facades\Schema::hasColumn('pm_maintenance_requests', 'property_id')) {
            unset($data['property_id']);
        }
        foreach (['report_source', 'cost_bearer', 'access_instructions', 'estimated_cost'] as $field) {
            if (! Schema::hasColumn('pm_maintenance_requests', $field)) {
                unset($data[$field]);
            }
        }
        $requestItem->update($data);
        if (Schema::hasTable('pm_maintenance_request_units')) {
            $requestItem->units()->sync($unitId > 0 ? [$unitId] : []);
        }
        $this->storeMaintenanceAttachments($request, $requestItem);
        $requestItem->refresh();
        $newStatus = (string) ($data['status'] ?? $oldStatus);
        if ($oldStatus !== $newStatus) {
            $unitLabel = $requestItem->locationLabel();
            $this->notifyTenantProgress(
                $requestItem,
                'Maintenance request #'.$requestItem->id.' update',
                'Your request at '.$unitLabel.' moved from '
                .str_replace('_', ' ', $oldStatus)
                .' to '
                .str_replace('_', ' ', $newStatus)
                .'.'
            );
        }

        return $this->redirectOrPropertyFormModalSuccess(
            $request,
            back()->with('success', 'Maintenance request updated.'),
            'Maintenance request updated.',
        );
    }

    public function jobs(Request $request): View
    {
        $filters = $request->only(['q', 'status', 'vendor_id', 'from', 'to', 'sort', 'dir', 'per_page']);
        $jobQuery = $this->jobsQuery($filters);
        $filteredJobCount = (clone $jobQuery)->reorder()->count();
        $perPage = $this->listPerPage($filters);
        $jobs = $jobQuery->paginate($perPage)->withQueryString();

        $mtdCompletedCount = PmMaintenanceJob::query()
            ->whereNotNull('completed_at')
            ->whereYear('completed_at', now()->year)
            ->whereMonth('completed_at', now()->month)
            ->count();
        $mtdSpend = (float) PmMaintenanceJob::query()
            ->whereNotNull('completed_at')
            ->whereYear('completed_at', now()->year)
            ->whereMonth('completed_at', now()->month)
            ->sum('actual_amount');

        $stats = [
            ['label' => 'Jobs', 'value' => (string) $filteredJobCount, 'hint' => 'Filtered'],
            ['label' => 'Completed (MTD)', 'value' => (string) $mtdCompletedCount, 'hint' => ''],
            ['label' => 'Spend (MTD)', 'value' => PropertyMoney::kes($mtdSpend), 'hint' => 'Quoted'],
        ];

        $rows = $jobs->getCollection()->map(function (PmMaintenanceJob $j) {
            $approved = in_array($j->status, ['approved', 'in_progress', 'done'], true) ? 'Yes' : 'No';
            $schedule = $j->scheduled_for?->format('Y-m-d') ?? 'Not scheduled';

            $actionsBody =
                '<a href="'.route('property.maintenance.jobs.edit', $j).'" class="block px-3 py-2 text-xs text-slate-700 hover:bg-slate-50">Edit</a>'.
                '<a href="'.route('property.maintenance.history').'" class="block px-3 py-2 text-xs text-indigo-700 hover:bg-indigo-50">History</a>'.
                '<form method="POST" action="'.route('property.maintenance.jobs.destroy', $j).'" class="block" data-swal-title="Delete job?" data-swal-confirm="Delete this job permanently?" data-swal-confirm-text="Yes, delete">'.csrf_field().method_field('DELETE').
                '<button type="submit" class="block w-full px-3 py-2 text-left text-xs text-rose-700 hover:bg-rose-50">Delete</button>'.
                '</form>';
            if (! in_array($j->status, ['done', 'cancelled'], true)) {
                $approveButton = '';
                if ($j->status === 'quoted') {
                    $approveButton =
                        '<form method="POST" action="'.route('property.maintenance.jobs.status', $j).'" class="block">'.csrf_field().
                        '<input type="hidden" name="status" value="approved" />'.
                        '<button type="submit" class="block w-full px-3 py-2 text-left text-xs text-indigo-700 hover:bg-indigo-50">Approve</button>'.
                        '</form>';
                }

                $actionsBody =
                    '<a href="'.route('property.maintenance.jobs.edit', $j).'" class="block px-3 py-2 text-xs text-slate-700 hover:bg-slate-50">Edit</a>'.
                    $approveButton.
                    '<form method="POST" action="'.route('property.maintenance.jobs.status', $j).'" class="block">'.csrf_field().
                    '<input type="hidden" name="status" value="in_progress" />'.
                    '<button type="submit" class="block w-full px-3 py-2 text-left text-xs text-slate-700 hover:bg-slate-50">Start</button>'.
                    '</form>'.
                    '<form method="POST" action="'.route('property.maintenance.jobs.status', $j).'" class="block">'.csrf_field().
                    '<input type="hidden" name="status" value="done" />'.
                    '<button type="submit" class="block w-full px-3 py-2 text-left text-xs text-emerald-700 hover:bg-emerald-50">Mark done</button>'.
                    '</form>'.
                    '<form method="POST" action="'.route('property.maintenance.jobs.status', $j).'" class="block" data-swal-title="Cancel job?" data-swal-confirm="Cancel this job?" data-swal-confirm-text="Yes, cancel">'.csrf_field().
                    '<input type="hidden" name="status" value="cancelled" />'.
                    '<button type="submit" class="block w-full px-3 py-2 text-left text-xs text-rose-700 hover:bg-rose-50">Cancel</button>'.
                    '</form>'.
                    '<a href="'.route('property.maintenance.history').'" class="block px-3 py-2 text-xs text-indigo-700 hover:bg-indigo-50">History</a>'.
                    '<form method="POST" action="'.route('property.maintenance.jobs.destroy', $j).'" class="block" data-swal-title="Delete job?" data-swal-confirm="Delete this job permanently?" data-swal-confirm-text="Yes, delete">'.csrf_field().method_field('DELETE').
                    '<button type="submit" class="block w-full px-3 py-2 text-left text-xs text-rose-700 hover:bg-rose-50">Delete</button>'.
                    '</form>'.
                    '';
            }

            $actions = new HtmlString(
                '<div class="relative inline-block text-left" data-row-ignore-click>'.
                '<details data-property-dropdown-root>'.
                '<summary class="list-none cursor-pointer rounded border border-slate-300 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Actions <span class="text-slate-400">▼</span></summary>'.
                '<div data-property-dropdown-menu class="absolute right-0 z-30 mt-1 w-44 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-lg">'.
                $actionsBody.
                '</div>'.
                '</details>'.
                '</div>'
            );

            return [
                '#'.$j->id,
                $j->request?->locationLabel() ?? '—',
                $j->vendor?->name ?? '—',
                $j->quote_amount !== null ? number_format((float) $j->quote_amount, 2) : '—',
                $j->actual_amount !== null ? number_format((float) $j->actual_amount, 2) : 'Pending',
                $approved,
                $schedule,
                ucfirst(str_replace('_', ' ', $j->status)),
                $actions,
            ];
        })->all();

        return property_view('property.agent.maintenance.jobs', [
            'stats' => $stats,
            'columns' => ['Job #', 'Unit', 'Vendor', 'Quote', 'Actual cost', 'Approved', 'Scheduled for', 'Status', 'Actions'],
            'tableRows' => $rows,
            'requests' => PmMaintenanceRequest::query()->with('unit.property')->orderByDesc('id')->limit(100)->get(),
            'vendors' => PmVendor::query()->where('status', 'active')->orderBy('name')->get(),
            'filters' => [...$filters, 'per_page' => $perPage],
            'jobsPager' => $jobs,
        ]);
    }

    public function jobsExport(Request $request)
    {
        $filters = $request->only(['q', 'status', 'vendor_id', 'from', 'to', 'sort', 'dir']);
        $rows = $this->jobsQuery($filters)->get();
        $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));

        return TabularExport::stream(
            'maintenance_jobs_'.now()->format('Ymd_His'),
            ['ID', 'Unit', 'Vendor', 'Quote', 'Status', 'Completed At', 'Notes'],
            function () use ($rows) {
                foreach ($rows as $j) {
                    yield [
                        $j->id,
                        $j->request?->locationLabel() ?? '—',
                        $j->vendor?->name,
                        $j->quote_amount,
                        $j->status,
                        optional($j->completed_at)->format('Y-m-d H:i:s'),
                        $j->notes,
                    ];
                }
            },
            $format,
        );
    }

    public function storeJob(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'pm_maintenance_request_id' => ['required', Rule::exists('pm_maintenance_requests', 'id')->where(fn ($q) => $q->whereNotIn('status', ['done', 'closed']))],
            'pm_vendor_id' => ['nullable', 'exists:pm_vendors,id'],
            'quote_amount' => ['nullable', 'numeric', 'min:0'],
            'actual_amount' => ['nullable', 'required_if:status,done', 'numeric', 'min:0'],
            'scheduled_for' => ['nullable', 'date'],
            'labor_minutes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'materials_used' => ['nullable', 'string', 'max:5000'],
            'completion_notes' => ['nullable', 'string', 'max:5000'],
            'completion_checklist' => ['nullable', 'array'],
            'completion_checklist.*' => ['string', 'max:120'],
            'status' => ['required', 'in:quoted,approved,in_progress,done,cancelled'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'recoverable' => ['nullable', 'boolean'],
            'expense_borne_by' => ['nullable', 'in:landlord,tenant,agency'],
            'deduct_from_landlord' => ['nullable', 'boolean'],
            'vendor_receipt' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'],
        ]);
        $maintenanceRequest = PmMaintenanceRequest::query()->with('unit.property.landlords')->findOrFail((int) $data['pm_maintenance_request_id']);
        $repairPolicy = $this->agreementRepairPolicy($maintenanceRequest);
        $data['repair_policy'] = $repairPolicy;
        $data['expense_borne_by'] = $repairPolicy === 'agency_absorbs'
            ? 'agency'
            : ($data['expense_borne_by'] ?? $maintenanceRequest->cost_bearer ?? 'landlord');
        $data['recoverable'] = $request->boolean('recoverable') || $data['expense_borne_by'] === 'tenant';
        $data['deduct_from_landlord'] = $data['expense_borne_by'] === 'landlord';
        if ($data['status'] === 'done' && $repairPolicy === 'landlord_requires_approval') {
            throw ValidationException::withMessages(['status' => 'Landlord approval is required before this repair can be completed. Keep the job quoted or approved until the landlord decides.']);
        }
        if (PmMaintenanceJob::query()->where('pm_maintenance_request_id', $data['pm_maintenance_request_id'])->whereIn('status', ['quoted', 'approved', 'in_progress'])->exists()) throw ValidationException::withMessages(['pm_maintenance_request_id' => 'An active job already exists for this request. Open that job instead.']);
        $this->assertRecoverableRequestHasTenant((int) $data['pm_maintenance_request_id'], $data['recoverable']);
        if ($data['status'] === 'done' && in_array($data['expense_borne_by'], ['landlord', 'tenant'], true) && ! $request->hasFile('vendor_receipt')) {
            throw ValidationException::withMessages(['vendor_receipt' => 'Attach the vendor receipt before completing this repair.']);
        }

        $decision = app(PropertyHrWorkflowService::class)->decideMaintenanceApproval(
            null,
            $request->user(),
            (string) $data['status'],
            max((float) ($data['quote_amount'] ?? 0), (float) ($data['actual_amount'] ?? 0)),
            true,
            (int) $data['pm_maintenance_request_id'],
        );
        $data['status'] = $decision['status'];
        $completedAt = $data['status'] === 'done' ? now() : null;

        $job = PmMaintenanceJob::query()->create([
            ...collect($data)->except('vendor_receipt')->all(),
            'completed_at' => $completedAt,
        ]);
        if ($request->hasFile('vendor_receipt')) $this->storeMaintenanceJobReceipt($request, $job);
        PropertyAccountingPostingService::postMaintenanceExpense($job, $request->user());
        if ($data['status'] === 'done') {
            app(PropertyHrWorkflowService::class)->logMaintenanceClosed($job, $request->user());
            app(\App\Services\Property\MaintenanceTenantRecoveryService::class)->issueForCompletedJob($job, $request->user());
        }

        return back()->with('success', $decision['notice'] ?? 'Job saved.');
    }

    public function editJob(Request $request, PmMaintenanceJob $job): View
    {
        $job->load(['request.unit.property', 'vendor']);

        return property_view('property.agent.maintenance.job_edit', array_merge([
            'job' => $job,
            'requests' => PmMaintenanceRequest::query()->with('unit.property')->orderByDesc('id')->limit(200)->get(),
            'vendors' => PmVendor::query()->where('status', 'active')->orderBy('name')->get(),
        ], $this->propertyFormModalViewData($request)));
    }

    public function updateJob(Request $request, PmMaintenanceJob $job): RedirectResponse|Response
    {
        $data = $request->validate([
            'pm_maintenance_request_id' => ['required', Rule::exists('pm_maintenance_requests', 'id')->where(fn ($q) => $q->whereNotIn('status', ['done', 'closed'])->orWhere('id', $job->pm_maintenance_request_id))],
            'pm_vendor_id' => ['nullable', 'exists:pm_vendors,id'],
            'quote_amount' => ['nullable', 'numeric', 'min:0'],
            'actual_amount' => ['nullable', 'required_if:status,done', 'numeric', 'min:0'],
            'scheduled_for' => ['nullable', 'date'],
            'labor_minutes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'materials_used' => ['nullable', 'string', 'max:5000'],
            'completion_notes' => ['nullable', 'string', 'max:5000'],
            'completion_checklist' => ['nullable', 'array'],
            'completion_checklist.*' => ['string', 'max:120'],
            'status' => ['required', 'in:quoted,approved,in_progress,done,cancelled'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'recoverable' => ['nullable', 'boolean'],
            'expense_borne_by' => ['nullable', 'in:landlord,tenant,agency'],
            'deduct_from_landlord' => ['nullable', 'boolean'],
            'vendor_receipt' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'],
        ]);
        $maintenanceRequest = PmMaintenanceRequest::query()->with('unit.property.landlords')->findOrFail((int) $data['pm_maintenance_request_id']);
        $repairPolicy = $this->agreementRepairPolicy($maintenanceRequest);
        $data['repair_policy'] = $repairPolicy;
        $data['expense_borne_by'] = $repairPolicy === 'agency_absorbs'
            ? 'agency'
            : ($data['expense_borne_by'] ?? ($job->expense_borne_by ?: $maintenanceRequest->cost_bearer ?: 'landlord'));
        $data['recoverable'] = $request->boolean('recoverable') || $data['expense_borne_by'] === 'tenant';
        $data['deduct_from_landlord'] = $data['expense_borne_by'] === 'landlord';
        if ($data['status'] === 'done' && $repairPolicy === 'landlord_requires_approval' && ! $job->landlord_approved_at) {
            throw ValidationException::withMessages(['status' => 'Landlord approval is required before this repair can be completed.']);
        }
        if (PmMaintenanceJob::query()->where('pm_maintenance_request_id', $data['pm_maintenance_request_id'])->where('id', '!=', $job->id)->whereIn('status', ['quoted', 'approved', 'in_progress'])->exists()) throw ValidationException::withMessages(['pm_maintenance_request_id' => 'An active job already exists for this request. Open that job instead.']);
        $this->assertRecoverableRequestHasTenant((int) $data['pm_maintenance_request_id'], $data['recoverable']);
        if ($job->tenant_charge_invoice_id && $data['status'] !== 'done') {
            throw \Illuminate\Validation\ValidationException::withMessages(['status' => 'This job has an issued tenant recovery invoice. Issue a credit note before changing its completion status.']);
        }
        if ($job->status === 'done' && $data['status'] !== 'done') {
            throw ValidationException::withMessages(['status' => 'A completed job cannot be reopened or cancelled after its cost has been recorded.']);
        }
        if ($data['status'] === 'done' && in_array($data['expense_borne_by'], ['landlord', 'tenant'], true)
            && ! $request->hasFile('vendor_receipt') && ! $job->files()->where('role', 'vendor_receipt')->exists()) {
            throw ValidationException::withMessages(['vendor_receipt' => 'Attach the vendor receipt before completing this repair.']);
        }

        $decision = app(PropertyHrWorkflowService::class)->decideMaintenanceApproval(
            $job,
            $request->user(),
            (string) $data['status'],
            max(
                (float) ($data['quote_amount'] ?? $job->quote_amount ?? 0),
                (float) ($data['actual_amount'] ?? $job->actual_amount ?? 0),
            ),
        );
        $data['status'] = $decision['status'];
        $status = $data['status'];
        $oldStatus = (string) $job->status;
        $job->update([
            ...collect($data)->except('vendor_receipt')->all(),
            'completed_at' => $status === 'done' ? now() : null,
        ]);
        if ($request->hasFile('vendor_receipt')) $this->storeMaintenanceJobReceipt($request, $job);
        $job->loadMissing(['request.unit.property', 'vendor']);

        if ($status === 'done') {
            PropertyAccountingPostingService::postMaintenanceExpense($job, $request->user());
            app(\App\Services\Property\MaintenanceTenantRecoveryService::class)->issueForCompletedJob($job, $request->user());
            if ($oldStatus !== 'done') {
                app(PropertyHrWorkflowService::class)->logMaintenanceClosed($job, $request->user());
            }
        }
        if ($oldStatus !== $status && $job->request) {
            $unitLabel = $job->request->locationLabel();
            $vendorName = (string) ($job->vendor?->name ?? 'assigned vendor');
            $this->notifyTenantProgress(
                $job->request,
                'Maintenance job #'.$job->id.' update',
                'Work on '.$unitLabel.' moved from '
                .str_replace('_', ' ', $oldStatus)
                .' to '
                .str_replace('_', ' ', $status)
                .' with '.$vendorName.'.'
            );
        }

        $message = $decision['notice'] ?? 'Job updated.';

        return $this->redirectOrPropertyFormModalSuccess(
            $request,
            redirect()->route('property.maintenance.jobs')->with('success', $message),
            $message,
        );
    }

    public function destroyJob(PmMaintenanceJob $job): RedirectResponse
    {
        $hasVendorBill = Schema::hasTable('pm_ezen_bills') && $job->vendorBill()->exists();
        $hasExpenseRequisition = Schema::hasTable('pm_property_expense_requisitions') && $job->expenseRequisition()->exists();
        abort_if(
            $job->tenant_charge_invoice_id
                || $job->status === 'done'
                || $hasVendorBill
                || $hasExpenseRequisition,
            422,
            'This job is completed or has linked financial records and cannot be deleted.'
        );
        $job->delete();

        return back()->with('success', 'Job deleted.');
    }

    public function updateJobStatus(Request $request, PmMaintenanceJob $job): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:quoted,approved,in_progress,done,cancelled'],
        ]);
        if ($data['status'] === 'done' && $job->actual_amount === null) {
            throw ValidationException::withMessages(['actual_amount' => 'Enter the final actual cost in Edit job before marking this job complete.']);
        }
        if ($data['status'] === 'done' && $job->repair_policy === 'landlord_requires_approval' && ! $job->landlord_approved_at) {
            throw ValidationException::withMessages(['status' => 'Landlord approval is required before this repair can be completed.']);
        }
        if ($data['status'] === 'done' && in_array((string) $job->expense_borne_by, ['landlord', 'tenant'], true)
            && ! $job->files()->where('role', 'vendor_receipt')->exists()) {
            throw ValidationException::withMessages(['status' => 'Attach the vendor receipt in Edit job before completing this repair.']);
        }
        if ($job->tenant_charge_invoice_id && $data['status'] !== 'done') {
            throw \Illuminate\Validation\ValidationException::withMessages(['status' => 'This job has an issued tenant recovery invoice. Issue a credit note before changing its completion status.']);
        }
        if ($job->status === 'done' && $data['status'] !== 'done') {
            throw ValidationException::withMessages(['status' => 'A completed job cannot be reopened or cancelled after its cost has been recorded.']);
        }

        $decision = app(PropertyHrWorkflowService::class)->decideMaintenanceApproval(
            $job,
            $request->user(),
            (string) $data['status'],
            max((float) ($job->quote_amount ?? 0), (float) ($job->actual_amount ?? 0)),
        );
        $status = $decision['status'];
        $oldStatus = (string) $job->status;
        $job->update([
            'status' => $status,
            'completed_at' => $status === 'done' ? now() : null,
        ]);
        $job->loadMissing(['request.unit.property', 'vendor']);

        if ($status === 'done') {
            PropertyAccountingPostingService::postMaintenanceExpense($job, $request->user());
            app(\App\Services\Property\MaintenanceTenantRecoveryService::class)->issueForCompletedJob($job, $request->user());
            if ($oldStatus !== 'done') {
                app(PropertyHrWorkflowService::class)->logMaintenanceClosed($job, $request->user());
            }
        }
        if ($oldStatus !== $status && $job->request) {
            $unitLabel = $job->request->locationLabel();
            $vendorName = (string) ($job->vendor?->name ?? 'assigned vendor');
            $this->notifyTenantProgress(
                $job->request,
                'Maintenance job #'.$job->id.' update',
                'Work on '.$unitLabel.' moved from '
                .str_replace('_', ' ', $oldStatus)
                .' to '
                .str_replace('_', ' ', $status)
                .' with '.$vendorName.'.'
            );
        }

        return back()->with('success', $decision['notice'] ?? 'Job status updated.');
    }

    public function history(): View
    {
        $jobs = PmMaintenanceJob::query()
            ->with(['request.unit.property', 'request.property', 'vendor'])
            ->where(function ($q) {
                $q->where('status', 'done')->orWhere('status', 'cancelled');
            })
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $stats = [
            ['label' => 'Closed jobs', 'value' => (string) $jobs->count(), 'hint' => 'Listed'],
            ['label' => 'Done', 'value' => (string) $jobs->where('status', 'done')->count(), 'hint' => ''],
            ['label' => 'Cancelled', 'value' => (string) $jobs->where('status', 'cancelled')->count(), 'hint' => ''],
        ];

        $rows = $jobs->map(fn (PmMaintenanceJob $j) => [
            $j->completed_at?->format('Y-m-d') ?? '—',
            '#'.$j->id,
            $j->request?->locationLabel() ?? '—',
            $j->vendor?->name ?? '—',
            $j->actual_amount !== null ? number_format((float) $j->actual_amount, 2) : ($j->quote_amount !== null ? number_format((float) $j->quote_amount, 2).' (quote)' : '—'),
            ucfirst(str_replace('_', ' ', $j->status)),
            Str::limit((string) $j->notes, 36),
        ])->all();

        return property_view('property.agent.maintenance.history', [
            'stats' => $stats,
            'columns' => ['Completed', 'Job #', 'Unit', 'Vendor', 'Actual / quote', 'Status', 'Notes'],
            'tableRows' => $rows,
        ]);
    }

    public function costs(): View
    {
        $jobs = PmMaintenanceJob::query()
            ->with(['request.unit.property'])
            ->where(function (Builder $query) { $query->whereNotNull('quote_amount')->orWhereNotNull('actual_amount'); })
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        $ytd = $jobs->filter(fn (PmMaintenanceJob $j) => $j->completed_at
            && (int) $j->completed_at->year === (int) now()->year);
        $ytdSum = (float) $ytd->sum(fn (PmMaintenanceJob $j) => (float) ($j->actual_amount ?? 0));

        $byCategory = $jobs->groupBy(fn (PmMaintenanceJob $j) => $j->request->category ?: 'General');

        $rows = $byCategory->map(function ($group, $category) {
            /** @var Collection<int, PmMaintenanceJob> $group */
            $sum = (float) $group->sum(fn (PmMaintenanceJob $j) => (float) ($j->actual_amount ?? 0));
            $done = $group->where('status', 'done')->count();
            $completedWithActual = $group->filter(fn (PmMaintenanceJob $j) => $j->status === 'done' && $j->actual_amount !== null)->count();
            $avg = $completedWithActual > 0 ? $sum / $completedWithActual : 0.0;

            return [
                (string) $category,
                'All properties',
                now()->format('Y'),
                PropertyMoney::kes($sum),
                (string) $group->count(),
                'Avg '.PropertyMoney::kes($avg),
                $done.' completed',
            ];
        })->values()->all();

        $unitCount = PropertyUnit::query()->count();
        $costPerDoor = $unitCount > 0 ? $ytdSum / $unitCount : 0.0;
        $topCategory = '—';
        if ($byCategory->isNotEmpty()) {
            $topCategory = (string) $byCategory->sortByDesc(fn ($g) => $g->sum(fn (PmMaintenanceJob $j) => (float) ($j->actual_amount ?? 0)))->keys()->first();
        }

        return property_view('property.agent.maintenance.costs', [
            'stats' => [
                ['label' => 'Spend (YTD)', 'value' => PropertyMoney::kes($ytdSum), 'hint' => 'Completed jobs with actual costs'],
                ['label' => 'Cost / door (YTD)', 'value' => PropertyMoney::kes($costPerDoor), 'hint' => 'Avg across '.$unitCount.' units'],
                ['label' => 'Top cost driver', 'value' => (string) $topCategory, 'hint' => 'By request category'],
                ['label' => 'Jobs with cost data', 'value' => (string) $jobs->count(), 'hint' => 'Actual or quoted'],
            ],
            'columns' => ['Scope', 'Property / unit', 'Period', 'Spend', 'Tickets', 'vs budget', 'Notes'],
            'tableRows' => $rows,
        ]);
    }

    private function agreementRepairPolicy(PmMaintenanceRequest $request): string
    {
        $policies = $request->unit?->property?->landlords
            ?->map(fn ($landlord): string => (string) ($landlord->pivot->repair_policy ?? 'landlord_auto_deduct'))
            ->filter()->values() ?? collect();

        if ($policies->contains('landlord_requires_approval')) return 'landlord_requires_approval';
        if ($policies->isNotEmpty() && $policies->every(fn (string $policy): bool => $policy === 'agency_absorbs')) return 'agency_absorbs';
        return 'landlord_auto_deduct';
    }

    private function assertRecoverableRequestHasTenant(int $requestId, bool $recoverable): void
    {
        if (! $recoverable) {
            return;
        }

        $request = PmMaintenanceRequest::query()->with(['pmTenant', 'unit'])->findOrFail($requestId);
        if (! $request->pm_tenant_id || ! $request->unit) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'recoverable' => 'Select a maintenance request linked to both a tenant and a unit before enabling tenant recovery.',
            ]);
        }
    }

    private function requestsQuery(array $filters): Builder
    {
        $with = ['unit.property', 'reportedBy', 'jobs.vendor'];
        if (Schema::hasTable('pm_maintenance_request_units')) {
            $with[] = 'units';
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('pm_maintenance_requests', 'property_id')) {
            $with[] = 'property';
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('pm_maintenance_requests', 'assigned_user_id')) {
            $with[] = 'assignedUser';
        }
        $q = PmMaintenanceRequest::query()->with($with);

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $q->where(function (Builder $b) use ($search) {
                $b->where('category', 'like', '%'.$search.'%')
                    ->orWhere('description', 'like', '%'.$search.'%')
                    ->orWhereHas('unit', function (Builder $u) use ($search) {
                        $u->where('label', 'like', '%'.$search.'%')
                            ->orWhereHas('property', fn (Builder $p) => $p->where('name', 'like', '%'.$search.'%'));
                    });
                if (Schema::hasTable('pm_maintenance_request_units')) {
                    $b->orWhereHas('units', fn (Builder $u) => $u->where('label', 'like', '%'.$search.'%'));
                }
                $b
                    ->orWhereHas('property', fn (Builder $p) => $p->where('name', 'like', '%'.$search.'%'));
            });
        }

        foreach (['status', 'urgency'] as $f) {
            $v = trim((string) ($filters[$f] ?? ''));
            if ($v !== '') {
                $q->where($f, $v);
            }
        }

        if (($filters['sla'] ?? '') === 'overdue' && Schema::hasColumn('pm_maintenance_requests', 'sla_resolution_due_at')) {
            $q->whereNotIn('status', ['done', 'closed', 'cancelled'])
                ->where(function (Builder $query): void {
                    $query->where('sla_response_due_at', '<', now())->orWhere('sla_resolution_due_at', '<', now());
                });
        }

        $unitId = (int) ($filters['unit_id'] ?? 0);
        if ($unitId > 0) {
            $q->where(function (Builder $query) use ($unitId): void {
                $query->where('property_unit_id', $unitId);
                if (Schema::hasTable('pm_maintenance_request_units')) {
                    $query->orWhereHas('units', fn (Builder $units) => $units->whereKey($unitId));
                }
            });
        }

        $from = trim((string) ($filters['from'] ?? ''));
        if ($from !== '') {
            $q->whereDate('created_at', '>=', $from);
        }
        $to = trim((string) ($filters['to'] ?? ''));
        if ($to !== '') {
            $q->whereDate('created_at', '<=', $to);
        }

        $sort = (string) ($filters['sort'] ?? 'created_at');
        $dir = strtolower((string) ($filters['dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSort = ['id', 'created_at', 'status', 'urgency'];
        if (! in_array($sort, $allowedSort, true)) {
            $sort = 'created_at';
        }

        return $q->orderBy($sort, $dir)->orderByDesc('id');
    }

    private function jobsQuery(array $filters): Builder
    {
        $q = PmMaintenanceJob::query()->with(['request.unit.property', 'request.property', 'vendor']);

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $q->where(function (Builder $b) use ($search) {
                $b->where('notes', 'like', '%'.$search.'%')
                    ->orWhereHas('vendor', fn (Builder $v) => $v->where('name', 'like', '%'.$search.'%'))
                    ->orWhereHas('request', function (Builder $r) use ($search) {
                        $r->where('category', 'like', '%'.$search.'%')
                            ->orWhere('description', 'like', '%'.$search.'%');
                    });
            });
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '') {
            $q->where('status', $status);
        }

        $vendorId = (int) ($filters['vendor_id'] ?? 0);
        if ($vendorId > 0) {
            $q->where('pm_vendor_id', $vendorId);
        }

        $from = trim((string) ($filters['from'] ?? ''));
        if ($from !== '') {
            $q->whereDate('created_at', '>=', $from);
        }
        $to = trim((string) ($filters['to'] ?? ''));
        if ($to !== '') {
            $q->whereDate('created_at', '<=', $to);
        }

        $sort = (string) ($filters['sort'] ?? 'created_at');
        $dir = strtolower((string) ($filters['dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSort = ['id', 'created_at', 'status', 'completed_at'];
        if (! in_array($sort, $allowedSort, true)) {
            $sort = 'created_at';
        }

        return $q->orderBy($sort, $dir)->orderByDesc('id');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function listPerPage(array $filters): int
    {
        return min(100, \App\Support\ListPageSize::resolve($filters['per_page'] ?? null, 20));
    }

    public function frequency(): View
    {
        $requests = PmMaintenanceRequest::query()
            ->where('created_at', '>=', now()->subMonths(12))
            ->orderBy('created_at')
            ->get();

        $byMonth = $requests->groupBy(fn (PmMaintenanceRequest $r) => $r->created_at->format('Y-m'));
        $rows = $byMonth->map(function ($group, $ym) {
            $byCat = $group->groupBy(fn (PmMaintenanceRequest $r) => $r->category ?: 'General');
            $repeatUnits = $group
                ->groupBy('property_unit_id')
                ->filter(fn ($g) => $g->count() > 1)
                ->count();
            $note = $group->where('urgency', 'emergency')->count() > 0 ? 'Emergency activity' : 'Routine';

            return [
                (string) $ym,
                (string) $group->count(),
                (string) $byCat->count(),
                (string) $group->where('urgency', 'emergency')->count(),
                (string) $repeatUnits,
                $note,
            ];
        })->sortKeysDesc()->values()->all();

        $unitCount = PropertyUnit::query()->count();
        $monthsWithData = $byMonth->count();
        $emergencyTotal = $requests->where('urgency', 'emergency')->count();

        return property_view('property.agent.maintenance.frequency', [
            'stats' => [
                ['label' => 'Requests (12 mo)', 'value' => (string) $requests->count(), 'hint' => ''],
                ['label' => 'Months with data', 'value' => (string) $monthsWithData, 'hint' => ''],
                ['label' => 'Emergency (12 mo)', 'value' => (string) $emergencyTotal, 'hint' => ''],
                ['label' => 'Units in portfolio', 'value' => (string) $unitCount, 'hint' => ''],
            ],
            'columns' => ['Month', 'Tickets', 'Categories touched', 'Emergency', 'Repeat units', 'Notes'],
            'tableRows' => $rows,
        ]);
    }

    public function openRequestCount(): JsonResponse
    {
        return response()->json([
            'count' => PmMaintenanceRequest::openAlertCount(),
        ]);
    }

    public function showRequestFile(PmMaintenanceRequest $requestItem, PmMaintenanceRequestFile $file): BinaryFileResponse
    {
        abort_unless((int) $file->pm_maintenance_request_id === (int) $requestItem->id, 404);
        $disk = Storage::disk($file->disk ?: 'local');
        abort_unless($disk->exists($file->path), 404);

        $safeInline = MaintenanceAttachmentType::isSafeStoredMime($file->mime_type);

        return response()->file($disk->path($file->path), [
            'Content-Type' => $safeInline ? $file->mime_type : 'application/octet-stream',
            'Content-Disposition' => ($safeInline ? 'inline' : 'attachment').'; filename="'.str_replace(['"', "\r", "\n"], '', (string) $file->original_name).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function showJobFile(PmMaintenanceJob $job, PmMaintenanceJobFile $file): BinaryFileResponse
    {
        abort_unless((int) $file->pm_maintenance_job_id === (int) $job->id, 404);
        abort_unless(Storage::disk($file->disk)->exists($file->path), 404);
        $path = Storage::disk($file->disk)->path($file->path);
        $inline = str_starts_with((string) $file->mime_type, 'image/') || $file->mime_type === 'application/pdf';

        return response()->file($path, [
            'Content-Type' => $file->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.str_replace(['"', "\r", "\n"], '', (string) $file->original_name).'"',
        ]);
    }

    private function storeMaintenanceJobReceipt(Request $request, PmMaintenanceJob $job): void
    {
        $file = $request->file('vendor_receipt');
        if (! $file instanceof UploadedFile || ! Schema::hasTable('pm_maintenance_job_files')) return;
        $path = $file->store('property/maintenance/jobs/'.$job->id, 'local');
        if (! $path) throw ValidationException::withMessages(['vendor_receipt' => 'The vendor receipt could not be stored.']);
        $job->files()->create([
            'role' => 'vendor_receipt', 'disk' => 'local', 'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName() ?: 'vendor-receipt', 0, 180),
            'mime_type' => $file->getMimeType(), 'size_bytes' => (int) $file->getSize(),
            'uploaded_by' => $request->user()?->id,
        ]);
    }

    private function loadRequestFiles(PmMaintenanceRequest $requestItem): void
    {
        if (Schema::hasTable('pm_maintenance_request_files')) {
            $requestItem->load('files');
        }
    }

    private function prepareMaintenanceAttachments(Request $request, ?PmMaintenanceRequest $ticket = null): void
    {
        $uploads = $this->maintenanceAttachmentUploads($request);
        if ($uploads->isEmpty()) {
            return;
        }
        if (! Schema::hasTable('pm_maintenance_request_files')) {
            throw ValidationException::withMessages([
                'attachments' => 'Photos and videos need the latest database migration before they can be saved.',
            ]);
        }

        $request->validate([
            'attachments' => ['array', 'max:30'],
            'attachments.*' => ['file', 'max:1048576'],
        ]);

        foreach ($uploads as $file) {
            if (MaintenanceAttachmentType::uploadedMime($file) === null) {
                throw ValidationException::withMessages([
                    'attachments' => 'Only photos and videos can be attached.',
                ]);
            }
        }

        $existing = 0;
        if ($ticket) {
            $existing = (int) $ticket->files()->sum('size_bytes');
        }
        $incoming = (int) $uploads->sum(fn (UploadedFile $file) => (int) $file->getSize());
        if ($existing + $incoming > 1073741824) {
            throw ValidationException::withMessages([
                'attachments' => 'Photos and videos must stay within 1 GB in total.',
            ]);
        }
    }

    private function storeMaintenanceAttachments(Request $request, PmMaintenanceRequest $ticket): void
    {
        $uploads = $this->maintenanceAttachmentUploads($request);
        if ($uploads->isEmpty()) {
            return;
        }

        $stored = [];
        try {
            foreach ($uploads as $file) {
                $path = $file->store('maintenance-requests/'.$ticket->id, 'local');
                if (! is_string($path) || $path === '') {
                    throw ValidationException::withMessages([
                        'attachments' => 'One of the files could not be saved. Try again with a smaller photo or video.',
                    ]);
                }
                $stored[] = $path;
                $mime = MaintenanceAttachmentType::uploadedMime($file);
                if ($mime === null) {
                    throw ValidationException::withMessages(['attachments' => 'Only photos and videos can be attached.']);
                }
                $ticket->files()->create([
                    'disk' => 'local',
                    'path' => $path,
                    'original_name' => mb_substr($file->getClientOriginalName() ?: 'attachment', 0, 180),
                    'mime_type' => mb_substr($mime, 0, 120),
                    'size_bytes' => (int) $file->getSize(),
                ]);
            }
        } catch (\Throwable $e) {
            foreach ($stored as $path) {
                Storage::disk('local')->delete($path);
            }
            $ticket->files()->whereIn('path', $stored)->delete();
            throw $e;
        }
    }

    /**
     * @return Collection<int, UploadedFile>
     */
    private function maintenanceAttachmentUploads(Request $request): Collection
    {
        return collect($request->file('attachments', []))
            ->filter(function ($file) {
                if (! $file instanceof UploadedFile) {
                    return false;
                }
                if ($file->getError() === \UPLOAD_ERR_NO_FILE || trim($file->getClientOriginalName()) === '') {
                    return false;
                }
                if (! $file->isValid()) {
                    throw ValidationException::withMessages([
                        'attachments' => $file->getErrorMessage() ?: 'One of the files could not be uploaded.',
                    ]);
                }

                return $file->getSize() > 0;
            })
            ->values();
    }

    private function resolveTenantIdForMaintenanceUnit(int $propertyUnitId): ?int
    {
        $lease = PmLease::query()
            ->where('status', PmLease::STATUS_ACTIVE)
            ->whereHas('units', fn ($q) => $q->where('property_units.id', $propertyUnitId))
            ->orderByDesc('start_date')
            ->first();

        return $lease ? (int) $lease->pm_tenant_id : null;
    }
}
