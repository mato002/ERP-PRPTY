<?php

namespace App\Services\Property;

use App\Jobs\SendBulkCommunicationJob;
use App\Jobs\SendEmailJob;
use App\Jobs\SendSmsJob;
use App\Jobs\SendWhatsAppReplyJob;
use App\Models\PmMessage;
use App\Models\PmMessageBatch;
use App\Models\PmInvoice;
use App\Models\PmConversation;
use App\Models\PmConversationMessage;
use App\Models\PmMessageAttachment;
use App\Models\PmMessageDelivery;
use App\Models\PmMessageLog;
use App\Models\PmMessagePreference;
use App\Models\PmMessageRecipient;
use App\Models\PmMessageTemplate;
use App\Models\PmLease;
use App\Models\PmTenantNotice;
use App\Models\PropertyPortalSetting;
use App\Services\BulkSmsService;
use Illuminate\Support\Arr;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class PropertyCommunicationService
{
    public function __construct(
        private readonly BulkSmsService $sms,
        private readonly SmsWalletMonitoringService $smsWalletMonitor,
    ) {
    }

    /**
     * @param  list<string>  $recipients
     */
    public function sendNow(array $payload, array $recipients): PmMessage
    {
        return $this->createMessage($payload, $recipients, true);
    }

    /**
     * @param  list<string>  $recipients
     */
    public function schedule(array $payload, array $recipients): PmMessage
    {
        return $this->createMessage($payload, $recipients, false);
    }

    /**
     * @param  list<string>  $recipients
     */
    private function createMessage(array $payload, array $recipients, bool $sendNow): PmMessage
    {
        return DB::transaction(function () use ($payload, $recipients, $sendNow) {
            $channel = strtolower((string) ($payload['channel'] ?? 'system'));
            $idempotencyKey = trim((string) ($payload['idempotency_key'] ?? ''));
            if ($idempotencyKey !== '') {
                $existing = PmMessage::query()
                    ->where('channel', $channel)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();
                if ($existing) {
                    if (
                        $sendNow
                        && (string) ($payload['category'] ?? '') === 'rent_reminder'
                        && ! $this->rentReminderEligibility()->messageBlocksRentReminderRetry($existing)
                    ) {
                        $this->redispatchRentReminderRecipients($existing, sync: true);
                    }

                    return $existing->fresh(['recipients']);
                }
            }

            $batch = null;
            if (($payload['is_bulk'] ?? false) === true) {
                $batch = PmMessageBatch::query()->create([
                    'name' => (string) ($payload['batch_name'] ?? $payload['subject'] ?? 'Bulk communication'),
                    'channel' => $channel,
                    'status' => $sendNow ? 'queued' : 'scheduled',
                    'created_by_user_id' => $payload['created_by_user_id'] ?? null,
                    'recipient_count' => count($recipients),
                    'estimated_cost' => $channel === 'sms'
                        ? round(count($recipients) * $this->sms->costPerSms(), 4)
                        : null,
                ]);
            }

            $subject = $this->renderTemplate((string) ($payload['subject'] ?? ''), (array) ($payload['variables'] ?? []));
            $body = $this->renderTemplate((string) ($payload['body'] ?? ''), (array) ($payload['variables'] ?? []));

            $policy = $this->evaluateDispatchPolicy($channel, count($recipients), $payload);
            $resolvedSendNow = $sendNow && ($policy['defer_until'] ?? null) === null;

            $message = PmMessage::query()->create([
                'batch_id' => $batch?->id,
                'created_by_user_id' => $payload['created_by_user_id'] ?? null,
                'channel' => $channel,
                'category' => (string) ($payload['category'] ?? 'general_notice'),
                'purpose' => $payload['purpose'] ?? null,
                'priority' => (string) ($payload['priority'] ?? 'normal'),
                'severity' => (string) ($payload['severity'] ?? 'info'),
                'status' => $resolvedSendNow ? 'queued' : 'scheduled',
                'subject' => $subject !== '' ? $subject : null,
                'internal_stage' => $payload['internal_stage'] ?? null,
                'display_stage' => $payload['display_stage'] ?? null,
                'body' => $body,
                'template_id' => $payload['template_id'] ?? null,
                'template_version' => $payload['template_version'] ?? null,
                'idempotency_key' => $idempotencyKey !== '' ? $idempotencyKey : null,
                'scheduled_at' => $payload['scheduled_at'] ?? ($policy['defer_until'] ?? null),
                'queued_at' => $resolvedSendNow ? now() : null,
            ]);
            $this->persistAttachments($message, (array) ($payload['attachments'] ?? []));

            $recipientRows = [];
            foreach ($recipients as $recipient) {
                $normalized = trim((string) $recipient);
                if ($normalized === '') {
                    continue;
                }

                $recipientContext = (array) (($payload['recipient_context_by_address'] ?? [])[$normalized] ?? []);
                $recipientType = (string) ($recipientContext['type'] ?? $payload['recipient_type'] ?? '');
                $recipientIds = array_values(array_unique(array_filter(array_map(
                    'intval',
                    (array) ($recipientContext['ids'] ?? [$recipientContext['id'] ?? $payload['recipient_id'] ?? 0]),
                ), static fn (int $id): bool => $id > 0)));
                $recipientId = (int) ($recipientIds[0] ?? 0);
                $policy = ['allowed' => true];
                foreach ($recipientIds as $policyRecipientId) {
                    $candidatePolicy = $this->checkRecipientPolicy(
                        $channel,
                        (string) ($payload['category'] ?? 'general_notice'),
                        $recipientType,
                        $policyRecipientId,
                        (int) ($payload['property_id'] ?? 0),
                    );
                    if (! ($candidatePolicy['allowed'] ?? false)) {
                        $policy = $candidatePolicy;
                        break;
                    }
                }
                $isBlocked = $policy['allowed'] === false;

                $recipientRows[] = [
                    'message_id' => $message->id,
                    'channel' => $channel,
                    'recipient_type' => $recipientType !== '' ? $recipientType : null,
                    'recipient_id' => $recipientId > 0 ? $recipientId : null,
                    'to_address' => $normalized,
                    'status' => $isBlocked ? 'cancelled' : ($resolvedSendNow ? 'queued' : 'scheduled'),
                    'is_opted_out' => $isBlocked,
                    'opt_out_reason' => $policy['reason'] ?? null,
                    'max_retries' => max(1, (int) config('property_communication.sms_auto_retry.max_retries', 5)),
                    'queued_at' => $resolvedSendNow && ! $isBlocked ? now() : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            if ($recipientRows !== []) {
                PmMessageRecipient::query()->insert($recipientRows);
            }

            if ($resolvedSendNow) {
                if ($channel === 'sms') {
                    $this->guardSmsBatchAffordability($message, count($recipientRows));
                }

                if (($payload['is_bulk'] ?? false) === true) {
                    SendBulkCommunicationJob::dispatch($message->id);
                } else {
                    $this->queueMessageRecipients($message->fresh(['recipients']), sync: true);
                }
            }

            return $message->fresh(['recipients']);
        });
    }

    public function queueMessageRecipients(PmMessage $message, bool $sync = false): void
    {
        $message->loadMissing('recipients');

        $pendingSms = $message->recipients
            ->where('channel', 'sms')
            ->filter(fn (PmMessageRecipient $recipient) => in_array($recipient->status, ['queued', 'scheduled', 'sending'], true));

        if ($pendingSms->isNotEmpty()) {
            $afford = $this->sms->canAffordRecipients($pendingSms->count());
            if (! ($afford['ok'] ?? false)) {
                $this->smsWalletMonitor->notifyBatchShortfall($pendingSms->count(), $afford, (int) $message->id);
            }
        }

        foreach ($message->recipients as $recipient) {
            if ($recipient->status === 'cancelled') {
                continue;
            }

            if ($recipient->channel === 'sms') {
                if ($sync) {
                    $this->dispatchSmsRecipient($recipient);
                } else {
                    SendSmsJob::dispatch($recipient->id);
                }
            } elseif ($recipient->channel === 'email') {
                if ($sync) {
                    $this->dispatchEmailRecipient($recipient);
                } else {
                    SendEmailJob::dispatch($recipient->id);
                }
            } elseif ($recipient->channel === 'whatsapp') {
                // Provider calls are always queued so a slow Meta response
                // cannot hold up the agent's inbox request.
                SendWhatsAppReplyJob::dispatch($recipient->id);
            }
        }
    }

    public function dispatchWhatsAppRecipient(PmMessageRecipient $recipient): void
    {
        $message = $recipient->message;
        if (! $message || $recipient->status === 'sent') return;

        $whatsappConfig = $this->whatsappConfigForRecipient($recipient);
        $token = trim((string) ($whatsappConfig['cloud_api_token'] ?? ''));
        $phoneNumberId = trim((string) ($whatsappConfig['phone_number_id'] ?? ''));
        $version = trim((string) ($whatsappConfig['graph_api_version'] ?? ''));
        if ($token === '' || $phoneNumberId === '' || $version === '') {
            $recipient->update(['status' => 'sending', 'sending_at' => now()]);
            $delivery = $this->startDelivery($recipient);
            $this->markDeliveryFailure($recipient, $delivery, 'WhatsApp Cloud API is not configured. Add the token, phone number ID, and Graph API version.');
            return;
        }

        $contactType = (string) ($recipient->recipient_type ?? '');
        $contactId = (int) ($recipient->recipient_id ?? 0);
        $inSession = $contactId > 0 && PmConversation::query()
            ->where('contact_type', $contactType)
            ->where('contact_id', $contactId)
            ->where('status', 'open')
            ->whereNotNull('last_inbound_at')
            ->where('last_inbound_at', '>=', now()->subHours(24))
            ->exists();
        $template = $message->template_id ? PmMessageTemplate::query()->find($message->template_id) : null;
        $usesApprovedTemplate = $template
            && $template->channel === 'whatsapp'
            && $template->is_active
            && $template->whatsapp_meta_approved
            && filled($template->whatsapp_template_name);
        if (! $inSession && ! $usesApprovedTemplate) {
            $recipient->update(['status' => 'sending', 'sending_at' => now()]);
            $delivery = $this->startDelivery($recipient);
            $this->markDeliveryFailure($recipient, $delivery, 'WhatsApp free-form replies are available only within 24 hours of the contact’s last inbound message.');
            return;
        }

        $body = trim((string) $message->body);
        if (! $usesApprovedTemplate && ($body === '' || mb_strlen($body) > 4096)) {
            $recipient->update(['status' => 'sending', 'sending_at' => now()]);
            $delivery = $this->startDelivery($recipient);
            $this->markDeliveryFailure($recipient, $delivery, 'WhatsApp text replies must contain 1–4096 characters.');
            return;
        }

        $recipient->update(['status' => 'sending', 'sending_at' => now()]);
        $delivery = $this->startDelivery($recipient);
        try {
            $to = app(BulkSmsService::class)->normalizeRecipientList($recipient->to_address)[0] ?? '';
            $to = preg_replace('/\D+/', '', $to) ?? '';
            if ($to === '') {
                $this->markDeliveryFailure($recipient, $delivery, 'WhatsApp recipient phone number is invalid.');
                return;
            }

            $outbound = [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
                'type' => $usesApprovedTemplate ? 'template' : 'text',
            ];
            if ($usesApprovedTemplate) {
                $outbound['template'] = [
                    'name' => (string) $template->whatsapp_template_name,
                    'language' => ['code' => (string) ($template->whatsapp_language_code ?: 'en')],
                ];
                $parameters = $this->whatsappTemplateParameters($recipient, $template);
                if ($parameters !== []) $outbound['template']['components'] = [['type' => 'body', 'parameters' => $parameters]];
            } else {
                $outbound['text'] = ['preview_url' => false, 'body' => $body];
            }
            $response = Http::withToken($token)->acceptJson()->timeout(20)
                ->post("https://graph.facebook.com/{$version}/{$phoneNumberId}/messages", $outbound);
            $payload = $response->json() ?? ['response' => mb_substr($response->body(), 0, 2000)];
            if (! $response->successful() || empty(data_get($payload, 'messages.0.id'))) {
                $reason = (string) (data_get($payload, 'error.message') ?: 'WhatsApp provider rejected the message.');
                $this->markDeliveryFailure($recipient, $delivery, $reason, $payload, (string) $response->status());
                return;
            }

            $this->markDeliverySuccess($recipient, $delivery, [
                'provider' => 'whatsapp_cloud_api',
                'provider_message_id' => (string) data_get($payload, 'messages.0.id'),
                'provider_response' => $payload,
            ]);
        } catch (\Throwable $exception) {
            $this->markDeliveryFailure($recipient, $delivery, 'WhatsApp provider request failed: '.$exception->getMessage());
        }
    }

    /** @return list<array{type:string,text:string}> */
    private function whatsappTemplateParameters(PmMessageRecipient $recipient, PmMessageTemplate $template): array
    {
        $tenant = ($recipient->recipient_type ?? '') === 'tenant'
            ? PmTenant::query()->withoutGlobalScopes()->find((int) $recipient->recipient_id)
            : null;
        $owner = $tenant?->agent_user_id
            ? \App\Models\User::query()->find((int) $tenant->agent_user_id)
            : $recipient->message?->createdBy;
        $lease = $tenant ? PmLease::query()->with('units.property')->where('pm_tenant_id', $tenant->id)
            ->where('status', PmLease::STATUS_ACTIVE)->latest('id')->first() : null;
        $invoices = $tenant ? PmInvoice::query()->withOutstandingBalance()->where('pm_tenant_id', $tenant->id)->get() : collect();
        $openInvoices = $invoices->filter(fn (PmInvoice $invoice) => (float) $invoice->balanceDue() > 0.009);
        $balance = round((float) $openInvoices->sum(fn (PmInvoice $invoice) => (float) $invoice->balanceDue()), 2);
        if ($balance <= 0.009 && in_array((string) ($tenant?->opening_arrears_status ?? ''), ['pending', 'active'], true)) {
            $balance = (float) ($tenant?->opening_arrears_amount ?? 0);
        }
        $unitName = $lease?->units->map(fn ($unit) => trim(($unit->property?->name ?? '').' / '.$unit->label, ' /'))->implode(', ') ?? '';
        $values = [
            'tenant_name' => (string) ($tenant?->name ?? ''),
            'unit_name' => (string) $unitName,
            'balance' => number_format($balance, 2, '.', ''),
            'due_date' => (string) (optional($openInvoices->sortBy('due_date')->first()?->due_date)->format('Y-m-d') ?? ''),
            'agent_name' => (string) ($owner?->name ?? ''),
            'agent_phone' => (string) ($owner?->phone ?? ''),
            'company_name' => (string) config('app.name', 'Property Agency'),
        ];
        $unknown = array_diff((array) ($template->supported_variables ?? []), array_keys($values));
        if ($unknown !== []) throw new \RuntimeException('Unsupported Meta template parameter(s): '.implode(', ', $unknown));
        return collect((array) ($template->supported_variables ?? []))->map(fn ($key) => [
            'type' => 'text', 'text' => (string) ($values[$key] ?? ''),
        ])->all();
    }

    /** Resolve encrypted WhatsApp credentials for the agency that owns this contact. */
    private function whatsappConfigForRecipient(PmMessageRecipient $recipient): array
    {
        $ownerId = null;
        if (($recipient->recipient_type ?? '') === 'tenant' && (int) ($recipient->recipient_id ?? 0) > 0) {
            $ownerId = (int) (\App\Models\PmTenant::query()->withoutGlobalScopes()
                ->whereKey((int) $recipient->recipient_id)->value('agent_user_id') ?? 0);
        }
        if (! $ownerId) {
            $actor = \App\Models\User::query()->find((int) ($recipient->message?->created_by_user_id ?? 0));
            if ($actor) $ownerId = (int) ($actor->subscriptionOwnerId() ?: $actor->id);
        }

        if ($ownerId > 0) {
            $encrypted = PropertyPortalSetting::getWorkspaceValue('whatsapp_provider_credentials', null, $ownerId);
            if ($encrypted) {
                try {
                    $credentials = (array) json_decode(decrypt($encrypted), true, flags: JSON_THROW_ON_ERROR);
                    if (filled($credentials['cloud_api_token'] ?? null)
                        && filled($credentials['phone_number_id'] ?? null)
                        && filled($credentials['graph_api_version'] ?? null)) return $credentials;
                } catch (\Throwable) {
                    // Use the platform fallback if workspace credentials cannot be decrypted.
                }
            }
        }

        return [
            'cloud_api_token' => config('services.whatsapp.cloud_api_token'),
            'phone_number_id' => config('services.whatsapp.phone_number_id'),
            'graph_api_version' => config('services.whatsapp.graph_api_version'),
        ];
    }

    public function dispatchSmsRecipient(PmMessageRecipient $recipient): void
    {
        $message = $recipient->message;
        if (! $message || $recipient->status === 'sent') {
            return;
        }

        if ($this->recipientPropertyExempt($recipient, 'sms')) {
            $this->cancelRentReminderRecipient($recipient, 'Communication is exempted for this property.');
            return;
        }

        if (($message->category ?? '') === 'rent_reminder') {
            $eligibility = $this->rentReminderEligibility();
            $invoiceId = $eligibility->invoiceIdFromMessage($message);
            if ($invoiceId !== null) {
                $invoice = PmInvoice::query()->withoutGlobalScopes()->find($invoiceId);
                if ($invoice !== null && ! $eligibility->rentReminderStillBillable($invoice)) {
                    $this->cancelRentReminderRecipient($recipient, 'Invoice settled or no longer billable before SMS send.');

                    return;
                }

                if ($invoice !== null) {
                    $refreshedBody = $eligibility->refreshRentReminderMessageBody(
                        $invoice,
                        $message,
                        app(PropertyCommunicationTemplateService::class),
                        app(PropertyAgentContactResolver::class),
                    );
                    if ($refreshedBody !== null && $refreshedBody !== (string) $message->body) {
                        $message->update(['body' => $refreshedBody]);
                        $message->refresh();
                    }
                }
            }
        }

        $recipient->update(['status' => 'sending', 'sending_at' => now()]);
        $delivery = $this->startDelivery($recipient);
        $result = $this->sms->sendNow($message->body, [$recipient->to_address], $message->created_by_user_id, null, 'property');
        $providerPhone = (array) data_get($result, 'per_phone.'.$recipient->to_address, []);

        if (($result['ok'] ?? false) === true && ($providerPhone['status'] ?? 'sent') !== 'failed') {
            $this->markDeliverySuccess($recipient, $delivery, [
                'provider' => $this->sms->smsDriver() === 'pradytec' ? 'bulksms' : $this->sms->smsDriver(),
                'provider_message_id' => (string) ($providerPhone['provider_message_id'] ?? ''),
                'provider_response' => $result,
                'cost' => $this->sms->costPerSms(),
            ]);

            return;
        }

        $error = (string) ($providerPhone['error'] ?? $result['error'] ?? 'SMS dispatch failed.');
        $this->smsWalletMonitor->notifySendFailureDueToBalance($error, $message->created_by_user_id);
        $this->markDeliveryFailure($recipient, $delivery, $error);
    }

    public function dispatchEmailRecipient(PmMessageRecipient $recipient): void
    {
        $message = $recipient->message;
        if (! $message || $recipient->status === 'sent') {
            return;
        }

        if ($this->recipientPropertyExempt($recipient, 'email')) {
            $this->cancelRentReminderRecipient($recipient, 'Communication is exempted for this property.');
            return;
        }

        $recipient->update(['status' => 'sending', 'sending_at' => now()]);
        $delivery = $this->startDelivery($recipient);

        try {
            app(PropertyEmailGateway::class)->send($recipient, (string) ($message->subject ?: '(No subject)'), (string) $message->body, $message->attachments()->get());
            $this->markDeliverySuccess($recipient, $delivery, ['provider' => 'agency_smtp']);
        } catch (\Throwable $e) {
            $this->markDeliveryFailure($recipient, $delivery, 'Email failed: '.$e->getMessage());
        }
    }

    public function markProviderCallback(string $provider, string $providerMessageId, array $payload): void
    {
        $status = strtolower((string) Arr::get($payload, 'status', Arr::get($payload, 'delivery_status', '')));
        $smsLogs = \App\Models\SmsLog::query()
            ->where('provider', $provider)
            ->where('provider_message_id', $providerMessageId);
        if (in_array($status, ['delivered', 'success', 'read', 'seen'], true)) {
            $smsLogs->update(['delivery_status' => 'delivered', 'delivered_at' => now()]);
        } elseif (in_array($status, ['failed', 'undelivered', 'rejected', 'expired'], true)) {
            $smsLogs->update([
                'status' => 'failed',
                'delivery_status' => 'failed',
                'error' => (string) Arr::get($payload, 'failure_reason', Arr::get($payload, 'error', 'Provider marked message failed')),
            ]);
        } elseif (in_array($status, ['sent', 'accepted'], true)) {
            $smsLogs->update(['delivery_status' => 'sent']);
        }

        $delivery = PmMessageDelivery::query()
            ->withoutGlobalScopes()
            ->where('provider', $provider)
            ->where('provider_message_id', $providerMessageId)
            ->latest('id')
            ->first();

        if (! $delivery) {
            return;
        }

        $recipient = $delivery->recipient;
        if (! $recipient) {
            return;
        }

        if (in_array($status, ['delivered', 'success'], true)) {
            $delivery->update([
                'provider_status' => $status,
                'provider_response' => $payload,
                'status' => 'delivered',
                'delivered_at' => now(),
            ]);
            $recipient->update([
                'status' => 'delivered',
                'delivered_at' => now(),
            ]);
            $this->syncNoticeDeliveryProof($delivery, 'delivered');
        } elseif (in_array($status, ['read', 'seen'], true)) {
            $delivery->update([
                'provider_status' => $status,
                'provider_response' => $payload,
                'status' => 'delivered',
                'delivered_at' => $delivery->delivered_at ?: now(),
            ]);
            $recipient->update([
                'status' => 'delivered',
                'delivered_at' => $recipient->delivered_at ?: now(),
                'read_at' => now(),
            ]);
        } elseif (in_array($status, ['sent', 'accepted'], true)) {
            $delivery->update(['provider_status' => $status, 'provider_response' => $payload, 'status' => 'sent']);
            $recipient->update(['status' => 'sent', 'sent_at' => $recipient->sent_at ?: now()]);
        } elseif (in_array($status, ['failed', 'undelivered', 'rejected', 'expired'], true)) {
            $reason = (string) Arr::get($payload, 'failure_reason', Arr::get($payload, 'error', 'Provider marked failed'));
            $this->markDeliveryFailure($recipient, $delivery, $reason, $payload, $status);
            $this->syncNoticeDeliveryProof($delivery, 'failed');
        }
    }

    private function startDelivery(PmMessageRecipient $recipient): PmMessageDelivery
    {
        return PmMessageDelivery::query()->create([
            'message_id' => $recipient->message_id,
            'recipient_id' => $recipient->id,
            'channel' => $recipient->channel,
            'status' => 'sending',
            'attempt' => $recipient->retry_count + 1,
            'queued_at' => $recipient->queued_at ?: now(),
        ]);
    }

    private function markDeliverySuccess(PmMessageRecipient $recipient, PmMessageDelivery $delivery, array $meta = []): void
    {
        $delivery->update([
            'provider' => $meta['provider'] ?? $delivery->provider,
            'provider_message_id' => $meta['provider_message_id'] ?? $delivery->provider_message_id,
            'provider_response' => $meta['provider_response'] ?? $delivery->provider_response,
            'status' => 'sent',
            'sent_at' => now(),
            'cost' => $meta['cost'] ?? $delivery->cost,
            'failure_reason' => null,
        ]);

        $recipient->update([
            'status' => 'sent',
            'sent_at' => now(),
            'last_error' => null,
            'failed_at' => null,
        ]);

        $recipient->message?->update([
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        $sentLog = null;
        if (! $this->messageLogSentDuplicate($recipient)) {
            $sentLog = PmMessageLog::query()->create([
                'user_id' => $recipient->message?->created_by_user_id,
                'channel' => $recipient->channel,
                'to_address' => $recipient->to_address,
                'subject' => $recipient->message?->subject,
                'internal_stage' => $recipient->message?->internal_stage,
                'display_stage' => $recipient->message?->display_stage,
                'template_category' => $recipient->message?->category,
                'body' => (string) ($recipient->message?->body ?? ''),
                'delivery_status' => 'sent',
                'delivery_error' => null,
                'sent_at' => now(),
            ]);
        }

        if (($recipient->message?->category ?? '') === 'rent_reminder') {
            $eligibility = app(RentReminderEligibilityService::class);
            $body = (string) ($recipient->message?->body ?? '');
            $subject = (string) ($recipient->message?->subject ?? '');
            $invoiceNo = $eligibility->extractInvoiceNoFromLogText($subject, $body);
            $internalStage = $eligibility->extractInternalStageFromLogText(
                $subject,
                (string) ($recipient->message?->internal_stage ?? '')
            );
            $messageHash = $eligibility->messageBodyHash($body);
            $successLogId = $sentLog?->id
                ?? $eligibility->findSuccessfulLogForIntent(
                    (string) $recipient->to_address,
                    $invoiceNo,
                    $internalStage,
                    $messageHash
                )?->id;

            if ($invoiceNo !== '') {
                $invoiceId = PmInvoice::query()->where('invoice_no', $invoiceNo)->value('id');
                if ($invoiceId) {
                    PmInvoice::recordTenantChannelDelivery(
                        (int) $invoiceId,
                        (string) $recipient->channel,
                        $recipient->message?->created_by_user_id ? (int) $recipient->message->created_by_user_id : null,
                        'Rent reminder sent via '.strtoupper((string) $recipient->channel)
                    );
                }
            }

            if ($recipient->channel === 'sms' && $invoiceNo !== '' && $successLogId !== null) {
                $eligibility->supersedeFailedLogsForRecipientInvoice(
                    (string) $recipient->to_address,
                    $invoiceNo,
                    null,
                    $internalStage,
                    $messageHash,
                    (int) $successLogId
                );
            }
        }

        $this->syncConversationForRecipient($recipient, 'outbound');
    }

    private function markDeliveryFailure(
        PmMessageRecipient $recipient,
        PmMessageDelivery $delivery,
        string $reason,
        array $providerPayload = [],
        ?string $providerStatus = null
    ): void {
        $recipient->update([
            'status' => 'failed',
            'failed_at' => now(),
            'last_error' => $reason,
            'retry_count' => $recipient->retry_count + 1,
            'next_retry_at' => $recipient->retry_count + 1 < $this->maxRetriesFor($recipient)
                ? now()->addMinutes($this->retryDelayMinutes($reason))
                : null,
        ]);

        $delivery->update([
            'provider_status' => $providerStatus,
            'provider_response' => $providerPayload !== [] ? $providerPayload : $delivery->provider_response,
            'status' => 'failed',
            'failed_at' => now(),
            'failure_reason' => $reason,
        ]);

        if ($recipient->retry_count < $this->maxRetriesFor($recipient)) {
            if ($recipient->channel === 'sms') {
                SendSmsJob::dispatch($recipient->id)->delay(now()->addMinutes($this->retryDelayMinutes($reason)));
            } elseif ($recipient->channel === 'email') {
                SendEmailJob::dispatch($recipient->id)->delay(now()->addMinutes($this->retryDelayMinutes($reason)));
            } elseif ($recipient->channel === 'whatsapp') {
                SendWhatsAppReplyJob::dispatch($recipient->id)->delay(now()->addMinutes($this->retryDelayMinutes($reason)));
            }
        }

        $deliveryError = $reason;
        if ($recipient->channel === 'sms') {
            $deliveryError = app(SmsDeliveryErrorPresenter::class)->forAgent($reason);
        }

        PmMessageLog::query()->create([
            'user_id' => $recipient->message?->created_by_user_id,
            'channel' => $recipient->channel,
            'to_address' => $recipient->to_address,
            'subject' => $recipient->message?->subject,
            'internal_stage' => $recipient->message?->internal_stage,
            'display_stage' => $recipient->message?->display_stage,
            'template_category' => $recipient->message?->category,
            'body' => (string) ($recipient->message?->body ?? ''),
            'delivery_status' => 'failed',
            'delivery_error' => $deliveryError,
            'sent_at' => null,
        ]);
        $this->syncConversationForRecipient($recipient, 'outbound', $reason);
    }

    private function rentReminderEligibility(): RentReminderEligibilityService
    {
        return app(RentReminderEligibilityService::class);
    }

    private function cancelRentReminderRecipient(PmMessageRecipient $recipient, string $reason): void
    {
        $recipient->update([
            'status' => 'cancelled',
            'is_opted_out' => true,
            'opt_out_reason' => $reason,
        ]);

        $message = $recipient->message;
        if ($message === null) {
            return;
        }

        $message->loadMissing('recipients');
        $allCancelled = $message->recipients->every(
            static fn (PmMessageRecipient $row): bool => $row->status === 'cancelled'
        );

        if ($allCancelled) {
            $message->update([
                'status' => 'cancelled',
            ]);
        }
    }

    private function redispatchRentReminderRecipients(PmMessage $message, bool $sync): void
    {
        $message->loadMissing('recipients');

        $reset = false;
        foreach ($message->recipients as $recipient) {
            if (in_array($recipient->status, ['sent', 'queued', 'scheduled', 'sending', 'cancelled'], true)) {
                continue;
            }

            $recipient->update([
                'status' => 'queued',
                'queued_at' => now(),
                'sending_at' => null,
                'sent_at' => null,
                'failed_at' => null,
                'last_error' => null,
                'next_retry_at' => null,
                'retry_count' => 0,
            ]);
            $reset = true;
        }

        if (! $reset) {
            return;
        }

        $message->update([
            'status' => 'queued',
            'queued_at' => now(),
            'sent_at' => null,
        ]);

        $this->queueMessageRecipients($message->fresh(['recipients']), sync: $sync);
    }

    private function checkRecipientPolicy(string $channel, string $category, string $recipientType, int $recipientId, int $propertyId = 0): array
    {
        if (app(PropertyCommunicationExemptionService::class)->isExempt($propertyId, $channel, $category)) {
            return ['allowed' => false, 'reason' => 'Communication is exempted for this property.'];
        }

        if ($recipientType === '' || $recipientId <= 0) {
            return ['allowed' => true];
        }

        $preferenceQuery = static fn (string $preferenceCategory) => PmMessagePreference::query()
            ->where('subject_type', $recipientType)
            ->where('subject_id', $recipientId)
            ->where('category', $preferenceCategory);
        $pref = $propertyId > 0
            ? $preferenceQuery($category)->where('property_id', $propertyId)->first()
                ?? $preferenceQuery($category)->whereNull('property_id')->first()
            : $preferenceQuery($category)->whereNull('property_id')->first()
                ?? $preferenceQuery($category)->whereNotNull('property_id')->first();
        if (! $pref && ! in_array($category, ['general_notice', 'rent_reminder', 'marketing', 'promotional'], true)) {
            $pref = $propertyId > 0
                ? $preferenceQuery('general_notice')->where('property_id', $propertyId)->first()
                    ?? $preferenceQuery('general_notice')->whereNull('property_id')->first()
                : $preferenceQuery('general_notice')->whereNull('property_id')->first()
                    ?? $preferenceQuery('general_notice')->whereNotNull('property_id')->first();
        }

        if (! $pref) {
            if (in_array($category, ['marketing', 'promotional'], true)) {
                return ['allowed' => false, 'reason' => 'Recipient has not opted in to promotional messages.'];
            }

            return ['allowed' => true];
        }

        if ($category === 'rent_reminder' && ! (bool) $pref->allow_arrears_reminders) {
            return ['allowed' => false, 'reason' => 'Recipient opted out of rent reminders.'];
        }

        if (in_array($category, ['marketing', 'promotional'], true) && ! (bool) $pref->allow_promotional_messages) {
            return ['allowed' => false, 'reason' => 'Recipient has not opted in to promotional messages.'];
        }

        if ($channel === 'sms' && ! $pref->allow_sms) {
            return ['allowed' => false, 'reason' => 'Recipient opted out of SMS.'];
        }
        if ($channel === 'email' && ! $pref->allow_email) {
            return ['allowed' => false, 'reason' => 'Recipient opted out of email.'];
        }
        if ($channel === 'whatsapp' && ! $pref->allow_whatsapp) {
            return ['allowed' => false, 'reason' => 'Recipient opted out of WhatsApp.'];
        }

        return ['allowed' => true];
    }

    private function recipientPropertyExempt(PmMessageRecipient $recipient, string $channel): bool
    {
        $message = $recipient->message;
        $propertyIds = collect();
        $invoiceId = $message?->category === 'rent_reminder'
            ? $this->rentReminderEligibility()->invoiceIdFromMessage($message)
            : null;

        if ($invoiceId !== null) {
            $invoice = PmInvoice::query()->withoutGlobalScopes()->with('unit:id,property_id')->find($invoiceId);
            $propertyIds = $propertyIds->push((int) ($invoice?->unit?->property_id ?? 0));
        } elseif (($recipient->recipient_type ?? '') === 'tenant' && (int) ($recipient->recipient_id ?? 0) > 0) {
            $tenantId = (int) $recipient->recipient_id;
            $leasedProperties = DB::table('pm_leases as l')
                ->join('pm_lease_unit as lu', 'lu.pm_lease_id', '=', 'l.id')
                ->join('property_units as u', 'u.id', '=', 'lu.property_unit_id')
                ->where('l.pm_tenant_id', $tenantId)
                ->where('l.status', 'active')
                ->pluck('u.property_id');
            $invoicedProperties = DB::table('pm_invoices as i')
                ->join('property_units as u', 'u.id', '=', 'i.property_unit_id')
                ->where('i.pm_tenant_id', $tenantId)
                ->pluck('u.property_id');
            $propertyIds = $propertyIds->concat($leasedProperties)->concat($invoicedProperties);
        }

        $service = app(PropertyCommunicationExemptionService::class);
        return $propertyIds->map(fn ($id) => (int) $id)->filter()->unique()->contains(
            fn (int $propertyId) => $service->isExempt($propertyId, $channel, (string) ($message?->category ?? 'general_notice')),
        );
    }

    /**
     * @param  array<int, UploadedFile|string>  $attachments
     */
    private function persistAttachments(PmMessage $message, array $attachments): void
    {
        foreach ($attachments as $item) {
            if ($item instanceof UploadedFile) {
                $storedPath = $item->store('property/messages', 'public');
                PmMessageAttachment::query()->create([
                    'message_id' => $message->id,
                    'disk' => 'public',
                    'path' => $storedPath,
                    'file_name' => $item->getClientOriginalName() ?: basename($storedPath),
                    'mime_type' => $item->getMimeType(),
                    'size' => (int) ($item->getSize() ?? 0),
                ]);
            } elseif (is_string($item) && trim($item) !== '') {
                PmMessageAttachment::query()->create([
                    'message_id' => $message->id,
                    'disk' => 'public',
                    'path' => trim($item),
                    'file_name' => basename(trim($item)),
                ]);
            }
        }
    }

    private function syncNoticeDeliveryProof(PmMessageDelivery $delivery, string $state): void
    {
        $notice = PmTenantNotice::query()
            ->where('message_id', $delivery->message_id)
            ->latest('id')
            ->first();
        if (! $notice) {
            return;
        }

        $update = ['delivery_proof_id' => $delivery->id];
        if ($state === 'delivered' && in_array((string) $notice->status, ['sent', 'approved'], true)) {
            $update['status'] = 'delivered';
        }
        if ($state === 'failed' && in_array((string) $notice->status, ['sent', 'approved'], true)) {
            $update['status'] = 'escalated';
        }
        $notice->update($update);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{defer_until:\Illuminate\Support\CarbonInterface|null}
     */
    private function evaluateDispatchPolicy(string $channel, int $recipientCount, array $payload = []): array
    {
        if ($channel !== 'sms') {
            return ['defer_until' => null];
        }

        $purpose = strtolower((string) ($payload['purpose'] ?? ''));
        if (in_array($purpose, ['manual_message', 'conversation_reply'], true)) {
            return ['defer_until' => null];
        }

        $now = now();
        $startHour = (int) PropertyPortalSetting::getValue('communications_sms_send_window_start_hour', '8');
        $endHour = (int) PropertyPortalSetting::getValue('communications_sms_send_window_end_hour', '19');
        $currentHour = (int) $now->format('G');
        if ($currentHour < $startHour || $currentHour >= $endHour) {
            $next = $now->copy()->startOfDay()->addDay()->setTime($startHour, 0);
            return ['defer_until' => $next];
        }

        $dailyLimit = (int) PropertyPortalSetting::getValue('communications_daily_sms_limit', '0');
        if ($dailyLimit > 0) {
            $todaySent = PmMessageRecipient::query()
                ->withoutGlobalScopes()
                ->where('channel', 'sms')
                ->whereIn('status', ['sent', 'delivered'])
                ->whereDate('created_at', $now->toDateString())
                ->count();
            if ($todaySent + $recipientCount > $dailyLimit) {
                $next = $now->copy()->addDay()->startOfDay()->setTime($startHour, 0);
                return ['defer_until' => $next];
            }
        }

        return ['defer_until' => null];
    }

    private function guardSmsBatchAffordability(PmMessage $message, int $recipientCount): void
    {
        if ($recipientCount < 1) {
            return;
        }

        $afford = $this->sms->canAffordRecipients($recipientCount);
        if (! ($afford['ok'] ?? false)) {
            $this->smsWalletMonitor->notifyBatchShortfall($recipientCount, $afford, (int) $message->id);
        }
    }

    private function syncConversationForRecipient(PmMessageRecipient $recipient, string $direction, ?string $error = null): void
    {
        $message = $recipient->message;
        if (! $message) {
            return;
        }

        $contactType = $recipient->recipient_type ?: 'unknown';
        $contactId = $recipient->recipient_id;
        $conversation = PmConversation::query()
            ->where('contact_type', $contactType)
            ->where('contact_id', $contactId)
            ->where('status', 'open')
            ->latest('last_message_at')
            ->first();
        if (! $conversation) {
            $conversation = PmConversation::query()->create([
                'pm_tenant_id' => $contactType === 'tenant' ? $contactId : null,
                'contact_type' => $contactType,
                'contact_id' => $contactId,
                'contact_name' => $contactType === 'tenant' ? PmTenant::query()->find($contactId)?->name : null,
                'contact_address' => $recipient->to_address,
                'category' => $message->category,
                'topic' => $message->subject ?: ucfirst(str_replace('_', ' ', $message->category)),
                'status' => 'open',
                'priority' => $message->priority,
                'last_message_at' => now(),
            ]);
        }

        PmConversationMessage::query()->create([
            'conversation_id' => $conversation->id,
            'message_id' => $message->id,
            'direction' => $direction,
            'channel' => $recipient->channel,
            'sender_type' => 'user',
            'sender_id' => $message->created_by_user_id,
            'to_address' => $recipient->to_address,
            'body' => $error ? ($message->body."\n\n[Delivery error] ".$error) : $message->body,
            'sent_at' => now(),
            'meta' => [
                'recipient_status' => $recipient->status,
            ],
        ]);

        $conversationUpdates = ['last_message_at' => now()];
        if ($direction === 'inbound') {
            $conversationUpdates['last_inbound_at'] = now();
        } elseif ($conversation->last_inbound_at && ! $conversation->first_response_at) {
            $conversationUpdates['first_response_at'] = now();
        }
        $conversation->update($conversationUpdates);
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    private function renderTemplate(string $text, array $variables): string
    {
        if ($text === '' || $variables === []) {
            return $text;
        }

        foreach ($variables as $key => $value) {
            $text = str_replace('{{'.$key.'}}', (string) $value, $text);
            $text = str_replace('{'.$key.'}', (string) $value, $text);
        }

        // Support human-friendly single-brace placeholders used in bulk
        // reminders (e.g. {Name}, {Unit}, {Balance}).
        $aliases = [
            'Name' => ['tenant_name', 'name', 'tenant'],
            'Unit' => ['unit_name', 'unit', 'property_unit'],
            'Balance' => ['balance', 'account_balance', 'balance_due', 'updated_balance'],
        ];
        foreach ($aliases as $placeholder => $keys) {
            foreach ($keys as $key) {
                if (array_key_exists($key, $variables)) {
                    $value = (string) $variables[$key];
                    $text = str_replace('{'.$placeholder.'}', $value, $text);
                    $text = str_replace('{'.strtolower($placeholder).'}', $value, $text);
                    break;
                }
            }
        }

        return $text;
    }

    private function messageLogSentDuplicate(PmMessageRecipient $recipient): bool
    {
        $subject = trim((string) ($recipient->message?->subject ?? ''));
        $to = trim((string) $recipient->to_address);
        if ($subject === '' || $to === '') {
            return false;
        }

        return PmMessageLog::query()
            ->withoutGlobalScopes()
            ->where('channel', $recipient->channel)
            ->where('delivery_status', 'sent')
            ->where('to_address', $to)
            ->where('subject', $subject)
            ->whereDate('created_at', now()->toDateString())
            ->exists();
    }

    /**
     * @return array{released: int, skipped: int, failed: int}
     */
    public function releaseDueScheduledMessages(int $limit = 100): array
    {
        $released = 0;
        $skipped = 0;
        $failed = 0;

        $messages = PmMessage::query()
            ->where('status', 'scheduled')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->limit($limit)
            ->get();

        foreach ($messages as $message) {
            try {
                if ($this->releaseScheduledMessage($message)) {
                    $released++;
                } else {
                    $skipped++;
                }
            } catch (\Throwable) {
                $failed++;
            }
        }

        return compact('released', 'skipped', 'failed');
    }

    public function releaseScheduledMessage(PmMessage $message): bool
    {
        $message->loadMissing('recipients');
        if ((string) $message->status !== 'scheduled') {
            return false;
        }

        $pending = $message->recipients
            ->filter(fn (PmMessageRecipient $recipient) => in_array($recipient->status, ['scheduled', 'queued'], true));

        if ($message->channel === 'sms' && $pending->isNotEmpty()) {
            $afford = $this->sms->canAffordRecipients($pending->count());
            if (! ($afford['ok'] ?? false)) {
                $this->smsWalletMonitor->notifyBatchShortfall($pending->count(), $afford, (int) $message->id);

                return false;
            }
        }

        $message->update([
            'status' => 'queued',
            'queued_at' => now(),
        ]);

        PmMessageRecipient::query()
            ->where('message_id', $message->id)
            ->where('status', 'scheduled')
            ->update([
                'status' => 'queued',
                'queued_at' => now(),
            ]);

        $fresh = $message->fresh(['recipients']);
        if ($fresh->batch_id !== null) {
            SendBulkCommunicationJob::dispatch((int) $fresh->id);
        } else {
            $this->queueMessageRecipients($fresh, sync: false);
        }

        return true;
    }

    private function maxRetriesFor(PmMessageRecipient $recipient): int
    {
        $configured = max(1, (int) config('property_communication.sms_auto_retry.max_retries', 5));
        $stored = (int) ($recipient->max_retries ?? 0);

        return max($configured, $stored > 0 ? $stored : $configured);
    }

    private function retryDelayMinutes(string $reason): int
    {
        $error = strtolower($reason);

        if (
            str_contains($error, 'balance')
            || str_contains($error, 'insufficient')
            || str_contains($error, 'top up')
            || str_contains($error, 'top-up')
        ) {
            return max(1, (int) config('property_communication.sms_auto_retry.balance_retry_minutes', 60));
        }

        if ($this->isRateLimitError($error)) {
            return max(1, (int) config('property_communication.sms_auto_retry.rate_limit_retry_minutes', 15));
        }

        return max(1, (int) config('property_communication.sms_auto_retry.default_retry_minutes', 10));
    }

    private function isRateLimitError(string $error): bool
    {
        return str_contains($error, '429')
            || str_contains($error, 'rate_limit')
            || str_contains($error, 'too many requests')
            || str_contains($error, 'busy');
    }
}
