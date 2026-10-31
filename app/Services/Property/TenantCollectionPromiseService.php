<?php

namespace App\Services\Property;

use App\Models\PmPayment;
use App\Models\PmTenantCollectionContact;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class TenantCollectionPromiseService
{
    public function reconcile(PmTenantCollectionContact $contact): PmTenantCollectionContact
    {
        if ($contact->outcome !== 'promise_to_pay') {
            return $contact;
        }

        $promisedAmount = round((float) ($contact->promised_amount ?? 0), 2);
        if ($promisedAmount <= 0 || ! $contact->promised_payment_date || ! $contact->contacted_at) {
            return $this->updatePromiseState($contact, 'needs_review', null);
        }

        $tenantId = (int) $contact->pm_tenant_id;
        $paidAmountQuery = DB::table('pm_payment_allocations as a')
            ->join('pm_payments as p', 'p.id', '=', 'a.pm_payment_id')
            ->join('pm_invoices as i', 'i.id', '=', 'a.pm_invoice_id')
            ->where('i.pm_tenant_id', $tenantId)
            ->where('p.pm_tenant_id', $tenantId)
            ->where('p.status', PmPayment::STATUS_COMPLETED)
            ->whereNotNull('p.paid_at')
            ->where('p.paid_at', '>=', $contact->contacted_at)
            ->whereDate('p.paid_at', '<=', $contact->promised_payment_date->toDateString())
            ->where(function ($query): void {
                $query->whereNull('p.channel')->orWhere('p.channel', '!=', 'tenant_credit');
            });

        if (Schema::hasColumn('pm_payment_allocations', 'is_reversed')) {
            $paidAmountQuery->where(function ($query): void {
                $query->whereNull('a.is_reversed')->orWhere('a.is_reversed', false);
            });
        }
        if (Schema::hasColumn('pm_payments', 'reversal_status')) {
            $paidAmountQuery->where(function ($query): void {
                $query->whereNull('p.reversal_status')
                    ->orWhere('p.reversal_status', '!=', PmPayment::REVERSAL_STATUS_REVERSED);
            });
        }

        $paidAmount = round((float) $paidAmountQuery->sum('a.amount'), 2);
        $dueDate = Carbon::parse($contact->promised_payment_date)->startOfDay();
        $status = $paidAmount + 0.009 >= $promisedAmount
            ? 'kept'
            : ($dueDate->lt(Carbon::today()) ? 'broken' : 'pending');

        return $this->updatePromiseState($contact, $status, $paidAmount);
    }

    private function updatePromiseState(PmTenantCollectionContact $contact, string $status, ?float $paidAmount): PmTenantCollectionContact
    {
        $paidAmountValue = $paidAmount === null ? null : number_format($paidAmount, 2, '.', '');
        $currentPaidAmount = $contact->promise_paid_amount === null
            ? null
            : number_format((float) $contact->promise_paid_amount, 2, '.', '');

        if ($contact->promise_status !== $status || $currentPaidAmount !== $paidAmountValue) {
            $contact->forceFill([
                'promise_status' => $status,
                'promise_paid_amount' => $paidAmountValue,
                'promise_status_updated_at' => now(),
            ])->save();
        }

        return $contact;
    }
}
