<?php

namespace App\Services\Property;

use App\Models\PmLandlordCommissionInvoice;
use App\Models\PmLandlordPayoutItem;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Models\PmEtimsConnection;
use App\Services\Property\Integrations\EtimsSubmissionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

final class LandlordCommissionInvoiceService
{
    public function __construct(private readonly LandlordSettlementService $settlements) {}

    public function issueForPayoutItem(PmLandlordPayoutItem $item, int $agentUserId): ?PmLandlordCommissionInvoice
    {
        $agentUserId = AgentWorkspaceScope::currentAgentUserId() ?? $agentUserId;
        if ($item->line_type !== LandlordSettlementService::LINE_REMITTANCE || ! $item->property_id || ! preg_match('/^\d{4}-\d{2}$/', (string) $item->period_month)) return null;
        $month = Carbon::createFromFormat('Y-m', (string) $item->period_month);
        $settlement = $this->settlements->buildSettlement((int) $item->property_id, (int) $item->landlord_id, $month->copy()->startOfMonth(), $month->copy()->endOfMonth());
        if (($settlement['agreement']['commission_type'] ?? 'percentage') === 'fixed_amount') {
            return $this->issueForDirectCollectionSettlement((int) $item->property_id, (int) $item->landlord_id, (string) $item->period_month, $agentUserId);
        }
        $commission = round((float) $settlement['management_fee'], 2);
        if ($commission <= 0) return null;

        $invoice = DB::transaction(function () use ($item, $agentUserId, $commission, $settlement): PmLandlordCommissionInvoice {
            return PmLandlordCommissionInvoice::query()->firstOrCreate(
                ['payout_item_id' => (int) $item->id],
                [
                    'source_key' => 'payout:'.(int) $item->id,
                    'collection_mode' => 'agency_collects',
                    'agent_user_id' => $agentUserId,
                    'landlord_id' => (int) $item->landlord_id,
                    'property_id' => (int) $item->property_id,
                    'period_month' => (string) $item->period_month,
                    'invoice_no' => 'CM-'.$item->period_month.'-'.$item->property_id.'-'.$item->landlord_id,
                    'issue_date' => now()->toDateString(),
                    'commission_amount' => $commission,
                    'vat_rate' => (float) $settlement['management_vat_rate'],
                    'vat_amount' => (float) $settlement['management_vat'],
                    'total_amount' => round($commission + (float) $settlement['management_vat'], 2),
                    'currency' => 'KES',
                    'status' => 'issued',
                ],
            );
        });

        $connection = PmEtimsConnection::query()->where('agent_user_id', $agentUserId)->first();
        if ($connection) {
            try {
                app(EtimsSubmissionService::class)->prepareCommissionInvoice($invoice, $connection);
                if ($invoice->status === 'etims_blocked') $invoice->update(['status' => 'issued', 'etims_error' => null]);
            } catch (\Throwable $exception) {
                $invoice->update(['status' => 'etims_blocked', 'etims_error' => mb_substr($exception->getMessage(), 0, 1000)]);
            }
        }
        return $invoice->fresh();
    }

    public function issueForDirectCollectionSettlement(int $propertyId, int $landlordId, string $periodMonth, int $agentUserId): ?PmLandlordCommissionInvoice
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $periodMonth)) return null;
        $month = Carbon::createFromFormat('Y-m', $periodMonth);
        $settlement = $this->settlements->buildSettlement($propertyId, $landlordId, $month->copy()->startOfMonth(), $month->copy()->endOfMonth());
        $collectionMode = (string) ($settlement['agreement']['collection_mode'] ?? 'agency_collects');
        $commissionType = (string) ($settlement['agreement']['commission_type'] ?? 'percentage');
        if ($collectionMode !== 'landlord_collects' && $commissionType !== 'fixed_amount') return null;
        $commission = round((float) ($settlement['agreement']['management_fee'] ?? 0), 2);
        if ($commission <= 0) return null;
        $sourceKey = ($collectionMode === 'landlord_collects' ? 'direct:' : 'fixed:').$propertyId.':'.$landlordId.':'.$periodMonth;
        $invoiceSuffix = $collectionMode === 'landlord_collects' ? 'DIRECT' : 'RETAINER';
        $invoice = PmLandlordCommissionInvoice::query()->firstOrCreate(
            ['source_key' => $sourceKey],
            [
                'agent_user_id' => $agentUserId, 'landlord_id' => $landlordId, 'property_id' => $propertyId,
                'payout_item_id' => null, 'collection_mode' => $collectionMode, 'period_month' => $periodMonth,
                'invoice_no' => 'CM-'.$periodMonth.'-'.$propertyId.'-'.$landlordId.'-'.$invoiceSuffix,
                'issue_date' => now()->toDateString(), 'commission_amount' => $commission,
                'vat_rate' => (float) ($settlement['agreement']['management_vat_rate'] ?? 0),
                'vat_amount' => (float) ($settlement['agreement']['management_vat'] ?? 0),
                'total_amount' => round($commission + (float) ($settlement['agreement']['management_vat'] ?? 0), 2),
                'currency' => 'KES', 'status' => 'issued',
            ],
        );
        $fixedDebitExists = \App\Models\PmLandlordLedgerEntry::query()
            ->where('reference_type', 'landlord_fixed_commission_invoice')->where('reference_id', (int) $invoice->id)
            ->where('direction', \App\Models\PmLandlordLedgerEntry::DIRECTION_DEBIT)->whereNull('reversal_of_id')->exists();
        if (! $fixedDebitExists && $collectionMode === 'agency_collects' && $commissionType === 'fixed_amount') {
            $landlord = \App\Models\User::query()->findOrFail($landlordId);
            $property = \App\Models\Property::query()->findOrFail($propertyId);
            LandlordLedger::post(
                $landlord, \App\Models\PmLandlordLedgerEntry::DIRECTION_DEBIT,
                (float) $invoice->total_amount, 'Fixed monthly management retainer — '.$invoice->invoice_no,
                $property, 'landlord_fixed_commission_invoice', (int) $invoice->id,
            );
        }
        $connection = PmEtimsConnection::query()->where('agent_user_id', $agentUserId)->first();
        if ($connection && $invoice->status === 'issued') {
            try {
                app(EtimsSubmissionService::class)->prepareCommissionInvoice($invoice, $connection);
            } catch (\Throwable $exception) {
                $invoice->update(['status' => 'etims_blocked', 'etims_error' => mb_substr($exception->getMessage(), 0, 1000)]);
            }
        }
        return $invoice->fresh();
    }
}
