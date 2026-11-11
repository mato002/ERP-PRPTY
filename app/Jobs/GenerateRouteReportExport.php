<?php

namespace App\Jobs;

use App\Models\ReportExport;
use App\Models\ReportExportAudit;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class GenerateRouteReportExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;
    public int $tries = 2;

    /** @param array<string, mixed> $query */
    public function __construct(public int $exportId, public string $path, public array $query, public int $userId) {}

    public function handle(): void
    {
        $export = ReportExport::find($this->exportId);
        $user = User::find($this->userId);
        if (! $export || ! $user || $export->expires_at->isPast()) {
            return;
        }

        $previousRequest = app()->bound('request') ? app('request') : null;
        try {
            $export->update(['status' => 'processing']);
            Auth::setUser($user);
            $query = $this->query;
            unset($query['async_export']);
            $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';
            $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'http';
            $request = \Illuminate\Http\Request::create($scheme.'://'.$host.$this->path.'?'.http_build_query($query), 'GET');
            $request->setUserResolver(static fn () => $user);
            app()->instance('request', $request);
            $response = app('router')->dispatch($request);
            if ($response->getStatusCode() >= 400) {
                throw new \RuntimeException('The report route returned HTTP '.$response->getStatusCode());
            }
            if (! $response->headers->has('content-disposition')) {
                throw new \RuntimeException('The selected route did not return a downloadable report.');
            }

            ob_start();
            $response->sendContent();
            $binary = (string) ob_get_clean();
            $extension = match ($export->format) {
                'word' => 'doc',
                'xls' => 'xls',
                default => $export->format,
            };
            $path = 'report-exports/'.$user->id.'/'.$export->id.'.'.$extension;
            Storage::disk($export->disk)->put($path, $binary);
            $export->update(['status' => 'ready', 'path' => $path]);
            ReportExportAudit::create(['report_export_id' => $export->id, 'user_id' => $user->id, 'action' => 'generated']);
            $user->notify(new \App\Notifications\ReportExportReady($export));
        } catch (Throwable $exception) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            $export->update(['status' => 'failed', 'failure_reason' => Str::limit($exception->getMessage(), 1000)]);
            ReportExportAudit::create(['report_export_id' => $export->id, 'user_id' => $user->id, 'action' => 'failed']);
            throw $exception;
        } finally {
            Auth::forgetGuards();
            if ($previousRequest) {
                app()->instance('request', $previousRequest);
            } else {
                app()->forgetInstance('request');
            }
        }
    }
}
