<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Property\Concerns\RespondsWithPropertyFormModal;
use App\Models\Employee;
use App\Models\StaffLeave;
use App\Models\StaffLeaveEntitlement;
use App\Services\Property\PropertyHrEmployeeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PropertyHrLeavesController extends Controller
{
    use RespondsWithPropertyFormModal;

    public function __construct(
        private readonly PropertyHrEmployeeService $hr,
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

        $leaves = $leavesQuery->get();
        $employees = $manager
            ? $this->hr->queryForActor($request->user())->get(['id', 'first_name', 'last_name', 'employee_number'])
            : Employee::query()->where('user_id', $request->user()->id)->get(['id', 'first_name', 'last_name', 'employee_number']);

        $tableRows = [];
        $tableRowFilters = [];

        foreach ($leaves as $leave) {
            $employee = $leave->employee;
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
                (string) $leave->leave_type,
                optional($leave->start_date)->format('Y-m-d') ?? '—',
                optional($leave->end_date)->format('Y-m-d') ?? '—',
                (string) ($leave->days ?? '—'),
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
            'columns' => ['Employee', 'Type', 'Start', 'End', 'Days', 'Status', 'Actions'],
            'tableRows' => $tableRows,
            'tableRowFilters' => $tableRowFilters,
            'columnConfig' => [],
        ]);
    }

    public function create(Request $request): View
    {
        return property_view('property.agent.hr.leaves.create', array_merge([
            'employees' => $this->canManage($request)
                ? $this->hr->queryForActor($request->user())->get()
                : Employee::query()->where('user_id', $request->user()->id)->get(),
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

        $validated = $request->validate([
            'employee_id' => ['required', 'integer', Rule::in($employeeIds)],
            'leave_type' => ['required', Rule::in(PropertyHrEmployeeService::LEAVE_TYPES)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $start = Carbon::parse($validated['start_date'])->startOfDay();
        $end = Carbon::parse($validated['end_date'])->startOfDay();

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
            'days' => (int) $start->diffInDays($end) + 1,
            'status' => 'pending',
            'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
        ]);

        return redirect()
            ->route('property.hr.leaves.index', $manager ? [] : ['employee_id' => $ownEmployeeId])
            ->with('status', 'Leave request submitted.');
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
                $requestedDays = $this->daysWithin($start, $end, $yearStart, $yearEnd);
                $usedDays = StaffLeave::query()->where('employee_id', $staffLeave->employee_id)
                    ->where('leave_type', $staffLeave->leave_type)->where('status', 'approved')->where('id', '<>', $staffLeave->id)
                    ->whereDate('start_date', '<=', $yearEnd->toDateString())->whereDate('end_date', '>=', $yearStart->toDateString())->get()
                    ->sum(fn (StaffLeave $leave) => $this->daysWithin($leave->start_date, $leave->end_date, $yearStart, $yearEnd));
                $available = (float) $entitlement->entitled_days + (float) $entitlement->carried_days;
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

        return back()->with('status', 'Leave status updated.');
    }

    private function canManage(Request $request): bool
    {
        $user = $request->user();
        return (bool) ($user->is_super_admin ?? false) || $user->hasPmPermission('team.users.manage') || $user->hasPmPermission('properties.manage');
    }

    private function daysWithin(Carbon $start, Carbon $end, Carbon $rangeStart, Carbon $rangeEnd): int
    {
        $clippedStart = $start->copy()->max($rangeStart);
        $clippedEnd = $end->copy()->min($rangeEnd);
        return $clippedEnd->lt($clippedStart) ? 0 : (int) $clippedStart->diffInDays($clippedEnd) + 1;
    }
}
