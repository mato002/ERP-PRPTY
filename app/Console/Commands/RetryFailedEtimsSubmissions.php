<?php

namespace App\Console\Commands;

use App\Models\PmEtimsSubmission;
use App\Services\Property\Integrations\EtimsSubmissionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class RetryFailedEtimsSubmissions extends Command
{
    protected $signature = 'etims:retry-failed {--limit=50 : Maximum submissions per run}';

    protected $description = 'Retry failed eTIMS submissions with a stable provider idempotency key and bounded attempts.';

    public function handle(EtimsSubmissionService $service): int
    {
        if (! Schema::hasTable('pm_etims_submissions')) return self::SUCCESS;
        $rows = PmEtimsSubmission::query()
            ->where('status', PmEtimsSubmission::STATUS_FAILED)
            ->where('attempts', '<', 4)
            ->where('updated_at', '<=', now()->subMinutes(15))
            ->orderBy('updated_at')
            ->limit(max(1, min(200, (int) $this->option('limit'))))
            ->get();
        $success = $failed = 0;
        foreach ($rows as $row) {
            try {
                // The submission record's idempotency key is intentionally kept
                // stable for provider-side duplicate suppression on retries.
                $result = $service->submit($row);
                if (in_array($result->status, [PmEtimsSubmission::STATUS_SUBMITTED, PmEtimsSubmission::STATUS_SIMULATED], true)) $success++;
                else $failed++;
            } catch (Throwable $e) {
                report($e);
                DB::table('ops_health_alerts')->where('alert_key', 'etims_retry_errors')->update([
                    'status' => 'active', 'occurrences' => DB::raw('occurrences + 1'),
                    'details' => json_encode(['submission_id' => $row->id, 'error' => mb_substr($e->getMessage(), 0, 500)]),
                    'last_seen_at' => now(), 'updated_at' => now(),
                ]);
                $failed++;
            }
        }

        $this->info("eTIMS retries: succeeded={$success}, unresolved={$failed}.");
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
