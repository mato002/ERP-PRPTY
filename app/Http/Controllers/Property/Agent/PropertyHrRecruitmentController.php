<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\StaffRecruitmentApplicant;
use App\Models\StaffRecruitmentPosition;
use App\Models\Employee;
use App\Models\User;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Services\Property\PropertyHrEmployeeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PropertyHrRecruitmentController extends Controller
{
    public function __construct(private readonly PropertyHrEmployeeService $hr) {}

    public function index(Request $request): View
    {
        $companyId = $this->companyId($request->user());
        return property_view('property.agent.hr.recruitment.index', [
            'positions' => StaffRecruitmentPosition::query()->with('applicants')->where('agent_user_id', $companyId)->latest()->get(),
            'canManage' => $this->canManage($request),
        ]);
    }

    public function storePosition(Request $request): RedirectResponse
    {
        abort_unless($this->canManage($request), 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:191'],
            'department' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:10000'],
            'employment_type' => ['required', Rule::in(['full_time', 'part_time', 'contract', 'intern'])],
            'closes_on' => ['nullable', 'date'],
        ]);
        StaffRecruitmentPosition::query()->create([...$data, 'agent_user_id' => $this->companyId($request->user()), 'created_by_user_id' => $request->user()->id]);
        return back()->with('status', 'Recruitment position opened.');
    }

    public function storeApplicant(Request $request, StaffRecruitmentPosition $position): RedirectResponse
    {
        $this->assertPosition($request, $position);
        abort_unless($position->status === 'open' && (! $position->closes_on || $position->closes_on->isToday() || $position->closes_on->isFuture()), 422, 'This position is closed to new candidates.');
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:191'],
            'email' => ['nullable', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'resume' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:10240'],
        ]);
        $data['resume_path'] = isset($data['resume']) ? $data['resume']->store('hr/recruitment/'.$position->id, 'local') : null;
        unset($data['resume']);
        $position->applicants()->create([...$data, 'created_by_user_id' => $request->user()->id]);
        return back()->with('status', 'Candidate added.');
    }

    public function updateApplicant(Request $request, StaffRecruitmentPosition $position, StaffRecruitmentApplicant $applicant): RedirectResponse
    {
        $this->assertPosition($request, $position);
        abort_unless((int) $applicant->position_id === (int) $position->id, 404);
        $data = $request->validate(['stage' => ['required', Rule::in(['applied', 'screening', 'interview', 'offer', 'hired', 'rejected'])], 'notes' => ['nullable', 'string', 'max:3000']]);
        $applicant->update($data);
        return back()->with('status', 'Candidate updated.');
    }

    public function hire(Request $request, StaffRecruitmentPosition $position, StaffRecruitmentApplicant $applicant): RedirectResponse
    {
        abort_unless($this->canManage($request), 403);
        $this->assertPosition($request, $position);
        abort_unless((int) $applicant->position_id === (int) $position->id, 404);
        abort_unless(in_array($applicant->stage, ['offer', 'hired'], true), 422, 'Move the candidate to Offer before creating an employee record.');
        if ($applicant->employee_id) {
            return redirect()->route('property.hr.employees.show', $applicant->employee_id)->with('status', 'Candidate is already linked to an employee record.');
        }
        $existingEmployee = $applicant->email
            ? Employee::query()->where('agent_user_id', $this->companyId($request->user()))->where('email', $applicant->email)->first()
            : null;
        if ($existingEmployee) {
            $applicant->update(['employee_id' => $existingEmployee->id, 'stage' => 'hired']);
            return redirect()->route('property.hr.employees.show', $existingEmployee)->with('status', 'Candidate linked to the existing employee record.');
        }
        $data = $request->validate(['hire_date' => ['required', 'date']]);
        $parts = preg_split('/\s+/', trim($applicant->full_name), 2) ?: [];
        $firstName = trim((string) ($parts[0] ?? ''));
        $lastName = trim((string) ($parts[1] ?? ''));
        if ($firstName === '' || $lastName === '') {
            throw ValidationException::withMessages(['full_name' => 'Enter at least a first and last name for the candidate before hiring.']);
        }

        $employee = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $position, $applicant, $data, $firstName, $lastName) {
            if ($applicant->email && Employee::query()->where('agent_user_id', $this->companyId($request->user()))->where('email', $applicant->email)->exists()) {
                abort(422, 'An employee with this email was created during this request. Reload the candidate and link the existing employee record.');
            }
            $employee = Employee::query()->create([
                'agent_user_id' => $this->companyId($request->user()),
                'employee_number' => $this->hr->generateNextEmployeeNumber(),
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $applicant->email,
                'phone' => $applicant->phone,
                'department' => $position->department,
                'job_title' => $position->title,
                'work_type' => $position->employment_type,
                'employment_status' => 'onboarding',
                'hire_date' => $data['hire_date'],
            ]);
            $applicant->update(['employee_id' => $employee->id, 'stage' => 'hired']);
            return $employee;
        });

        return redirect()->route('property.hr.employees.show', $employee)->with('status', 'Candidate hired and employee onboarding record created.');
    }

    public function resume(Request $request, StaffRecruitmentPosition $position, StaffRecruitmentApplicant $applicant)
    {
        $this->assertPosition($request, $position);
        abort_unless((int) $applicant->position_id === (int) $position->id && $applicant->resume_path, 404);
        abort_unless(Storage::disk('local')->exists($applicant->resume_path), 404);
        return Storage::disk('local')->download($applicant->resume_path);
    }

    public function closePosition(Request $request, StaffRecruitmentPosition $position): RedirectResponse
    {
        abort_unless($this->canManage($request), 403);
        $this->assertPosition($request, $position);
        $position->update(['status' => $position->status === 'open' ? 'closed' : 'open']);
        return back()->with('status', 'Position is now '.$position->status.'.');
    }

    private function assertPosition(Request $request, StaffRecruitmentPosition $position): void
    {
        abort_unless((int) $position->agent_user_id === $this->companyId($request->user()), 404);
    }

    private function companyId(User $user): int
    {
        return (int) (AgentWorkspaceScope::currentAgentUserId() ?: $user->id);
    }

    private function canManage(Request $request): bool
    {
        $user = $request->user();
        return (bool) ($user->is_super_admin ?? false) || $user->hasPmPermission('team.users.manage') || $user->hasPmPermission('properties.manage');
    }
}
