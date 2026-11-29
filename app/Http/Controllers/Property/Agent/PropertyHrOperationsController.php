<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Models\Employee;
use App\Models\EmployeePayComponent;
use App\Models\StaffExpenseClaim;
use App\Models\StaffHrAuditEvent;
use App\Models\StaffOnboardingTask;
use App\Models\StaffFinalSettlement;
use App\Models\Property;
use App\Services\Property\PropertyHrEmployeeService;
use App\Support\Property\PropertyHrAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PropertyHrOperationsController extends Controller
{
    public function __construct(private readonly PropertyHrEmployeeService $hr) {}

    public function claims(Request $request): View
    {
        $manage = PropertyHrAccess::canManageRequest($request);
        $employee = Employee::query()->where('user_id', $request->user()->id)->first();
        abort_unless($manage || $employee, 403, 'Your HR profile is not linked to this sign-in.');
        $employeeIds = $manage ? $this->hr->employeeIdsForActor($request->user()) : [(int) $employee->id];
        $claims = StaffExpenseClaim::query()->with(['employee:id,first_name,last_name,employee_number','property:id,name','reviewer:id,name'])
            ->whereIn('employee_id', $employeeIds)->latest('expense_date')->latest()->paginate(30);
        $employees = $manage ? $this->hr->queryForActor($request->user())->whereIn('employment_status', ['active','on_leave'])->get(['id','first_name','last_name','employee_number']) : collect([$employee]);
        $properties = Property::query()->whereIn('agent_user_id', AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id])->orderBy('name')->get(['id','name']);
        return property_view('property.agent.hr.claims.index', compact('manage','employee','claims','employees','properties'));
    }

    public function storeClaim(Request $request): RedirectResponse
    {
        $manage = PropertyHrAccess::canManageRequest($request);
        $own = Employee::query()->where('user_id', $request->user()->id)->first();
        $data = $request->validate([
            'employee_id' => [$manage ? 'required' : 'nullable','integer','exists:employees,id'],
            'property_id' => ['nullable','integer','exists:properties,id'],
            'category' => ['required', Rule::in(['transport','supplies','phone_data','meals','accommodation','training','other'])],
            'title' => ['required','string','max:191'], 'description' => ['nullable','string','max:3000'],
            'expense_date' => ['required','date','before_or_equal:today'], 'amount' => ['required','numeric','gt:0','max:10000000'],
            'receipt' => ['nullable','file','mimes:pdf,jpg,jpeg,png','max:10240'],
        ]);
        $employeeId = $manage ? (int) $data['employee_id'] : (int) ($own?->id ?? 0);
        abort_unless($employeeId > 0 && $this->hr->queryForActor($request->user())->whereKey($employeeId)->exists(), 404);
        $propertyId = (int) ($data['property_id'] ?? 0);
        if ($propertyId > 0 && ! Employee::query()->whereKey($employeeId)->whereHas('assignedProperties', fn ($q) => $q->whereKey($propertyId))->exists()) {
            return back()->withErrors(['property_id' => 'Choose a property assigned to this employee.'])->withInput();
        }
        $path = $request->file('receipt')?->store('hr/claims/'.$employeeId, 'local');
        $claim = StaffExpenseClaim::query()->create([
            'employee_id' => $employeeId, 'agent_user_id' => AgentWorkspaceScope::ownerIdForNewRecord(),
            'property_id' => $propertyId ?: null, 'claim_number' => 'HC-'.now()->format('ym').'-'.Str::upper(Str::random(6)),
            'category' => $data['category'], 'title' => $data['title'], 'description' => $data['description'] ?? null,
            'expense_date' => $data['expense_date'], 'amount' => $data['amount'], 'currency' => 'KES',
            'receipt_path' => $path, 'receipt_name' => $request->file('receipt')?->getClientOriginalName(), 'status' => 'submitted',
        ]);
        $this->audit($request, $employeeId, 'expense_claim_submitted', $claim, ['amount' => $claim->amount, 'claim_number' => $claim->claim_number]);
        return redirect()->route('property.hr.claims')->with('status', 'Expense claim submitted for review.');
    }

    public function reviewClaim(Request $request, StaffExpenseClaim $claim): RedirectResponse
    {
        abort_unless(PropertyHrAccess::canManageRequest($request), 403);
        abort_unless(in_array((int) $claim->employee_id, $this->hr->employeeIdsForActor($request->user()), true), 404);
        abort_if((int) $claim->employee?->user_id === (int) $request->user()->id, 403, 'A claim cannot be approved by its claimant.');
        $data = $request->validate(['status' => ['required', Rule::in(['approved','rejected'])], 'review_note' => ['nullable','string','max:2000']]);
        abort_unless($claim->status === 'submitted', 422, 'Only submitted claims can be reviewed.');
        $claim->update(['status' => $data['status'], 'reviewed_by_user_id' => $request->user()->id, 'reviewed_at' => now(), 'review_note' => $data['review_note'] ?? null]);
        $this->audit($request, (int) $claim->employee_id, 'expense_claim_'.$data['status'], $claim, ['claim_number' => $claim->claim_number, 'review_note' => $claim->review_note]);
        return back()->with('status', 'Claim '.$data['status'].'.');
    }

    public function payClaim(Request $request, StaffExpenseClaim $claim): RedirectResponse
    {
        abort_unless(PropertyHrAccess::canManageRequest($request), 403);
        abort_unless(in_array((int) $claim->employee_id, $this->hr->employeeIdsForActor($request->user()), true), 404);
        $data = $request->validate(['paid_at' => ['required','date'], 'payment_reference' => ['nullable','string','max:120']]);
        abort_unless($claim->status === 'approved', 422, 'Only approved claims can be marked as reimbursed.');
        $claim->update(['status' => 'paid', 'paid_at' => $data['paid_at'], 'payment_reference' => $data['payment_reference'] ?? null, 'paid_by_user_id' => $request->user()->id]);
        $this->audit($request, (int) $claim->employee_id, 'expense_claim_paid', $claim, ['claim_number' => $claim->claim_number, 'payment_reference' => $claim->payment_reference]);
        return back()->with('status', 'Claim marked as reimbursed.');
    }

    public function receipt(Request $request, StaffExpenseClaim $claim): StreamedResponse
    {
        abort_unless(in_array((int) $claim->employee_id, $this->hr->employeeIdsForActor($request->user()), true), 404);
        abort_unless($claim->receipt_path && Storage::disk('local')->exists($claim->receipt_path), 404);
        return Storage::disk('local')->download($claim->receipt_path, $claim->receipt_name ?: 'receipt');
    }

    public function storeOnboardingTask(Request $request, Employee $employee): RedirectResponse
    {
        $this->assertManageEmployee($request, $employee);
        $data = $request->validate(['title' => ['required','string','max:191'], 'instructions' => ['nullable','string','max:2000'], 'due_date' => ['nullable','date']]);
        $task = $employee->onboardingTasks()->create([...$data, 'status' => 'pending', 'created_by_user_id' => $request->user()->id]);
        $this->audit($request, (int) $employee->id, 'onboarding_task_created', $task, ['title' => $task->title]);
        return back()->with('status', 'Onboarding task added.');
    }

    public function updateOnboardingTask(Request $request, Employee $employee, StaffOnboardingTask $task): RedirectResponse
    {
        $this->assertManageEmployee($request, $employee);
        abort_unless((int) $task->employee_id === (int) $employee->id, 404);
        $data = $request->validate(['status' => ['required', Rule::in(['pending','in_progress','complete','not_applicable'])]]);
        $done = $data['status'] === 'complete';
        $task->update(['status' => $data['status'], 'completed_by_user_id' => $done ? $request->user()->id : null, 'completed_at' => $done ? now() : null]);
        $this->audit($request, (int) $employee->id, 'onboarding_task_'.$data['status'], $task, ['title' => $task->title]);
        return back()->with('status', 'Onboarding task updated.');
    }

    public function storePayComponent(Request $request, Employee $employee): RedirectResponse
    {
        $this->assertManageEmployee($request, $employee);
        $data = $request->validate([
            'property_id' => ['nullable','integer','exists:properties,id'], 'label' => ['required','string','max:120'],
            'component_type' => ['required', Rule::in(['allowance','benefit'])], 'frequency' => ['required',Rule::in(['monthly','weekly','one_off'])],
            'amount' => ['required','numeric','gt:0','max:10000000'], 'taxable' => ['nullable','boolean'],
            'effective_from' => ['required','date'], 'effective_to' => ['nullable','date','after_or_equal:effective_from'], 'notes' => ['nullable','string','max:1000'],
        ]);
        if (! empty($data['property_id']) && ! $employee->assignedProperties()->whereKey($data['property_id'])->exists()) {
            return back()->withErrors(['property_id' => 'Choose an assigned property for this component.'])->withInput();
        }
        $component = $employee->payComponents()->create([...$data, 'taxable' => (bool) ($data['taxable'] ?? false), 'is_active' => true, 'created_by_user_id' => $request->user()->id]);
        $this->audit($request, (int) $employee->id, 'pay_component_created', $component, ['label' => $component->label, 'amount' => $component->amount]);
        return back()->with('status', 'Recurring pay component saved. It will appear in payroll while effective.');
    }

    public function endPayComponent(Request $request, Employee $employee, EmployeePayComponent $component): RedirectResponse
    {
        $this->assertManageEmployee($request, $employee);
        abort_unless((int) $component->employee_id === (int) $employee->id, 404);
        $component->update(['is_active' => false, 'effective_to' => today()->toDateString()]);
        $this->audit($request, (int) $employee->id, 'pay_component_ended', $component, ['label' => $component->label]);
        return back()->with('status', 'Pay component ended.');
    }

    public function saveFinalSettlement(Request $request, Employee $employee): RedirectResponse
    {
        $this->assertManageEmployee($request, $employee);
        abort_unless($employee->isOffboarded(), 422, 'Record the employee exit before preparing final pay.');
        abort_if($employee->finalSettlements()->whereIn('status', ['approved','paid'])->exists(), 422, 'An approved or paid final settlement already exists.');
        $data = $request->validate([
            'salary_due' => ['nullable','numeric','min:0','max:10000000'], 'leave_encashment' => ['nullable','numeric','min:0','max:10000000'],
            'notice_pay' => ['nullable','numeric','min:0','max:10000000'], 'other_pay' => ['nullable','numeric','min:0','max:10000000'],
            'recoveries' => ['nullable','numeric','min:0','max:10000000'], 'notes' => ['nullable','string','max:2000'],
        ]);
        $settlement = $employee->finalSettlements()->create([...$data, 'agent_user_id' => AgentWorkspaceScope::ownerIdForNewRecord(), 'exit_date' => $employee->exit_date ?? today(), 'status' => 'draft', 'created_by_user_id' => $request->user()->id]);
        $this->audit($request, (int) $employee->id, 'final_settlement_prepared', $settlement, ['gross_components' => (float) $settlement->salary_due + (float) $settlement->leave_encashment + (float) $settlement->notice_pay + (float) $settlement->other_pay]);
        return back()->with('status', 'Final settlement draft saved. Review the amounts before approval.');
    }

    public function approveFinalSettlement(Request $request, Employee $employee, StaffFinalSettlement $settlement): RedirectResponse
    {
        $this->assertManageEmployee($request, $employee);
        abort_unless((int) $settlement->employee_id === (int) $employee->id, 404);
        abort_if((int) $settlement->created_by_user_id === (int) $request->user()->id, 403, 'A different authorised user must approve final pay.');
        abort_unless($settlement->status === 'draft', 422, 'Only draft settlements can be approved.');
        abort_if(((float) $settlement->salary_due + (float) $settlement->leave_encashment + (float) $settlement->notice_pay + (float) $settlement->other_pay) <= 0, 422, 'Final settlement must include a positive pay component.');
        $settlement->update(['status' => 'approved', 'approved_by_user_id' => $request->user()->id, 'approved_at' => now()]);
        $this->audit($request, (int) $employee->id, 'final_settlement_approved', $settlement, ['exit_date' => $settlement->exit_date?->toDateString()]);
        return back()->with('status', 'Final settlement approved and will be included in payroll for the exit month.');
    }

    private function assertManageEmployee(Request $request, Employee $employee): void
    {
        abort_unless(PropertyHrAccess::canManageRequest($request), 403);
        abort_unless($this->hr->queryForActor($request->user())->whereKey($employee->id)->exists(), 404);
    }

    private function audit(Request $request, int $employeeId, string $type, $subject, array $details = []): void
    {
        StaffHrAuditEvent::query()->create([
            'employee_id' => $employeeId, 'actor_user_id' => $request->user()->id,
            'agent_user_id' => AgentWorkspaceScope::ownerIdForNewRecord(), 'event_type' => $type,
            'subject_type' => class_basename($subject), 'subject_id' => $subject->getKey(), 'details' => $details,
        ]);
    }
}
