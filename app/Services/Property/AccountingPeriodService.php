<?php

namespace App\Services\Property;

use App\Models\AccountingPeriod;
use App\Models\Concerns\AgentWorkspaceScope;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class AccountingPeriodService
{
    /**
     * Create open periods for the current month and prior months (skips existing names).
     */
    public function openTrailingMonths(int $months = 1, ?int $agentUserId = null): int
    {
        $agentUserId ??= AgentWorkspaceScope::currentAgentUserId();
        $months = max(1, min(24, $months));
        $created = 0;
        $cursor = now()->startOfMonth();

        DB::transaction(function () use ($months, $agentUserId, &$created, $cursor) {
            for ($i = 0; $i < $months; $i++) {
                if ($this->openMonthIfMissing($cursor, $agentUserId)) {
                    $created++;
                }
                $cursor = $cursor->copy()->subMonth();
            }
        });

        return $created;
    }

    public function openMonthIfMissing(CarbonInterface $month, ?int $agentUserId = null): bool
    {
        $agentUserId ??= AgentWorkspaceScope::currentAgentUserId();
        $start = Carbon::parse($month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $name = $start->format('F Y');

        $exists = $this->periodNameQuery($name, $agentUserId)->exists();
        if ($exists) {
            return false;
        }

        AccountingPeriod::query()->create([
            'name' => $name,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'status' => AccountingPeriod::STATUS_OPEN,
            'agent_user_id' => $agentUserId,
        ]);

        return true;
    }

    /**
     * Ensure an open accounting period exists for the given date.
     * Missing months between the target date and today are created automatically.
     *
     * @throws \RuntimeException when the period exists but is closed or locked
     */
    public function ensureOpenPeriodCovering(CarbonInterface $date, ?int $agentUserId = null): AccountingPeriod
    {
        $agentUserId ??= AgentWorkspaceScope::currentAgentUserId();
        $agentUserId = ($agentUserId !== null && $agentUserId > 0) ? $agentUserId : null;
        $target = Carbon::parse($date)->startOfMonth();
        $today = now()->startOfMonth();
        $from = $target->lte($today) ? $target : $today;
        $months = min(24, max(1, $from->diffInMonths($today) + 1));

        $this->openTrailingMonths($months, $agentUserId);

        $open = $this->findOpenPeriodCovering($date, $agentUserId);
        if ($open) {
            return $open;
        }

        $period = $this->findPeriodCovering($date, $agentUserId);
        if ($period?->status === AccountingPeriod::STATUS_LOCKED) {
            throw new \RuntimeException('Cannot post into a locked accounting period.');
        }

        if ($period?->status === AccountingPeriod::STATUS_CLOSED) {
            throw new \RuntimeException(
                'The accounting period for '.$target->format('F Y').' is closed. Reopen it under Accounting → Controls → Periods before making this change.'
            );
        }

        throw new \RuntimeException(
            'Could not open the accounting period for '.$target->format('F Y').'.'
        );
    }

    public function findOpenPeriodCovering(CarbonInterface $date, ?int $agentUserId = null): ?AccountingPeriod
    {
        $agentUserId ??= AgentWorkspaceScope::currentAgentUserId();
        $dateString = Carbon::parse($date)->toDateString();

        return $this->coveringPeriodQuery($dateString, $agentUserId)
            ->where('status', AccountingPeriod::STATUS_OPEN)
            ->orderByRaw('agent_user_id is null asc')
            ->orderByDesc('id')
            ->first();
    }

    public function findPeriodCovering(CarbonInterface $date, ?int $agentUserId = null): ?AccountingPeriod
    {
        $agentUserId ??= AgentWorkspaceScope::currentAgentUserId();
        $dateString = Carbon::parse($date)->toDateString();

        return $this->coveringPeriodQuery($dateString, $agentUserId)
            ->orderByRaw('agent_user_id is null asc')
            ->orderByDesc('id')
            ->first();
    }

    private function coveringPeriodQuery(string $dateString, ?int $agentUserId)
    {
        return AccountingPeriod::query()
            ->whereDate('start_date', '<=', $dateString)
            ->whereDate('end_date', '>=', $dateString)
            ->where(function ($query) use ($agentUserId) {
                if ($agentUserId !== null && $agentUserId > 0) {
                    $owners = AgentWorkspaceScope::shouldApply()
                        ? (AgentWorkspaceScope::workspaceOwnerIds() ?: [$agentUserId])
                        : [$agentUserId];
                    $query->whereIn('agent_user_id', $owners);
                    return;
                }
                $query->whereNull('agent_user_id');
            });
    }

    private function periodNameQuery(string $name, ?int $agentUserId)
    {
        return AccountingPeriod::query()
            ->where('name', $name)
            ->when(
                $agentUserId !== null && $agentUserId > 0,
                fn ($query) => $query->where('agent_user_id', $agentUserId),
                fn ($query) => $query->whereNull('agent_user_id'),
            );
    }
}
