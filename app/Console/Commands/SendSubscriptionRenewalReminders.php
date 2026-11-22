<?php

namespace App\Console\Commands;

use App\Models\AgentSubscription;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SendSubscriptionRenewalReminders extends Command
{
    protected $signature = 'subscriptions:send-renewal-reminders';

    protected $description = 'Email agency owners once at 7, 3, and 1 day before subscription expiry.';

    public function handle(): int
    {
        if (! Schema::hasTable('agent_subscriptions') || ! Schema::hasTable('subscription_events')) {
            $this->warn('Subscription reminder tables are not available.');
            return self::SUCCESS;
        }

        $sent = 0;
        $failed = 0;
        foreach ([7, 3, 1] as $days) {
            $targetDate = today()->addDays($days)->toDateString();
            $subscriptions = AgentSubscription::query()
                ->with(['user:id,name,email', 'subscriptionPackage:id,name'])
                ->active()
                ->whereDate('ends_at', $targetDate)
                ->orderBy('id')
                ->get();

            foreach ($subscriptions as $subscription) {
                if (! $subscription->user || ! filter_var($subscription->user->email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $alreadySent = DB::table('subscription_events')
                    ->where('agent_subscription_id', $subscription->id)
                    ->where('event_type', 'renewal_reminder_'.$days)
                    ->whereDate('occurred_at', today()->toDateString())
                    ->exists();
                if ($alreadySent) {
                    continue;
                }

                $package = $subscription->subscriptionPackage?->name ?? 'your current';
                $renewalUrl = route('subscription.required');
                try {
                    Mail::raw(
                        "Hello {$subscription->user->name},\n\nYour {$package} Wispay workspace subscription expires on {$subscription->ends_at->format('j F Y')} (in {$days} day(s)). Renew now to keep your agency workspace active. Your existing data remains available during the read-only renewal window.\n\nRenew securely: {$renewalUrl}\n\nWispay",
                        function ($message) use ($subscription, $days): void {
                            $message->to($subscription->user->email)
                                ->subject('Wispay subscription expires in '.$days.' day(s)');
                        }
                    );
                    DB::table('subscription_events')->insert([
                        'user_id' => $subscription->user_id,
                        'agent_subscription_id' => $subscription->id,
                        'event_type' => 'renewal_reminder_'.$days,
                        'payload' => json_encode(['days_before_expiry' => $days, 'sent_to' => $subscription->user->email]),
                        'occurred_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $sent++;
                } catch (Throwable $e) {
                    report($e);
                    $failed++;
                    $this->error("Reminder failed for subscription {$subscription->id}: {$e->getMessage()}");
                }
            }
        }

        $this->info("Subscription renewal reminders: sent={$sent}, failed={$failed}.");
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
