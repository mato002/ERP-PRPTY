<?php

namespace App\Http\Controllers\Property;

use App\Http\Controllers\Controller;
use App\Models\PmConversation;
use App\Models\PmConversationMessage;
use App\Models\PmTenant;
use App\Models\PmVendor;
use App\Models\PmMessageRecipient;
use App\Models\User;
use App\Services\BulkSmsService;
use App\Services\Property\PradytecBulkSmsWebhookService;
use App\Services\Property\PropertyCommunicationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class PropertyCommunicationWebhookController extends Controller
{
    public function smsDelivery(Request $request, PropertyCommunicationService $service): Response
    {
        $payload = $request->all();
        $providerId = (string) ($payload['provider_message_id'] ?? $payload['message_id'] ?? '');
        if ($providerId === '') {
            return response(['ok' => false, 'error' => 'provider_message_id is required'], 422);
        }

        $service->markProviderCallback('bulksms', $providerId, $payload);

        return response(['ok' => true]);
    }

    public function pradytec(
        Request $request,
        BulkSmsService $bulkSms,
        PradytecBulkSmsWebhookService $handler,
    ): Response {
        $raw = $request->getContent();
        $signature = $request->header('X-Webhook-Signature');

        if (! $bulkSms->verifyWebhookSignature($raw, is_string($signature) ? $signature : null)) {
            return response(['ok' => false, 'error' => 'Invalid webhook signature'], 401);
        }

        $payload = json_decode($raw, true);
        if (! is_array($payload)) {
            return response(['ok' => false, 'error' => 'Invalid JSON payload'], 422);
        }

        $event = trim((string) ($request->header('X-Webhook-Event') ?? $payload['event'] ?? ''));
        if ($event === '') {
            return response(['ok' => false, 'error' => 'Missing event'], 422);
        }

        $expectedClient = trim((string) config('bulksms.provider.client_id', ''));
        $payloadClient = trim((string) ($payload['client_id'] ?? ''));
        if ($expectedClient !== '' && $payloadClient !== '' && $expectedClient !== $payloadClient) {
            return response(['ok' => false, 'error' => 'Client mismatch'], 403);
        }

        try {
            $handler->handle($event, $payload);
        } catch (\Throwable $e) {
            Log::error('Pradytec webhook processing failed', [
                'event' => $event,
                'error' => $e->getMessage(),
            ]);

            return response(['ok' => false, 'error' => 'Processing failed'], 500);
        }

        return response(['ok' => true]);
    }

    public function smsInbound(Request $request, BulkSmsService $bulkSms): Response
    {
        $signature = $request->header('X-Webhook-Signature');
        if (! $bulkSms->verifyWebhookSignature($request->getContent(), is_string($signature) ? $signature : null)) {
            return response(['ok' => false, 'error' => 'Invalid webhook signature'], 401);
        }

        $from = trim((string) ($request->input('from') ?? $request->input('phone') ?? ''));
        $body = trim((string) ($request->input('body') ?? $request->input('message') ?? ''));
        if ($from === '' || $body === '') {
            return response(['ok' => false, 'error' => 'from and body are required'], 422);
        }

        $normalizedFrom = app(BulkSmsService::class)->normalizeRecipientList($from)[0] ?? $from;
        $digits = preg_replace('/\D+/', '', $normalizedFrom);
        $tenantMatches = PmTenant::query()->where('phone', 'like', '%'.$digits)->limit(2)->get(['id', 'name']);
        $tenant = $tenantMatches->count() === 1 ? $tenantMatches->first() : null;
        $contactType = $tenant ? 'tenant' : 'unknown';
        $contactId = (int) ($tenant?->id ?? 0);
        $contactName = $tenant?->name;
        if (! $tenant && $tenantMatches->isEmpty()) {
            $landlords = User::query()->where('property_portal_role', 'landlord')
                ->whereHas('landlordPortalProfile', fn ($query) => $query->where('mpesa_phone', 'like', '%'.$digits))
                ->limit(2)->get(['id', 'name']);
            $landlord = $landlords->count() === 1 ? $landlords->first() : null;
            if ($landlord) {
                $contactType = 'landlord';
                $contactId = (int) $landlord->id;
                $contactName = $landlord->name;
            }
            if (! $landlord && $landlords->isEmpty()) {
                $vendors = PmVendor::query()->where('status', 'active')->where('phone', 'like', '%'.$digits)->limit(2)->get(['id', 'name']);
                $vendor = $vendors->count() === 1 ? $vendors->first() : null;
                if ($vendor) {
                    $contactType = 'vendor';
                    $contactId = (int) $vendor->id;
                    $contactName = $vendor->name;
                }
            }
        }
        $contactId = $contactId > 0 ? $contactId : null;
        $conversationQuery = PmConversation::query()
            ->where('contact_type', $contactType)
            ->where('status', 'open');
        $conversationQuery = $contactId
            ? $conversationQuery->where('contact_id', $contactId)
            : $conversationQuery->where('contact_address', $normalizedFrom);
        $conversation = $conversationQuery->latest('last_message_at')->first();
        if (! $conversation) {
            $conversation = PmConversation::query()->create([
                'pm_tenant_id' => $contactType === 'tenant' ? $contactId : null,
                'contact_type' => $contactType,
                'contact_id' => $contactId,
                'contact_name' => $contactName ?: $from,
                'contact_address' => $normalizedFrom,
                'category' => 'inbound_sms',
                'topic' => 'Inbound SMS',
                'status' => 'open',
                'priority' => 'normal',
            ]);
        }

        PmConversationMessage::query()->create([
            'conversation_id' => $conversation->id,
            'direction' => 'inbound',
            'channel' => 'sms',
            'sender_type' => $contactType,
            'sender_id' => $contactId,
            'to_address' => $normalizedFrom,
            'body' => $body,
            'sent_at' => now(),
            'meta' => $request->all(),
        ]);

        $conversation->update(['last_message_at' => now(), 'last_inbound_at' => now(), 'first_response_at' => null, 'contact_address' => $normalizedFrom]);
        $lastOutbound = PmMessageRecipient::query()->where('channel', 'sms')->where('to_address', $normalizedFrom)
            ->whereIn('status', ['sent', 'delivered'])->whereNull('replied_at')->latest('sent_at')->first();
        $lastOutbound?->update(['replied_at' => now()]);

        return response(['ok' => true]);
    }

    public function whatsapp(Request $request, PropertyCommunicationService $communications): Response
    {
        if ($request->isMethod('get')) {
            $mode = (string) ($request->query('hub.mode') ?? $request->query('hub_mode', ''));
            $token = (string) ($request->query('hub.verify_token') ?? $request->query('hub_verify_token', ''));
            $challenge = (string) ($request->query('hub.challenge') ?? $request->query('hub_challenge', ''));
            $expectedToken = trim((string) config('services.whatsapp.verify_token'));
            abort_if($expectedToken === '', 503, 'WhatsApp webhook verification is not configured.');
            abort_unless($mode === 'subscribe' && hash_equals($expectedToken, $token), 403);
            return response($challenge, 200)->header('Content-Type', 'text/plain');
        }

        $raw = $request->getContent();
        $secret = trim((string) config('services.whatsapp.app_secret'));
        $signature = (string) $request->header('X-Hub-Signature-256', '');
        if ($secret === '') return response(['ok' => false, 'error' => 'WhatsApp webhook signature is not configured.'], 503);
        $expectedSignature = 'sha256='.hash_hmac('sha256', $raw, $secret);
        if ($signature === '' || ! hash_equals($expectedSignature, $signature)) {
            return response(['ok' => false, 'error' => 'Invalid WhatsApp webhook signature.'], 401);
        }

        $payload = json_decode($raw, true);
        if (! is_array($payload) || ($payload['object'] ?? '') !== 'whatsapp_business_account') {
            return response(['ok' => false, 'error' => 'Invalid WhatsApp webhook payload.'], 422);
        }

        $expectedPhoneNumberId = trim((string) config('services.whatsapp.phone_number_id'));
        $processed = 0;
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) data_get($entry, 'changes', []) as $change) {
                $value = (array) ($change['value'] ?? []);
                $incomingPhoneNumberId = trim((string) data_get($value, 'metadata.phone_number_id', ''));
                if ($expectedPhoneNumberId !== '' && $incomingPhoneNumberId !== '' && ! hash_equals($expectedPhoneNumberId, $incomingPhoneNumberId)) continue;

                foreach ((array) ($value['statuses'] ?? []) as $status) {
                    $providerId = trim((string) ($status['id'] ?? ''));
                    if ($providerId !== '') {
                        $communications->markProviderCallback('whatsapp_cloud_api', $providerId, [
                            'status' => (string) ($status['status'] ?? ''),
                            'timestamp' => $status['timestamp'] ?? null,
                            'recipient_id' => $status['recipient_id'] ?? null,
                            'errors' => $status['errors'] ?? [],
                        ]);
                    }
                }

                foreach ((array) ($value['messages'] ?? []) as $message) {
                    $phone = trim((string) ($message['from'] ?? ''));
                    if ($phone === '') continue;
                    $normalizedPhone = app(BulkSmsService::class)->normalizeRecipientList($phone)[0] ?? $phone;
                    $phoneDigits = preg_replace('/\D+/', '', $normalizedPhone);
                    $tenantMatches = PmTenant::query()->where('phone', 'like', '%'.$phoneDigits)->limit(2)->get(['id', 'name']);
                    $tenant = $tenantMatches->count() === 1 ? $tenantMatches->first() : null;
                    $contactType = $tenant ? 'tenant' : 'unknown';
                    $contactId = (int) ($tenant?->id ?? 0);
                    $contactName = $tenant?->name;
                    if (! $tenant && $tenantMatches->isEmpty()) {
                        $landlords = User::query()->where('property_portal_role', 'landlord')
                            ->whereHas('landlordPortalProfile', fn ($query) => $query->where('mpesa_phone', 'like', '%'.$phoneDigits))
                            ->limit(2)->get(['id', 'name']);
                        $landlord = $landlords->count() === 1 ? $landlords->first() : null;
                        if ($landlord) {
                            $contactType = 'landlord';
                            $contactId = (int) $landlord->id;
                            $contactName = $landlord->name;
                        }
                        if (! $landlord && $landlords->isEmpty()) {
                            $vendors = PmVendor::query()->where('status', 'active')->where('phone', 'like', '%'.$phoneDigits)->limit(2)->get(['id', 'name']);
                            $vendor = $vendors->count() === 1 ? $vendors->first() : null;
                            if ($vendor) {
                                $contactType = 'vendor';
                                $contactId = (int) $vendor->id;
                                $contactName = $vendor->name;
                            }
                        }
                    }
                    $contactId = $contactId > 0 ? $contactId : null;
                    $conversationQuery = PmConversation::query()->where('contact_type', $contactType)->where('status', 'open');
                    $conversationQuery = $contactId
                        ? $conversationQuery->where('contact_id', $contactId)
                        : $conversationQuery->where('contact_address', $normalizedPhone);
                    $conversation = $conversationQuery->latest('last_message_at')->first();
                    if (! $conversation) {
                        $conversation = PmConversation::query()->create([
                            'pm_tenant_id' => $contactType === 'tenant' ? $contactId : null,
                            'contact_type' => $contactType,
                            'contact_id' => $contactId,
                            'contact_name' => $contactName ?: $normalizedPhone,
                            'contact_address' => $normalizedPhone,
                            'category' => 'inbound_whatsapp',
                            'topic' => 'Inbound WhatsApp',
                            'status' => 'open',
                            'priority' => 'normal',
                        ]);
                    }

                    $providerMessageId = trim((string) ($message['id'] ?? ''));
                    $duplicate = $providerMessageId !== '' && PmConversationMessage::query()
                        ->where('conversation_id', $conversation->id)
                        ->where('meta->whatsapp_message_id', $providerMessageId)->exists();
                    if ($duplicate) continue;

                    $body = (string) (data_get($message, 'text.body')
                        ?? data_get($message, 'button.text')
                        ?? data_get($message, 'interactive.button_reply.title')
                        ?? data_get($message, 'interactive.list_reply.title')
                        ?? '['.ucfirst((string) ($message['type'] ?? 'message')).' received]');
                    PmConversationMessage::query()->create([
                        'conversation_id' => $conversation->id,
                        'direction' => 'inbound',
                        'channel' => 'whatsapp',
                        'sender_type' => $contactType,
                        'sender_id' => $contactId,
                        'to_address' => $normalizedPhone,
                        'body' => $body,
                        'sent_at' => now(),
                        'meta' => ['whatsapp_message_id' => $providerMessageId, 'message_type' => $message['type'] ?? null],
                    ]);
                    $conversation->update([
                        'last_message_at' => now(),
                        'last_inbound_at' => now(),
                        'first_response_at' => null,
                        'contact_address' => $normalizedPhone,
                    ]);
                    PmMessageRecipient::query()->where('channel', 'whatsapp')->where('to_address', $normalizedPhone)
                        ->whereIn('status', ['sent', 'delivered'])->whereNull('replied_at')->latest('sent_at')->first()
                        ?->update(['replied_at' => now()]);
                    $processed++;
                }
            }
        }

        return response(['ok' => true, 'processed' => $processed]);
    }
}
