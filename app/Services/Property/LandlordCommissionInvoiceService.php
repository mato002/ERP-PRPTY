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
        $commission = round((float) $settlement['management_fee'], 2);
        if ($commission <= 0) return null;

        $invoice = DB::transaction(function () use ($item, $agentUserId, $commission, $settlement): PmLandlordCommissionInvoice {
            return PmLandlordCommissionInvoice::query()->firstOrCreate(
                ['payout_item_id' => (int) $item->id],
                [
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
}
