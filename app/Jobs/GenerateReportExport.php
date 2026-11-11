<?php

namespace App\Jobs;

use App\Models\ReportExport;
use App\Models\ReportExportAudit;
use App\Support\TabularExport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

class GenerateReportExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;
    public int $tries = 2;

    /** @param list<string> $headers @param list<list<scalar|null>> $rows */
    public function __construct(public int $exportId, public string $filename, public array $headers, public array $rows, public array $options = []) {}

    public function handle(): void
    {
        $export = ReportExport::find($this->exportId);
        if (! $export || $export->expires_at->isPast()) {
            return;
        }

        try {
            $export->update(['status' => 'processing']);
            $response = TabularExport::stream($this->filename, $this->headers, fn () => $this->rows, $export->format, $this->options);
            ob_start();
            $response->sendContent();
            $binary = (string) ob_get_clean();
            $ext = $export->format === 'word' ? 'doc' : ($export->format === 'xls' ? 'xls' : $export->format);
            $path = 'report-exports/'.$export->user_id.'/'.$export->id.'.'.$ext;
            Storage::disk($export->disk)->put($path, $binary);
            $export->update(['status' => 'ready', 'path' => $path]);
            ReportExportAudit::create(['report_export_id' => $export->id, 'user_id' => $export->user_id, 'action' => 'generated']);
            $export->user?->notify(new \App\Notifications\ReportExportReady($export));
        } catch (Throwable $exception) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            $export->update(['status' => 'failed', 'failure_reason' => mb_substr($exception->getMessage(), 0, 1000)]);
            ReportExportAudit::create(['report_export_id' => $export->id, 'user_id' => $export->user_id, 'action' => 'failed']);
            throw $exception;
        }
    }
}
