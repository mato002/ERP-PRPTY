<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\StaffAttendance;
use App\Services\Property\PropertyHrEmployeeService;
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
        $rows = StaffAttendance::query()->with('employee')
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

        return property_view('property.agent.hr.attendance.index', [
            'rows' => $rows,
            'employees' => $manager ? $this->hr->queryForActor($actor)->where('employment_status', 'active')->get(['id', 'first_name', 'last_name', 'employee_number']) : collect(),
            'ownEmployee' => $ownEmployee,
            'manager' => $manager,
            'selectedDate' => $selectedDate,
            'todayRecord' => $ownEmployee ? StaffAttendance::query()->where('employee_id', $ownEmployee->id)->whereDate('work_date', today())->first() : null,
            'weeklySummary' => $weeklySummary,
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
        ]);
    }

    public function clock(Request $request): RedirectResponse
    {
        $employee = Employee::query()->where('user_id', $request->user()->id)->firstOrFail();
        abort_if($employee->isOffboarded(), 403);
        $record = StaffAttendance::query()->firstOrCreate(
            ['employee_id' => $employee->id, 'work_date' => today()->toDateString()],
            ['status' => 'present', 'recorded_by_user_id' => $request->user()->id]
        );

        if ($record->status !== 'present') {
            return back()->with('error', 'This day is marked '.$record->status.'. Ask HR to change the attendance status before clocking in.');
        }

        if (! $record->clock_in_at) {
            $record->update(['clock_in_at' => now(), 'status' => 'present']);
            return back()->with('status', 'Clock-in recorded at '.now()->format('H:i').'.');
        }
        if (! $record->clock_out_at) {
            $record->update(['clock_out_at' => now()]);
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
            'work_date' => ['required', 'date'],
            'clock_in_at' => ['nullable', 'date'],
            'clock_out_at' => ['nullable', 'date', 'after_or_equal:clock_in_at'],
            'break_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'status' => ['required', Rule::in(['present', 'absent', 'sick', 'leave', 'holiday'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        StaffAttendance::query()->updateOrCreate(
            ['employee_id' => $data['employee_id'], 'work_date' => $data['work_date']],
            [...$data, 'recorded_by_user_id' => $request->user()->id]
        );

        return back()->with('status', 'Attendance record saved.');
    }

    private function canManage(Request $request): bool
    {
        $user = $request->user();
        return (bool) ($user->is_super_admin ?? false) || $user->hasPmPermission('team.users.manage') || $user->hasPmPermission('properties.manage');
    }
}
