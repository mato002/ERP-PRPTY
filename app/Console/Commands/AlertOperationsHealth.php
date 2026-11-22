<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AlertOperationsHealth extends Command
{
    protected $signature = 'ops:alert-health {--backlog=500 : Queue backlog alert threshold}';

    protected $description = 'Notify super-admin operators about failed jobs and sustained queue backlog.';

    public function handle(): int
    {
        if (! Schema::hasTable('ops_health_alerts')) {
            $this->error('Run migrations to create ops_health_alerts.');
            return self::FAILURE;
        }

        $failed = Schema::hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->count() : 0;
        try {
            $backlog = Queue::size('default') + Queue::size('high') + Queue::size('low');
        } catch (Throwable $e) {
            report($e);
            $backlog = null;
        }

        $conditions = [
            'failed_jobs' => $failed > 0 ? ['failed_jobs' => $failed] : null,
            'etims_failed_submissions' => Schema::hasTable('pm_etims_submissions')
                ? (($etimsFailed = (int) DB::table('pm_etims_submissions')->whereIn('status', ['failed', 'retryable'])->count()) > 0 ? ['failed_submissions' => $etimsFailed] : null)
                : null,
            'queue_backlog' => $backlog !== null && $backlog >= max(1, (int) $this->option('backlog'))
                ? ['pending_jobs' => $backlog, 'threshold' => max(1, (int) $this->option('backlog'))]
                : null,
        ];

        foreach ($conditions as $key => $details) {
            $existing = DB::table('ops_health_alerts')->where('alert_key', $key)->first();
            if ($details === null) {
                if ($existing && $existing->status !== 'resolved') {
                    DB::table('ops_health_alerts')->where('id', $existing->id)->update(['status' => 'resolved', 'last_seen_at' => now(), 'updated_at' => now()]);
                }
                continue;
            }

            $now = now();
            if ($existing) {
                DB::table('ops_health_alerts')->where('id', $existing->id)->update([
                    'status' => 'active', 'occurrences' => (int) $existing->occurrences + 1,
                    'details' => json_encode($details), 'last_seen_at' => $now, 'updated_at' => $now,
                ]);
            } else {
                DB::table('ops_health_alerts')->insert([
                    'alert_key' => $key, 'status' => 'active', 'occurrences' => 1,
                    'details' => json_encode($details), 'first_seen_at' => $now,
                    'last_seen_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $existing = DB::table('ops_health_alerts')->where('alert_key', $key)->first();
            }

            if ($existing && ($existing->last_notified_at === null || now()->diffInMinutes($existing->last_notified_at) >= 60)) {
                $this->notifyOperators($key, $details);
                DB::table('ops_health_alerts')->where('id', $existing->id)->update(['last_notified_at' => now(), 'updated_at' => now()]);
            }
        }

        $this->info("Operations health checked: failed_jobs={$failed}, queue_backlog=".($backlog === null ? 'unavailable' : $backlog).'.');
        return self::SUCCESS;
    }

    /** @param array<string, int> $details */
    private function notifyOperators(string $key, array $details): void
    {
        $admins = DB::table('users')->where('is_super_admin', true)->whereNotNull('email')->pluck('email')
            ->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL))->unique()->values()->all();
        $subject = '[Wispay operations] '.str_replace('_', ' ', $key).' alert';
        $body = "Wispay production health alert: {$key}\n\n".collect($details)->map(fn ($value, $name) => $name.': '.$value)->implode("\n")
            ."\n\nInspect the queue worker, php artisan queue:failed, and storage/logs/scheduler.log. This alert repeats at most once per hour while active.";

        if ($admins === []) {
            logger()->critical($subject, $details);
            return;
        }

        try {
            Mail::raw($body, function ($message) use ($admins, $subject): void {
                $message->to($admins)->subject($subject);
            });
        } catch (Throwable $e) {
            report($e);
            logger()->critical($subject.' (email delivery failed)', $details);
        }
    }
}
