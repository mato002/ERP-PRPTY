<?php

namespace App\Services\Property;

use App\Models\PmInvoice;
use App\Models\PmInvoiceEvent;
use App\Models\PmMaintenanceJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MaintenanceTenantRecoveryService
{
    public function issueForCompletedJob(PmMaintenanceJob $job, ?User $actor = null): ?PmInvoice
    {
        if (! $job->recoverable || $job->status !== 'done' || $job->actual_amount === null || (float) $job->actual_amount <= 0) {
            return null;
        }

        return DB::transaction(function () use ($job, $actor): ?PmInvoice {
            $locked = PmMaintenanceJob::query()->lockForUpdate()->findOrFail($job->id);
            if ($locked->tenant_charge_invoice_id) {
                return PmInvoice::query()->find((int) $locked->tenant_charge_invoice_id);
            }
            $locked->loadMissing(['request.pmTenant', 'request.unit.property']);
            $request = $locked->request;
            $tenant = $request?->pmTenant;
            $unit = $request?->unit;
            if (! $tenant || ! $unit) {
                throw ValidationException::withMessages([
                    'recoverable' => 'Link this maintenance request to a tenant and unit before marking the job recoverable.',
                ]);
            }

            $amount = round((float) $locked->actual_amount, 2);
            $invoice = PmInvoice::query()->create([
                'property_unit_id' => (int) $unit->id,
                'pm_tenant_id' => (int) $tenant->id,
                'agent_user_id' => (int) ($unit->property?->agent_user_id ?? $actor?->id),
                'created_by_user_id' => $actor?->id,
                'invoice_no' => PmInvoice::nextInvoiceNumber(),
                'issue_date' => now()->toDateString(),
                'due_date' => now()->addDays(14)->toDateString(),
                'amount' => $amount,
                'subtotal_amount' => $amount,
                'total_amount' => $amount,
                'amount_paid' => 0,
                'status' => PmInvoice::STATUS_SENT,
                'sent_at' => now(),
                'sent_by_user_id' => $actor?->id,
                'invoice_type' => PmInvoice::TYPE_SERVICE,
                'description' => 'Recoverable maintenance job #'.$locked->id,
                'notes' => trim((string) $locked->notes) ?: null,
            ]);
            $invoice->items()->create([
                'line_no' => 1,
                'description' => 'Maintenance job #'.$locked->id.' — '.($request->category ?: 'Property repair'),
                'quantity' => 1,
                'unit_price' => $amount,
                'line_subtotal' => $amount,
                'discount_pct' => 0,
                'discount_amount' => 0,
                'tax_pct' => 0,
                'tax_amount' => 0,
                'line_total' => $amount,
                'amount' => $amount,
                'type' => PmInvoice::TYPE_SERVICE,
                'source_type' => 'pm_maintenance_job',
                'source_id' => (int) $locked->id,
            ]);
            $locked->update(['tenant_charge_invoice_id' => (int) $invoice->id]);
            PropertyAccountingPostingService::postInvoiceIssued($invoice, $actor);
            PmInvoiceEvent::record((int) $invoice->id, PmInvoiceEvent::EVENT_ISSUED, $actor?->id, 'Recoverable maintenance charge issued', [
                'source' => 'pm_maintenance_job', 'source_id' => (int) $locked->id, 'amount' => $amount,
            ]);

            return $invoice;
        });
    }
}
