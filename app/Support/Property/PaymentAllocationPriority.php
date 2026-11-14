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

        return $invoiceType === PmInvoice::TYPE_RENT ? 2 : 1;
    }

    public static function apply(Builder $query, CarbonInterface $asOf): Builder
    {
        return $query
            ->orderByRaw('CASE WHEN due_date < ? THEN 0 WHEN invoice_type = ? THEN 2 ELSE 1 END', [
                $asOf->toDateString(),
                PmInvoice::TYPE_RENT,
            ])
            ->orderBy('due_date')
            ->orderBy('id');
    }
}
