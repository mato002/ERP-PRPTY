<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\PmMessageDelivery;
use App\Models\PmTenant;
use App\Models\User;
use App\Services\BulkSmsService;
use App\Services\Property\PropertyCommunicationService;
use Illuminate\Console\Command;

class ReconcileKenyanSmsDeliveryReportsCommand extends Command
{
    protected $signature = 'sms:reconcile-kenyan-delivery-reports {--limit=100}';
    protected $description = 'Poll Advanta and Celcom delivery reports and update tenant SMS proof.';

    public function handle(BulkSmsService $sms, PropertyCommunicationService $communications): int
    {
        $checked = 0;
        $updated = 0;
        PmMessageDelivery::query()->withoutGlobalScopes()
            ->where('channel', 'sms')->whereIn('provider', ['advanta', 'celcom'])
            ->where('status', 'sent')->whereNotNull('provider_message_id')
            ->where('sent_at', '<=', now()->subMinutes(2))
            ->with(['message.createdBy', 'recipient'])
            ->orderBy('id')->limit(max(1, min(1000, (int) $this->option('limit'))))
            ->get()->each(function (PmMessageDelivery $delivery) use ($sms, $communications, &$checked, &$updated): void {
                $message = $delivery->message;
                $recipient = $delivery->recipient;
                $ownerId = null;
                if (($recipient?->recipient_type ?? '') === 'tenant' && (int) ($recipient?->recipient_id ?? 0) > 0) {
                    $ownerId = (int) (PmTenant::query()->withoutGlobalScopes()->whereKey((int) $recipient->recipient_id)->value('agent_user_id') ?? 0);
                }
                if (! $ownerId && $message?->createdBy) {
                    $creator = $message->createdBy;
                    $ownerId = $creator->property_portal_role === 'agent'
                        ? (int) ($creator->subscriptionOwnerId() ?: $creator->id)
                        : (int) (Employee::query()->where('user_id', $creator->id)->value('agent_user_id') ?? 0);
                }
                if (! $ownerId) return;
                $checked++;
                $result = $sms->queryGatewayDelivery((string) $delivery->provider, (string) $delivery->provider_message_id, $ownerId);
                if (! ($result['ok'] ?? false)) return;
                $payload = (array) ($result['payload'] ?? []);
                $payload['status'] = (string) $result['status'];
                if ($result['status'] === 'failed') $payload['failure_reason'] = $payload['delivery-description'] ?? $payload['description'] ?? 'Provider reports delivery failure.';
                $communications->markProviderCallback((string) $delivery->provider, (string) $delivery->provider_message_id, $payload);
                $updated++;
            });
        $this->info("Kenyan SMS delivery reports checked: {$checked}; updated: {$updated}.");
        return self::SUCCESS;
    }
}
