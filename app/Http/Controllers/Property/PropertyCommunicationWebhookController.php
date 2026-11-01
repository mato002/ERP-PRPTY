<?php

namespace App\Http\Controllers\Property;

use App\Http\Controllers\Controller;
use App\Models\PmConversation;
use App\Models\PmConversationMessage;
use App\Models\PmTenant;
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
}
