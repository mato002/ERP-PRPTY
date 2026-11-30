<?php

namespace App\Services\Property;

use App\Models\PmPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PropertyPaymentReversalApprovalService
{
    public function request(PmPayment $payment, int $makerUserId, string $reason, ?int $utilityOverrideRequestId = null, ?int $correctionTenantId = null): PmPayment
    {
        if ($payment->status !== PmPayment::STATUS_COMPLETED) {
            throw new RuntimeException('Only completed payments can be submitted for reversal.');
        }
        if ($payment->reversal_status === PmPayment::REVERSAL_STATUS_REVERSED) {
            throw new RuntimeException('Payment is already reversed.');
        }

        app(UtilityPeriodGuardService::class)->assertPaymentReversalMutable(
            $payment,
            User::query()->find($makerUserId),
            $utilityOverrideRequestId,
        );

        return DB::transaction(function () use ($payment, $makerUserId, $reason, $utilityOverrideRequestId, $correctionTenantId) {
            $payment->refresh();
            $meta = is_array($payment->meta) ? $payment->meta : [];
            if ($utilityOverrideRequestId) {
                $meta['utility_override_request_id'] = $utilityOverrideRequestId;
            }
            if ($correctionTenantId) {
                $meta['pending_payment_correction'] = [
                    'tenant_id' => $correctionTenantId,
                    'requested_at' => now()->toIso8601String(),
                ];
            }
            $payment->meta = $meta;
            $payment->reversal_status = PmPayment::REVERSAL_STATUS_PENDING;
            $payment->reversal_reason = $reason;
            $payment->reversal_requested_by = $makerUserId;
            $payment->reversal_requested_at = now();
            $payment->save();

            return $payment->fresh();
        });
    }

    public function approve(PmPayment $payment, int $checkerUserId, ?string $reason = null): PmPayment
    {
        if ($payment->reversal_status !== PmPayment::REVERSAL_STATUS_PENDING) {
            throw new RuntimeException('Payment reversal is not pending approval.');
        }
        if ((int) $payment->reversal_requested_by === $checkerUserId) {
            throw new RuntimeException('Maker/checker violation: requester cannot approve.');
        }

        return DB::transaction(function () use ($payment, $checkerUserId, $reason) {
            $payment->refresh();
            if ($payment->reversal_status !== PmPayment::REVERSAL_STATUS_PENDING) {
                throw new RuntimeException('Payment reversal is no longer pending approval.');
            }
            if ((int) $payment->reversal_requested_by === $checkerUserId) {
                throw new RuntimeException('Maker/checker violation: requester cannot approve.');
            }

            $correctionTenantId = (int) data_get($payment->meta, 'pending_payment_correction.tenant_id', 0);
            $oldTenantId = (int) $payment->pm_tenant_id;
            $correctionTenant = $correctionTenantId > 0
                ? \App\Models\PmTenant::query()->findOrFail($correctionTenantId)
                : null;
            if ($correctionTenant) {
                $oldTenantAgentId = (int) \App\Models\PmTenant::withoutGlobalScopes()->whereKey($payment->pm_tenant_id)->value('agent_user_id');
                $targetAgentId = (int) ($correctionTenant->agent_user_id ?? 0);
                if (($oldTenantAgentId > 0 && $targetAgentId !== $oldTenantAgentId)
                    || ((int) ($payment->agent_user_id ?? 0) > 0 && $targetAgentId !== (int) $payment->agent_user_id)) {
                    throw new RuntimeException('The corrected tenant must belong to the same workspace as this payment.');
                }
            }

            app(PropertyTransactionReversalService::class)
                ->reversePayment($payment, $checkerUserId, $reason ?: $payment->reversal_reason, (int) ($payment->meta['utility_override_request_id'] ?? 0) ?: null);

            $payment->refresh();
            $payment->reversal_approved_by = $checkerUserId;
            $payment->reversal_approved_at = now();
            if ($correctionTenant) {
                $meta = is_array($payment->meta) ? $payment->meta : [];
                unset($meta['pending_payment_correction'], $meta['invoice_id'], $meta['bill_scope']);
                $meta['payment_correction_repost'] = true;
                $meta['correction_history'][] = [
                    'old_tenant_id' => $oldTenantId,
                    'old_tenant_name' => (string) \App\Models\PmTenant::withoutGlobalScopes()->whereKey($oldTenantId)->value('name'),
                    'new_tenant_id' => (int) $correctionTenant->id,
                    'new_tenant_name' => (string) $correctionTenant->name,
                    'reason' => $reason ?: $payment->reversal_reason,
                    'requested_by' => (int) $payment->reversal_requested_by,
                    'approved_by' => $checkerUserId,
                    'corrected_at' => now()->toIso8601String(),
                    'allocation' => 'Reallocated to the corrected tenant using the standard open-invoice priority; any remainder stays as tenant credit.',
                ];
                $payment->pm_tenant_id = (int) $correctionTenant->id;
                $payment->meta = $meta;
                $payment->reversal_status = null;
                $payment->save();

                $payment = app(PropertyPaymentSettlementService::class)->complete(
                    $payment,
                    $payment->external_ref,
                    $payment->paid_at,
                    'Corrected tenant/allocation after approved payment correction.',
                    'approved_payment_correction',
                );
                $meta = is_array($payment->meta) ? $payment->meta : [];
                unset($meta['payment_correction_repost']);
                $payment->meta = $meta;
                $payment->reversal_approved_by = $checkerUserId;
                $payment->reversal_approved_at = now();
                $payment->save();
                \App\Models\PmFinanceAuditLog::record('payment_corrected', 'pm_payment', (int) $payment->id, [
                    'pm_tenant_id' => (int) $correctionTenant->id,
                    'actor_user_id' => $checkerUserId,
                    'summary' => 'Payment #'.$payment->id.' was corrected and reallocated after checker approval',
                    'payload' => ['old_tenant_id' => $oldTenantId, 'new_tenant_id' => (int) $correctionTenant->id, 'reason' => $reason ?: $payment->reversal_reason],
                ]);
            } else {
                $payment->reversal_status = PmPayment::REVERSAL_STATUS_REVERSED;
                $payment->save();
            }

            return $payment->fresh();
        });
    }
}

