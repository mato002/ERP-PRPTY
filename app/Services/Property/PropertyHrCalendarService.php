<?php

namespace App\Services\Property;

use App\Models\StaffHoliday;
use App\Models\StaffLeaveEntitlement;
use App\Models\User;
use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class PropertyHrCalendarService
{
    public function holidays(User $actor, Carbon $start, Carbon $end): Collection
    {
        $ownerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $actor->id];

        return StaffHoliday::query()->whereIn('agent_user_id', $ownerIds)->where('is_enabled', true)
            ->whereBetween('holiday_date', [$start->toDateString(), $end->toDateString()])
            ->get()->groupBy(fn (StaffHoliday $holiday) => $holiday->holiday_date->toDateString());
    }

    public function workingDays(User $actor, Carbon $start, Carbon $end): int
    {
        $holidays = $this->holidays($actor, $start, $end)->keys()->flip();
        $days = 0;
        for ($date = $start->copy()->startOfDay(); $date->lte($end->copy()->startOfDay()); $date->addDay()) {
            if (! $date->isWeekend() && ! $holidays->has($date->toDateString())) $days++;
        }

        return $days;
    }

    public function accruedDays(StaffLeaveEntitlement $entitlement, Carbon $asOf): float
    {
        $annual = max(0, (float) $entitlement->entitled_days);
        if ($entitlement->accrual_method !== 'monthly') return $annual;
        $yearStart = Carbon::create((int) $entitlement->year, 1, 1)->startOfDay();
        $accrualStart = $entitlement->accrual_start_date?->copy()->startOfDay() ?? $yearStart;
        $accrualStart = $accrualStart->max($yearStart);
        $yearEnd = $yearStart->copy()->endOfYear();
        $effectiveDate = $asOf->copy()->startOfDay()->min($yearEnd);
        if ($effectiveDate->lt($accrualStart)) return 0.0;
        $months = min(12, $accrualStart->copy()->startOfMonth()->diffInMonths($effectiveDate->copy()->startOfMonth()) + 1);

        return round($annual * $months / 12, 2);
    }
}
