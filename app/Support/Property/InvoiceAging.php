<?php

namespace App\Support\Property;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

final class InvoiceAging
{
    public static function overdueDays(?CarbonInterface $dueDate, CarbonInterface $asOf): int
    {
        if ($dueDate === null) {
            return 0;
        }

        $dueDay = Carbon::parse($dueDate->toDateString());
        $asOfDay = Carbon::parse($asOf->toDateString());

        return max(0, (int) $dueDay->diffInDays($asOfDay, false));
    }
}
