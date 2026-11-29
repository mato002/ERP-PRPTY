<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\StaffLeaveEntitlement;
use App\Models\StaffPerformanceReview;
use App\Models\StaffTrainingRecord;
use App\Services\Property\PropertyHrEmployeeService;
use App\Support\Property\PropertyHrAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PropertyHrEmployeeRecordsController extends Controller
{
    public function __construct(private readonly PropertyHrEmployeeService $hr) {}

    public function storeDocument(Request $request, Employee $employee): RedirectResponse
    {
        $this->assertEmployee($request, $employee);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:191'],
            'category' => ['required', Rule::in(['contract', 'identity', 'certificate', 'disciplinary', 'other'])],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
        ]);
        $file = $data['file'];
        $path = $file->store('hr/employee-documents/'.$employee->id, 'local');
        EmployeeDocument::query()->create([
            'employee_id' => $employee->id,
            'title' => $data['title'],
            'category' => $data['category'],
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'uploaded_by_user_id' => $request->user()->id,
        ]);
        return back()->with('status', 'Employee document uploaded.');
    }

    public function downloadDocument(Request $request, Employee $employee, EmployeeDocument $document): StreamedResponse
    {
        $this->assertCanViewEmployee($request, $employee);
        abort_unless($this->canManage($request) || $document->category !== 'disciplinary', 404);
        abort_unless((int) $document->employee_id === (int) $employee->id && Storage::disk('local')->exists($document->file_path), 404);
        return Storage::disk('local')->download($document->file_path, $document->original_name);
    }

    public function downloadTrainingCertificate(Request $request, Employee $employee, StaffTrainingRecord $training): StreamedResponse
    {
        $this->assertCanViewEmployee($request, $employee);
        abort_unless((int) $training->employee_id === (int) $employee->id && $training->certificate_path, 404);
        abort_unless(Storage::disk('local')->exists($training->certificate_path), 404);
        return Storage::disk('local')->download($training->certificate_path);
    }

    public function storeTraining(Request $request, Employee $employee): RedirectResponse
    {
        $this->assertEmployee($request, $employee);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:191'],
            'provider' => ['nullable', 'string', 'max:191'],
            'completed_on' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:completed_on'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'certificate' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);
        $path = isset($data['certificate']) ? $data['certificate']->store('hr/training/'.$employee->id, 'local') : null;
        StaffTrainingRecord::query()->create([
            'employee_id' => $employee->id,
            'title' => $data['title'],
            'provider' => $data['provider'] ?? null,
            'completed_on' => $data['completed_on'] ?? null,
            'expires_on' => $data['expires_on'] ?? null,
            'notes' => $data['notes'] ?? null,
            'certificate_path' => $path,
            'recorded_by_user_id' => $request->user()->id,
        ]);
        return back()->with('status', 'Training record saved.');
    }

    public function storeReview(Request $request, Employee $employee): RedirectResponse
    {
        $this->assertEmployee($request, $employee);
        $data = $request->validate([
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'strengths' => ['nullable', 'string', 'max:5000'],
            'improvements' => ['nullable', 'string', 'max:5000'],
            'goals' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in(['draft', 'published'])],
        ]);
        StaffPerformanceReview::query()->create([
            ...$data,
            'employee_id' => $employee->id,
            'reviewer_user_id' => $request->user()->id,
            'published_at' => $data['status'] === 'published' ? now() : null,
        ]);
        return back()->with('status', 'Performance review saved.');
    }

    public function saveLeaveEntitlement(Request $request, Employee $employee): RedirectResponse
    {
        $this->assertEmployee($request, $employee);
        $data = $request->validate([
            'leave_type' => ['required', Rule::in(PropertyHrEmployeeService::LEAVE_TYPES)],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'entitled_days' => ['required', 'numeric', 'min:0', 'max:365'],
            'carried_days' => ['nullable', 'numeric', 'min:0', 'max:365'],
            'accrual_method' => ['required', Rule::in(['upfront', 'monthly'])],
            'accrual_start_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        StaffLeaveEntitlement::query()->updateOrCreate(
            ['employee_id' => $employee->id, 'leave_type' => $data['leave_type'], 'year' => $data['year']],
            ['entitled_days' => $data['entitled_days'], 'carried_days' => $data['carried_days'] ?? 0, 'accrual_method' => $data['accrual_method'], 'accrual_start_date' => $data['accrual_start_date'] ?? null, 'notes' => $data['notes'] ?? null, 'updated_by_user_id' => $request->user()->id]
        );
        return back()->with('status', 'Leave entitlement saved.');
    }

    private function assertEmployee(Request $request, Employee $employee): void
    {
        abort_unless($this->canManage($request), 403);
        abort_unless($this->hr->queryForActor($request->user())->whereKey($employee->id)->exists(), 404);
    }

    private function assertCanViewEmployee(Request $request, Employee $employee): void
    {
        if ($this->canManage($request)) {
            abort_unless($this->hr->queryForActor($request->user())->whereKey($employee->id)->exists(), 404);
            return;
        }
        abort_unless((int) $employee->user_id === (int) $request->user()->id, 404);
    }

    private function canManage(Request $request): bool
    {
        return PropertyHrAccess::canManageRequest($request);
    }
}
