<?php

namespace App\Services\Property;

use App\Models\PmMaintenanceJob;
use App\Models\PmEzenPaymentVoucher;
use App\Models\PmAccountingEntry;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class MaintenanceSettlementPostingService
{
    /** Record landlord deductions per actual payment, safely supporting partial vouchers and retries. */
    public function post(PmMaintenanceJob $job, float $amount, string $sourceType, int $sourceId, ?Carbon $date = null, ?int $actorId = null): float
    {
        return DB::transaction(function () use ($job, $amount, $sourceType, $sourceId, $date, $actorId): float {
            $locked = PmMaintenanceJob::query()->lockForUpdate()->findOrFail($job->id);
            if ($locked->expense_borne_by !== 'landlord' || ! $locked->deduct_from_landlord || $amount <= 0) return 0.0;
            if (($locked->repair_policy ?? '') === 'agency_absorbs') return 0.0;
            if (($locked->repair_policy ?? '') === 'landlord_requires_approval' && ! $locked->landlord_approved_at) return 0.0;

            $alreadyPosted = DB::table('pm_landlord_ledger_entries')
                ->where('reference_type', $sourceType)->where('reference_id', $sourceId)
                ->where('direction', 'debit')->whereNull('reversal_of_id')->exists();
            if ($alreadyPosted) return 0.0;

            $limit = round((float) ($locked->actual_amount ?? $locked->quote_amount ?? 0), 2);
            $remaining = max(0, round($limit - (float) $locked->landlord_deducted_amount, 2));
            $deduct = min(round($amount, 2), $remaining);
            if ($deduct <= 0) return 0.0;

            $locked->loadMissing('request.unit.property');
            $property = $locked->request?->unit?->property;
            if (! $property instanceof Property) return 0.0;

            $postedShares = LandlordLedger::postMaintenanceSettlementShares(
                $property, $deduct, $sourceType, $sourceId,
                'Landlord-borne maintenance settlement for job #'.$locked->id,
                $date ?? now(), $actorId,
            );
            if ($postedShares === 0) return 0.0;
            $total = round((float) $locked->landlord_deducted_amount + $deduct, 2);
            $locked->forceFill([
                'landlord_deducted_amount' => $total,
                'landlord_deducted_at' => $total + 0.009 >= $limit ? ($date ?? now()) : null,
            ])->save();

            return $deduct;
        });
    }

    public function postVoucher(PmEzenPaymentVoucher $voucher, PmMaintenanceJob $job, float $amount, ?User $actor = null): float
    {
        $deducted = $this->post($job, $amount, 'maintenance_vendor_voucher', (int) $voucher->id,
            $voucher->txn_date ? Carbon::parse($voucher->txn_date)->startOfDay() : now(), $actor?->id);
        $this->postVoucherGl($voucher, $job, $amount, $actor);
        return $deducted;
    }

    public function postDirectSettlement(PmMaintenanceJob $job, float $amount, string $referenceType, int $referenceId, ?Carbon $date = null, ?int $actorId = null, float $whtAmount = 0): float
    {
        $deducted = $this->post($job, $amount, $referenceType, $referenceId, $date, $actorId);
        $job->loadMissing('request.unit.property');
        $property = $job->request?->unit?->property;
        if ($property && \Illuminate\Support\Facades\Schema::hasTable('accounting_journal_batches') && $amount > 0) {
            $journal = app(PropertyJournalService::class);
            $date = $date ?? now();
            $reference = 'MNT-'.$job->id;
            $wht = min(round($amount, 2), max(0, round($whtAmount, 2)));
            $cash = round($amount - $wht, 2);
            $lines = [
                ['account_id' => $journal->accountIdByCode('2300'), 'debit' => $amount, 'credit' => 0, 'reference' => $reference, 'property_id' => $property->id, 'agent_user_id' => $property->agent_user_id],
                ['account_id' => $journal->accountIdByCode('1100'), 'debit' => 0, 'credit' => $cash, 'reference' => $reference, 'property_id' => $property->id, 'agent_user_id' => $property->agent_user_id],
            ];
            if ($wht > 0) $lines[] = ['account_id' => $journal->accountIdByCode('2410'), 'debit' => 0, 'credit' => $wht, 'reference' => $reference, 'property_id' => $property->id, 'agent_user_id' => $property->agent_user_id];
            $journal->postBatch([
                'date' => $date->toDateString(), 'description' => 'Maintenance vendor direct settlement',
                'source_type' => 'pm_maintenance_job', 'source_id' => (int) $job->id,
                'event_type' => 'maintenance_vendor_payment', 'source_key' => 'pm_maintenance_job:'.$job->id.':maintenance_vendor_payment',
                'agent_user_id' => $property->agent_user_id, 'created_by' => $actorId, 'posted_by' => $actorId,
            ], $lines);
            $job->forceFill(['vendor_wht_rate' => round($amount > 0 ? $wht / $amount * 100 : 0, 2), 'vendor_wht_amount' => $wht])->save();
        }
        return $deducted;
    }

    private function postVoucherGl(PmEzenPaymentVoucher $voucher, PmMaintenanceJob $job, float $amount, ?User $actor): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('accounting_journal_batches') || $amount <= 0) return;
        $job->loadMissing('request.unit.property');
        $property = $job->request?->unit?->property;
        if (! $property) return;
        $wht = min(round($amount, 2), round((float) $voucher->wht_amount, 2));
        $net = round($amount - $wht, 2);
        $journal = app(PropertyJournalService::class);
        $lines = [
            ['account_id' => $journal->accountIdByCode('2300'), 'debit' => $amount, 'credit' => 0, 'reference' => $voucher->ezen_voucher_no, 'property_id' => $property->id, 'agent_user_id' => $property->agent_user_id],
            ['account_id' => $journal->accountIdByCode('1100'), 'debit' => 0, 'credit' => $net, 'reference' => $voucher->ezen_voucher_no, 'property_id' => $property->id, 'agent_user_id' => $property->agent_user_id],
        ];
        if ($wht > 0) $lines[] = ['account_id' => $journal->accountIdByCode('2410'), 'debit' => 0, 'credit' => $wht, 'reference' => $voucher->ezen_voucher_no, 'property_id' => $property->id, 'agent_user_id' => $property->agent_user_id];
        $journal->postBatch([
            'date' => $voucher->txn_date?->toDateString() ?? now()->toDateString(),
            'description' => 'Maintenance vendor voucher settlement',
            'source_type' => 'pm_ezen_payment_voucher', 'source_id' => (int) $voucher->id,
            'event_type' => 'maintenance_vendor_payment',
            'source_key' => 'pm_ezen_payment_voucher:'.$voucher->id.':maintenance_vendor_payment',
            'agent_user_id' => $property->agent_user_id,
            'created_by' => $actor?->id, 'posted_by' => $actor?->id,
        ], $lines);
        $job->forceFill([
            'vendor_wht_rate' => (float) $voucher->wht_rate,
            'vendor_wht_amount' => round((float) $job->vendor_wht_amount + $wht, 2),
        ])->save();

        $date = $voucher->txn_date?->toDateString() ?? now()->toDateString();
        $entries = [
            ['account_name' => 'Accounts Payable', 'category' => PmAccountingEntry::CATEGORY_LIABILITY, 'entry_type' => PmAccountingEntry::TYPE_DEBIT, 'amount' => $amount, 'source_key' => 'maintenance_payment_ap:'.$voucher->id],
            ['account_name' => 'Cash / Bank', 'category' => PmAccountingEntry::CATEGORY_ASSET, 'entry_type' => PmAccountingEntry::TYPE_CREDIT, 'amount' => $net, 'source_key' => 'maintenance_payment_cash:'.$voucher->id],
        ];
        if ($wht > 0) $entries[] = ['account_name' => 'Withholding Tax Payable', 'category' => PmAccountingEntry::CATEGORY_LIABILITY, 'entry_type' => PmAccountingEntry::TYPE_CREDIT, 'amount' => $wht, 'source_key' => 'maintenance_payment_wht:'.$voucher->id];
        $first = null;
        foreach ($entries as $entry) {
            $record = PmAccountingEntry::query()->firstOrCreate(['source_key' => $entry['source_key']], [
                'entry_date' => $date, 'property_id' => $property->id, 'recorded_by_user_id' => $actor?->id,
                'account_name' => $entry['account_name'], 'category' => $entry['category'], 'entry_type' => $entry['entry_type'],
                'amount' => $entry['amount'], 'reference' => (string) $voucher->ezen_voucher_no,
                'description' => 'Maintenance vendor voucher settlement',
            ]);
            $first ??= $record;
        }
        $voucher->forceFill(['pm_accounting_entry_id' => $first?->id, 'link_status' => PmEzenPaymentVoucher::LINK_EXPENSE])->save();
    }
}
