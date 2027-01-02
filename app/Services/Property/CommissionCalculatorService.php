<?php

namespace App\Services\Property;

use App\Models\PmInvoice;
use App\Models\PmPayment;
use App\Models\PropertyPortalSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** One commission calculation path for landlord balances, statements and GL. */
final class CommissionCalculatorService
{
    public function __construct(private readonly AgentCommissionService $rates) {}

    /** @param array<string, float|int> $amountsByType */
    public function forLandlord(int $propertyId, int $landlordId, array $amountsByType): array
    {
        $agentUserId = (int) DB::table('properties')->where('id', $propertyId)->value('agent_user_id') ?: null;
        $link = DB::table('property_landlord')
            ->where('property_id', $propertyId)->where('user_id', $landlordId)
            ->first([
                'ownership_percent', 'commission_basis', 'commission_type', 'collection_mode',
                'remit_rent', 'remit_water', 'remit_garbage', 'remit_service_charge',
                'commission_rent', 'commission_water', 'commission_garbage', 'commission_service_charge',
            ]);
        if (! $link) {
            return ['rate_percent' => $this->rates->commissionPercentForProperty($propertyId), 'basis' => 'rent_only', 'gross' => 0.0, 'commissionable' => 0.0, 'commission' => 0.0, 'net' => 0.0];
        }

        $factor = max(0.0, (float) $link->ownership_percent) / 100;
        $defaultBasis = PropertyPortalSetting::getWorkspaceValue('commission_default_basis', 'rent_only', $agentUserId);
        $basis = in_array((string) $link->commission_basis, ['rent_only', 'all_collected'], true)
            ? (string) $link->commission_basis : (in_array($defaultBasis, ['rent_only', 'all_collected'], true) ? (string) $defaultBasis : 'rent_only');
        $types = [
            PmInvoice::TYPE_RENT => ['remit_rent', 'commission_rent'],
            PmInvoice::TYPE_WATER => ['remit_water', 'commission_water'],
            PmInvoice::TYPE_GARBAGE => ['remit_garbage', 'commission_garbage'],
            PmInvoice::TYPE_SERVICE => ['remit_service_charge', 'commission_service_charge'],
        ];
        $grossTotal = 0.0;
        $commissionableTotal = 0.0;
        $collectionMode = (string) ($link->collection_mode ?? 'agency_collects');
        foreach ($amountsByType as $type => $amount) {
            if ($type === PmInvoice::TYPE_LATE_PAYMENT) continue;
            [$remitKey, $commissionKey] = $types[$type] ?? ['remit_service_charge', 'commission_service_charge'];
            $legacyCommission = $basis === 'all_collected' || $type === PmInvoice::TYPE_RENT;
            if ((bool) ($link->{$remitKey} ?? true)) $grossTotal += (float) $amount;
            if ((bool) ($link->{$commissionKey} ?? $legacyCommission)
                && ((bool) ($link->{$remitKey} ?? true) || $collectionMode === 'landlord_collects')) {
                $commissionableTotal += (float) $amount;
            }
        }
        $gross = round($grossTotal * $factor, 2);
        $commissionable = round($commissionableTotal * $factor, 2);
        $rate = $this->rates->commissionPercentForProperty($propertyId);
        $fee = ($link->commission_type ?? 'percentage') === 'fixed_amount' ? 0.0 : round($commissionable * $rate / 100, 2);
        $vatRegistered = PropertyPortalSetting::getWorkspaceValue('agency_vat_registered', '0', $agentUserId) === '1';
        $vatRate = $vatRegistered ? max(0.0, (float) PropertyPortalSetting::getWorkspaceValue('commission_vat_percent', '16', $agentUserId)) : 0.0;
        $vat = round($fee * $vatRate / 100, 2);

        $net = $collectionMode === 'landlord_collects' ? 0.0 : round($gross - $fee - $vat, 2);
        return ['rate_percent' => $rate, 'basis' => $basis, 'gross' => $gross, 'commissionable' => $commissionable, 'commission' => $fee, 'vat_rate' => $vatRate, 'vat' => $vat, 'net' => $net];
    }

    /** @param Collection<int, mixed> $allocations @return array<int, array<string, mixed>> */
    public function forPaymentAllocations(Collection $allocations): array
    {
        $byProperty = [];
        $active = $allocations->filter(fn ($allocation) => ! $allocation->is_reversed && $allocation->invoice);
        $invoiceIds = $active->pluck('pm_invoice_id')->unique()->values()->all();
        $penalties = $invoiceIds === [] ? [] : DB::table('pm_invoice_penalty_applications')
            ->whereIn('pm_invoice_id', $invoiceIds)->whereNull('reversed_at')
            ->groupBy('pm_invoice_id')->selectRaw('pm_invoice_id, SUM(amount) as total')->pluck('total', 'pm_invoice_id')->all();
        foreach ($active->groupBy('pm_invoice_id') as $invoiceId => $invoiceAllocations) {
            $invoice = $invoiceAllocations->first()->invoice;
            $propertyId = (int) ($invoice->unit?->property_id ?? 0);
            if ($propertyId <= 0) continue;
            $allocated = round((float) $invoiceAllocations->sum('amount'), 2);
            $paymentIds = $invoiceAllocations->pluck('pm_payment_id')->unique()->values()->all();
            $priorPaid = (float) DB::table('pm_payment_allocations as prior')
                ->join('pm_payments as prior_payment', 'prior_payment.id', '=', 'prior.pm_payment_id')
                ->where('prior.pm_invoice_id', $invoiceId)->whereNotIn('prior.pm_payment_id', $paymentIds)
                ->where('prior.is_reversed', false)->where('prior_payment.status', PmPayment::STATUS_COMPLETED)
                ->sum('prior.amount');
            $penaltyTotal = max(0.0, (float) ($penalties[$invoiceId] ?? 0));
            $principalAvailable = max(0.0, (float) $invoice->amount - $penaltyTotal - $priorPaid);
            $principalAllocation = min($allocated, $principalAvailable);
            $penaltyAllocation = max(0.0, $allocated - $principalAllocation);
            $type = (string) ($invoice->invoice_type ?: PmInvoice::TYPE_SERVICE);
            $byProperty[$propertyId][$type] = ($byProperty[$propertyId][$type] ?? 0.0) + $principalAllocation;
            if ($penaltyAllocation > 0) {
                $byProperty[$propertyId][PmInvoice::TYPE_LATE_PAYMENT] = ($byProperty[$propertyId][PmInvoice::TYPE_LATE_PAYMENT] ?? 0.0) + $penaltyAllocation;
            }
        }

        $result = [];
        foreach ($byProperty as $propertyId => $amounts) {
            $ownerRows = [];
            foreach (DB::table('property_landlord')->where('property_id', $propertyId)->get(['user_id', 'ownership_percent', 'commission_basis']) as $link) {
                $ownerRows[(int) $link->user_id] = $this->forLandlord((int) $propertyId, (int) $link->user_id, $amounts);
            }
            $commission = round(collect($ownerRows)->sum('commission'), 2);
            $vat = round(collect($ownerRows)->sum('vat'), 2);
            $gross = round(array_sum($amounts), 2);
            $penalties = round((float) ($amounts[PmInvoice::TYPE_LATE_PAYMENT] ?? 0), 2);
            $result[(int) $propertyId] = [
                'gross' => max(0.0, round($gross - $penalties, 2)),
                'penalties' => $penalties,
                'commission' => $commission,
                'vat' => $vat,
                'net' => round($gross - $penalties - $commission - $vat, 2),
                'owners' => $ownerRows,
                'amounts_by_type' => $amounts,
            ];
        }

        return $result;
    }

    /** @return array<int, array<string, mixed>> */
    public function forPayment(PmPayment $payment): array
    {
        $payment->loadMissing('allocations.invoice.unit');
        return $this->forPaymentAllocations(($payment->allocations ?? collect())->values());
    }
}
