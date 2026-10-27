<?php

namespace App\Console\Commands;

use App\Models\PmMessage;
use App\Services\Property\PropertyCommunicationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class DispatchScheduledCommunications extends Command
{
    protected $signature = 'communications:dispatch-scheduled {--limit=100 : Max messages per module per run}';

    protected $description = 'Release due scheduled property communications messages';

    public function handle(
        PropertyCommunicationService $propertyCommunications,
    ): int {
        $limit = max(1, (int) $this->option('limit'));
        if (! \App\Models\PropertyPortalSetting::isScheduledDispatchAutomationEnabled()) {
            $this->info('Scheduled campaign dispatch is off (Communications → Schedules). Skipping.');

            return self::SUCCESS;
        }
        $property = ['released' => 0, 'skipped' => 0, 'failed' => 0];

        if (Schema::hasTable('pm_messages')) {
            $property = $propertyCommunications->releaseDueScheduledMessages($limit);
        }

        $this->info(sprintf(
            'Property: released=%d skipped=%d failed=%d',
            $property['released'],
            $property['skipped'],
            $property['failed'],
        ));

        return self::SUCCESS;
    }
}
