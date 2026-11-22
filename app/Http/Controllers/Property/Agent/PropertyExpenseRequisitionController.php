<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Models\PmEzenBill;
use App\Models\PmPropertyExpenseRequisition;
use App\Models\PmVendor;
use App\Models\PmMaintenanceJob;
use App\Models\PmAccountingEntry;
use App\Models\PmAccountingAuditLog;
use App\Models\MpesaPlatformTransaction;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class PropertyExpenseRequisitionController extends Controller
{
    public function index(Request $request): View
    {
        $status = trim((string) $request->query('status', ''));
        $vendorFilter = (int) $request->query('vendor_id', 0);
        $statusCounts = PmPropertyExpenseRequisition::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $requisitions = PmPropertyExpenseRequisition::query()
            ->with(['vendor', 'property', 'requester', 'reviewer', 'bill'])
            ->when(in_array($status, ['pending', 'approved', 'rejected'], true), fn ($query) => $query->where('status', $status))
            ->when($vendorFilter > 0, fn ($query) => $query->where('pm_vendor_id', $vendorFilter))
            ->orderByDesc('requested_date')->orderByDesc('id')
            ->paginate(min(100, \App\Support\ListPageSize::resolve($request->query('per_page'), 100)))
            ->withQueryString();

        return property_view('property.agent.accounting.expense_requisitions', [
            'requisitions' => $requisitions,
            'statusCounts' => $statusCounts,
            'statusFilter' => $status,
            'vendors' => PmVendor::query()->where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'vendorFilter' => $vendorFilter,
            'properties' => Property::query()->orderBy('name')->get(['id', 'name', 'code']),
            'maintenanceJobs' => PmMaintenanceJob::query()->with(['request.unit.property', 'vendor'])->where('status', 'done')->whereNotNull('pm_vendor_id')->orderByDesc('id')->limit(500)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'pm_vendor_id' => ['required', 'integer', 'exists:pm_vendors,id'],
            'property_id' => ['required', 'integer', 'exists:properties,id'],
            'title' => ['required', 'string', 'max:191'],
            'description' => ['nullable', 'string', 'max:4000'],
            'vendor_invoice_no' => ['nullable', 'string', 'max:191'],
            'requested_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:requested_date'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'attachment' => ['nullable', 'file', 'max:10240'],
            'pm_maintenance_job_id' => ['nullable', 'integer', 'exists:pm_maintenance_jobs,id'],
        ]);
        $vendor = PmVendor::query()->findOrFail((int) $data['pm_vendor_id']);
        $property = Property::query()->findOrFail((int) $data['property_id']);
        $this->assertPropertyInWorkspace($property);

        $attachmentPath = $request->file('attachment')?->store('property/expense-requisitions', 'local');
        unset($data['attachment']);
        DB::transaction(function () use ($data, $attachmentPath, $request, $vendor, $property): void {
            $job = null;
            if (! empty($data['pm_maintenance_job_id'])) {
                $job = PmMaintenanceJob::query()->lockForUpdate()->findOrFail((int) $data['pm_maintenance_job_id']);
                abort_unless((int) $job->pm_vendor_id === (int) $vendor->id, 422, 'The selected job is not assigned to this vendor.');
                abort_unless((int) optional(optional($job->request)->unit)->property_id === (int) $property->id, 422, 'The selected job belongs to a different property.');
                abort_unless($job->status === 'done', 422, 'Only completed maintenance jobs can be attached to a requisition.');
                abort_if(PmEzenBill::query()->where('pm_maintenance_job_id', $job->id)->exists(), 422, 'This maintenance job already has an AP bill.');
                abort_if(PmPropertyExpenseRequisition::query()->where('pm_maintenance_job_id', $job->id)->whereIn('status', ['pending', 'approved'])->exists(), 422, 'This maintenance job already has an active requisition.');
                abort_if(PmAccountingEntry::query()->where('source_key', 'maintenance_payment')->where('reference', 'MNT-'.$job->id)->exists(), 422, 'This maintenance job has already been settled directly.');
                abort_if(MpesaPlatformTransaction::query()->where('channel', 'b2c')->where('status', 'pending')->where('meta->purpose', 'vendor_payment')->whereJsonContains('meta->job_ids', (int) $job->id)->exists(), 422, 'An M-Pesa payout for this job is still pending.');
            }
            unset($data['attachment']);
            $requisition = PmPropertyExpenseRequisition::query()->create([
                ...$data,
                'attachment_path' => $attachmentPath,
                'agent_user_id' => AgentWorkspaceScope::ownerIdForNewRecord() ?: (int) $request->user()->id,
                'requested_by' => (int) $request->user()->id,
                'status' => 'pending',
            ]);
            PmAccountingAuditLog::record('expense_requisition_submitted', 'pm_property_expense_requisition', (int) $requisition->id, [
                'actor_user_id' => (int) $request->user()->id,
                'new_values' => ['status' => 'pending', 'amount' => (string) $requisition->amount, 'property_id' => (int) $requisition->property_id],
                'summary' => 'Expense requisition submitted for independent review.',
            ]);
        });

        return back()->with('success', 'Expense requisition submitted for approval. It will appear as a payable bill after approval.');
    }

    public function approve(Request $request, PmPropertyExpenseRequisition $requisition): RedirectResponse
    {
        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:2000']]);

        $bill = DB::transaction(function () use ($request, $requisition, $data): PmEzenBill {
            $locked = PmPropertyExpenseRequisition::query()->lockForUpdate()->findOrFail($requisition->id);
            abort_unless($locked->status === 'pending' && ! $locked->pm_ezen_bill_id, 422, 'Only pending requisitions can be approved.');
            abort_unless((int) $locked->requested_by !== (int) $request->user()->id, 403, 'A requester cannot approve their own expense requisition.');

            $property = Property::query()->findOrFail((int) $locked->property_id);
            $this->assertPropertyInWorkspace($property);
            $vendor = PmVendor::query()->findOrFail((int) $locked->pm_vendor_id);
            $landlords = $property->landlords;
            $landlordId = $landlords->count() === 1 ? (int) $landlords->first()->id : null;
            $sourceKey = 'expense-requisition-'.$locked->id;
            $bill = PmEzenBill::query()->firstOrCreate(
                ['source_key' => $sourceKey],
                [
                    'agent_user_id' => (int) $locked->agent_user_id,
                    'ezen_bill_no' => 'ER-REQ-'.$locked->id,
                    'vendor_invoice_no' => $locked->vendor_invoice_no,
                    'bill_date' => $locked->requested_date?->toDateString(),
                    'due_date' => $locked->due_date?->toDateString(),
                    'vendor_name' => (string) $vendor->name,
                    'memo' => trim($locked->title.($locked->description ? ' — '.$locked->description : '')),
                    'total_amount' => (float) $locked->amount,
                    'total_paid' => 0,
                    'amount_due' => (float) $locked->amount,
                    'listing_status' => 'open',
                    'payment_status' => PmEzenBill::STATUS_UNPAID,
                    'property_id' => (int) $property->id,
                    'landlord_id' => $landlordId,
                    'pm_maintenance_job_id' => $locked->pm_maintenance_job_id,
                ],
            );
            $locked->update([
                'status' => 'approved',
                'reviewed_by' => (int) $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $data['review_note'] ?? null,
                'pm_ezen_bill_id' => (int) $bill->id,
            ]);
            PmAccountingAuditLog::record('expense_requisition_approved', 'pm_property_expense_requisition', (int) $locked->id, [
                'actor_user_id' => (int) $request->user()->id,
                'old_values' => ['status' => 'pending'],
                'new_values' => ['status' => 'approved', 'reviewed_by' => (int) $request->user()->id, 'bill_id' => (int) $bill->id],
                'summary' => 'Expense requisition approved and converted to an accounts-payable bill.',
            ]);
            if ($locked->pm_maintenance_job_id) {
                $job = PmMaintenanceJob::query()->lockForUpdate()->findOrFail((int) $locked->pm_maintenance_job_id);
                abort_if(PmAccountingEntry::query()->where('source_key', 'maintenance_payment')->where('reference', 'MNT-'.$job->id)->exists(), 422, 'This job was directly settled while its requisition awaited approval.');
            }

            return $bill;
        });

        return back()->with('success', 'Requisition approved. Payable '.$bill->ezen_bill_no.' is ready for payment.');
    }

    public function reject(Request $request, PmPropertyExpenseRequisition $requisition): RedirectResponse
    {
        $data = $request->validate(['review_note' => ['required', 'string', 'max:2000']]);
        DB::transaction(function () use ($request, $requisition, $data): void {
            $locked = PmPropertyExpenseRequisition::query()->lockForUpdate()->findOrFail($requisition->id);
            abort_unless($locked->status === 'pending', 422, 'Only pending requisitions can be rejected.');
            abort_unless((int) $locked->requested_by !== (int) $request->user()->id, 403, 'A requester cannot reject their own expense requisition.');
            $locked->update([
                'status' => 'rejected',
                'reviewed_by' => (int) $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $data['review_note'],
            ]);
            PmAccountingAuditLog::record('expense_requisition_rejected', 'pm_property_expense_requisition', (int) $locked->id, [
                'actor_user_id' => (int) $request->user()->id,
                'old_values' => ['status' => 'pending'],
                'new_values' => ['status' => 'rejected', 'reviewed_by' => (int) $request->user()->id, 'review_note' => $data['review_note']],
                'summary' => 'Expense requisition rejected by an independent reviewer.',
            ]);
        });

        return back()->with('success', 'Expense requisition rejected.');
    }

    public function downloadAttachment(PmPropertyExpenseRequisition $requisition)
    {
        abort_unless(auth()->user()?->hasPmPermission('accounting.entries.manage'), 403);
        if (AgentWorkspaceScope::shouldApply()) {
            $ownerIds = AgentWorkspaceScope::workspaceOwnerIds();
            abort_unless(in_array((int) $requisition->agent_user_id, $ownerIds, true), 404);
            $property = $requisition->property;
            abort_unless($property && in_array((int) $property->agent_user_id, $ownerIds, true), 404);
        }
        abort_unless($requisition->attachment_path && Storage::disk('local')->exists($requisition->attachment_path), 404);

        return Storage::disk('local')->download($requisition->attachment_path);
    }

    private function assertPropertyInWorkspace(Property $property): void
    {
        if (! AgentWorkspaceScope::shouldApply()) {
            return;
        }
        $allowedIds = array_map('intval', AgentWorkspaceScope::workspaceOwnerIds());
        abort_unless(in_array((int) $property->agent_user_id, $allowedIds, true), 403);
    }
}
