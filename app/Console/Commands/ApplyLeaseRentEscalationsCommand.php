<?php

namespace App\Console\Commands;

use App\Models\PmLease;
use App\Models\PmLeaseAmendment;
use App\Models\PmLeaseRentTerm;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ApplyLeaseRentEscalationsCommand extends Command
{
    protected $signature = 'leases:apply-rent-escalations {--dry-run : Report due escalations without writing}';
    protected $description = 'Apply due lease rent escalation terms from their configured effective dates.';

    public function handle(): int
    {
        $created = 0;
        PmLease::query()->where('status', PmLease::STATUS_ACTIVE)->with('rentTerms')->chunkById(100, function ($leases) use (&$created): void {
            foreach ($leases as $lease) {
                $terms = $lease->rentTerms->sortBy('effective_from')->values();
                if ($terms->isEmpty()) {
                    continue;
                }
                $today = today();
                $term = $terms->last(fn ($row) => $row->effective_from->lte($today)
                    && (! $row->effective_to || $row->effective_to->gte($today)));
                if (! $term) {
                    continue;
                }
                $percent = (float) ($term->escalation_percent ?? 0);
                $interval = (int) ($term->escalation_interval_months ?? 0);
                if ($percent <= 0 || $interval <= 0) {
                    continue;
                }
                $effective = $term->effective_from->copy()->addMonthsNoOverflow($interval);
                if ($effective->isFuture() || ($lease->end_date && $effective->gt($lease->end_date))) {
                    continue;
                }
                if ($terms->contains(fn ($existing) => $existing->effective_from->equalTo($effective))) {
                    continue;
                }
                $newRent = round((float) $term->monthly_rent * (1 + $percent / 100), 2);
                if ($this->option('dry-run')) {
                    $this->line("Lease {$lease->id}: ".$term->effective_from->toDateString()." -> ".$effective->toDateString()." (".number_format((float) $term->monthly_rent, 2)." -> ".number_format($newRent, 2).')');
                    continue;
                }
                DB::transaction(function () use ($lease, $term, $effective, $newRent, $percent, $interval): void {
                    $next = $lease->rentTerms()->create([
                        'effective_from' => $effective->toDateString(),
                        'monthly_rent' => $newRent,
                        'discount_amount' => $term->discount_amount,
                        'discount_percent' => $term->discount_percent,
                        'escalation_percent' => $percent,
                        'escalation_interval_months' => $interval,
                        'label' => 'Automatic rent escalation',
                        'notes' => 'Scheduled increase of '.$percent.'% from prior term.',
                    ]);
                    PmLeaseAmendment::query()->create([
                        'pm_lease_id' => $lease->id,
                        'rent_term_id' => $next->id,
                        'effective_date' => $effective->toDateString(),
                        'amendment_type' => 'automatic_escalation',
                        'before_data' => ['monthly_rent' => (float) $term->monthly_rent],
                        'after_data' => ['monthly_rent' => $newRent, 'percent' => $percent],
                        'reason' => 'Configured automatic escalation.',
                    ]);
                    app(\App\Services\Property\LeaseDepositTopUpService::class)
                        ->createForRentIncrease($lease, $newRent, $effective->toDateString());
                });
                $created++;
                $this->info("Applied escalation for lease {$lease->id} effective ".$effective->toDateString());
            }
        });
        $this->info("Escalations applied: {$created}");
        return self::SUCCESS;
    }
}
