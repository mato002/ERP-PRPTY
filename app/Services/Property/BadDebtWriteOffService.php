<?php

namespace App\Services\Property;

use App\Models\PmInvoice;
use App\Models\PmInvoiceEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class BadDebtWriteOffService
{
    private const BAD_DEBT_EXPENSE = '5301';
    private const ACCOUNTS_RECEIVABLE = '1200';

    public function writeOff(PmInvoice $invoice, float $amount, string $reason, User $actor): float
    {
        return DB::transaction(function () use ($invoice, $amount, $reason, $actor): float {
            $locked = PmInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            if ($locked->isCreditNote() || in_array((string) $locked->status, [PmInvoice::STATUS_DRAFT, PmInvoice::STATUS_CANCELLED], true)) {
                throw new RuntimeException('Only an issued invoice can be written off.');
            }

            $locked->syncAmountPaidFromAllocations();
            $balance = $locked->balanceFloat();
            $amount = round($amount, 2);
            if ($amount <= 0 || $amount > $balance + 0.009) {
                throw new RuntimeException('Write-off amount must be greater than zero and cannot exceed the current invoice balance.');
            }

            $locked->forceFill([
                'written_off_amount' => round((float) $locked->written_off_amount + $amount, 2),
                'written_off_at' => now(),
                'written_off_by' => (int) $actor->id,
                'write_off_reason' => trim($reason),
            ])->save();
            $locked->syncAmountPaidFromAllocations();
            $locked->loadMissing('unit.property');
            $property = $locked->unit?->property;
            $agentUserId = (int) ($locked->agent_user_id ?? $property?->agent_user_id ?? 0) ?: null;
            $eventKey = now()->format('YmdHisv').'-'.(int) $actor->id.'-'.substr(sha1($reason.'|'.$amount.'|'.random_int(1, PHP_INT_MAX)), 0, 8);

            $journal = app(PropertyJournalService::class);
            $journal->postBatch([
                'date' => now()->toDateString(),
                'description' => 'Bad debt write-off · '.$locked->invoice_no,
                'source_type' => 'pm_invoice',
                'source_id' => (int) $locked->id,
                'event_type' => 'bad_debt_writeoff_'.$eventKey,
                'source_key' => 'pm_invoice:'.$locked->id.':bad_debt_writeoff:'.$eventKey,
                'agent_user_id' => $agentUserId,
                'created_by' => (int) $actor->id,
                'posted_by' => (int) $actor->id,
            ], [
                [
                    'account_id' => $journal->accountIdByCode(self::BAD_DEBT_EXPENSE),
                    'debit' => $amount, 'credit' => 0, 'reference' => $locked->invoice_no,
                    'property_id' => $property?->id, 'tenant_id' => $locked->pm_tenant_id,
                    'unit_id' => $locked->property_unit_id, 'agent_user_id' => $agentUserId,
                ],
                [
                    'account_id' => $journal->accountIdByCode(self::ACCOUNTS_RECEIVABLE),
                    'debit' => 0, 'credit' => $amount, 'reference' => $locked->invoice_no,
                    'property_id' => $property?->id, 'tenant_id' => $locked->pm_tenant_id,
                    'unit_id' => $locked->property_unit_id, 'agent_user_id' => $agentUserId,
                ],
            ]);

            PmInvoiceEvent::record(
                (int) $locked->id,
                PmInvoiceEvent::EVENT_BAD_DEBT_WRITTEN_OFF,
                (int) $actor->id,
                'KES '.number_format($amount, 2).' written off as bad debt. Reason: '.trim($reason),
                ['amount' => $amount, 'reason' => trim($reason), 'balance_after' => $locked->fresh()->balanceFloat()],
            );

            return $amount;
        });
    }
}
