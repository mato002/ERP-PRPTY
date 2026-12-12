<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Property\Concerns\RespondsWithPropertyFormModal;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\PmPermission;
use App\Models\PmRole;
use App\Models\Property;
use App\Models\StaffLeaveEntitlement;
use App\Models\StaffTrainingRecord;
use App\Models\User;
use App\Services\Property\PropertyHrEmployeeService;
use App\Services\Property\PropertyHrCalendarService;
use App\Services\Property\PropertyMoney;
use App\Support\Property\PropertyCrudPermissions;
use App\Support\Property\PropertyEntityHub;
use App\Support\Property\PropertyHrAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PropertyHrEmployeesController extends Controller
{
    use RespondsWithPropertyFormModal;

    public function __construct(
        private readonly PropertyHrEmployeeService $hr,
        private readonly PropertyHrCalendarService $calendar,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        if (! $this->canViewHrDirectory($request)) {
            return redirect()->route('property.hr.me');
        }
        $filters = $this->indexFilters($request);
        $query = $this->hr->queryForActor($request->user());

        if ($filters['q'] !== '') {
            $search = $filters['q'];
            $query->where(function ($inner) use ($search) {
                $inner->where('employee_number', 'like', '%'.$search.'%')
                    ->orWhere('first_name', 'like', '%'.$search.'%')
                    ->orWhere('last_name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')
                    ->orWhere('phone', 'like', '%'.$search.'%');
            });
        }

        if ($filters['department'] !== '') {
            $query->where('department', $filters['department']);
        }

        if ($filters['job_title'] !== '') {
            $query->where('job_title', $filters['job_title']);
        }

        $hasEmploymentStatus = Schema::hasColumn('employees', 'employment_status');
        if ($filters['employment_status'] !== '' && $hasEmploymentStatus) {
            $query->where('employment_status', $filters['employment_status']);
        }

        if ($filters['role_type'] === 'field_officer') {
            $this->hr->constrainFieldOfficers($query);

            if ($filters['portfolio'] === 'assigned') {
                $query->whereHas('fieldOfficerProfile.properties');
            } elseif ($filters['portfolio'] === 'unassigned') {
                $query->whereHas('fieldOfficerProfile', fn ($inner) => $inner->whereDoesntHave('properties'));
            }
        }

        if ($filters['agent_user_id'] > 0 && ! AgentWorkspaceScope::shouldApply()) {
            $query->where('agent_user_id', $filters['agent_user_id']);
        }

        $employees = $query->with(['agentUser:id,name,email', 'fieldOfficerProfile', 'user.pmRoles'])->get();
        $fieldOfficerCount = $employees->filter(fn (Employee $e) => $this->hr->isFieldOfficerEmployee($e))->count();
        $peopleScope = $this->hr->queryForActor($request->user());
        $peopleIds = (clone $peopleScope)->pluck('id')->all();
        $probationDueCount = 0;
        if ($hasEmploymentStatus && Schema::hasColumn('employees', 'probation_ends_on')) {
            $probationDueCount = (clone $peopleScope)->whereIn('employment_status', ['active', 'onboarding'])
                ->whereDate('probation_ends_on', '>=', today()->toDateString())
                ->whereDate('probation_ends_on', '<=', today()->addDays(30)->toDateString())->count();
        }
        $certificatesDueCount = StaffTrainingRecord::query()->whereIn('employee_id', $peopleIds)
            ->whereNotNull('expires_on')->whereDate('expires_on', '>=', today()->toDateString())
            ->whereDate('expires_on', '<=', today()->addDays(30)->toDateString())->distinct('employee_id')->count('employee_id');

        $isFieldOfficerList = $filters['role_type'] === 'field_officer';
        $tableRows = [];
        $tableRowFilters = [];
        $totalProperties = 0;
        $totalUnits = 0;
        $totalTenants = 0;
        $totalRent = 0.0;

        foreach ($employees as $employee) {
            $showUrl = route('property.hr.employees.show', ['employee' => $employee->id], false);
            $roleLabel = $employee->user?->pmRoles?->pluck('name')->filter()->join(', ') ?: '—';
            $agentLabel = $employee->agentUser?->name ?: 'Unassigned';
            $agentCell = new HtmlString(
                '<div class="font-medium text-slate-800 dark:text-slate-200">'.e($agentLabel).'</div>'.
                ($employee->agentUser?->email ? '<div class="text-xs text-slate-500 dark:text-slate-400">'.e($employee->agentUser->email).'</div>' : '')
            );
            $isFieldOfficer = $this->hr->isFieldOfficerEmployee($employee);
            $portfolioStats = $employee->fieldOfficerProfile?->portfolioStats() ?? [];
            $loginState = $this->hr->loginActionState($employee);
            $canManage = $this->canManageHr($request);

            if ($isFieldOfficerList && $isFieldOfficer) {
                $totalProperties += (int) ($portfolioStats['properties'] ?? 0);
                $totalUnits += (int) ($portfolioStats['units'] ?? 0);
                $totalTenants += (int) ($portfolioStats['tenants'] ?? 0);
                $totalRent += (float) ($portfolioStats['rent_portfolio'] ?? 0);
            }

            if ($isFieldOfficerList) {
                $portfolioUrl = route('property.hr.employees.show', ['employee' => $employee->id, 'tab' => 'portfolio'], false);
                $editUrl = route('property.hr.employees.edit', ['employee' => $employee->id], false);
                $actions = new HtmlString(view('property.agent.hr.employees.partials.row_actions', [
                    'employee' => $employee,
                    'showUrl' => $showUrl,
                    'editUrl' => $editUrl,
                    'portfolioUrl' => $portfolioUrl,
                    'isFieldOfficer' => true,
                    'canManage' => $canManage,
                    'loginState' => $loginState,
                ])->render());
                $tableRows[] = [
                    new HtmlString('<span class="font-mono text-xs text-slate-600 dark:text-slate-400">'.e((string) $employee->employee_number).'</span>'),
                    new HtmlString(
                        '<a href="'.e($portfolioUrl).'" data-turbo-frame="property-main" class="font-medium text-slate-900 dark:text-white hover:text-blue-700 dark:hover:text-blue-400 break-words">'.
                        e($employee->full_name).
                        '</a>'
                    ),
                    $agentCell,
                    $roleLabel,
                    (string) ($portfolioStats['properties'] ?? 0),
                    (string) ($portfolioStats['units'] ?? 0),
                    (string) ($portfolioStats['tenants'] ?? 0),
                    PropertyMoney::kes((float) ($portfolioStats['rent_portfolio'] ?? 0)),
                    (string) ($employee->phone ?: ($employee->email ?: '—')),
                    $actions,
                ];
            } else {
                $editUrl = route('property.hr.employees.edit', ['employee' => $employee->id], false);
                $portfolioUrl = $isFieldOfficer
                    ? route('property.hr.employees.show', ['employee' => $employee->id, 'tab' => 'portfolio'], false)
                    : null;
                $actions = new HtmlString(view('property.agent.hr.employees.partials.row_actions', [
                    'employee' => $employee,
                    'showUrl' => $showUrl,
                    'editUrl' => $editUrl,
                    'portfolioUrl' => $portfolioUrl,
                    'isFieldOfficer' => $isFieldOfficer,
                    'canManage' => $canManage,
                    'loginState' => $loginState,
                ])->render());
                $tableRows[] = [
                    new HtmlString('<span class="font-mono text-xs text-slate-600 dark:text-slate-400">'.e((string) $employee->employee_number).'</span>'),
                    new HtmlString(
                        '<a href="'.e($showUrl).'" data-turbo-frame="property-main" class="font-medium text-slate-900 dark:text-white hover:text-blue-700 dark:hover:text-blue-400 break-words">'.
                        e($employee->full_name).
                        '</a>'.
                        ($isFieldOfficer ? '<div class="mt-0.5"><span class="property-status-pill property-status-pill--notice text-[10px]">Field officer</span></div>' : '')
                    ),
                    $agentCell,
                    (string) ($employee->department ?: '—'),
                    (string) ($employee->job_title ?: '—'),
                    $roleLabel,
                    $employee->employmentStatusLabel(),
                    (string) ($employee->phone ?: ($employee->email ?: '—')),
                    $actions,
                ];
            }

            $tableRowFilters[] = mb_strtolower($employee->employee_number.' '.$employee->full_name.' '.$employee->email.' '.$employee->phone.' '.$roleLabel.' '.$agentLabel.' '.($employee->agentUser?->email ?? ''));
        }

        $stats = $isFieldOfficerList
            ? [
                ['label' => 'Field officers', 'value' => (string) $employees->count(), 'hint' => 'Matching filters'],
                ['label' => 'Properties', 'value' => (string) $totalProperties, 'hint' => 'Assigned portfolio'],
                ['label' => 'Units', 'value' => (string) $totalUnits, 'hint' => 'Across portfolios'],
                ['label' => 'Rent portfolio', 'value' => PropertyMoney::kes($totalRent), 'hint' => 'Active lease rent'],
            ]
            : [
                ['label' => 'Employees', 'value' => (string) $employees->count(), 'hint' => 'Matching filters'],
                ['label' => 'Field officers', 'value' => (string) $fieldOfficerCount, 'hint' => 'With portfolio role'],
                ['label' => 'Active', 'value' => (string) $employees->where('employment_status', 'active')->count(), 'hint' => 'Employment status'],
                ['label' => 'Onboarding', 'value' => (string) $employees->where('employment_status', 'onboarding')->count(), 'hint' => 'Not yet activated'],
                ['label' => 'Probation due · 30 days', 'value' => (string) $probationDueCount, 'hint' => 'Schedule a review'],
                ['label' => 'Certificates expiring · 30 days', 'value' => (string) $certificatesDueCount, 'hint' => 'Training records'],
            ];

        $columns = $isFieldOfficerList
            ? ['Number', 'Name', 'Company / Agent', 'Role', 'Properties', 'Units', 'Tenants', 'Rent portfolio', 'Contact', 'Actions']
            : ['Number', 'Name', 'Company / Agent', 'Department', 'Job title', 'Role', 'Status', 'Contact', 'Actions'];

        $bulkAgentId = (int) (AgentWorkspaceScope::currentAgentUserId()
            ?: $filters['agent_user_id']
            ?: (($request->user()->is_super_admin ?? false) ? 0 : $request->user()->id));
        $bulkEmployees = $bulkAgentId > 0
            ? $employees->where('agent_user_id', $bulkAgentId)->values()
            : collect();
        $bulkProperties = $bulkAgentId > 0
            ? Property::query()->operational()->where('agent_user_id', $bulkAgentId)->orderBy('name')->get(['id', 'name', 'city'])
            : collect();

        return property_view('property.agent.hr.employees.index', [
            'filters' => $filters,
            'agents' => $this->agentOptionsForForm($request),
            'departments' => $this->hr->distinctEmployeeColumn('department'),
            'jobTitles' => $this->hr->distinctEmployeeColumn('job_title'),
            'stats' => $stats,
            'columns' => $columns,
            'tableRows' => $tableRows,
            'tableRowFilters' => $tableRowFilters,
            'columnConfig' => [],
            'isFieldOfficerList' => $isFieldOfficerList,
            'bulkAgentId' => $bulkAgentId,
            'bulkEmployees' => $bulkEmployees,
            'bulkProperties' => $bulkProperties,
        ]);
    }

    public function create(Request $request): View
    {
        $defaultAgentUserId = $this->defaultAgentUserId($request);
        $propertyRoles = $this->hr->propertyRolesForForm();

        return property_view('property.agent.hr.employees.create', array_merge([
            'agents' => $this->agentOptionsForForm($request),
            'defaultAgentUserId' => $defaultAgentUserId,
            'linkableAgentAccount' => ($request->user()->is_super_admin ?? false)
                ? $request->user()
                : User::query()
                    ->whereKey($defaultAgentUserId)
                    ->where('property_portal_role', 'agent')
                    ->first(['id', 'name', 'email']),
            'suggestedEmployeeNumber' => $this->hr->generateNextEmployeeNumber(),
            'defaultJobTitle' => (string) $request->query('job_title', ''),
            'defaultIsFieldOfficer' => $request->boolean('field_officer') || $this->hr->isFieldOfficerJobTitle($request->query('job_title')),
            'propertyRoles' => $propertyRoles,
            'rolesReady' => $propertyRoles->isNotEmpty(),
            'propertiesForForm' => $this->propertiesForEmployeeForm($defaultAgentUserId),
        ], $this->propertyFormModalViewData($request)));
    }

    public function store(Request $request): RedirectResponse|Response
    {
        $agentUserId = $this->hr->resolveAgentUserIdForStore($request);
        $validated = $this->validateEmployee($request, null, $agentUserId);
        $provision = null;
        $createdEmployee = null;

        DB::transaction(function () use ($validated, $agentUserId, $request, &$provision, &$createdEmployee): void {
            if ($validated['linked_user_id'] !== null) {
                $linkedAccount = User::query()->whereKey($validated['linked_user_id'])->lockForUpdate()->first();
                $isAllowedSuperAdminLink = (bool) ($request->user()->is_super_admin ?? false)
                    && (int) $linkedAccount?->id === (int) $request->user()->id;
                $isAllowedAgentLink = $linkedAccount
                    && (int) $linkedAccount->id === $agentUserId
                    && (string) $linkedAccount->property_portal_role === 'agent';
                if (! $linkedAccount
                    || (! $isAllowedSuperAdminLink && ! $isAllowedAgentLink)
                    || Employee::withoutGlobalScopes()->where('user_id', $linkedAccount->id)->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'link_agent_account' => 'The selected agent login is no longer available to link.',
                    ]);
                }
            }

            $employeePayload = $validated['employee'];
            $employeePayload['employee_number'] = $employeePayload['employee_number'] ?: $this->hr->generateNextEmployeeNumber();
            if (($employeePayload['employment_status'] ?? 'onboarding') === 'active') {
                $employeePayload['onboarding_completed_at'] = now();
            }

            $employee = Employee::query()->create([
                ...$employeePayload,
                'agent_user_id' => $agentUserId,
                'user_id' => $validated['linked_user_id'],
            ]);
            if ($employee->isOnboarding()) {
                foreach ([
                    'Confirm identity and right-to-work documents',
                    'Sign and file employment contract',
                    'Confirm bank and statutory payroll details',
                    'Assign property, supervisor, and site responsibilities',
                    'Issue keys, equipment, and safety briefing where applicable',
                ] as $taskTitle) {
                    $employee->onboardingTasks()->firstOrCreate(['title' => $taskTitle], ['status' => 'pending', 'created_by_user_id' => $request->user()->id]);
                }
            }
            if ($request->exists('property_ids_present')) {
                $employee->assignedProperties()->sync($validated['property_ids']);
            }
            $createdEmployee = $employee;

            $this->hr->syncFieldOfficerFromEmployee(
                $employee->fresh(),
                $validated['is_field_officer'],
                $validated['portal_access'] || $validated['provision_login'],
            );
        });

        if ($validated['provision_login'] && $createdEmployee) {
            $provision = $this->hr->issueLoginAndEmail(
                $createdEmployee->fresh(),
                $request->user(),
                $validated['role_ids'],
            );
        }

        if (! $createdEmployee) {
            return redirect()->route('property.hr.employees.index')->with('error', 'Could not save the employee.');
        }

        $this->saveOnboardingDocuments($request, $createdEmployee);

        $redirect = redirect()
            ->route('property.hr.employees.show', $createdEmployee)
            ->with('status', 'Employee record created. Complete onboarding when the hire is ready to work.');
        if ($provision !== null) {
            $redirect->with('hr_user_created', $this->loginFlash($provision));
            $redirect->with('status', $provision['mailed']
                ? 'Employee added. Login was emailed to '.$provision['user']->email.'.'
                : 'Employee added and login created, but email failed. Copy the temporary password below.');
        }

        return $this->redirectOrPropertyFormModalSuccess(
            $request,
            $redirect,
            $provision !== null ? 'Employee added and portal login created.' : 'Employee added.',
        );
    }

    public function show(Request $request, Employee $employee): View
    {
        if (! $this->hr->queryForActor($request->user())->whereKey($employee->id)->exists()) {
            abort(404);
        }
        if (! $this->canViewHrDirectory($request) && (int) $employee->user_id !== (int) $request->user()->id) {
            abort(404);
        }
        $employee->loadMissing(['fieldOfficerProfile', 'supervisor', 'agentUser', 'user.pmRoles', 'staffLeaves' => fn ($q) => $q->orderByDesc('start_date')->limit(5)]);

        $isFieldOfficer = $this->hr->isFieldOfficerEmployee($employee);
        $fieldOfficer = $isFieldOfficer ? $this->hr->resolveFieldOfficerForEmployee($employee) : null;
        $activeTab = PropertyEntityHub::normalizeTab('employee', $request->query('tab'));

        $assignedProperties = $this->hr->assignedPropertyRowsForEmployee($employee);
        $unassignedProperties = $this->hr->assignablePropertiesForEmployee($employee);
        $portfolioStats = [
            'properties' => count($assignedProperties),
            'landlords' => (int) ($fieldOfficer?->portfolioStats()['landlords'] ?? 0),
            'units' => (int) array_sum(array_column($assignedProperties, 'units')),
            'tenants' => (int) array_sum(array_column($assignedProperties, 'tenants')),
            'rent_portfolio' => (float) array_sum(array_column($assignedProperties, 'rent')),
        ];
        $canManage = $this->canManageHr($request);
        $leaveBalances = collect();
        if ($activeTab === 'leave') {
            $year = (int) now()->year;
            $leaveBalances = StaffLeaveEntitlement::query()->where('employee_id', $employee->id)->where('year', $year)->get()->map(function (StaffLeaveEntitlement $entitlement) use ($employee, $year, $request) {
                $used = $employee->staffLeaves()->where('leave_type', $entitlement->leave_type)->where('status', 'approved')
                    ->whereDate('start_date', '<=', $year.'-12-31')->whereDate('end_date', '>=', $year.'-01-01')->get()
                    ->sum(function ($leave) use ($year, $request) {
                        $start = $leave->start_date->copy()->max(\Illuminate\Support\Carbon::create($year, 1, 1)->startOfDay());
                        $end = $leave->end_date->copy()->min(\Illuminate\Support\Carbon::create($year, 12, 31)->startOfDay());
                        return $this->calendar->workingDays($request->user(), $start, $end);
                    });
                $accrued = $this->calendar->accruedDays($entitlement, now());
                return ['leave_type' => $entitlement->leave_type, 'entitled' => (float) $entitlement->entitled_days, 'accrued' => $accrued, 'accrual_method' => $entitlement->accrual_method, 'carried' => (float) $entitlement->carried_days, 'used' => (float) $used, 'remaining' => max(0, $accrued + (float) $entitlement->carried_days - (float) $used)];
            });
        }
        $loginState = $this->hr->loginActionState($employee);
        $accessRank = $this->employeeAccessRank($request->user(), $employee);

        return property_view('property.agent.hr.employees.show', [
            'employee' => $employee,
            'fieldOfficer' => $fieldOfficer,
            'isFieldOfficer' => $isFieldOfficer,
            'activeTab' => $activeTab,
            'employeeTabs' => PropertyEntityHub::employeeTabsFor(
                $isFieldOfficer,
                $request->user()->isSelfManagedLandlordWorkspace(),
            ),
            'portfolioStats' => $portfolioStats,
            'assignedProperties' => $assignedProperties,
            'unassignedProperties' => $unassignedProperties,
            'canManage' => $canManage,
            'canEditPermissions' => $accessRank > 0,
            'permissionMatrix' => $activeTab === 'permissions'
                ? $this->employeePermissionMatrix($employee, $accessRank)
                : null,
            'loginState' => $loginState,
            'recentLeaves' => $employee->staffLeaves,
            'leaveBalances' => $leaveBalances,
            'leaveYear' => (int) now()->year,
            'employeeDocuments' => $activeTab === 'records'
                ? $employee->documents()->when(! $canManage, fn ($q) => $q->where('category', '<>', 'disciplinary'))->latest()->get()
                : collect(),
            'trainingRecords' => $activeTab === 'records' ? $employee->trainingRecords()->latest('completed_on')->get() : collect(),
            'performanceReviews' => $activeTab === 'records'
                ? $employee->performanceReviews()->when(! $canManage, fn ($q) => $q->where('status', 'published'))->latest('period_end')->get()
                : collect(),
            'onboardingTasks' => $employee->onboardingTasks()->orderByRaw("CASE WHEN status = 'complete' THEN 1 ELSE 0 END")->orderBy('due_date')->get(),
            'payComponents' => $activeTab === 'compensation' ? $employee->payComponents()->with('property:id,name')->orderByDesc('effective_from')->get() : collect(),
            'compensationHistory' => $activeTab === 'compensation' ? $employee->compensationHistory()->with('changedBy:id,name')->orderByDesc('effective_from')->get() : collect(),
            'hrAuditEvents' => in_array($activeTab, ['records','lifecycle','offboard','compensation'], true)
                ? $employee->hrAuditEvents()->with('actor:id,name')->latest()->limit(50)->get()
                : collect(),
            'onboardingChecklist' => $this->hr->onboardingChecklist($employee),
            'exitReasons' => Employee::EXIT_REASONS,
        ]);
    }

    public function me(Request $request): RedirectResponse|View
    {
        $employee = Employee::query()->where('user_id', $request->user()->id)->first();

        // Workspace agents and HR managers may not have employee records of
        // their own. Send them to the directory instead of treating them as
        // self-service staff with a missing profile.
        if (! $employee && $this->canViewHrDirectory($request)) {
            if (($request->user()->is_super_admin ?? false) === true) {
                $accountEmail = mb_strtolower(trim((string) $request->user()->email));
                if ($accountEmail !== '') {
                    $matchingProfiles = Employee::query()
                        ->whereNull('user_id')
                        ->whereNotNull('email')
                        ->whereRaw('LOWER(TRIM(email)) = ?', [$accountEmail])
                        ->limit(2)
                        ->get(['id']);

                    if ($matchingProfiles->count() === 1) {
                        DB::transaction(function () use ($matchingProfiles, $request): void {
                            $profile = Employee::query()
                                ->whereKey($matchingProfiles->first()->id)
                                ->lockForUpdate()
                                ->first();

                            if ($profile && $profile->user_id === null) {
                                $profile->user_id = $request->user()->id;
                                $profile->save();
                            }
                        });

                        $employee = Employee::query()->where('user_id', $request->user()->id)->first();
                        if ($employee) {
                            return redirect()
                                ->route('property.hr.employees.show', ['employee' => $employee->id, 'tab' => 'leave'])
                                ->with('status', 'Your existing employee profile is now linked to your login.');
                        }
                    }

                    if ($matchingProfiles->count() > 1) {
                        return redirect()
                            ->route('property.hr.employees.index')
                            ->with('error', 'More than one unlinked employee profile uses your login email. Ask a workspace administrator to resolve the duplicate profiles before continuing.');
                    }
                }

                return redirect()
                    ->route('property.hr.employees.create')
                    ->with('status', 'Create your HR profile: select the company workspace and link your existing super admin login.');
            }

            return redirect()
                ->route('property.hr.employees.index')
                ->with('status', 'Your account is not linked to an employee profile.');
        }

        if (! $employee) {
            return property_view('property.agent.hr.unlinked_profile');
        }

        return redirect()->route('property.hr.employees.show', ['employee' => $employee->id, 'tab' => 'leave']);
    }

    public function updatePermissions(Request $request, Employee $employee): RedirectResponse
    {
        $this->assertEmployeeInWorkspace($request, $employee);

        $actor = $request->user();
        $rank = $actor ? $this->employeeAccessRank($actor, $employee) : 0;
        if ($rank < 1) {
            abort(403, 'Only HR, the company agent, or a super admin can change this employee’s permissions.');
        }

        $user = $employee->user;
        if (! $user) {
            return back()->with('error', 'Send a portal login before assigning a role or permissions.');
        }

        $data = $request->validate([
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => ['integer', 'exists:pm_roles,id'],
            'granted' => ['nullable', 'array'],
            'granted.*' => ['integer', 'exists:pm_permissions,id'],
        ]);

        $roleIds = array_values(array_unique(array_map('intval', $data['role_ids'] ?? [])));
        $allowedRoleIds = PmRole::query()
            ->whereIn('portal_scope', ['agent', 'any'])
            ->whereIn('id', $roleIds === [] ? [0] : $roleIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        if (count($allowedRoleIds) !== count($roleIds)) {
            return back()->with('error', 'One or more roles are not available for property staff.');
        }

        if ($rank < 2 && $roleIds !== []) {
            $blocked = PmRole::query()
                ->with('permissions:id,key')
                ->whereIn('id', $roleIds)
                ->get()
                ->flatMap(fn (PmRole $role) => $role->permissions->pluck('key'))
                ->unique()
                ->filter(fn ($key) => ! $actor->hasPmPermission((string) $key));
            if ($blocked->isNotEmpty()) {
                return back()->with('error', 'HR can only assign roles made of permissions you already have. Ask the company agent or a super admin to grant the rest.');
            }
        }

        $permissions = PmPermission::query()->get(['id', 'key'])->keyBy('id');
        $previous = $user->pmPermissions()->get()->keyBy('id');
        $grantedIds = array_fill_keys(array_map('intval', $data['granted'] ?? []), true);
        $selectedRoles = PmRole::query()
            ->with('permissions:id,key')
            ->whereIn('id', $allowedRoleIds === [] ? [0] : $allowedRoleIds)
            ->get();
        $fromRoleIds = $selectedRoles
            ->flatMap(fn (PmRole $role) => $role->permissions->pluck('id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->flip();
        $roleKeys = $selectedRoles
            ->flatMap(fn (PmRole $role) => $role->permissions->pluck('key'))
            ->map(fn ($key) => (string) $key)
            ->unique()
            ->flip();
        $sync = [];
        foreach ($permissions as $permission) {
            $id = (int) $permission->id;
            $wants = isset($grantedIds[$id]);
            $manageKey = PropertyCrudPermissions::manageKeyFor((string) $permission->key);
            $fromRole = $fromRoleIds->has($id) || ($manageKey !== null && $roleKeys->has($manageKey));
            if ($rank < 2 && $wants && ! $fromRole && ! $actor->hasPmPermission((string) $permission->key)) {
                $kept = $previous->get($id);
                $wants = $kept && (string) ($kept->pivot->effect ?? '') === 'allow';
            }
            $manageStillWanted = true;
            if ($manageKey !== null) {
                $managePermission = $permissions->first(
                    fn (PmPermission $row): bool => (string) $row->key === $manageKey
                );
                $manageStillWanted = $managePermission !== null
                    && isset($grantedIds[(int) $managePermission->id]);
            }
            if ($wants && ! $fromRole) {
                $sync[$id] = ['effect' => 'allow'];
            } elseif (! $wants && $fromRole) {
                $sync[$id] = ['effect' => 'deny'];
            } elseif ($wants && $manageKey !== null && ! $manageStillWanted) {
                $sync[$id] = ['effect' => 'allow'];
            }
        }

        DB::transaction(function () use ($user, $roleIds, $sync): void {
            $user->pmRoles()->sync($roleIds);
            if (Schema::hasColumn('pm_user_permission', 'effect')) {
                $user->pmPermissions()->sync($sync);
            } else {
                $user->pmPermissions()->sync(array_keys(array_filter(
                    $sync,
                    static fn (array $row): bool => ($row['effect'] ?? '') === 'allow'
                )));
            }
        });

        $status = 'Role and permissions saved for '.$employee->full_name.'.';
        if ($roleIds === []) {
            $status .= ' No role is selected, so other permissions stay open except the ones set to Deny.';
        }

        return redirect()
            ->route('property.hr.employees.show', ['employee' => $employee->id, 'tab' => 'permissions'])
            ->with('status', $status);
    }

    public function assignProperty(Request $request, Employee $employee): RedirectResponse
    {
        $data = $request->validate([
            'property_ids' => ['required', 'array', 'min:1'],
            'property_ids.*' => ['required', 'integer', 'distinct', 'exists:properties,id'],
        ]);

        $assigned = DB::transaction(function () use ($employee, $data) {
            return collect($data['property_ids'])
                ->map(fn ($propertyId) => $this->hr->assignPropertyToEmployee($employee, (int) $propertyId));
        });

        $count = $assigned->count();
        $status = $count === 1
            ? 'Property "'.$assigned->first()->name.'" assigned.'
            : $count.' properties assigned to '.$employee->full_name.'.';

        return redirect()
            ->route('property.hr.employees.show', ['employee' => $employee->id, 'tab' => 'portfolio'])
            ->with('status', $status);
    }

    public function bulkAssignProperties(Request $request): RedirectResponse
    {
        abort_unless($this->canManageHr($request), 403);
        $agentId = (int) (AgentWorkspaceScope::currentAgentUserId()
            ?: $request->input('agent_user_id', 0)
            ?: (($request->user()->is_super_admin ?? false) ? 0 : $request->user()->id));
        abort_if($agentId <= 0, 422, 'Select a company workspace before assigning properties in bulk.');

        $employeeIds = $this->hr->queryForActor($request->user())
            ->where('agent_user_id', $agentId)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $propertyIds = Property::query()->operational()->where('agent_user_id', $agentId)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        $data = $request->validate([
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => ['required', 'integer', 'distinct', Rule::in($employeeIds)],
            'property_ids' => ['required', 'array', 'min:1'],
            'property_ids.*' => ['required', 'integer', 'distinct', Rule::in($propertyIds)],
        ]);

        $assignments = DB::transaction(function () use ($data): int {
            $count = 0;
            foreach ($data['employee_ids'] as $employeeId) {
                $employee = Employee::query()->findOrFail($employeeId);
                foreach ($data['property_ids'] as $propertyId) {
                    $this->hr->assignPropertyToEmployee($employee, (int) $propertyId);
                    $count++;
                }
            }
            return $count;
        });

        return redirect()->route('property.hr.employees.index', ['agent_user_id' => $agentId] + $request->query())
            ->with('status', "Bulk assignment complete: {$assignments} employee-property links processed.");
    }

    public function detachProperty(Request $request, Employee $employee): RedirectResponse
    {
        $data = $request->validate([
            'property_id' => ['required', 'integer', 'exists:properties,id'],
        ]);

        $property = $this->hr->detachPropertyFromEmployee($employee, (int) $data['property_id']);

        return redirect()
            ->route('property.hr.employees.show', ['employee' => $employee->id, 'tab' => 'portfolio'])
            ->with('status', 'Property "'.$property->name.'" unassigned.');
    }

    public function edit(Request $request, Employee $employee): View
    {
        $employee->loadMissing(['fieldOfficerProfile', 'user.pmRoles']);
        $propertyRoles = $this->hr->propertyRolesForForm();

        return property_view('property.agent.hr.employees.edit', array_merge([
            'employee' => $employee,
            'agents' => $this->agentOptionsForForm($request),
            'defaultAgentUserId' => (int) ($employee->agent_user_id ?: $this->defaultAgentUserId($request)),
            'isFieldOfficer' => $this->hr->isFieldOfficerEmployee($employee),
            'propertyRoles' => $propertyRoles,
            'rolesReady' => $propertyRoles->isNotEmpty(),
            'linkedRoleIds' => $employee->user?->pmRoles?->pluck('id')->map(fn ($id) => (int) $id)->all() ?? [],
            'propertiesForForm' => $this->propertiesForEmployeeForm((int) $employee->agent_user_id),
        ], $this->propertyFormModalViewData($request)));
    }

    public function update(Request $request, Employee $employee): RedirectResponse|Response
    {
        $agentUserId = AgentWorkspaceScope::shouldApply()
            ? (int) ($employee->agent_user_id ?: $request->user()->id)
            : $this->hr->resolveAgentUserIdForStore($request);

        $validated = $this->validateEmployee($request, $employee, $agentUserId);
        $provision = null;

        DB::transaction(function () use ($employee, $validated, $agentUserId, $request): void {
            $employeePayload = $validated['employee'];
            $oldCompensation = ['pay_basis' => $employee->pay_basis, 'pay_rate' => $employee->pay_rate, 'pay_frequency' => $employee->pay_frequency];
            if ($employee->isOffboarded()) {
                unset($employeePayload['employment_status']);
            } elseif (($employeePayload['employment_status'] ?? '') === 'active' && ! $employee->onboarding_completed_at) {
                $employeePayload['onboarding_completed_at'] = now();
            }

            $employee->update([
                ...$employeePayload,
                'agent_user_id' => $agentUserId,
            ]);

            if (collect(array_keys($oldCompensation))->contains(fn ($key) => (string) ($oldCompensation[$key] ?? '') !== (string) ($employeePayload[$key] ?? $oldCompensation[$key] ?? ''))) {
                $employee->compensationHistory()->create([
                    'changed_by_user_id' => $request->user()->id,
                    'effective_from' => $employeePayload['hire_date'] ?? today()->toDateString(),
                    'pay_basis' => $employeePayload['pay_basis'] ?? $oldCompensation['pay_basis'],
                    'pay_rate' => $employeePayload['pay_rate'] ?? $oldCompensation['pay_rate'],
                    'pay_frequency' => $employeePayload['pay_frequency'] ?? $oldCompensation['pay_frequency'],
                    'reason' => 'Compensation updated from employee profile.',
                ]);
            }

            if ($request->exists('property_ids_present')) {
                $employee->assignedProperties()->sync($validated['property_ids']);
            }

            if ($employee->user_id && $validated['role_ids'] !== []) {
                $employee->user?->pmRoles()?->sync($validated['role_ids']);
            }

            $this->hr->syncFieldOfficerFromEmployee(
                $employee->fresh(),
                $validated['is_field_officer'],
                $validated['portal_access'] || $validated['provision_login'],
            );
        });

        $this->saveOnboardingDocuments($request, $employee);

        if ($validated['provision_login'] && ! $employee->fresh()->user_id) {
            $provision = $this->hr->issueLoginAndEmail(
                $employee->fresh(),
                $request->user(),
                $validated['role_ids'],
            );
        }

        $redirect = redirect()->route('property.hr.employees.show', $employee)->with('status', 'Employee updated.');
        if ($provision !== null) {
            $redirect->with('hr_user_created', $this->loginFlash($provision));
            $redirect->with('status', $provision['mailed']
                ? 'Employee updated. Login was emailed to '.$provision['user']->email.'.'
                : 'Employee updated and login created, but email failed. Copy the temporary password below.');
        }

        return $this->redirectOrPropertyFormModalSuccess(
            $request,
            $redirect,
            $provision !== null ? 'Employee updated and portal login created.' : 'Employee updated.',
        );
    }

    public function sendLogin(Request $request, Employee $employee): RedirectResponse
    {
        $this->assertEmployeeInWorkspace($request, $employee);

        if ($employee->isOffboarded()) {
            return back()->with('error', 'Re-activate this employee before issuing a portal login.');
        }

        $roleIds = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('role_ids', [])))));

        try {
            $result = $this->hr->issueLoginAndEmail($employee->fresh(), $request->user(), $roleIds);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first() ?: 'Could not create login.');
        }

        $message = $result['mailed']
            ? ($result['created'] ? 'Login created and emailed to ' : 'New password emailed to ').$result['user']->email.'.'
            : 'Login saved, but email failed. Copy the temporary password below.'.($result['mail_error'] ? ' '.$result['mail_error'] : '');

        return back()
            ->with('status', $message)
            ->with('hr_user_created', $this->loginFlash($result));
    }

    public function revokeLogin(Request $request, Employee $employee): RedirectResponse
    {
        $this->assertEmployeeInWorkspace($request, $employee);

        try {
            $this->hr->revokePortalAccess($employee);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first() ?: 'Could not revoke login.');
        }

        return back()->with('status', 'Portal access revoked. The employee can no longer open the property workspace.');
    }

    public function restoreLogin(Request $request, Employee $employee): RedirectResponse
    {
        $this->assertEmployeeInWorkspace($request, $employee);

        if ($employee->isOffboarded()) {
            return back()->with('error', 'Re-activate this employee before restoring portal access.');
        }

        try {
            $this->hr->restorePortalAccess($employee, $request->user());
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first() ?: 'Could not restore login.');
        }

        return back()->with('status', 'Portal access restored.');
    }

    public function updateStatus(Request $request, Employee $employee): RedirectResponse
    {
        $this->assertEmployeeInWorkspace($request, $employee);

        $data = $request->validate([
            'employment_status' => ['required', 'in:onboarding,active,on_leave'],
        ]);

        $this->hr->setEmploymentStatus($employee, (string) $data['employment_status']);

        $label = Employee::STATUSES[(string) $data['employment_status']] ?? $data['employment_status'];

        return back()->with('status', 'Employment status set to '.$label.'.');
    }

    public function completeOnboarding(Request $request, Employee $employee): RedirectResponse
    {
        $this->assertEmployeeInWorkspace($request, $employee);

        if ($employee->onboardingTasks()->whereNotIn('status', ['complete','not_applicable'])->exists()) {
            return back()->with('error', 'Complete or mark not applicable every onboarding task before activating this employee.');
        }

        try {
            $this->hr->completeOnboarding($employee);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first() ?: 'Could not complete onboarding.');
        }

        return redirect()
            ->route('property.hr.employees.show', ['employee' => $employee->id, 'tab' => 'lifecycle'])
            ->with('status', $employee->full_name.' is now active.');
    }

    public function offboard(Request $request, Employee $employee): RedirectResponse
    {
        $this->assertEmployeeInWorkspace($request, $employee);

        $data = $request->validate([
            'exit_date' => ['required', 'date'],
            'exit_reason' => ['required', 'in:'.implode(',', array_keys(Employee::EXIT_REASONS))],
            'offboarding_notes' => ['nullable', 'string', 'max:2000'],
            'unassign_properties' => ['nullable', 'boolean'],
            'revoke_portal' => ['nullable', 'boolean'],
        ]);

        $this->hr->offboardEmployee($employee, [
            'exit_date' => $data['exit_date'],
            'exit_reason' => $data['exit_reason'],
            'offboarding_notes' => $data['offboarding_notes'] ?? null,
        ], $request->user());

        return redirect()
            ->route('property.hr.employees.show', ['employee' => $employee->id, 'tab' => 'offboard'])
            ->with('status', $employee->full_name.' is offboarded. Portal access, permissions, and property assignments were removed.');
    }

    /**
     * @param  array{user: \App\Models\User, plain_password: string}  $provision
     * @return array{email: string, temporary_password: string, name: string, login_url: string}
     */
    private function loginFlash(array $provision): array
    {
        return [
            'email' => $provision['user']->email,
            'temporary_password' => $provision['plain_password'],
            'name' => $provision['user']->name,
            'login_url' => route('login'),
        ];
    }

    private function assertEmployeeInWorkspace(Request $request, Employee $employee): void
    {
        $allowed = $this->hr->queryForActor($request->user())->whereKey($employee->id)->exists();
        if (! $allowed) {
            abort(404);
        }
    }

    /**
     * @return array{
     *     q: string,
     *     department: string,
     *     job_title: string,
     *     employment_status: string,
     *     role_type: string,
     *     portfolio: string,
     *     agent_user_id: int
     * }
     */
    private function indexFilters(Request $request): array
    {
        $portfolio = (string) $request->query('portfolio', 'all');
        if (! in_array($portfolio, ['all', 'assigned', 'unassigned'], true)) {
            $portfolio = 'all';
        }

        return [
            'q' => trim((string) $request->query('q', '')),
            'department' => trim((string) $request->query('department', '')),
            'job_title' => trim((string) $request->query('job_title', '')),
            'employment_status' => trim((string) $request->query('employment_status', '')),
            'role_type' => (string) $request->query('role_type', 'all'),
            'portfolio' => $portfolio,
            'agent_user_id' => (int) $request->query('agent_user_id', 0),
        ];
    }

    /**
     * @return array{
     *     employee: array<string, mixed>,
     *     is_field_officer: bool,
     *     portal_access: bool,
     *     provision_login: bool,
     *     role_ids: list<int>,
     *     linked_user_id: int|null
     * }
     */
    private function validateEmployee(Request $request, ?Employee $employee, int $agentUserId): array
    {
        $employeeId = $employee?->id;

        $validated = $request->validate([
            'employee_number' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('employees', 'employee_number')->ignore($employeeId),
            ],
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'department' => ['nullable', 'string', 'max:120'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'employment_status' => ['nullable', 'in:onboarding,active,on_leave'],
            'hire_date' => ['nullable', 'date'],
            'probation_ends_on' => ['nullable', 'date'],
            'work_type' => ['nullable', 'string', 'max:40'],
            'gender' => ['nullable', 'string', 'max:20'],
            'national_id' => ['nullable', 'string', 'max:40'],
            'personal_email' => ['nullable', 'email', 'max:255'],
            'next_of_kin_name' => ['nullable', 'string', 'max:200'],
            'next_of_kin_phone' => ['nullable', 'string', 'max:40'],
            'next_of_kin_relationship' => ['nullable', Rule::in(['Spouse', 'Parent', 'Sibling', 'Child', 'Relative', 'Friend', 'Other'])],
            'kra_pin' => ['nullable', 'string', 'max:30'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_account_number' => ['nullable', 'string', 'max:80'],
            'nhif_number' => ['nullable', 'string', 'max:40'],
            'nssf_number' => ['nullable', 'string', 'max:40'],
            'tax_residency' => ['nullable', Rule::in(['resident', 'non_resident'])],
            'additional_pension_contribution' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'post_retirement_medical_fund' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'mortgage_interest' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'insurance_premiums' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'pay_basis' => ['nullable', Rule::in(['salary', 'hourly', 'commission_only'])],
            'pay_rate' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'pay_frequency' => ['nullable', Rule::in(['monthly', 'biweekly', 'weekly'])],
            'property_ids' => ['nullable', 'array', 'max:100'],
            'property_ids_present' => ['nullable', 'boolean'],
            'property_ids.*' => ['integer', Rule::exists('properties', 'id')->where('agent_user_id', $agentUserId)],
            'document_category' => ['nullable', Rule::in(['contract', 'identity', 'certificate', 'other'])],
            'documents' => ['nullable', 'array', 'max:10'],
            'documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
            'assigned_tools' => ['nullable', 'string', 'max:2000'],
            'is_field_officer' => ['nullable', 'boolean'],
            'portal_access' => ['nullable', 'boolean'],
            'provision_login' => ['nullable', 'boolean'],
            'link_agent_account' => ['nullable', 'boolean'],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => ['nullable', 'integer', 'exists:pm_roles,id'],
            'agent_user_id' => AgentWorkspaceScope::shouldApply()
                ? ['nullable', 'integer', 'exists:users,id']
                : ['required', 'integer', 'exists:users,id'],
        ]);

        $provisionLogin = $request->boolean('provision_login');
        $linkAgentAccount = $request->boolean('link_agent_account');
        $linkedUserId = null;
        if ($linkAgentAccount) {
            $actor = $request->user();
            $linkedAccount = ($actor->is_super_admin ?? false) === true
                ? $actor
                : User::query()
                    ->whereKey($agentUserId)
                    ->where('property_portal_role', 'agent')
                    ->first();

            if (! $linkedAccount) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'link_agent_account' => 'There is no eligible existing login to link for this company.',
                ]);
            }
            if ($employee && (int) $employee->user_id !== (int) $linkedAccount->id) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'link_agent_account' => 'An existing employee record cannot be linked to a different account here.',
                ]);
            }
            if (Employee::withoutGlobalScopes()->where('user_id', $linkedAccount->id)->when($employee, fn ($q) => $q->where('id', '!=', $employee->id))->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'link_agent_account' => 'This login is already linked to another employee record.',
                ]);
            }
            if ($provisionLogin) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'provision_login' => 'Use either link the existing account or create a new login, not both.',
                ]);
            }

            $validated['email'] = $linkedAccount->email;
            $linkedUserId = (int) $linkedAccount->id;
        }
        $roleIds = array_values(array_unique(array_filter(array_map('intval', (array) ($validated['role_ids'] ?? [])))));
        $isFieldOfficer = $this->hr->rolesIncludeFieldOfficer($roleIds)
            || $this->hr->isFieldOfficerJobTitle($validated['job_title'] ?? null);

        if ($provisionLogin && $roleIds === [] && ! $employee?->user_id) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'role_ids' => 'Select a property role when creating a portal login.',
            ]);
        }

        return [
            'employee' => [
                'employee_number' => trim((string) ($validated['employee_number'] ?? '')),
                'first_name' => trim($validated['first_name']),
                'last_name' => trim($validated['last_name']),
                'email' => trim((string) ($validated['email'] ?? '')) ?: null,
                'phone' => trim((string) ($validated['phone'] ?? '')) ?: null,
                'department' => trim((string) ($validated['department'] ?? '')) ?: null,
                'job_title' => trim((string) ($validated['job_title'] ?? '')) ?: null,
                'employment_status' => trim((string) ($validated['employment_status'] ?? '')) ?: 'onboarding',
                'hire_date' => $validated['hire_date'] ?? null,
                'probation_ends_on' => $validated['probation_ends_on'] ?? null,
                'work_type' => trim((string) ($validated['work_type'] ?? '')) ?: null,
                'gender' => trim((string) ($validated['gender'] ?? '')) ?: null,
                'national_id' => trim((string) ($validated['national_id'] ?? '')) ?: null,
                'personal_email' => trim((string) ($validated['personal_email'] ?? '')) ?: null,
                'next_of_kin_name' => trim((string) ($validated['next_of_kin_name'] ?? '')) ?: null,
                'next_of_kin_phone' => trim((string) ($validated['next_of_kin_phone'] ?? '')) ?: null,
                'next_of_kin_relationship' => $validated['next_of_kin_relationship'] ?? null,
                'kra_pin' => trim((string) ($validated['kra_pin'] ?? '')) ?: null,
                'bank_name' => trim((string) ($validated['bank_name'] ?? '')) ?: null,
                'bank_account_number' => trim((string) ($validated['bank_account_number'] ?? '')) ?: null,
                'nhif_number' => trim((string) ($validated['nhif_number'] ?? '')) ?: null,
                'nssf_number' => trim((string) ($validated['nssf_number'] ?? '')) ?: null,
                'tax_residency' => $validated['tax_residency'] ?? 'resident',
                'additional_pension_contribution' => (float) ($validated['additional_pension_contribution'] ?? 0),
                'post_retirement_medical_fund' => (float) ($validated['post_retirement_medical_fund'] ?? 0),
                'mortgage_interest' => (float) ($validated['mortgage_interest'] ?? 0),
                'insurance_premiums' => (float) ($validated['insurance_premiums'] ?? 0),
                'pay_basis' => $validated['pay_basis'] ?? null,
                'pay_rate' => ($validated['pay_basis'] ?? null) === 'commission_only' ? null : ($validated['pay_rate'] ?? null),
                'pay_frequency' => ($validated['pay_basis'] ?? null) === 'commission_only' ? null : ($validated['pay_frequency'] ?? null),
                'assigned_tools' => trim((string) ($validated['assigned_tools'] ?? '')) ?: null,
            ],
            'is_field_officer' => $isFieldOfficer,
            'portal_access' => $request->boolean('portal_access')
                || $provisionLogin
                || (bool) $employee?->fieldOfficerProfile?->portal_access,
            'provision_login' => $provisionLogin,
            'role_ids' => $roleIds,
            'property_ids' => array_values(array_unique(array_map('intval', $validated['property_ids'] ?? []))),
            'linked_user_id' => $linkedUserId,
        ];
    }

    private function saveOnboardingDocuments(Request $request, Employee $employee): void
    {
        foreach ((array) $request->file('documents', []) as $file) {
            if (! $file || ! $file->isValid()) continue;
            $path = $file->store('hr/employee-documents/'.$employee->id, 'local');
            EmployeeDocument::query()->create([
                'employee_id' => $employee->id,
                'title' => pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
                'category' => $request->input('document_category', 'other'),
                'file_path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'uploaded_by_user_id' => $request->user()->id,
            ]);
        }
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function propertiesForEmployeeForm(int $agentUserId): \Illuminate\Support\Collection
    {
        if ($agentUserId <= 0
            || ! Schema::hasTable('properties')
            || ! Schema::hasColumn('properties', 'agent_user_id')
            || ! Schema::hasColumn('properties', 'name')) {
            return collect();
        }

        $columns = ['id', 'name'];
        if (Schema::hasColumn('properties', 'city')) {
            $columns[] = 'city';
        }

        return Property::query()
            ->operational()
            ->where('agent_user_id', $agentUserId)
            ->orderBy('name')
            ->get($columns);
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function agentOptionsForForm(Request $request): array
    {
        if (AgentWorkspaceScope::shouldApply()) {
            return [];
        }

        $users = User::query()
            ->where(function ($q) {
                $q->where('property_portal_role', 'agent')
                    ->orWhereIn('id', function ($sub) {
                        $sub->select('agent_user_id')->from('properties')->whereNotNull('agent_user_id');
                    });
            })
            ->orderBy('name')
            ->get(['id', 'name']);

        $counts = [];
        if (Schema::hasTable('properties') && Schema::hasColumn('properties', 'agent_user_id')) {
            $counts = Property::query()
                ->withoutGlobalScopes()
                ->selectRaw('agent_user_id, COUNT(*) as property_count')
                ->whereNotNull('agent_user_id')
                ->groupBy('agent_user_id')
                ->pluck('property_count', 'agent_user_id')
                ->all();
        }

        return $users
            ->map(function (User $u) use ($counts) {
                $count = (int) ($counts[$u->id] ?? 0);
                $label = (string) $u->name;
                if ($count > 0) {
                    $label .= ' ('.$count.' '.($count === 1 ? 'property' : 'properties').')';
                }

                return ['id' => (int) $u->id, 'name' => $label, 'property_count' => $count, 'raw_name' => (string) $u->name];
            })
            ->values()
            ->all();
    }

    /**
     * 3 super admin, 2 company agent, 1 HR, 0 cannot change this employee.
     */
    private function employeeAccessRank(?User $actor, Employee $employee): int
    {
        if (! $actor) {
            return 0;
        }
        if (($actor->is_super_admin ?? false) === true) {
            return 3;
        }
        if ((int) $employee->agent_user_id > 0 && (int) $actor->id === (int) $employee->agent_user_id) {
            return 2;
        }
        if ((int) $employee->user_id > 0 && (int) $actor->id === (int) $employee->user_id) {
            return 0;
        }
        if ($this->actorIsHr($actor)) {
            return 1;
        }

        return 0;
    }

    private function actorIsHr(User $actor): bool
    {
        $record = Employee::query()->where('user_id', $actor->id)->first(['department', 'job_title']);
        if ($record) {
            $hay = strtolower(trim((string) $record->department.' '.(string) $record->job_title));
            if (
                str_contains($hay, 'human resource')
                || str_contains($hay, 'administration')
                || str_contains($hay, 'administrator')
            ) {
                return true;
            }
        }

        $keys = $actor->pmRoles()
            ->with('permissions:id,key')
            ->get()
            ->flatMap(fn (PmRole $role) => $role->permissions->pluck('key'));

        return $keys->contains(fn ($key) => in_array((string) $key, ['properties.manage', 'settings.manage'], true));
    }

    /**
     * @return array{
     *     hasLogin: bool,
     *     roles: \Illuminate\Support\Collection,
     *     selectedRoleIds: list<int>,
     *     groups: \Illuminate\Support\Collection
     * }
     */
    private function employeePermissionMatrix(Employee $employee, int $accessRank): array
    {
        $roles = $this->hr->propertyRolesForForm();
        $user = $employee->user;
        if ($user) {
            $user->loadMissing(['pmRoles.permissions:id,key', 'pmPermissions']);
        }

        $selectedRoleIds = $user?->pmRoles?->pluck('id')->map(fn ($id) => (int) $id)->all() ?? [];
        $fromRole = $user?->pmRoles
            ?->flatMap(fn (PmRole $role) => $role->permissions->pluck('id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->flip() ?? collect();
        $roleKeys = $user?->pmRoles
            ?->flatMap(fn (PmRole $role) => $role->permissions->pluck('key'))
            ->map(fn ($key) => (string) $key)
            ->unique()
            ->flip() ?? collect();
        $effects = [];
        foreach ($user?->pmPermissions ?? [] as $permission) {
            $effect = (string) ($permission->pivot->effect ?? 'allow');
            $effects[(int) $permission->id] = in_array($effect, ['allow', 'deny'], true) ? $effect : 'allow';
        }

        $groups = collect();
        if (Schema::hasTable('pm_permissions')) {
            app(PropertySettingsStoreWebController::class)->ensureAccessControlDefaults();
            $groups = PmPermission::query()
                ->orderBy('group')
                ->orderBy('name')
                ->get(['id', 'key', 'name', 'group', 'description'])
                ->groupBy(fn (PmPermission $permission) => $permission->group ?: 'general')
                ->map(function ($rows) use ($fromRole, $roleKeys, $effects, $accessRank) {
                    return $rows->map(function (PmPermission $permission) use ($fromRole, $roleKeys, $effects, $accessRank) {
                        $id = (int) $permission->id;
                        $key = (string) $permission->key;
                        $manageKey = PropertyCrudPermissions::manageKeyFor($key);
                        $included = $fromRole->has($id) || ($manageKey !== null && $roleKeys->has($manageKey));

                        return [
                            'id' => $id,
                            'key' => $key,
                            'name' => (string) $permission->name,
                            'description' => (string) ($permission->description ?? ''),
                            'from_role' => $included,
                            'effect' => $effects[$id] ?? 'inherit',
                            'granted' => ($effects[$id] ?? 'inherit') === 'allow'
                                || (($effects[$id] ?? 'inherit') !== 'deny' && $included),
                            'can_grant' => $accessRank >= 2,
                        ];
                    })->sortBy(function (array $row): string {
                        $key = (string) $row['key'];
                        $rank = match (true) {
                            str_ends_with($key, '.view') => 0,
                            str_ends_with($key, '.create') => 1,
                            str_ends_with($key, '.update') => 2,
                            str_ends_with($key, '.delete') => 3,
                            str_ends_with($key, '.manage') => 4,
                            default => 9,
                        };

                        return sprintf('%d-%s', $rank, strtolower((string) $row['name']));
                    })->values();
                });
        }

        if ($accessRank === 1 && $user) {
            $actor = request()->user();
            $groups = $groups->map(function ($rows) use ($actor) {
                return $rows->map(function (array $row) use ($actor) {
                    $row['can_grant'] = $actor ? $actor->hasPmPermission($row['key']) : false;

                    return $row;
                });
            });
        }

        return [
            'hasLogin' => (bool) $user,
            'roles' => $roles,
            'selectedRoleIds' => $selectedRoleIds,
            'groups' => $groups,
        ];
    }

    private function canManageHr(Request $request): bool
    {
        return PropertyHrAccess::canManageRequest($request);
    }

    private function canViewHrDirectory(Request $request): bool
    {
        $user = $request->user();

        return PropertyHrAccess::canManage($user);
    }

    private function defaultAgentUserId(Request $request): int
    {
        if (AgentWorkspaceScope::shouldApply()) {
            return (int) $request->user()->id;
        }

        $agents = $this->agentOptionsForForm($request);
        $preferred = collect($agents)->first(function (array $agent): bool {
            return str_contains(strtoupper((string) ($agent['raw_name'] ?? $agent['name'] ?? '')), 'PASSION');
        });
        if ($preferred) {
            return (int) $preferred['id'];
        }

        $richest = collect($agents)->sortByDesc('property_count')->first();

        return (int) ($richest['id'] ?? $request->user()->id);
    }
}
