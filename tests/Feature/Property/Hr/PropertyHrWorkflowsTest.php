<?php

namespace Tests\Feature\Property\Hr;

use App\Http\Middleware\EnsureActivePropertySystem;
use App\Http\Middleware\EnsureModuleAccess;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\Property;
use App\Models\StaffAttendance;
use App\Models\StaffLeave;
use App\Models\StaffLeaveEntitlement;
use App\Models\StaffRecruitmentApplicant;
use App\Models\StaffRecruitmentPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PropertyHrWorkflowsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureModuleAccess::class, EnsureActivePropertySystem::class]);
    }

    public function test_attendance_clock_and_leave_approval_use_the_employee_and_entitlement_records(): void
    {
        $manager = User::factory()->create(['is_super_admin' => true, 'property_portal_role' => 'agent']);
        $employee = $this->employee($manager, $manager);
        $this->actingAs($manager);

        $this->get(route('property.hr.attendance.index'))->assertOk()->assertSee('Attendance & timesheets');
        $this->post(route('property.hr.attendance.clock'))->assertRedirect();
        $this->post(route('property.hr.attendance.clock'))->assertRedirect();
        $this->assertDatabaseHas('staff_attendance', [
            'employee_id' => $employee->id,
            'work_date' => today()->toDateString(),
            'status' => 'present',
        ]);
        $this->assertNotNull(StaffAttendance::query()->where('employee_id', $employee->id)->first()?->clock_out_at);

        StaffLeaveEntitlement::query()->create([
            'employee_id' => $employee->id,
            'leave_type' => 'Annual leave',
            'year' => (int) now()->year,
            'entitled_days' => 5,
            'carried_days' => 1,
        ]);
        $leaveDate = today()->addDays(7)->toDateString();
        $this->post(route('property.hr.leaves.store'), [
            'employee_id' => $employee->id,
            'leave_type' => 'Annual leave',
            'start_date' => $leaveDate,
            'end_date' => $leaveDate,
        ])->assertRedirect();

        $leave = StaffLeave::query()->where('employee_id', $employee->id)->firstOrFail();
        $this->post(route('property.hr.leaves.status', $leave), ['status' => 'approved'])->assertRedirect();
        $this->assertDatabaseHas('staff_leaves', [
            'id' => $leave->id,
            'status' => 'approved',
            'reviewed_by_user_id' => $manager->id,
        ]);
        $this->get(route('property.hr.leaves.index'))->assertOk()->assertSee('Annual leave');
    }

    public function test_bulk_property_assignment_and_recruitment_hiring_create_linked_records(): void
    {
        $manager = User::factory()->create(['is_super_admin' => true, 'property_portal_role' => 'agent']);
        $first = $this->employee($manager);
        $second = $this->employee($manager);
        $property = Property::query()->create([
            'name' => 'HR workflow test property',
            'code' => 'HR-'.Str::upper(Str::random(8)),
            'agent_user_id' => $manager->id,
        ]);
        $secondProperty = Property::query()->create([
            'name' => 'HR workflow second property',
            'code' => 'HR-'.Str::upper(Str::random(8)),
            'agent_user_id' => $manager->id,
        ]);
        $this->actingAs($manager);

        $this->get(route('property.hr.recruitment.index'))->assertOk()->assertSee('Recruitment');
        $this->post(route('property.hr.employees.bulk_properties.assign'), [
            'agent_user_id' => $manager->id,
            'employee_ids' => [$first->id, $second->id],
            'property_ids' => [$property->id, $secondProperty->id],
        ])->assertRedirect();
        $this->assertDatabaseCount('employee_property_assignments', 4);
        $this->assertSame(2, $first->assignedProperties()->count());
        $this->assertSame(2, $second->assignedProperties()->count());

        $this->post(route('property.hr.recruitment.positions.store'), [
            'title' => 'HR workflow test role',
            'employment_type' => 'full_time',
        ])->assertRedirect();
        $position = StaffRecruitmentPosition::query()->where('agent_user_id', $manager->id)->firstOrFail();
        $this->post(route('property.hr.recruitment.applicants.store', $position), [
            'full_name' => 'Taylor Example',
            'email' => 'taylor.'.Str::lower(Str::random(8)).'@example.test',
        ])->assertRedirect();
        $applicant = StaffRecruitmentApplicant::query()->where('position_id', $position->id)->firstOrFail();
        $this->patch(route('property.hr.recruitment.applicants.update', [$position, $applicant]), ['stage' => 'offer'])->assertRedirect();
        $this->post(route('property.hr.recruitment.applicants.hire', [$position, $applicant]), [
            'hire_date' => today()->toDateString(),
        ])->assertRedirect();

        $this->assertNotNull($applicant->fresh()->employee_id);
        $this->assertDatabaseHas('employees', [
            'id' => $applicant->fresh()->employee_id,
            'agent_user_id' => $manager->id,
            'employment_status' => 'onboarding',
        ]);
    }

    public function test_employee_records_support_reviews_documents_and_training_certificates(): void
    {
        Storage::fake('local');
        $manager = User::factory()->create(['is_super_admin' => true, 'property_portal_role' => 'agent']);
        $employee = $this->employee($manager);
        $this->actingAs($manager);

        $this->post(route('property.hr.employees.reviews.store', $employee), [
            'period_start' => today()->subMonth()->startOfMonth()->toDateString(),
            'period_end' => today()->subMonth()->endOfMonth()->toDateString(),
            'rating' => 4,
            'status' => 'published',
            'strengths' => 'Reliable handovers',
        ])->assertRedirect();
        $this->assertDatabaseHas('staff_performance_reviews', ['employee_id' => $employee->id, 'status' => 'published', 'rating' => 4]);

        $this->post(route('property.hr.employees.documents.store', $employee), [
            'title' => 'Employment contract',
            'category' => 'contract',
            'file' => UploadedFile::fake()->createWithContent('contract.pdf', '%PDF-1.4 HR workflow test'),
        ])->assertRedirect();
        $this->assertDatabaseHas('employee_documents', ['employee_id' => $employee->id, 'category' => 'contract']);

        $this->post(route('property.hr.employees.training.store', $employee), [
            'title' => 'Safety induction',
            'provider' => 'Internal',
            'completed_on' => today()->toDateString(),
        ])->assertRedirect();
        $this->assertDatabaseHas('staff_training_records', ['employee_id' => $employee->id, 'title' => 'Safety induction']);
        $this->get(route('property.hr.employees.show', ['employee' => $employee->id, 'tab' => 'records']))
            ->assertOk()->assertSee('Performance reviews')->assertSee('Employment contract')->assertSee('Safety induction');

        $privateDocument = EmployeeDocument::query()->create([
            'employee_id' => $employee->id,
            'title' => 'Private disciplinary record',
            'category' => 'disciplinary',
            'file_path' => 'hr/private/disciplinary.pdf',
            'original_name' => 'disciplinary.pdf',
        ]);
        $employee->performanceReviews()->create([
            'reviewer_user_id' => $manager->id,
            'period_start' => today()->subYear()->startOfYear(),
            'period_end' => today()->subYear()->endOfYear(),
            'status' => 'draft',
            'goals' => 'Private draft goals',
        ]);
        $employeeUser = User::factory()->create(['property_portal_role' => 'employee']);
        $employee->update(['user_id' => $employeeUser->id]);
        $this->actingAs($employeeUser);
        $this->get(route('property.hr.me'))->assertRedirect(route('property.hr.employees.show', ['employee' => $employee->id, 'tab' => 'leave']));
        $this->get(route('property.hr.employees.show', ['employee' => $employee->id, 'tab' => 'records']))
            ->assertOk()->assertSee('Employment contract')->assertDontSee('Private disciplinary record')->assertDontSee('Private draft goals');
        $this->get(route('property.hr.employees.documents.download', ['employee' => $employee->id, 'document' => $privateDocument->id]))->assertNotFound();

        $otherEmployee = $this->employee($manager);
        $leaveDate = today()->addDays(20)->toDateString();
        $this->post(route('property.hr.leaves.store'), [
            'employee_id' => $otherEmployee->id,
            'leave_type' => 'Annual leave',
            'start_date' => $leaveDate,
            'end_date' => $leaveDate,
        ])->assertSessionHasErrors('employee_id');
        $this->post(route('property.hr.leaves.store'), [
            'employee_id' => $employee->id,
            'leave_type' => 'Annual leave',
            'start_date' => $leaveDate,
            'end_date' => $leaveDate,
        ])->assertRedirect();
        $this->assertDatabaseHas('staff_leaves', ['employee_id' => $employee->id, 'start_date' => $leaveDate, 'status' => 'pending']);
    }

    private function employee(User $company, ?User $portalUser = null): Employee
    {
        return Employee::query()->create([
            'user_id' => $portalUser?->id,
            'agent_user_id' => $company->id,
            'employee_number' => 'HR-'.Str::upper(Str::random(10)),
            'first_name' => 'Taylor',
            'last_name' => 'Example',
            'email' => 'taylor.'.Str::lower(Str::random(10)).'@example.test',
            'job_title' => 'Leasing officer',
            'employment_status' => 'active',
        ]);
    }
}
