<?php

namespace App\Services\Property;

use App\Models\PmLease;
use Carbon\Carbon;

final class LeaseRentScheduleService
{
    /** Calculate rent due for the lease's occupied dates in a billing month. */
    public function amountForBillingMonth(PmLease $lease, Carbon $monthStart, Carbon $monthEnd): float
    {
        $from = $monthStart->copy()->startOfMonth();
        $to = $monthEnd->copy()->endOfDay();
        if ($lease->start_date && $lease->start_date->gt($from)) {
            $from = $lease->start_date->copy()->startOfDay();
        }
        if ($lease->end_date && $lease->end_date->lt($to)) {
            $to = $lease->end_date->copy()->endOfDay();
        }
        $pendingMoveout = $lease->moveoutCases()
            ->whereIn('status', ['open', 'checkout', 'deposit_clearance'])
            ->orderBy('vacate_on')->first();
        if ($pendingMoveout && $pendingMoveout->vacate_on->lt($to)) {
            $to = $pendingMoveout->vacate_on->copy()->endOfDay();
        }
        if ($from->gt($to)) {
            return 0.0;
        }

        $terms = $lease->rentTerms()->get();
        $sum = 0.0;
        for ($date = $from->copy()->startOfDay(); $date->lte($to); $date->addDay()) {
            $term = $terms->last(fn ($row) => $row->effective_from->lte($date)
                && (! $row->effective_to || $row->effective_to->gte($date)));
            $monthly = (float) ($term?->monthly_rent ?? $lease->monthly_rent);
            $discount = $term
                ? min($monthly, (float) $term->discount_amount + ($monthly * (float) $term->discount_percent / 100))
                : 0.0;
            $dailyRent = max(0.0, $monthly - $discount) / $date->daysInMonth;
            $sum += $dailyRent;
        }

        return round($sum, 2);
    }
}
