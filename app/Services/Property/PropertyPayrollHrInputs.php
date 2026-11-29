<?php

namespace App\Services\Property;

use App\Models\Employee;
use App\Models\StaffAttendance;
use App\Models\StaffLeave;
use App\Models\StaffShift;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Monthly HR facts used to prepare and audit a payroll run. */
final class PropertyPayrollHrInputs
{
    public function __construct(private readonly PropertyHrCalendarService $calendar) {}

    /** @return array<int, array<string, int|float|string|bool>> */
    public function summarize(Collection $employees, int $year, int $month, User $actor): array
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $employeeIds = $employees->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($employeeIds === []) return [];

        $attendance = StaffAttendance::query()->with('shift')->whereIn('employee_id', $employeeIds)
            ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])->get()
            ->groupBy('employee_id');
        $leaves = StaffLeave::query()->whereIn('employee_id', $employeeIds)->where('status', 'approved')
            ->whereDate('start_date', '<=', $end->toDateString())->whereDate('end_date', '>=', $start->toDateString())
            ->get()->groupBy('employee_id');
        $shifts = StaffShift::query()->whereIn('employee_id', $employeeIds)->whereIn('status', ['scheduled', 'completed', 'missed'])
            ->whereBetween('shift_date', [$start->toDateString(), $end->toDateString()])->get()->groupBy('employee_id');

        $workDaysInMonth = $this->calendar->workingDays($actor, $start, $end);
        $result = [];
        foreach ($employees as $employee) {
            $employeeAttendance = $attendance->get($employee->id, collect());
            $employeeLeaves = $leaves->get($employee->id, collect());
            $employeeShifts = $shifts->get($employee->id, collect());
            $unpaidDays = 0;
            $approvedLeaveDays = 0;
            foreach ($employeeLeaves as $leave) {
                $leaveStart = Carbon::parse($leave->start_date)->max($start);
                $leaveEnd = Carbon::parse($leave->end_date)->min($end);
                $days = $this->calendar->workingDays($actor, $leaveStart, $leaveEnd);
                $approvedLeaveDays += $days;
                if (strtolower(trim((string) $leave->leave_type)) === 'unpaid leave') $unpaidDays += $days;
            }
            $canProrateMonthly = strtolower((string) $employee->pay_basis) === 'salary'
                && strtolower((string) $employee->pay_frequency) === 'monthly';
            $minutes = 0;
            $overtimeMinutes = 0;
            foreach ($employeeAttendance as $row) {
                if (! $row->clock_in_at || ! $row->clock_out_at || $row->status !== 'present') continue;
                $actualMinutes = max(0, (int) $row->clock_in_at->diffInMinutes($row->clock_out_at) - (int) $row->break_minutes);
                $minutes += $actualMinutes;
                if (! $row->shift) continue;
                $shiftStart = Carbon::parse($row->work_date->toDateString().' '.$row->shift->starts_at);
                $shiftEnd = Carbon::parse($row->work_date->toDateString().' '.$row->shift->ends_at);
                if ($shiftEnd->lte($shiftStart)) $shiftEnd->addDay();
                $scheduledMinutes = max(0, $shiftStart->diffInMinutes($shiftEnd) - (int) $row->shift->break_minutes);
                $overtimeMinutes += max(0, $actualMinutes - $scheduledMinutes);
            }
            $leaveDateSet = [];
            foreach ($employeeLeaves as $leave) {
                $leaveStart = Carbon::parse($leave->start_date)->max($start);
                $leaveEnd = Carbon::parse($leave->end_date)->min($end);
                for ($date = $leaveStart->copy(); $date->lte($leaveEnd); $date->addDay()) $leaveDateSet[$date->toDateString()] = true;
            }
            $absenceDays = $employeeAttendance->filter(fn (StaffAttendance $row) => $row->status === 'absent' && ! isset($leaveDateSet[$row->work_date->toDateString()]))->count();
            $scheduledShiftCount = $employeeShifts->whereIn('status', ['scheduled', 'completed', 'missed'])->count();
            $result[(int) $employee->id] = [
                'present_days' => $employeeAttendance->where('status', 'present')->count(),
                'absent_days' => $employeeAttendance->where('status', 'absent')->count(),
                'payable_absent_days' => $absenceDays,
                'sick_days' => $employeeAttendance->where('status', 'sick')->count(),
                'approved_leave_days' => $approvedLeaveDays,
                'unpaid_leave_days' => $unpaidDays,
                'hours_recorded' => round($minutes / 60, 2),
                'overtime_hours' => round($overtimeMinutes / 60, 2),
                'planned_shifts' => $scheduledShiftCount,
                'scheduled_shifts' => $employeeShifts->where('status', 'scheduled')->count(),
                'completed_shifts' => $employeeShifts->where('status', 'completed')->count(),
                'missed_shifts' => $employeeShifts->where('status', 'missed')->count(),
                'working_days_in_month' => $workDaysInMonth,
                'can_prorate_monthly' => $canProrateMonthly,
                'deduction_basis' => 'Review the proposed shift, hours, leave, and absence adjustments before applying them.',
            ];
        }

        return $result;
    }

}
