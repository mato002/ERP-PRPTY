<?php

namespace App\Console\Commands;

use App\Models\ReportExport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneReportExports extends Command
{
    protected $signature = 'reports:prune-exports';
    protected $description = 'Delete expired report files and export history';

    public function handle(): int
    {
        ReportExport::query()->where('expires_at', '<=', now())->chunkById(200, function ($exports): void {
            foreach ($exports as $export) {
                if ($export->path) {
                    Storage::disk($export->disk)->delete($export->path);
                }
                $export->delete();
            }
        });

        return self::SUCCESS;
    }
}
