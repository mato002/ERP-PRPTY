<?php

namespace App\Services\Property;

use App\Models\PmInvoice;
use App\Models\PmInvoiceGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class InvoiceConsolidationService
{
    /** @param list<int> $invoiceIds */
    public function create(array $invoiceIds, User $actor): PmInvoiceGroup
    {
        $invoiceIds = array_values(array_unique(array_filter(array_map('intval', $invoiceIds))));
        if (count($invoiceIds) < 2) {
            throw ValidationException::withMessages(['ids' => 'Select at least two invoices to create a consolidated bill.']);
        }

        $invoices = PmInvoice::query()->with(['unit.property'])
            ->whereIn('id', $invoiceIds)->lockForUpdate()->get()->keyBy('id');
        if ($invoices->count() !== count($invoiceIds)) {
            throw ValidationException::withMessages(['ids' => 'One or more selected invoices are outside your workspace.']);
        }
        $tenantIds = $invoices->pluck('pm_tenant_id')->map(fn ($id) => (int) $id)->unique();
        if ($tenantIds->count() !== 1 || (int) $tenantIds->first() <= 0) {
            throw ValidationException::withMessages(['ids' => 'A consolidated bill can include invoices for one tenant only.']);
        }
        if ($invoices->pluck('property_unit_id')->filter()->unique()->count() < 2) {
            throw ValidationException::withMessages(['ids' => 'Select invoices for at least two different units.']);
        }

        $periods = $invoices->map(fn (PmInvoice $invoice) => (string) ($invoice->billing_period ?: $invoice->issue_date?->format('Y-m')))->unique();
        if ($periods->count() !== 1 || trim((string) $periods->first()) === '') {
            throw ValidationException::withMessages(['ids' => 'Selected invoices must be for the same billing month.']);
        }
        $owners = $invoices->map(fn (PmInvoice $invoice) => (int) ($invoice->agent_user_id ?: $invoice->unit?->property?->agent_user_id ?: 0))->unique();
        if ($owners->count() !== 1 || (int) $owners->first() <= 0) {
            throw ValidationException::withMessages(['ids' => 'Selected invoices must belong to the same agent workspace.']);
        }

        foreach ($invoices as $invoice) {
            if ($invoice->isCreditNote() || $invoice->pm_invoice_group_id) {
                throw ValidationException::withMessages(['ids' => 'Credit notes and invoices already in a consolidated bill cannot be grouped.']);
            }
            if (! in_array((string) $invoice->status, [PmInvoice::STATUS_SENT, PmInvoice::STATUS_PARTIAL, PmInvoice::STATUS_OVERDUE], true)
                || $invoice->balanceFloat() <= 0.009) {
                throw ValidationException::withMessages(['ids' => 'Only issued invoices with an unpaid balance can be consolidated.']);
            }
        }

        return DB::transaction(function () use ($invoices, $invoiceIds, $actor, $tenantIds, $owners, $periods): PmInvoiceGroup {
            $lockedInvoices = PmInvoice::query()->whereIn('id', $invoiceIds)->lockForUpdate()->get();
            if ($lockedInvoices->count() !== count($invoiceIds)
                || $lockedInvoices->contains(fn (PmInvoice $invoice) => $invoice->pm_invoice_group_id || $invoice->balanceFloat() <= 0.009)) {
                throw ValidationException::withMessages(['ids' => 'An invoice was paid or grouped while you were preparing this consolidated bill. Refresh and try again.']);
            }
            $period = (string) $periods->first();
            $group = PmInvoiceGroup::query()->create([
                'pm_tenant_id' => (int) $tenantIds->first(),
                'agent_user_id' => (int) $owners->first(),
                'group_no' => 'CB-'.$period.'-'.Str::upper(Str::random(6)),
                'billing_period' => $period,
                'issue_date' => $invoices->max('issue_date')?->toDateString() ?? now()->toDateString(),
                'due_date' => $invoices->filter(fn (PmInvoice $invoice) => $invoice->due_date)->min('due_date')?->toDateString(),
                'total_amount' => round((float) $invoices->sum(fn (PmInvoice $invoice) => (float) $invoice->amount), 2),
                'share_token' => Str::random(48),
                'created_by_user_id' => (int) $actor->id,
            ]);
            PmInvoice::query()->whereIn('id', $invoices->keys())->update(['pm_invoice_group_id' => $group->id]);
            return $group->fresh(['tenant', 'invoices.unit.property']);
        });
    }
}
