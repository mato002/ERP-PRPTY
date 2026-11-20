<?php

namespace App\Services\Property;

use App\Models\LeaseDepositLine;
use App\Models\PmInvoice;
use App\Models\PmLease;
use App\Models\PmLeaseDepositDeduction;
use App\Models\PmPayment;
use App\Models\PmTenantMoveoutCase;
use App\Models\PmUnitUtilityCharge;
use App\Models\PmWaterReading;
use App\Models\ExpenseDefinition;
use App\Models\PropertyUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class MoveoutUtilitySettlementService
{
    public function settle(PmTenantMoveoutCase $case, ?int $actorId = null): ?PmInvoice
    {
        if ($case->final_utility_invoice_id) {
            return PmInvoice::query()->find((int) $case->final_utility_invoice_id);
        }

        $lease = PmLease::query()->with('units.property')->findOrFail((int) $case->pm_lease_id);
        $unitId = (int) ($case->property_unit_id ?: $lease->units->first()?->id);
        if ($unitId <= 0) {
            return null;
        }

        $finals = (array) $case->final_meter_readings;
        $month = $case->vacate_on?->format('Y-m') ?: now()->format('Y-m');
        $lines = [];
        $propertyId = (int) PropertyUnit::query()->whereKey($unitId)->value('property_id');

        if (is_numeric($finals['water'] ?? null)) {
            $prior = PmWaterReading::query()->where('property_unit_id', $unitId)->where('billing_month', '<=', $month)->orderByDesc('billing_month')->first();
            $previous = (float) ($prior?->current_reading ?? 0);
            $current = max(0.0, (float) $finals['water']);
            $reset = $current < $previous;
            $units = $reset ? $current : round($current - $previous, 3);
            $rule = ExpenseDefinition::query()->where('property_id', $propertyId)->where('charge_key', 'water')->where('is_active', true)->first();
            $rate = (float) ($prior?->rate_per_unit ?? ($rule?->amount_mode === ExpenseDefinition::MODE_RATE_PER_UNIT ? $rule->amount_value : 0));
            $fixed = (float) ($prior?->fixed_charge ?? ($rule?->amount_mode === ExpenseDefinition::MODE_FLAT_CHARGE ? $rule->amount_value : 0));
            $taxType = (string) ($prior?->tax_type ?: $rule?->tax_type ?: 'pass_through');
            $this->appendLine($lines, 'water', 'Final water reading', $previous, $current, $units, $rate, $fixed, $taxType);
        }

        if (is_numeric($finals['electricity'] ?? null)) {
            $prior = PmUnitUtilityCharge::query()->where('property_unit_id', $unitId)->where('charge_type', 'electricity')->where('billing_month', '<=', $month)->orderByDesc('billing_month')->first();
            $previous = (float) ($prior?->current_reading ?? 0);
            $current = max(0.0, (float) $finals['electricity']);
            $reset = $current < $previous;
            $units = $reset ? $current : round($current - $previous, 3);
            $rule = ExpenseDefinition::query()->where('property_id', $propertyId)->where('charge_key', 'electricity')->where('is_active', true)->first();
            $rate = (float) ($prior?->rate_per_unit ?? ($rule?->amount_mode === ExpenseDefinition::MODE_RATE_PER_UNIT ? $rule->amount_value : 0));
            $fixed = (float) ($prior?->fixed_charge ?? ($rule?->amount_mode === ExpenseDefinition::MODE_FLAT_CHARGE ? $rule->amount_value : 0));
            $this->appendLine($lines, 'electricity', 'Final electricity reading', $previous, $current, $units, $rate, $fixed, (string) ($prior?->tax_type ?: $rule?->tax_type ?: 'pass_through'));
        }

        $lines = array_values(array_filter($lines, fn (array $line): bool => $line['line_subtotal'] > 0));
        if ($lines === []) {
            $case->update(['utilities_settled_at' => now()]);
            return null;
        }

        return DB::transaction(function () use ($case, $lease, $unitId, $month, $lines, $actorId): PmInvoice {
            $lockedCase = PmTenantMoveoutCase::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();
            if ($lockedCase->final_utility_invoice_id) {
                return PmInvoice::query()->findOrFail((int) $lockedCase->final_utility_invoice_id);
            }
            $subtotal = round(array_sum(array_column($lines, 'line_subtotal')), 2);
            $taxTotal = round(array_sum(array_column($lines, 'tax_amount')), 2);
            $total = round($subtotal + $taxTotal, 2);
            $types = array_values(array_unique(array_column($lines, 'type')));
            $invoice = PmInvoice::query()->create([
                'pm_lease_id' => $lease->id,
                'property_unit_id' => $unitId,
                'pm_tenant_id' => $case->pm_tenant_id,
                'agent_user_id' => $lease->units->firstWhere('id', $unitId)?->property?->agent_user_id,
                'invoice_no' => PmInvoice::nextInvoiceNumber(),
                'issue_date' => now()->toDateString(),
                'due_date' => $case->vacate_on?->toDateString() ?? now()->toDateString(),
                'amount' => $total,
                'amount_paid' => 0,
                'subtotal_amount' => $subtotal,
                'tax_amount' => $taxTotal,
                'total_amount' => $total,
                'status' => PmInvoice::STATUS_SENT,
                'sent_at' => now(),
                'invoice_type' => count($types) > 1 ? PmInvoice::TYPE_MIXED : $types[0],
                'billing_period' => $month,
                'description' => 'Final utility settlement for move-out case #'.$case->id,
            ]);
            foreach ($lines as $index => $line) {
                $invoice->items()->create($line + ['line_no' => $index + 1, 'pm_invoice_id' => $invoice->id]);
            }
            $invoice->refreshComputedStatus();
            \App\Services\Property\PropertyAccountingPostingService::postInvoiceIssued($invoice, $actorId ? User::query()->find($actorId) : null);
            $lockedCase->update(['final_utility_invoice_id' => $invoice->id, 'utilities_settled_at' => now()]);
            $this->offsetFromDeposit($lease, $invoice, $actorId);
            return $invoice;
        });
    }

    private function appendLine(array &$lines, string $type, string $label, float $previous, float $current, float $units, float $rate, float $fixed, string $taxType): void
    {
        $subtotal = round(max(0, $units * $rate + $fixed), 2);
        $taxPct = $taxType === 'vat_16' ? 16.0 : 0.0;
        $tax = round($subtotal * $taxPct / 100, 2);
        $lines[] = [
            'type' => $type,
            'description' => $label.': previous '.number_format($previous, 3).', current '.number_format($current, 3).', '.number_format($units, 3).' units × KES '.number_format($rate, 2).($fixed > 0 ? ' + fixed KES '.number_format($fixed, 2) : ''),
            'quantity' => 1,
            'unit_price' => $subtotal,
            'line_subtotal' => $subtotal,
            'discount_pct' => 0,
            'discount_amount' => 0,
            'tax_pct' => in_array($taxType, ['pass_through', 'exempt'], true) ? null : $taxPct,
            'tax_amount' => $tax,
            'line_total' => $subtotal + $tax,
            'source_type' => 'moveout_final_meter',
            'source_id' => null,
            'tax_type' => $taxType,
            'amount' => $subtotal + $tax,
        ];
    }

    private function offsetFromDeposit(PmLease $lease, PmInvoice $invoice, ?int $actorId): void
    {
        $remaining = (float) $invoice->amount;
        $lines = LeaseDepositLine::query()->where('pm_lease_id', $lease->id)->where('is_refundable', true)->orderBy('id')->get();
        foreach ($lines as $depositLine) {
            $claimed = (float) PmLeaseDepositDeduction::query()->where('lease_deposit_line_id', $depositLine->id)->whereIn('status', ['draft', 'approved'])->sum('amount');
            $available = max(0.0, round((float) $depositLine->paid_amount - $claimed, 2));
            $amount = min($remaining, $available);
            if ($amount <= 0) {
                continue;
            }
            $deduction = PmLeaseDepositDeduction::query()->create([
                'lease_deposit_line_id' => $depositLine->id,
                'pm_lease_id' => $lease->id,
                'pm_invoice_id' => $invoice->id,
                'amount' => $amount,
                'category' => 'utilities',
                'description' => 'Move-out utility offset · '.$invoice->invoice_no,
                'incurred_on' => $invoice->issue_date,
                'status' => 'approved',
                'created_by' => $actorId,
            ]);
            $property = $lease->units->firstWhere('id', (int) $invoice->property_unit_id)?->property;
            $offsetPayment = PmPayment::query()->create([
                'pm_tenant_id' => $lease->pm_tenant_id,
                'agent_user_id' => $property?->agent_user_id,
                'channel' => 'deposit_offset',
                'amount' => $amount,
                'paid_at' => $invoice->issue_date,
                'status' => PmPayment::STATUS_COMPLETED,
                'meta' => ['source' => 'lease_deposit_deduction', 'deduction_id' => $deduction->id, 'invoice_id' => $invoice->id],
            ]);
            app(PropertyPaymentSettlementService::class)->createAllocation($offsetPayment, $invoice, $amount, false, (int) $depositLine->id);
            $deduction->update(['pm_payment_id' => $offsetPayment->id]);
            $journal = app(PropertyJournalService::class);
            $journal->postBatch([
                'date' => $invoice->issue_date?->toDateString() ?? now()->toDateString(),
                'description' => 'Tenant deposit used against final utility invoice',
                'source_type' => 'pm_lease_deposit_deduction',
                'source_id' => (int) $deduction->id,
                'event_type' => 'utility_offset',
                'source_key' => 'pm_lease_deposit_deduction:'.$deduction->id.':utility_offset',
                'agent_user_id' => $property?->agent_user_id,
                'created_by' => $actorId,
                'posted_by' => $actorId,
            ], [
                ['account_id' => $journal->accountIdByCode('2200'), 'debit' => $amount, 'credit' => 0, 'reference' => (string) $invoice->invoice_no, 'property_id' => $property?->id, 'tenant_id' => $lease->pm_tenant_id, 'unit_id' => $invoice->property_unit_id, 'agent_user_id' => $property?->agent_user_id],
                ['account_id' => $journal->accountIdByCode('1200'), 'debit' => 0, 'credit' => $amount, 'reference' => (string) $invoice->invoice_no, 'property_id' => $property?->id, 'tenant_id' => $lease->pm_tenant_id, 'unit_id' => $invoice->property_unit_id, 'agent_user_id' => $property?->agent_user_id],
            ]);
            $remaining = round($remaining - $amount, 2);
            if ($remaining <= 0) {
                break;
            }
        }
        $invoice->refreshComputedStatus();
    }
}
