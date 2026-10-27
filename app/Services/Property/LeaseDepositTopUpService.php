<?php

namespace App\Services\Property;

use App\Models\DepositDefinition;
use App\Models\PmLease;
use Illuminate\Support\Facades\Schema;

final class LeaseDepositTopUpService
{
    /** @return int number of outstanding deposit requests created */
    public function createForRentIncrease(PmLease $lease, float $newMonthlyRent, string $effectiveFrom): int
    {
        if (! Schema::hasTable('lease_deposit_lines') || $newMonthlyRent <= (float) $lease->monthly_rent) return 0;
        $lease->loadMissing(['units:id,property_id', 'depositLines']);
        $propertyId = (int) ($lease->units->first()?->property_id ?? 0);
        if ($propertyId <= 0) return 0;
        $definitions = DepositDefinition::query()->where('property_id', $propertyId)
            ->where('is_active', true)->where('amount_mode', DepositDefinition::MODE_PERCENT_RENT)->get();
        $created = 0;
        foreach ($definitions as $definition) {
            $exists = $lease->depositLines->contains(fn ($line) => (int) $line->deposit_definition_id === (int) $definition->id
                && data_get($line->meta, 'source') === 'rent_increase_top_up'
                && data_get($line->meta, 'effective_from') === $effectiveFrom);
            if ($exists) continue;
            $required = round($newMonthlyRent * (float) $definition->amount_value / 100, 2);
            $current = (float) $lease->depositLines->where('deposit_definition_id', $definition->id)->sum('expected_amount');
            $amount = round(max(0.0, $required - $current), 2);
            if ($amount <= 0.009) continue;
            $lease->depositLines()->create([
                'deposit_definition_id' => $definition->id,
                'deposit_key' => $definition->deposit_key,
                'label' => 'Rent increase top-up · '.$definition->label,
                'expected_amount' => $amount,
                'paid_amount' => 0,
                'balance_amount' => $amount,
                'is_refundable' => $definition->is_refundable,
                'refund_status' => 'not_refunded',
                'meta' => ['source' => 'rent_increase_top_up', 'effective_from' => $effectiveFrom, 'required_total' => $required],
            ]);
            $created++;
        }
        return $created;
    }
}
