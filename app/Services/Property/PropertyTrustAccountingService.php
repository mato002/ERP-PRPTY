<?php

namespace App\Services\Property;

use App\Models\AccountingJournalBatch;
use App\Models\AccountingChartAccount;
use App\Models\PmLandlordPayout;
use App\Models\PmPayment;
use App\Models\PmTenantDeposit;
use Carbon\Carbon;
use RuntimeException;

class PropertyTrustAccountingService
{
    private const ACC_CASH_BANK = '1100';
    private const ACC_AR = '1200';
    private const ACC_LANDLORD_CLEARING = '1300';
    private const ACC_LANDLORD_PAYABLE = '2100';
    private const ACC_TENANT_DEPOSIT_LIABILITY = '2200';
    private const ACC_MANAGEMENT_FEE_INCOME = '4200';

    public static function periodManagementFeeSourceKey(int $propertyId, int $landlordId, string $periodMonth): string
    {
        return 'landlord_fee:'.$propertyId.':'.$landlordId.':'.$periodMonth;
    }

    public function periodManagementFeePosted(int $propertyId, int $landlordId, string $periodMonth): bool
    {
        return AccountingJournalBatch::query()
            ->where('source_type', 'landlord_settlement')
            ->where('event_type', 'period_management_fee')
            ->where('source_key', self::periodManagementFeeSourceKey($propertyId, $landlordId, $periodMonth))
            ->where('status', AccountingJournalBatch::STATUS_POSTED)
            ->exists();
    }

    public function postPeriodManagementFee(
        int $propertyId,
        int $landlordId,
        string $periodMonth,
        float $feeAmount,
        int $agentUserId,
        ?int $actorId = null,
        ?string $propertyName = null,
    ): void {
        if ($feeAmount <= 0) {
            throw new RuntimeException('Management fee amount must be greater than zero.');
        }

        $sourceKey = self::periodManagementFeeSourceKey($propertyId, $landlordId, $periodMonth);
        if ($this->periodManagementFeePosted($propertyId, $landlordId, $periodMonth)) {
            throw new RuntimeException('Management fees already posted for this period.');
        }

        $journal = app(PropertyJournalService::class);
        $reference = 'LFEE-'.$propertyId.'-'.$periodMonth;
        $label = $propertyName !== null && $propertyName !== '' ? $propertyName : 'Property '.$propertyId;

        $journal->postBatch([
            'date' => Carbon::createFromFormat('Y-m', $periodMonth)?->endOfMonth()->toDateString() ?? now()->toDateString(),
            'description' => 'Period management fee — '.$label.' ('.$periodMonth.')',
            'source_type' => 'landlord_settlement',
            'source_id' => $propertyId,
            'event_type' => 'period_management_fee',
            'source_key' => $sourceKey,
            'agent_user_id' => $agentUserId,
            'created_by' => $actorId,
            'posted_by' => $actorId,
        ], [
            [
                'account_id' => $journal->accountIdByCode(self::ACC_LANDLORD_CLEARING),
                'debit' => $feeAmount,
                'credit' => 0,
                'reference' => $reference,
                'property_id' => $propertyId,
                'agent_user_id' => $agentUserId,
            ],
            [
                'account_id' => $journal->accountIdByCode(self::ACC_MANAGEMENT_FEE_INCOME),
                'debit' => 0,
                'credit' => $feeAmount,
                'reference' => $reference,
                'property_id' => $propertyId,
                'agent_user_id' => $agentUserId,
            ],
        ]);
    }

    public function postLandlordPayout(PmLandlordPayout $payout, ?int $actorId = null): void
    {
        if ((float) $payout->total_amount <= 0) {
            throw new RuntimeException('Payout amount must be positive.');
        }

        $alreadyPosted = AccountingJournalBatch::query()
            ->where('source_type', 'pm_landlord_payout')->where('source_id', (int) $payout->id)
            ->where('event_type', 'landlord_payout_paid')->where('status', AccountingJournalBatch::STATUS_POSTED)->exists();
        if ($alreadyPosted) return;

        $trust = $this->balances((int) $payout->agent_user_id, Carbon::parse($payout->paid_at ?? now()));
        if ($trust['cash_available_after_deposits'] + 0.009 < (float) $payout->total_amount) {
            throw new RuntimeException(
                'Payout blocked: cash available after ring-fencing tenant deposits is KES '
                .number_format($trust['cash_available_after_deposits'], 2).'. Tenant deposit funds cannot be used for landlord payouts.'
            );
        }

        $journal = app(PropertyJournalService::class);
        $journal->postBatch([
            'date' => optional($payout->paid_at)->toDateString() ?? now()->toDateString(),
            'description' => 'Landlord payout paid',
            'source_type' => 'pm_landlord_payout',
            'source_id' => (int) $payout->id,
            'event_type' => 'landlord_payout_paid',
            'source_key' => 'pm_landlord_payout:'.$payout->id.':paid',
            'agent_user_id' => $payout->agent_user_id,
            'created_by' => $actorId ?? $payout->created_by,
            'posted_by' => $actorId ?? $payout->approved_by,
        ], [
            [
                'account_id' => $journal->accountIdByCode(self::ACC_LANDLORD_PAYABLE),
                'debit' => (float) $payout->total_amount,
                'credit' => 0,
                'reference' => 'LPO-'.$payout->id,
                'agent_user_id' => $payout->agent_user_id,
            ],
            [
                'account_id' => $journal->accountIdByCode(self::ACC_CASH_BANK),
                'debit' => 0,
                'credit' => (float) $payout->total_amount,
                'reference' => 'LPO-'.$payout->id,
                'agent_user_id' => $payout->agent_user_id,
            ],
        ]);
    }

    /** @return array{cash_and_bank:float,landlord_payable:float,tenant_deposit_liability:float,cash_available_after_deposits:float,agency_earned_revenue:float} */
    public function balances(int $agentUserId, ?Carbon $asAt = null): array
    {
        $asAt ??= now();
        if ($agentUserId <= 0 || ! \Illuminate\Support\Facades\Schema::hasTable('accounting_journal_lines')) {
            return ['cash_and_bank' => 0.0, 'landlord_payable' => 0.0, 'tenant_deposit_liability' => 0.0, 'cash_available_after_deposits' => 0.0, 'agency_earned_revenue' => 0.0];
        }

        $accountIds = AccountingChartAccount::query()
            ->where(function ($query) use ($agentUserId): void {
                $query->whereNull('agent_user_id')->orWhere('agent_user_id', $agentUserId);
            })
            ->where(function ($query): void {
                $query->where('code', '1100')->orWhere('is_cash_account', true);
            })
            ->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $base = \Illuminate\Support\Facades\DB::table('accounting_journal_lines as line')
            ->join('accounting_journal_batches as batch', 'batch.id', '=', 'line.batch_id')
            ->where('batch.agent_user_id', $agentUserId)
            ->where('batch.status', AccountingJournalBatch::STATUS_POSTED)
            ->whereDate('batch.date', '<=', $asAt->toDateString());

        $cash = $accountIds === [] ? 0.0 : (float) (clone $base)->whereIn('line.account_id', $accountIds)
            ->selectRaw('COALESCE(SUM(line.debit - line.credit), 0) as balance')->value('balance');
        $liabilityForCode = function (string $code) use ($base): float {
            return (float) (clone $base)
                ->join('accounting_chart_accounts as account', 'account.id', '=', 'line.account_id')
                ->where('account.code', $code)
                ->selectRaw('COALESCE(SUM(line.credit - line.debit), 0) as balance')->value('balance');
        };
        $landlordPayable = round($liabilityForCode(self::ACC_LANDLORD_PAYABLE), 2);
        $depositLiability = round($liabilityForCode(self::ACC_TENANT_DEPOSIT_LIABILITY), 2);
        $income = (float) (clone $base)
            ->join('accounting_chart_accounts as income_account', 'income_account.id', '=', 'line.account_id')
            ->whereIn('income_account.account_type', ['income'])
            ->whereDate('batch.date', '>=', $asAt->copy()->startOfMonth()->toDateString())
            ->selectRaw('COALESCE(SUM(line.credit - line.debit), 0) as balance')->value('balance');

        return [
            'cash_and_bank' => round($cash, 2),
            'landlord_payable' => $landlordPayable,
            'tenant_deposit_liability' => $depositLiability,
            'cash_available_after_deposits' => round(max(0.0, $cash - $depositLiability), 2),
            'agency_earned_revenue' => round($income, 2),
        ];
    }

    public function postTenantDepositReceived(PmTenantDeposit $deposit, ?int $actorId = null, ?int $cashAccountId = null): void
    {
        $this->postTenantDeposit($deposit, 'deposit_received', [
            'debit_code' => self::ACC_CASH_BANK,
            'credit_code' => self::ACC_TENANT_DEPOSIT_LIABILITY,
            'description' => 'Tenant deposit received',
            'actor_id' => $actorId,
            'cash_account_id' => $cashAccountId,
        ]);
    }

    public function postTenantDepositUsed(PmTenantDeposit $deposit, PmPayment $payment, ?int $actorId = null): void
    {
        $this->postTenantDeposit($deposit, 'deposit_used', [
            'debit_code' => self::ACC_TENANT_DEPOSIT_LIABILITY,
            'credit_code' => self::ACC_AR,
            'description' => 'Tenant deposit used against receivable',
            'actor_id' => $actorId,
            'reference' => 'PAY-'.$payment->id,
        ]);
    }

    public function postTenantDepositRefund(PmTenantDeposit $deposit, ?int $actorId = null): void
    {
        $this->postTenantDeposit($deposit, 'deposit_refund', [
            'debit_code' => self::ACC_TENANT_DEPOSIT_LIABILITY,
            'credit_code' => self::ACC_CASH_BANK,
            'description' => 'Tenant deposit refunded',
            'actor_id' => $actorId,
        ]);

        app(LandlordDepositRefundSettlementService::class)->postDeductionForDepositRefund($deposit, $actorId);
    }

    /**
     * @param array<string,mixed> $config
     */
    private function postTenantDeposit(PmTenantDeposit $deposit, string $eventType, array $config): void
    {
        if ((float) $deposit->amount <= 0) {
            throw new RuntimeException('Deposit amount must be positive.');
        }

        $journal = app(PropertyJournalService::class);
        $reference = (string) ($config['reference'] ?? ('DEP-'.$deposit->id));
        $journal->postBatch([
            'date' => now()->toDateString(),
            'description' => (string) $config['description'],
            'source_type' => 'pm_tenant_deposit',
            'source_id' => (int) $deposit->id,
            'event_type' => $eventType,
            'source_key' => 'pm_tenant_deposit:'.$deposit->id.':'.$eventType,
            'agent_user_id' => $deposit->agent_user_id,
            'created_by' => $config['actor_id'] ?? null,
            'posted_by' => $config['actor_id'] ?? null,
        ], [
            [
                'account_id' => ((int) ($config['cash_account_id'] ?? 0) > 0 && ($config['debit_code'] ?? '') === self::ACC_CASH_BANK)
                    ? (int) $config['cash_account_id']
                    : $journal->accountIdByCode((string) $config['debit_code']),
                'debit' => (float) $deposit->amount,
                'credit' => 0,
                'reference' => $reference,
                'tenant_id' => $deposit->tenant_id,
                'agent_user_id' => $deposit->agent_user_id,
            ],
            [
                'account_id' => $journal->accountIdByCode((string) $config['credit_code']),
                'debit' => 0,
                'credit' => (float) $deposit->amount,
                'reference' => $reference,
                'tenant_id' => $deposit->tenant_id,
                'agent_user_id' => $deposit->agent_user_id,
            ],
        ]);
    }
}

