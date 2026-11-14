<?php

namespace Tests\Unit\Property;

use App\Support\Property\InvoiceAging;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class InvoiceAgingTest extends TestCase
{
    public function test_past_due_invoice_is_assigned_correct_overdue_days(): void
    {
        $this->assertSame(13, InvoiceAging::overdueDays(
            Carbon::parse('2026-11-01'),
            Carbon::parse('2026-11-14 15:30:00'),
        ));
    }

    public function test_current_and_future_due_dates_are_not_overdue(): void
    {
        $asOf = Carbon::parse('2026-11-14 15:30:00');

        $this->assertSame(0, InvoiceAging::overdueDays(Carbon::parse('2026-11-14'), $asOf));
        $this->assertSame(0, InvoiceAging::overdueDays(Carbon::parse('2026-11-15'), $asOf));
        $this->assertSame(0, InvoiceAging::overdueDays(null, $asOf));
    }
}
