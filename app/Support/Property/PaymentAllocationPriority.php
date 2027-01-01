<?php

namespace App\Support\Property;

use App\Models\PmInvoice;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

final class PaymentAllocationPriority
{
    public static function stage(?CarbonInterface $dueDate, string $invoiceType, CarbonInterface $asOf): int
    {
        if ($dueDate !== null && Carbon::parse($dueDate->toDateString())->lt(Carbon::parse($asOf->toDateString()))) {
            return 0;
        }

        return match ($invoiceType) {
            PmInvoice::TYPE_LATE_PAYMENT => 1,
            PmInvoice::TYPE_RENT => 3,
            default => 2,
        };
    }

    public static function apply(Builder $query, CarbonInterface $asOf): Builder
    {
        return $query
            ->orderByRaw("CASE
                WHEN COALESCE((SELECT p.payment_allocation_mode FROM properties p JOIN property_units u ON u.property_id = p.id WHERE u.id = pm_invoices.property_unit_id LIMIT 1), 'utilities_first') = 'oldest_due_first' THEN 0
                WHEN due_date < ? THEN 0
                WHEN invoice_type = 'late_payment' THEN 1
                WHEN COALESCE((SELECT p.payment_allocation_mode FROM properties p JOIN property_units u ON u.property_id = p.id WHERE u.id = pm_invoices.property_unit_id LIMIT 1), 'utilities_first') = 'rent_first' AND invoice_type = ? THEN 2
                WHEN COALESCE((SELECT p.payment_allocation_mode FROM properties p JOIN property_units u ON u.property_id = p.id WHERE u.id = pm_invoices.property_unit_id LIMIT 1), 'utilities_first') = 'rent_first' AND invoice_type IN ('water','electricity','garbage','service') THEN 3
                WHEN COALESCE((SELECT p.payment_allocation_mode FROM properties p JOIN property_units u ON u.property_id = p.id WHERE u.id = pm_invoices.property_unit_id LIMIT 1), 'utilities_first') = 'utilities_first' AND invoice_type IN ('water','electricity','garbage','service') THEN 2
                WHEN COALESCE((SELECT p.payment_allocation_mode FROM properties p JOIN property_units u ON u.property_id = p.id WHERE u.id = pm_invoices.property_unit_id LIMIT 1), 'utilities_first') = 'utilities_first' AND invoice_type = ? THEN 3
                ELSE 4 END", [
                $asOf->toDateString(),
                PmInvoice::TYPE_RENT,
                PmInvoice::TYPE_RENT,
            ])
            ->orderBy('due_date')
            ->orderBy('id');
    }
}
