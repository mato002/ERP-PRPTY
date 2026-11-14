<?php

namespace Tests\Unit\Property;

use App\Models\PmInvoice;
use App\Support\Property\PaymentAllocationPriority;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class PaymentAllocationPriorityTest extends TestCase
{
    public function test_all_overdue_invoice_types_are_paid_before_current_invoices(): void
    {
        $asOf = Carbon::parse('2026-11-14');

        $this->assertSame(0, PaymentAllocationPriority::stage(Carbon::parse('2026-10-01'), PmInvoice::TYPE_WATER, $asOf));
        $this->assertSame(0, PaymentAllocationPriority::stage(Carbon::parse('2026-10-02'), PmInvoice::TYPE_RENT, $asOf));
    }

    public function test_current_utilities_are_paid_before_current_rent(): void
    {
        $asOf = Carbon::parse('2026-11-14');

        $this->assertSame(1, PaymentAllocationPriority::stage(Carbon::parse('2026-11-14'), PmInvoice::TYPE_WATER, $asOf));
        $this->assertSame(2, PaymentAllocationPriority::stage(Carbon::parse('2026-11-14'), PmInvoice::TYPE_RENT, $asOf));
    }
}
