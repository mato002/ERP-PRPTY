<?php

namespace App\Console\Commands;

use App\Models\Concerns\AgentWorkspaceScope;
use App\Services\Property\WorkspaceReportCatalog;
use App\Services\Property\WorkspaceSettlementReportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SendScheduledPropertyReports extends Command
{
    protected $signature = 'property:send-scheduled-reports {--limit=100}';
    protected $description = 'Email due saved property reports to their configured agency staff recipients.';

    public function handle(WorkspaceReportCatalog $catalog): int
    {
        if (! Schema::hasTable('pm_scheduled_reports')) return self::SUCCESS;
        $due = DB::table('pm_scheduled_reports')->where('active', true)->where('next_run_at', '<=', now())->orderBy('next_run_at')->limit(max(1, (int) $this->option('limit')))->get();
        foreach ($due as $schedule) {
            $locked = DB::table('pm_scheduled_reports')->where('id', $schedule->id)->where('active', true)->where('next_run_at', '<=', now())->update([
                'next_run_at' => $this->nextRun($schedule->frequency), 'last_run_at' => now(), 'last_status' => 'processing', 'last_error' => null, 'updated_at' => now(),
            ]);
            if (! $locked) continue;
            try {
                $saved = DB::table('pm_saved_report_definitions')->where('id', $schedule->saved_report_id)->where('agent_user_id', $schedule->agent_user_id)->first();
                $recipient = DB::table('users')->where('id', $schedule->user_id)->where('email', $schedule->recipient_email)->first();
                if (! $saved || ! $recipient) throw new \RuntimeException('Saved report or scheduled recipient account no longer exists.');
                $definition = $catalog->normalize((array) json_decode((string) $saved->definition, true));
                $ownerIds = array_values(array_unique(array_merge([(int) $schedule->agent_user_id], AgentWorkspaceScope::companyStaffUserIds((int) $schedule->agent_user_id))));
                $isSettlement = $definition['dataset'] === 'landlord_settlements';
                $query = $isSettlement ? null : $catalog->query($definition, $ownerIds);
                $computedRows = $isSettlement ? app(WorkspaceSettlementReportService::class)->rows($definition, $ownerIds) : null;
                $dataset = $catalog->datasets()[$definition['dataset']];
                $headers = $definition['aggregate'] !== ''
                    ? [$dataset['fields'][$definition['group_by']]['label'], strtoupper($definition['aggregate']).($definition['aggregate'] === 'count' ? ' records' : ' '.$dataset['fields'][$definition['measure']]['label'])]
                    : array_map(fn ($key) => $dataset['fields'][$key]['label'], $definition['fields']);
                $handle = fopen('php://temp', 'w+');
                fputcsv($handle, $headers);
                $count = 0;
                $reportRows = $isSettlement ? $computedRows : (clone $query)->cursor();
                foreach ($reportRows as $row) {
                    if (++$count > 10000) throw new \RuntimeException('Report exceeds the 10,000-row email limit. Narrow the saved report filters.');
                    fputcsv($handle, $isSettlement ? array_map(fn ($field) => $row[$field] ?? null, $definition['fields']) : array_values((array) $row));
                }
                rewind($handle);
                $csv = stream_get_contents($handle) ?: '';
                fclose($handle);
                Mail::raw('Your scheduled property report, '.$saved->name.', is attached as a CSV file.', function ($message) use ($schedule, $saved, $csv): void {
                    $message->to($schedule->recipient_email)->subject('Scheduled property report: '.$saved->name)
                        ->attachData($csv, str($saved->name)->slug().'-'.now()->format('Ymd').'.csv', ['mime' => 'text/csv']);
                });
                DB::table('pm_scheduled_reports')->where('id', $schedule->id)->update(['last_status' => 'sent', 'last_error' => null, 'updated_at' => now()]);
                DB::table('pm_report_builder_runs')->insert([
                    'agent_user_id' => $schedule->agent_user_id, 'user_id' => $schedule->user_id, 'saved_report_id' => $saved->id,
                    'dataset' => $definition['dataset'], 'action' => 'scheduled_email', 'format' => 'csv',
                    'definition_summary' => json_encode(['fields' => $definition['fields'], 'group_by' => $definition['group_by'], 'aggregate' => $definition['aggregate'], 'measure' => $definition['measure']]),
                    'filters_summary' => json_encode(['schedule_frequency' => $schedule->frequency]), 'created_at' => now(),
                ]);
                $this->info('Sent schedule '.$schedule->id);
            } catch (Throwable $exception) {
                DB::table('pm_scheduled_reports')->where('id', $schedule->id)->update(['last_status' => 'failed', 'last_error' => mb_substr($exception->getMessage(), 0, 1000), 'updated_at' => now()]);
                report($exception);
                $this->error('Schedule '.$schedule->id.' failed: '.$exception->getMessage());
            }
        }
        return self::SUCCESS;
    }

    private function nextRun(string $frequency): \Illuminate\Support\Carbon
    {
        return match ($frequency) {
            'daily' => now()->addDay(),
            'monthly' => now()->addMonth(),
            default => now()->addWeek(),
        };
    }
}
