<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Property;
use App\Models\StaffAttendance;
use App\Models\StaffLeave;
use App\Models\StaffShift;
use App\Services\Property\PropertyHrEmployeeService;
use App\Support\Property\PropertyHrAccess;
use Illuminate\Support\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PropertyHrAttendanceController extends Controller
{
    public function __construct(private readonly PropertyHrEmployeeService $hr) {}

    public function index(Request $request): View
    {
        $actor = $request->user();
        $employeeIds = $this->hr->employeeIdsForActor($actor);
        $ownEmployee = Employee::query()->where('user_id', $actor->id)->first();
        $manager = $this->canManage($request);
        $selectedDate = $request->validate(['date' => ['nullable', 'date']])['date'] ?? today()->toDateString();
        $rows = StaffAttendance::query()->with(['employee', 'property', 'shift'])
            ->whereIn('employee_id', $manager ? $employeeIds : ($ownEmployee ? [$ownEmployee->id] : []))
            ->whereDate('work_date', $selectedDate)->orderBy('clock_in_at')->get();
        $weekStart = Carbon::parse($selectedDate)->startOfWeek();
        $weekEnd = $weekStart->copy()->endOfWeek();
        $weekRows = StaffAttendance::query()->with('employee')
            ->whereIn('employee_id', $manager ? $employeeIds : ($ownEmployee ? [$ownEmployee->id] : []))
            ->whereBetween('work_date', [$weekStart->toDateString(), $weekEnd->toDateString()])->get();
        $weeklySummary = $weekRows->groupBy('employee_id')->map(function ($entries) {
            $minutes = $entries->sum(function (StaffAttendance $entry): int {
                if (! $entry->clock_in_at || ! $entry->clock_out_at) return 0;
                return max(0, (int) $entry->clock_in_at->diffInMinutes($entry->clock_out_at) - (int) $entry->break_minutes);
            });
            return ['employee' => $entries->first()->employee, 'days' => $entries->where('status', 'present')->count(), 'hours' => $minutes / 60];
        })->sortBy(fn ($row) => $row['employee']?->full_name)->values();
        $shifts = $manager
            ? StaffShift::query()->with(['employee', 'reliefEmployee', 'property'])
                ->whereIn('employee_id', $employeeIds)->whereDate('shift_date', $selectedDate)
                ->orderBy('starts_at')->get()
            : collect();
        $attendanceStats = $manager ? [
            ['label' => 'Shifts scheduled', 'value' => (string) $shifts->where('status', 'scheduled')->count(), 'hint' => $selectedDate],
            ['label' => 'Completed', 'value' => (string) $shifts->where('status', 'completed')->count(), 'hint' => 'Clock-in and clock-out recorded'],
            ['label' => 'Missed', 'value' => (string) $shifts->where('status', 'missed')->count(), 'hint' => 'Marked absent by HR'],
            ['label' => 'Relief assigned', 'value' => (string) $shifts->whereNotNull('relief_employee_id')->count(), 'hint' => 'Coverage handovers'],
        ] : [];

        return property_view('property.agent.hr.attendance.index', [
            'rows' => $rows,
            'employees' => $manager ? $this->hr->queryForActor($actor)->where('employment_status', 'active')->with('assignedProperties:id,name')->get(['id', 'first_name', 'last_name', 'employee_number']) : collect(),
            'ownEmployee' => $ownEmployee,
            'manager' => $manager,
            'selectedDate' => $selectedDate,
            'todayRecord' => $ownEmployee ? StaffAttendance::query()->where('employee_id', $ownEmployee->id)->whereDate('work_date', today())->first() : null,
            'weeklySummary' => $weeklySummary,
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
            'shifts' => $shifts,
            'attendanceStats' => $attendanceStats,
        ]);
    }

    public function clock(Request $request): RedirectResponse
    {
        $employee = Employee::query()->where('user_id', $request->user()->id)->firstOrFail();
        abort_if($employee->isOffboarded(), 403);
        $shift = StaffShift::query()->where('employee_id', $employee->id)
            ->whereDate('shift_date', today())->where('status', 'scheduled')->orderBy('starts_at')->first();
        $record = StaffAttendance::query()->firstOrCreate(
            ['employee_id' => $employee->id, 'work_date' => today()->toDateString()],
            [
                'shift_id' => $shift?->id,
                'property_id' => $shift?->property_id,
                'status' => 'present',
                'recorded_by_user_id' => $request->user()->id,
            ]
        );
        if ($shift && ! $record->shift_id) {
            $record->update(['shift_id' => $shift->id, 'property_id' => $shift->property_id]);
        }

        if ($record->status !== 'present') {
            return back()->with('error', 'This day is marked '.$record->status.'. Ask HR to change the attendance status before clocking in.');
        }

        if (! $record->clock_in_at) {
            $record->update(['clock_in_at' => now(), 'status' => 'present']);
            return back()->with('status', 'Clock-in recorded at '.now()->format('H:i').'.');
        }
        if (! $record->clock_out_at) {
            $record->update(['clock_out_at' => now()]);
            if ($record->shift) $record->shift->update(['status' => 'completed']);
            return back()->with('status', 'Clock-out recorded at '.now()->format('H:i').'.');
        }

        return back()->with('error', 'Today already has both a clock-in and clock-out. Ask HR to correct the record if needed.');
    }

    public function record(Request $request): RedirectResponse
    {
        abort_unless($this->canManage($request), 403);
        $employeeIds = $this->hr->employeeIdsForActor($request->user());
        $data = $request->validate([
            'employee_id' => ['required', 'integer', Rule::in($employeeIds)],
            'shift_id' => ['nullable', 'integer'],
            'property_id' => ['nullable', 'integer'],
            'work_date' => ['required', 'date'],
            'clock_in_at' => ['nullable', 'date_format:H:i'],
            'clock_out_at' => ['nullable', 'date_format:H:i', 'after_or_equal:clock_in_at'],
            'break_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'status' => ['required', Rule::in(['present', 'absent', 'sick', 'leave', 'holiday'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        if (! empty($data['property_id'])) {
            $employee = $this->hr->queryForActor($request->user())->with('assignedProperties:id')->findOrFail((int) $data['employee_id']);
            abort_unless($employee->assignedProperties->contains('id', (int) $data['property_id']), 422, 'Choose a property assigned to this employee.');
        }
        if (! empty($data['shift_id'])) {
            $shift = StaffShift::query()->where('employee_id', (int) $data['employee_id'])
                ->whereDate('shift_date', $data['work_date'])->where('status', 'scheduled')
                ->findOrFail((int) $data['shift_id']);
            if (! empty($data['property_id']) && (int) $data['property_id'] !== (int) $shift->property_id) {
                abort(422, 'Attendance property must match the selected scheduled shift.');
            }
            $data['property_id'] = $shift->property_id;
        }
        foreach (['clock_in_at', 'clock_out_at'] as $field) {
            $data[$field] = filled($data[$field] ?? null)
                ? Carbon::parse($data['work_date'].' '.$data[$field])->seconds(0)->toDateTimeString()
                : null;
        }
        $attendance = StaffAttendance::query()->updateOrCreate(
            ['employee_id' => $data['employee_id'], 'work_date' => $data['work_date']],
            [...$data, 'recorded_by_user_id' => $request->user()->id]
        );
        if ($attendance->shift) {
            $attendance->shift->update(['status' => $attendance->status === 'absent' ? 'missed' : (($attendance->clock_in_at && $attendance->clock_out_at) ? 'completed' : 'scheduled')]);
        }

        return back()->with('status', 'Attendance record saved.');
    }

    public function storeShift(Request $request): RedirectResponse
    {
        abort_unless($this->canManage($request), 403);
        $data = $request->validate([
            'employee_id' => ['required', 'integer', Rule::in($this->hr->employeeIdsForActor($request->user()))],
            'property_id' => ['required', 'integer'],
            'relief_employee_id' => ['nullable', 'integer', Rule::in($this->hr->employeeIdsForActor($request->user()))],
            'shift_date' => ['required', 'date'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'break_minutes' => ['nullable', 'integer', 'min:0', 'max:720'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $employee = $this->hr->queryForActor($request->user())->with('assignedProperties:id')->findOrFail((int) $data['employee_id']);
        abort_unless($employee->isActiveEmployment(), 422, 'Only active employees can be scheduled.');
        $employeeOnLeave = StaffLeave::query()->where('employee_id', $employee->id)->where('status', 'approved')
            ->whereDate('start_date', '<=', $data['shift_date'])->whereDate('end_date', '>=', $data['shift_date'])->exists();
        if ($employeeOnLeave) {
            return back()->withErrors(['shift_date' => 'This employee has approved leave on the selected date.'])->withInput();
        }
        $workspaceProperty = Property::query()
            ->whereIn('agent_user_id', \App\Models\Concerns\AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id])
            ->findOrFail((int) $data['property_id']);
        abort_unless($employee->assignedProperties->contains('id', (int) $workspaceProperty->id), 422, 'Assign the employee to this property before scheduling a shift.');

        $reliefId = (int) ($data['relief_employee_id'] ?? 0);
        if ($reliefId > 0) {
            if ($reliefId === (int) $employee->id) {
                return back()->withErrors(['relief_employee_id' => 'Choose a different relief employee.'])->withInput();
            }
            $relief = $this->hr->queryForActor($request->user())->with('assignedProperties:id')->findOrFail($reliefId);
            abort_unless($relief->isActiveEmployment() && $relief->assignedProperties->contains('id', (int) $data['property_id']), 422, 'Relief staff must be active and assigned to the same property.');
            $reliefOnLeave = StaffLeave::query()->where('employee_id', $reliefId)->where('status', 'approved')
                ->whereDate('start_date', '<=', $data['shift_date'])->whereDate('end_date', '>=', $data['shift_date'])->exists();
            if ($reliefOnLeave) {
                return back()->withErrors(['relief_employee_id' => 'This relief employee has approved leave on the selected date.'])->withInput();
            }
            $reliefAlreadyScheduled = StaffShift::query()->whereDate('shift_date', $data['shift_date'])->where('status', '<>', 'cancelled')
                ->where(function ($query) use ($reliefId) {
                    $query->where('employee_id', $reliefId)->orWhere('relief_employee_id', $reliefId);
                })->exists();
            if ($reliefAlreadyScheduled) {
                return back()->withErrors(['relief_employee_id' => 'This relief employee already has a shift or cover assignment on that date.'])->withInput();
            }
        }

        $existingShift = StaffShift::query()->where('employee_id', (int) $employee->id)
            ->whereDate('shift_date', $data['shift_date'])->where('status', '<>', 'cancelled')->exists()
            || StaffShift::query()->where('relief_employee_id', (int) $employee->id)
                ->whereDate('shift_date', $data['shift_date'])->where('status', '<>', 'cancelled')->exists();
        if ($existingShift) {
            return back()->withErrors(['shift_date' => 'This attendance workflow supports one scheduled shift per employee per day.'])->withInput();
        }

        StaffShift::query()->create([
            'employee_id' => $employee->id,
            'property_id' => (int) $data['property_id'],
            'relief_employee_id' => $reliefId ?: null,
            'shift_date' => $data['shift_date'],
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'break_minutes' => (int) ($data['break_minutes'] ?? 0),
            'status' => 'scheduled',
            'notes' => $data['notes'] ?? null,
            'created_by_user_id' => $request->user()->id,
        ]);

        return back()->with('status', 'Property shift scheduled.');
    }

    public function cancelShift(Request $request, StaffShift $shift): RedirectResponse
    {
        abort_unless($this->canManage($request), 403);
        abort_unless($this->hr->queryForActor($request->user())->whereKey($shift->employee_id)->exists(), 404);
        abort_unless($shift->status === 'scheduled', 422, 'Only scheduled shifts can be cancelled.');
        $shift->update(['status' => 'cancelled']);

        return back()->with('status', 'Shift cancelled.');
    }

    private function canManage(Request $request): bool
    {
        return PropertyHrAccess::canManageRequest($request);
    }
}
