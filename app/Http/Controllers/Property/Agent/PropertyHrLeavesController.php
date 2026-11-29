<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Property\Concerns\RespondsWithPropertyFormModal;
use App\Models\Employee;
use App\Models\StaffLeave;
use App\Models\StaffLeaveEntitlement;
use App\Models\StaffShift;
use App\Models\StaffHrAuditEvent;
use App\Services\Property\PropertyHrEmployeeService;
use App\Services\Property\PropertyHrCalendarService;
use App\Support\Property\PropertyHrAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PropertyHrLeavesController extends Controller
{
    use RespondsWithPropertyFormModal;

    public function __construct(
        private readonly PropertyHrEmployeeService $hr,
        private readonly PropertyHrCalendarService $calendar,
    ) {}

    public function index(Request $request): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'status' => trim((string) $request->query('status', '')),
            'employee_id' => (int) $request->query('employee_id', 0),
        ];

        $employeeIds = $this->hr->employeeIdsForActor($request->user());
        $manager = $this->canManage($request);
        $ownEmployeeId = (int) Employee::query()->where('user_id', $request->user()->id)->value('id');
        if (! $manager) {
            $employeeIds = $ownEmployeeId > 0 ? [$ownEmployeeId] : [];
            $filters['employee_id'] = $ownEmployeeId;
        }

        $leavesQuery = StaffLeave::query()
            ->with('employee')
            ->whereIn('employee_id', $employeeIds)
            ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['employee_id'] > 0, fn ($q) => $q->where('employee_id', $filters['employee_id']))
            ->when($filters['q'] !== '', function ($q) use ($filters) {
                $search = $filters['q'];
                $q->whereHas('employee', function ($inner) use ($search) {
                    $inner->where('first_name', 'like', '%'.$search.'%')
                        ->orWhere('last_name', 'like', '%'.$search.'%')
                        ->orWhere('employee_number', 'like', '%'.$search.'%');
                });
            })
            ->orderByDesc('start_date');

        $leaves = $leavesQuery->with('coverEmployee')->get();
        $employees = $manager
            ? $this->hr->queryForActor($request->user())->get(['id', 'first_name', 'last_name', 'employee_number'])
            : Employee::query()->where('user_id', $request->user()->id)->get(['id', 'first_name', 'last_name', 'employee_number']);

        $tableRows = [];
        $tableRowFilters = [];

        foreach ($leaves as $leave) {
            $employee = $leave->employee;
            $displayDays = $this->calendar->workingDays($request->user(), $leave->start_date, $leave->end_date);
            $employeeUrl = $employee
                ? route('property.hr.employees.show', ['employee' => $employee->id], false)
                : '#';

            $statusClass = match ((string) $leave->status) {
                'approved' => 'property-status-pill--occupied',
                'rejected' => 'property-status-pill--attention',
                default => 'property-status-pill--notice',
            };

            $tableRows[] = [
                $employee
                    ? new HtmlString('<a href="'.e($employeeUrl).'" data-turbo-frame="property-main" class="font-medium text-slate-900 dark:text-white hover:text-blue-700">'.e($employee->full_name).'</a><div class="text-xs text-slate-500">'.e((string) $employee->employee_number).'</div>')
                    : '—',
                $leave->coverEmployee?->full_name ?? '—',
                (string) $leave->leave_type,
                optional($leave->start_date)->format('Y-m-d') ?? '—',
                optional($leave->end_date)->format('Y-m-d') ?? '—',
                (string) $displayDays,
                $leave->attachment_path
                    ? new HtmlString('<a href="'.e(route('property.hr.leaves.supporting_document', $leave, false)).'" class="font-medium text-blue-700 hover:underline">View file</a>')
                    : '—',
                new HtmlString('<span class="property-status-pill '.$statusClass.'">'.e(ucfirst((string) $leave->status)).'</span>'),
                new HtmlString(
                    $manager
                        ? view('property.agent.hr.leaves.partials.row_actions', ['leave' => $leave])->render()
                        : '—'
                ),
            ];
            $tableRowFilters[] = mb_strtolower(($employee?->full_name ?? '').' '.$leave->leave_type);
        }

        return property_view('property.agent.hr.leaves.index', [
            'filters' => $filters,
            'employees' => $employees,
            'stats' => [
                ['label' => 'Leave requests', 'value' => (string) $leaves->count(), 'hint' => 'Matching filters'],
                ['label' => 'Pending', 'value' => (string) $leaves->where('status', 'pending')->count(), 'hint' => 'Awaiting action'],
                ['label' => 'Approved', 'value' => (string) $leaves->where('status', 'approved')->count(), 'hint' => 'Approved leave'],
            ],
            'columns' => ['Employee', 'Cover staff', 'Type', 'Start', 'End', 'Days', 'Document', 'Status', 'Actions'],
            'tableRows' => $tableRows,
            'tableRowFilters' => $tableRowFilters,
            'columnConfig' => [],
        ]);
    }

    public function create(Request $request): View
    {
        $employees = $this->canManage($request)
            ? $this->hr->queryForActor($request->user())->get()
            : Employee::query()->where('user_id', $request->user()->id)->get();

        return property_view('property.agent.hr.leaves.create', array_merge([
            'employees' => $employees,
            'leaveBalanceMap' => $this->leaveBalanceMap($request, $employees),
            'coverEmployees' => $this->canManage($request)
                ? $this->hr->queryForActor($request->user())->where('employment_status', 'active')->get(['id', 'first_name', 'last_name', 'employee_number'])
                : collect(),
            'canManage' => $this->canManage($request),
            'leaveTypes' => PropertyHrEmployeeService::LEAVE_TYPES,
            'defaultEmployeeId' => $this->canManage($request)
                ? (int) $request->query('employee_id', 0)
                : (int) Employee::query()->where('user_id', $request->user()->id)->value('id'),
        ], $this->propertyFormModalViewData($request)));
    }

    public function store(Request $request): RedirectResponse
    {
        $manager = $this->canManage($request);
        $ownEmployeeId = (int) Employee::query()->where('user_id', $request->user()->id)->value('id');
        $employeeIds = $manager ? $this->hr->employeeIdsForActor($request->user()) : ($ownEmployeeId > 0 ? [$ownEmployeeId] : []);
        $coverEmployeeIds = $manager
            ? $this->hr->queryForActor($request->user())->where('employment_status', 'active')->pluck('id')->map(fn ($id) => (int) $id)->all()
            : [];

        $validated = $request->validate([
            'employee_id' => ['required', 'integer', Rule::in($employeeIds)],
            'leave_type' => ['required', Rule::in(PropertyHrEmployeeService::LEAVE_TYPES)],
            'cover_employee_id' => ['nullable', 'integer', Rule::in($coverEmployeeIds)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'supporting_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);
        if ((int) ($validated['cover_employee_id'] ?? 0) === (int) $validated['employee_id']) {
            throw ValidationException::withMessages(['cover_employee_id' => 'Choose another employee to cover this leave.']);
        }

        if (! empty($validated['cover_employee_id'])) {
            $employee = $this->hr->queryForActor($request->user())->with('assignedProperties:id')->findOrFail((int) $validated['employee_id']);
            $cover = $this->hr->queryForActor($request->user())->with('assignedProperties:id')->findOrFail((int) $validated['cover_employee_id']);
            $employeePropertyIds = $employee->assignedProperties->modelKeys();
            $coverPropertyIds = $cover->assignedProperties->modelKeys();
            if ($employeePropertyIds !== [] && array_intersect($employeePropertyIds, $coverPropertyIds) === []) {
                throw ValidationException::withMessages(['cover_employee_id' => 'Cover staff must share at least one property assignment with the employee.']);
            }
        }

        $start = Carbon::parse($validated['start_date'])->startOfDay();
        $end = Carbon::parse($validated['end_date'])->startOfDay();
        $workingDays = $this->calendar->workingDays($request->user(), $start, $end);
        if ($workingDays < 1) {
            throw ValidationException::withMessages(['start_date' => 'The selected date range contains no working days.']);
        }

        $overlap = StaffLeave::query()->where('employee_id', (int) $validated['employee_id'])
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $end->toDateString())
            ->whereDate('end_date', '>=', $start->toDateString())
            ->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['start_date' => 'This employee already has a pending or approved leave request overlapping these dates.']);
        }

        StaffLeave::query()->create([
            'employee_id' => (int) $validated['employee_id'],
            'leave_type' => $validated['leave_type'],
            'start_date' => $start,
            'end_date' => $end,
            'days' => $workingDays,
            'status' => 'pending',
            'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
            'cover_employee_id' => $validated['cover_employee_id'] ?? null,
            'attachment_path' => $request->file('supporting_document')?->store('hr/leaves', 'local'),
        ]);

        return redirect()
            ->route('property.hr.leaves.index', $manager ? [] : ['employee_id' => $ownEmployeeId])
            ->with('status', 'Leave request submitted.');
    }

    public function downloadSupportingDocument(Request $request, StaffLeave $staffLeave)
    {
        $employeeIds = $this->canManage($request)
            ? $this->hr->employeeIdsForActor($request->user())
            : [ (int) Employee::query()->where('user_id', $request->user()->id)->value('id') ];
        abort_unless(in_array((int) $staffLeave->employee_id, $employeeIds, true), 404);
        abort_if((int) $staffLeave->employee?->user_id === (int) $request->user()->id, 403, 'You cannot approve or reject your own leave request.');
        abort_unless($staffLeave->attachment_path && Storage::disk('local')->exists($staffLeave->attachment_path), 404);

        return Storage::disk('local')->download($staffLeave->attachment_path);
    }

    private function leaveBalanceMap(Request $request, $employees): array
    {
        $year = (int) now()->year;
        $balances = [];
        foreach ($employees as $employee) {
            foreach (PropertyHrEmployeeService::LEAVE_TYPES as $leaveType) {
                $entitlement = StaffLeaveEntitlement::query()->where('employee_id', $employee->id)
                    ->where('leave_type', $leaveType)->where('year', $year)->first();
                if (! $entitlement) continue;

                $used = StaffLeave::query()->where('employee_id', $employee->id)->where('leave_type', $leaveType)
                    ->where('status', 'approved')->whereDate('start_date', '<=', Carbon::create($year, 12, 31)->toDateString())
                    ->whereDate('end_date', '>=', Carbon::create($year, 1, 1)->toDateString())->get()
                    ->sum(fn (StaffLeave $leave) => $this->daysWithin($request, $leave->start_date, $leave->end_date,
                        Carbon::create($year, 1, 1)->startOfDay(), Carbon::create($year, 12, 31)->startOfDay()));
                $accrued = $this->calendar->accruedDays($entitlement, now());
                $balances[(string) $employee->id][$leaveType] = max(0, $accrued + (float) $entitlement->carried_days - $used);
            }
        }

        return $balances;
    }

    public function updateStatus(Request $request, StaffLeave $staffLeave): RedirectResponse
    {
        abort_unless($this->canManage($request), 403);
        $employeeIds = $this->hr->employeeIdsForActor($request->user());
        abort_unless(in_array((int) $staffLeave->employee_id, $employeeIds, true), 404);

        $validated = $request->validate([
            'status' => ['required', 'in:pending,approved,rejected'],
        ]);

        if ($validated['status'] === 'approved' && $staffLeave->status !== 'approved') {
            $overlap = StaffLeave::query()->where('employee_id', $staffLeave->employee_id)
                ->where('id', '<>', $staffLeave->id)->where('status', 'approved')
                ->whereDate('start_date', '<=', $staffLeave->end_date->toDateString())
                ->whereDate('end_date', '>=', $staffLeave->start_date->toDateString())->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['status' => 'Another approved leave already overlaps these dates.']);
            }

            if ($staffLeave->cover_employee_id) {
                $coverHasLeave = StaffLeave::query()->where('employee_id', $staffLeave->cover_employee_id)
                    ->where('status', 'approved')->whereDate('start_date', '<=', $staffLeave->end_date->toDateString())
                    ->whereDate('end_date', '>=', $staffLeave->start_date->toDateString())->exists();
                $coverHasShift = StaffShift::query()->where(function ($query) use ($staffLeave) {
                    $query->where('employee_id', $staffLeave->cover_employee_id)->orWhere('relief_employee_id', $staffLeave->cover_employee_id);
                })->where('status', '<>', 'cancelled')->whereBetween('shift_date', [$staffLeave->start_date->toDateString(), $staffLeave->end_date->toDateString()])->exists();
                if ($coverHasLeave || $coverHasShift) {
                    throw ValidationException::withMessages(['status' => 'The selected cover employee is unavailable during these dates. Update the cover assignment before approving.']);
                }
            }
        }

        if ($validated['status'] === 'approved' && $staffLeave->status !== 'approved') {
            $start = $staffLeave->start_date->copy();
            $end = $staffLeave->end_date->copy();
            foreach (range((int) $start->year, (int) $end->year) as $year) {
                $entitlement = StaffLeaveEntitlement::query()
                    ->where('employee_id', $staffLeave->employee_id)
                    ->where('leave_type', $staffLeave->leave_type)
                    ->where('year', $year)
                    ->first();
                if (! $entitlement) continue;

                $yearStart = Carbon::create($year, 1, 1)->startOfDay();
                $yearEnd = Carbon::create($year, 12, 31)->startOfDay();
                $requestedDays = $this->daysWithin($request, $start, $end, $yearStart, $yearEnd);
                $usedDays = StaffLeave::query()->where('employee_id', $staffLeave->employee_id)
                    ->where('leave_type', $staffLeave->leave_type)->where('status', 'approved')->where('id', '<>', $staffLeave->id)
                    ->whereDate('start_date', '<=', $yearEnd->toDateString())->whereDate('end_date', '>=', $yearStart->toDateString())->get()
                    ->sum(fn (StaffLeave $leave) => $this->daysWithin($request, $leave->start_date, $leave->end_date, $yearStart, $yearEnd));
                $available = $this->calendar->accruedDays($entitlement, $staffLeave->end_date) + (float) $entitlement->carried_days;
                if ($usedDays + $requestedDays > $available) {
                    throw ValidationException::withMessages(['status' => "Approval exceeds the {$year} {$staffLeave->leave_type} entitlement (".number_format($available - $usedDays, 2).' day(s) remaining).']);
                }
            }
        }

        $staffLeave->update([
            'status' => $validated['status'],
            'reviewed_by_user_id' => $validated['status'] === 'pending' ? null : $request->user()->id,
            'reviewed_at' => $validated['status'] === 'pending' ? null : now(),
        ]);

        StaffHrAuditEvent::query()->create([
            'employee_id' => $staffLeave->employee_id,
            'actor_user_id' => $request->user()->id,
            'agent_user_id' => \App\Models\Concerns\AgentWorkspaceScope::ownerIdForNewRecord(),
            'event_type' => 'leave_'.$validated['status'],
            'subject_type' => 'StaffLeave',
            'subject_id' => $staffLeave->id,
            'details' => ['leave_type' => $staffLeave->leave_type, 'start_date' => $staffLeave->start_date?->toDateString(), 'end_date' => $staffLeave->end_date?->toDateString()],
        ]);

        return back()->with('status', 'Leave status updated.');
    }

    private function canManage(Request $request): bool
    {
        return PropertyHrAccess::canManageRequest($request);
    }

    private function daysWithin(Request $request, Carbon $start, Carbon $end, Carbon $rangeStart, Carbon $rangeEnd): int
    {
        $clippedStart = $start->copy()->max($rangeStart);
        $clippedEnd = $end->copy()->min($rangeEnd);
        if ($clippedEnd->lt($clippedStart)) return 0;

        return $this->calendar->workingDays($request->user(), $clippedStart, $clippedEnd);
    }
}
