<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\AccountingPayrollLine;
use App\Models\Employee;
use App\Models\StaffAttendance;
use App\Models\StaffLeave;
use App\Models\StaffLeaveEntitlement;
use App\Models\StaffTrainingRecord;
use App\Services\Property\PropertyHrEmployeeService;
use App\Services\Property\PropertyHrCalendarService;
use App\Support\Property\PropertyHrAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PropertyHrReportsController extends Controller
{
    public function __construct(private readonly PropertyHrEmployeeService $hr, private readonly PropertyHrCalendarService $calendar) {}

    public function index(Request $request): View|StreamedResponse
    {
        abort_unless(PropertyHrAccess::canManageRequest($request), 403);

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $from = Carbon::parse($filters['from'] ?? now()->startOfMonth()->toDateString())->startOfDay();
        $to = Carbon::parse($filters['to'] ?? now()->endOfMonth()->toDateString())->endOfDay();
        $employees = $this->hr->queryForActor($request->user())->get();
        $employeeIds = $employees->pluck('id')->all();

        $attendance = StaffAttendance::query()->whereIn('employee_id', $employeeIds)
            ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()]);
        $attendanceByStatus = (clone $attendance)->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')->pluck('total', 'status')->map(fn ($n) => (int) $n)->all();

        $leaveRecords = StaffLeave::query()->whereIn('employee_id', $employeeIds)->where('status', 'approved')
            ->whereDate('start_date', '<=', $to->toDateString())->whereDate('end_date', '>=', $from->toDateString())
            ->get();
        $actor = $request->user();
        $leaveByType = $leaveRecords->groupBy('leave_type')->map(function ($rows, $type) use ($from, $to, $actor) {
            $days = $rows->sum(function (StaffLeave $leave) use ($from, $to, $actor) {
                $start = $leave->start_date->greaterThan($from) ? $leave->start_date : $from;
                $end = $leave->end_date->lessThan($to) ? $leave->end_date : $to;
                return $this->calendar->workingDays($actor, Carbon::parse($start), Carbon::parse($end));
            });
            return (object) ['leave_type' => $type, 'days' => $days];
        })->sortBy('leave_type')->values();

        $payrollByProperty = AccountingPayrollLine::query()->whereIn('employee_id', $employeeIds)
            ->whereHas('period', fn ($q) => $q->whereDate('period_start', '<=', $to->toDateString())->whereDate('period_end', '>=', $from->toDateString()))
            ->leftJoin('properties', 'properties.id', '=', 'accounting_payroll_lines.property_id')
            ->selectRaw("COALESCE(properties.name, 'Unallocated') as property_name, SUM(accounting_payroll_lines.gross_pay) as gross, SUM(accounting_payroll_lines.deductions) as deductions, SUM(accounting_payroll_lines.net_pay) as net")
            ->groupBy('properties.name')->orderBy('property_name')->get();

        $probationDue = $employees->filter(fn (Employee $employee) => $employee->probation_ends_on && $employee->probation_ends_on->greaterThanOrEqualTo(today()) && $employee->probation_ends_on->lessThanOrEqualTo(today()->addDays(30)))->values();
        $certificatesDue = StaffTrainingRecord::query()->whereIn('employee_id', $employeeIds)->with('employee:id,first_name,last_name,employee_number')
            ->whereNotNull('expires_on')->whereDate('expires_on', '>=', today())->whereDate('expires_on', '<=', today()->addDays(60))->orderBy('expires_on')->get();
        $leaveLiability = StaffLeaveEntitlement::query()->whereIn('employee_id', $employeeIds)->where('year', (int) $from->year)->with('employee:id,first_name,last_name,employee_number')->get()
            ->map(function ($entitlement) use ($to, $actor) {
                $yearStart = Carbon::create((int) $entitlement->year, 1, 1)->startOfDay();
                $yearEnd = Carbon::create((int) $entitlement->year, 12, 31)->endOfDay()->min($to);
                $used = StaffLeave::query()->where('employee_id', $entitlement->employee_id)->where('leave_type', $entitlement->leave_type)->where('status', 'approved')
                    ->whereDate('start_date', '<=', $yearEnd->toDateString())->whereDate('end_date', '>=', $yearStart->toDateString())->get()
                    ->sum(function (StaffLeave $leave) use ($yearStart, $yearEnd, $actor) {
                        $start = $leave->start_date->greaterThan($yearStart) ? $leave->start_date : $yearStart;
                        $end = $leave->end_date->lessThan($yearEnd) ? $leave->end_date : $yearEnd;
                        return app(PropertyHrCalendarService::class)->workingDays($actor, Carbon::parse($start), Carbon::parse($end));
                    });
                $accrued = $this->calendar->accruedDays($entitlement, $to);
                return ['employee' => $entitlement->employee, 'type' => $entitlement->leave_type, 'available' => max(0, $accrued + (float) $entitlement->carried_days - (float) $used)];
            });

        if ($request->query('format') === 'csv') {
            return response()->streamDownload(function () use ($employees, $attendanceByStatus, $leaveByType, $payrollByProperty, $probationDue, $certificatesDue, $leaveLiability, $from, $to): void {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['HR report', 'From', $from->toDateString(), 'To', $to->toDateString()]);
                fputcsv($out, []);
                fputcsv($out, ['Headcount by department', 'Department', 'Active', 'On leave', 'Onboarding', 'Offboarded']);
                foreach ($employees->groupBy(fn ($e) => $e->department ?: 'Unassigned') as $department => $people) {
                    fputcsv($out, [$department, $people->count(), $people->where('employment_status', 'active')->count(), $people->where('employment_status', 'on_leave')->count(), $people->where('employment_status', 'onboarding')->count(), $people->where('employment_status', 'terminated')->count()]);
                }
                fputcsv($out, []); fputcsv($out, ['Attendance', 'Status', 'Records']);
                foreach ($attendanceByStatus as $status => $count) fputcsv($out, [$status, $count]);
                fputcsv($out, []); fputcsv($out, ['Approved leave', 'Leave type', 'Days']);
                foreach ($leaveByType as $leave) fputcsv($out, [$leave->leave_type, $leave->days]);
                fputcsv($out, []); fputcsv($out, ['Payroll cost by property', 'Property', 'Gross', 'Deductions', 'Net']);
                foreach ($payrollByProperty as $row) fputcsv($out, [$row->property_name, $row->gross, $row->deductions, $row->net]);
                fputcsv($out, []); fputcsv($out, ['Leave balance', 'Employee', 'Employee number', 'Leave type', 'Available days']);
                foreach ($leaveLiability as $row) fputcsv($out, [$row['employee']?->full_name, $row['employee']?->employee_number, $row['type'], number_format($row['available'], 2, '.', '')]);
                fputcsv($out, []); fputcsv($out, ['Probation reviews due within 30 days', 'Employee', 'Employee number', 'Probation end']);
                foreach ($probationDue as $employee) fputcsv($out, [$employee->full_name, $employee->employee_number, $employee->probation_ends_on?->toDateString()]);
                fputcsv($out, []); fputcsv($out, ['Certificates expiring within 60 days', 'Employee', 'Employee number', 'Certificate', 'Expiry']);
                foreach ($certificatesDue as $record) fputcsv($out, [$record->employee?->full_name, $record->employee?->employee_number, $record->title, $record->expires_on?->toDateString()]);
                fclose($out);
            }, 'hr-report-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $departmentRows = $employees->groupBy(fn ($e) => $e->department ?: 'Unassigned')->map(fn ($people, $name) => [
            'name' => $name,
            'active' => $people->where('employment_status', 'active')->count(),
            'on_leave' => $people->where('employment_status', 'on_leave')->count(),
            'onboarding' => $people->where('employment_status', 'onboarding')->count(),
            'offboarded' => $people->where('employment_status', 'terminated')->count(),
            'total' => $people->count(),
        ])->values();
        $pendingLeave = StaffLeave::query()->whereIn('employee_id', $employeeIds)->where('status', 'pending')->count();

        return property_view('property.agent.hr.reports.index', [
            'from' => $from, 'to' => $to, 'departmentRows' => $departmentRows,
            'attendanceByStatus' => $attendanceByStatus, 'leaveByType' => $leaveByType,
            'payrollByProperty' => $payrollByProperty, 'probationDue' => $probationDue,
            'certificatesDue' => $certificatesDue, 'leaveLiability' => $leaveLiability,
            'pendingLeave' => $pendingLeave, 'activeCount' => $employees->where('employment_status', 'active')->count(),
            'totalCount' => $employees->count(), 'onboardingCount' => $employees->where('employment_status', 'onboarding')->count(),
            'offboardedCount' => $employees->where('employment_status', 'terminated')->count(),
            'grossTotal' => (float) $payrollByProperty->sum('gross'), 'netTotal' => (float) $payrollByProperty->sum('net'),
            'leaveTotal' => (float) $leaveByType->sum('days'),
        ]);
    }
}
