<?php

namespace App\Services\Property;

use App\Models\AccountingJournalBatch;
use App\Models\AccountingJournalLine;
use App\Models\AccountingPeriod;
use App\Models\AccountingChartAccount;
use App\Models\PmAccountingEntry;
use App\Models\PmLease;
use App\Models\Property;
use App\Models\PropertyExpenseAllocationRule;
use App\Models\PropertyUnit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final class RecurringPropertyExpenseService
{
    /** @return array{due:int,posted:int,failed:int} */
    public function runDue(?Carbon $today = null): array
    {
        $today ??= now();
        $ruleIds = PropertyExpenseAllocationRule::query()->where('is_active', true)
            ->whereDate('next_run_on', '<=', $today->toDateString())->orderBy('next_run_on')->pluck('id');
        $result = ['due' => $ruleIds->count(), 'posted' => 0, 'failed' => 0];
        foreach ($ruleIds as $ruleId) {
            try {
                for ($catchUp = 0; $catchUp < 120; $catchUp++) {
                    $rule = PropertyExpenseAllocationRule::query()->find((int) $ruleId);
                    if (! $rule || ! $rule->is_active || $rule->next_run_on->gt($today->toDateString())) {
                        break;
                    }
                    if ($this->postRule((int) $ruleId, $today)) {
                        $result['posted']++;
                    }
                }
            } catch (\Throwable $e) {
                $result['failed']++;
                Log::error('Recurring property expense allocation failed', ['rule_id' => (int) $ruleId, 'error' => $e->getMessage()]);
            }
        }
        return $result;
    }

    private function postRule(int $ruleId, Carbon $today): bool
    {
        return DB::transaction(function () use ($ruleId, $today): bool {
            $rule = PropertyExpenseAllocationRule::query()->whereKey($ruleId)->lockForUpdate()->firstOrFail();
            if (! $rule->is_active || $rule->next_run_on->gt($today->toDateString())) {
                return false;
            }
            $entryDate = $rule->next_run_on->copy();
            $sourceKey = 'recurring_property_expense:'.$rule->id.':'.$entryDate->format('Ymd');
            if (AccountingJournalBatch::query()->where('source_key', $sourceKey)->exists()) {
                $this->advanceRule($rule);
                return false;
            }

            $propertyIds = collect($rule->property_ids ?? [])->map(fn ($id) => (int) $id)->unique()->values();
            $properties = Property::query()->withoutGlobalScopes()->whereIn('id', $propertyIds)->get()->keyBy('id');
            if ($properties->count() !== $propertyIds->count() || $properties->contains(fn (Property $property) => (int) $property->agent_user_id !== (int) $rule->agent_user_id)) {
                throw new RuntimeException('The saved property list no longer belongs to this workspace. Update or deactivate this rule.');
            }

            $weights = [];
            $areaUnits = [];
            foreach ($properties as $property) {
                $weights[(int) $property->id] = match ((string) $rule->basis) {
                    'units' => (float) PropertyUnit::query()->where('property_id', $property->id)
                        ->whereHas('leases', fn ($q) => $q->where('status', PmLease::STATUS_ACTIVE))->count(),
                    'area' => (float) ($property->net_lettable_area ?: $property->gross_lettable_area ?: 0),
                    default => 1.0,
                };
                if ($rule->basis === 'area') {
                    $areaUnits[] = strtolower(trim((string) $property->area_unit));
                }
            }
            if ($rule->basis === 'area' && (in_array('', $areaUnits, true) || count(array_unique($areaUnits)) !== 1)) {
                throw new RuntimeException('All properties in an area allocation must have lettable area recorded in the same unit.');
            }
            if (array_sum($weights) <= 0 || collect($weights)->contains(fn ($weight) => $weight <= 0)) {
                throw new RuntimeException('Every selected property needs a positive allocation weight.');
            }

            $ownerIds = [$rule->agent_user_id];
            $accounts = AccountingChartAccount::query()->whereIn('id', [$rule->expense_account_id, $rule->offset_account_id])
                ->where(function ($q) use ($ownerIds): void {
                    $q->whereNull('agent_user_id')->orWhereIn('agent_user_id', $ownerIds);
                })->get()->keyBy('id');
            if ($accounts->count() !== 2 || $accounts->get((int) $rule->expense_account_id)?->is_active !== true || $accounts->get((int) $rule->offset_account_id)?->is_active !== true) {
                throw new RuntimeException('The saved accounts are missing, inactive, or outside this workspace.');
            }
            $period = AccountingPeriod::query()->where(function ($q) use ($ownerIds): void {
                $q->whereNull('agent_user_id')->orWhereIn('agent_user_id', $ownerIds);
            })->whereDate('start_date', '<=', $entryDate->toDateString())->whereDate('end_date', '>=', $entryDate->toDateString())
                ->orderByDesc('id')->first();
            if ($period && in_array((string) $period->status, [AccountingPeriod::STATUS_CLOSED, AccountingPeriod::STATUS_LOCKED], true)) {
                throw new RuntimeException('The accounting period for '.$entryDate->format('Y-m-d').' is locked or closed.');
            }

            $shares = $this->allocateCents((int) round((float) $rule->amount * 100), $weights);
            $batch = AccountingJournalBatch::query()->create([
                'date' => $entryDate->toDateString(),
                'description' => (string) $rule->name.' (recurring shared expense)',
                'source_type' => 'manual',
                'source_id' => (int) $rule->id,
                'event_type' => 'recurring_expense',
                'source_key' => $sourceKey,
                'status' => AccountingJournalBatch::STATUS_POSTED,
                'agent_user_id' => (int) $rule->agent_user_id,
                'created_by' => (int) ($rule->created_by ?: $rule->agent_user_id),
                'posted_by' => (int) ($rule->created_by ?: $rule->agent_user_id),
                'posted_at' => now(),
            ]);
            foreach ($shares as $propertyId => $amount) {
                $this->writeLine($batch, $rule, $accounts->get((int) $rule->expense_account_id), (int) $propertyId, $amount, true, $sourceKey);
            }
            $this->writeLine($batch, $rule, $accounts->get((int) $rule->offset_account_id), null, (float) $rule->amount, false, $sourceKey);
            $this->advanceRule($rule);
            return true;
        });
    }

    /** @param array<int, float> $weights
     *  @return array<int, float>
     */
    private function allocateCents(int $cents, array $weights): array
    {
        $weightTotal = array_sum($weights);
        $raw = [];
        foreach ($weights as $propertyId => $weight) {
            $raw[$propertyId] = $cents * $weight / $weightTotal;
        }
        $allocated = array_map('intval', array_map('floor', $raw));
        $remainder = $cents - array_sum($allocated);
        $indices = array_keys($raw);
        usort($indices, fn ($a, $b) => ($raw[$b] - floor($raw[$b])) <=> ($raw[$a] - floor($raw[$a])));
        foreach ($indices as $propertyId) {
            if ($remainder <= 0) break;
            $allocated[$propertyId]++;
            $remainder--;
        }
        return array_map(fn (int $amount) => $amount / 100, $allocated);
    }

    private function writeLine(AccountingJournalBatch $batch, PropertyExpenseAllocationRule $rule, AccountingChartAccount $account, ?int $propertyId, float $amount, bool $debit, string $sourceKey): void
    {
        $memo = (string) $rule->name.($propertyId ? ' — property allocation' : ' — recurring offset');
        AccountingJournalLine::query()->create([
            'batch_id' => $batch->id,
            'account_id' => $account->id,
            'accounting_chart_account_id' => $account->id,
            'debit' => $debit ? $amount : 0,
            'credit' => $debit ? 0 : $amount,
            'memo' => $memo,
            'reference' => $sourceKey,
            'property_id' => $propertyId,
            'agent_user_id' => $rule->agent_user_id,
        ]);
        PmAccountingEntry::query()->create([
            'property_id' => $propertyId,
            'recorded_by_user_id' => $rule->created_by ?: $rule->agent_user_id,
            'entry_date' => $batch->date->toDateString(),
            'account_name' => (string) $account->name,
            'category' => (string) (($account->type ?: $account->account_type) ?: PmAccountingEntry::CATEGORY_EXPENSE),
            'entry_type' => $debit ? PmAccountingEntry::TYPE_DEBIT : PmAccountingEntry::TYPE_CREDIT,
            'amount' => $amount,
            'reference' => $sourceKey,
            'description' => (string) $batch->description,
            'source_key' => 'recurring_property_expense',
        ]);
    }

    private function advanceRule(PropertyExpenseAllocationRule $rule): void
    {
        $rule->last_run_at = now();
        $rule->next_run_on = $rule->next_run_on->copy()->addMonthNoOverflow();
        $rule->save();
    }
}
