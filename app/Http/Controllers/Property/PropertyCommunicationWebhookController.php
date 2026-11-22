<?php

namespace App\Http\Controllers\Property;

use App\Http\Controllers\Controller;
use App\Models\PmConversation;
use App\Models\PmConversationMessage;
use App\Models\PmListingLead;
use App\Models\PmTenant;
use App\Models\PmVendor;
use App\Models\PropertyPortalSetting;
use App\Models\PmMessageRecipient;
use App\Models\Employee;
use App\Models\User;
use App\Services\BulkSmsService;
use App\Services\Property\PradytecBulkSmsWebhookService;
use App\Services\Property\PropertyCommunicationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class PropertyCommunicationWebhookController extends Controller
{
    public function smsDelivery(Request $request, PropertyCommunicationService $service, BulkSmsService $bulkSms): Response
    {
        if (PropertyPortalSetting::getGlobalValue('sms_log_delivery_reports', '1') !== '1') {
            return response(['ok' => true, 'logged' => false]);
        }

        $secret = $bulkSms->deliveryReportSecret();
        $providedSecret = (string) $request->header('X-Delivery-Report-Secret', '');
        if ($secret === '') {
            return response(['ok' => false, 'error' => 'Delivery report authentication is not configured'], 503);
        }
        if ($providedSecret === '' || ! hash_equals($secret, $providedSecret)) {
            return response(['ok' => false, 'error' => 'Invalid delivery report secret'], 401);
        }

        $payload = $request->all();
        $providerId = (string) ($payload['provider_message_id'] ?? $payload['message_id'] ?? $payload['messageid'] ?? $payload['message-id'] ?? $payload['id'] ?? '');
        if ($providerId === '') {
            return response(['ok' => false, 'error' => 'provider_message_id is required'], 422);
        }

        $status = strtolower(trim((string) ($payload['status'] ?? $payload['delivery_status'] ?? $payload['description'] ?? $payload['delivery-description'] ?? '')));
        $status = match ($status) {
            'success', 'successful', 'deliveredtoterminal' => 'delivered',
            'failed', 'failure', 'absentsubscriber', 'deliveryimpossible', 'unknown', 'sendername blacklisted' => 'failed',
            'senttonetwork', 'scheduled', 'queued' => 'sent',
            default => $status,
        };
        $payload['status'] = $status;
        $payload['failure_reason'] = $payload['failure_reason'] ?? $payload['failureReason'] ?? null;

        $provider = strtolower(trim((string) ($payload['provider'] ?? $request->query('provider', 'bulksms'))));
        if (! in_array($provider, ['bulksms', 'pradytec', 'africastalking', 'twilio', 'infobip', 'vonage', 'advanta', 'celcom'], true)) {
            return response(['ok' => false, 'error' => 'Unsupported delivery report provider'], 422);
        }
        $service->markProviderCallback($provider, $providerId, $payload);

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
        [$contactType, $contactId, $contactName] = $this->resolveInboundContact($digits);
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

    public function emailInbound(Request $request): Response
    {
        $secret = trim((string) config('services.property_email_ingest.secret', ''));
        if ($secret === '') {
            return response(['ok' => false, 'error' => 'Email ingestion is not configured'], 503);
        }
        $timestamp = trim((string) $request->header('X-Email-Webhook-Timestamp', ''));
        $signature = trim((string) $request->header('X-Email-Webhook-Signature', ''));
        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300 || $signature === '') {
            return response(['ok' => false, 'error' => 'Invalid or expired webhook signature'], 401);
        }
        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);
        if (! hash_equals($expected, preg_replace('/^sha256=/i', '', $signature) ?? '')) {
            return response(['ok' => false, 'error' => 'Invalid or expired webhook signature'], 401);
        }

        $from = strtolower(trim((string) ($request->input('from.email') ?? $request->input('from') ?? $request->input('sender') ?? '')));
        if (preg_match('/<([^<>]+)>/', $from, $matches)) $from = strtolower(trim($matches[1]));
        $validated = validator(['from' => $from, 'subject' => $request->input('subject'), 'text' => $request->input('text') ?? $request->input('body')], [
            'from' => ['required', 'email:rfc', 'max:255'], 'subject' => ['nullable', 'string', 'max:255'], 'text' => ['required', 'string', 'max:50000'],
        ])->validate();
        $providerId = trim((string) ($request->input('message_id') ?? $request->input('message-id') ?? ''));
        if ($providerId !== '' && PmConversationMessage::withoutGlobalScopes()->where('channel', 'email')->where('meta->provider_message_id', $providerId)->exists()) {
            return response(['ok' => true, 'duplicate' => true]);
        }

        [$type, $id, $name] = $this->resolveInboundEmail($from);
        $conversationQuery = PmConversation::withoutGlobalScopes()->where('contact_type', $type)->where('status', 'open');
        $conversation = $id > 0 ? $conversationQuery->where('contact_id', $id)->latest('last_message_at')->first()
            : $conversationQuery->where('contact_address', $from)->latest('last_message_at')->first();
        if (! $conversation) {
            $conversation = PmConversation::withoutGlobalScopes()->create([
                'pm_tenant_id' => $type === 'tenant' && $id > 0 ? $id : null, 'contact_type' => $type,
                'contact_id' => $id > 0 ? $id : null, 'contact_name' => $name ?: $from, 'contact_address' => $from,
                'category' => 'inbound_email', 'topic' => trim((string) ($validated['subject'] ?? '')) ?: 'Inbound email', 'status' => 'open', 'priority' => 'normal',
            ]);
        }
        PmConversationMessage::withoutGlobalScopes()->create([
            'conversation_id' => $conversation->id, 'direction' => 'inbound', 'channel' => 'email',
            'sender_type' => $type, 'sender_id' => $id > 0 ? $id : null, 'to_address' => $from,
            'body' => trim((string) $validated['text']), 'sent_at' => now(),
            'meta' => ['provider_message_id' => $providerId ?: null, 'subject' => $validated['subject'] ?? null, 'provider' => $request->input('provider')],
        ]);
        $conversation->update(['last_message_at' => now(), 'last_inbound_at' => now(), 'first_response_at' => null, 'contact_address' => $from]);

        return response(['ok' => true, 'conversation_id' => $conversation->id]);
    }

    /** @return array{0:string,1:int,2:?string} */
    private function resolveInboundEmail(string $email): array
    {
        $matches = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('pm_tenants') && \Illuminate\Support\Facades\Schema::hasColumn('pm_tenants', 'email')) {
            foreach (PmTenant::withoutGlobalScopes()->whereRaw('LOWER(email) = ?', [$email])->limit(2)->get(['id', 'name']) as $row) $matches[] = ['tenant', (int) $row->id, (string) $row->name];
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('users')) {
            foreach (User::query()->whereRaw('LOWER(email) = ?', [$email])->where('property_portal_role', 'landlord')->limit(2)->get(['id', 'name']) as $row) $matches[] = ['landlord', (int) $row->id, (string) $row->name];
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('pm_vendors') && \Illuminate\Support\Facades\Schema::hasColumn('pm_vendors', 'email')) {
            foreach (\App\Models\PmVendor::withoutGlobalScopes()->whereRaw('LOWER(email) = ?', [$email])->limit(2)->get(['id', 'name']) as $row) $matches[] = ['vendor', (int) $row->id, (string) $row->name];
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('pm_listing_leads') && \Illuminate\Support\Facades\Schema::hasColumn('pm_listing_leads', 'email')) {
            foreach (PmListingLead::withoutGlobalScopes()->whereRaw('LOWER(email) = ?', [$email])->limit(2)->get(['id', 'name']) as $row) $matches[] = ['prospect', (int) $row->id, (string) $row->name];
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('employees') && \Illuminate\Support\Facades\Schema::hasColumn('employees', 'email')) {
            foreach (Employee::query()->whereRaw('LOWER(email) = ?', [$email])->limit(2)->get(['id', 'name']) as $row) $matches[] = ['staff', (int) $row->id, (string) $row->name];
        }
        return count($matches) === 1 ? $matches[0] : ['unknown', 0, null];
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

        $processed = 0;
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) data_get($entry, 'changes', []) as $change) {
                $value = (array) ($change['value'] ?? []);
                // A single Meta app webhook can report statuses from several
                // agency phone numbers. The signed payload is authenticated by
                // the app secret; delivery IDs route each status to its tenant.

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
                    [$contactType, $contactId, $contactName] = $this->resolveInboundContact($phoneDigits);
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

    /** @return array{0:string,1:int,2:?string} */
    private function resolveInboundContact(string $phoneDigits): array
    {
        $phoneDigits = preg_replace('/\D+/', '', $phoneDigits) ?? '';
        if ($phoneDigits === '') {
            return ['unknown', 0, null];
        }
        // Local Kenyan numbers (07...) and international numbers (2547...)
        // represent the same MSISDN. Match the national significant number.
        $phoneSuffix = substr($phoneDigits, -9);
        if (strlen($phoneSuffix) !== 9) {
            return ['unknown', 0, null];
        }

        $matches = [];
        $tenantMatches = PmTenant::query()->where('phone', 'like', '%'.$phoneSuffix)->limit(2)->get(['id', 'name']);
        foreach ($tenantMatches as $tenant) {
            $matches[] = ['tenant', (int) $tenant->id, (string) $tenant->name];
        }

        $landlordMatches = User::query()->where('property_portal_role', 'landlord')
            ->whereHas('landlordPortalProfile', fn ($query) => $query->where('mpesa_phone', 'like', '%'.$phoneSuffix))
            ->limit(2)->get(['id', 'name']);
        foreach ($landlordMatches as $landlord) {
            $matches[] = ['landlord', (int) $landlord->id, (string) $landlord->name];
        }

        $vendorMatches = PmVendor::query()->where('status', 'active')
            ->where('phone', 'like', '%'.$phoneSuffix)->limit(2)->get(['id', 'name']);
        foreach ($vendorMatches as $vendor) {
            $matches[] = ['vendor', (int) $vendor->id, (string) $vendor->name];
        }

        $prospectMatches = PmListingLead::query()->where('phone', 'like', '%'.$phoneSuffix)
            ->limit(2)->get(['id', 'name']);
        foreach ($prospectMatches as $prospect) {
            $matches[] = ['prospect', (int) $prospect->id, (string) $prospect->name];
        }

        if (count($matches) !== 1) {
            return ['unknown', 0, null];
        }

        return $matches[0];
    }
}
