<?php

namespace App\Console\Commands;

use App\Services\Property\RecurringPropertyExpenseService;
use Illuminate\Console\Command;

class PostRecurringPropertyExpenses extends Command
{
    protected $signature = 'accounting:post-recurring-property-expenses';

    protected $description = 'Post due recurring property expense allocations as balanced journals';

    public function handle(RecurringPropertyExpenseService $service): int
    {
        $result = $service->runDue();
        $this->info('Recurring property expenses: due='.$result['due'].', posted='.$result['posted'].', failed='.$result['failed'].'.');
        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
