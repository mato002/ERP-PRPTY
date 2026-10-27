<?php

namespace App\Console\Commands;

use App\Models\PropertyPortalSetting;
use App\Services\Property\RentPenaltyService;
use Illuminate\Console\Command;

class ApplyOverdueRentPenalties extends Command
{
    protected $signature = 'rent:apply-penalties {--date= : As-of date YYYY-MM-DD (default: today)} {--preview : Preview only, do not apply}';
    protected $description = 'Apply active rent penalty rules to overdue rent invoices.';

    public function handle(RentPenaltyService $penalties): int
    {
        if (! PropertyPortalSetting::isRentPenaltyAutomationEnabled() && ! $this->option('preview')) {
            $this->info('Rent penalty automation is off. Skipping.');
            return self::SUCCESS;
        }
        $date = (string) ($this->option('date') ?: now()->toDateString());
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $this->error('Invalid --date. Use YYYY-MM-DD.'); return self::FAILURE; }
        if ($this->option('preview')) {
            $rows = $penalties->simulate($date);
            $this->table(['Invoice', 'Rule', 'Outstanding rent', 'Penalty', 'Days overdue', 'Mode'], $rows->map(fn ($r) => [$r['invoice_no'], $r['rule'], number_format($r['base'], 2), number_format($r['amount'], 2), $r['days_overdue'], $r['mode']])->all());
            if ($rows->isEmpty()) $this->info('No rent penalties would be applied.');
            return self::SUCCESS;
        }
        $stats = $penalties->apply($date);
        $this->info("Rent penalties for {$date}: applied={$stats['applied']}, skipped={$stats['skipped']}.");
        return self::SUCCESS;
    }
}
