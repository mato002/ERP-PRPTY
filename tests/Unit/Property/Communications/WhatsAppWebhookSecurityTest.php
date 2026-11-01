<?php

namespace Tests\Unit\Property\Communications;

use App\Http\Controllers\Property\PropertyCommunicationWebhookController;
use App\Services\Property\PropertyCommunicationService;
use Illuminate\Http\Request;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class WhatsAppWebhookSecurityTest extends TestCase
{
    public function test_webhook_verification_returns_challenge_only_for_configured_token(): void
    {
        config(['services.whatsapp.verify_token' => 'expected-token']);
        $request = Request::create('/webhooks/property/communications/whatsapp', 'GET', [
            'hub.mode' => 'subscribe',
            'hub.verify_token' => 'expected-token',
            'hub.challenge' => 'challenge-value',
        ]);

        $response = app(PropertyCommunicationWebhookController::class)->whatsapp(
            $request,
            Mockery::mock(PropertyCommunicationService::class),
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('challenge-value', $response->getContent());

        $request->query->set('hub.verify_token', 'wrong-token');
        $this->expectException(HttpException::class);
        app(PropertyCommunicationWebhookController::class)->whatsapp(
            $request,
            Mockery::mock(PropertyCommunicationService::class),
        );
    }

    public function test_post_rejects_an_invalid_meta_signature(): void
    {
        config(['services.whatsapp.app_secret' => 'test-app-secret']);
        $request = Request::create(
            '/webhooks/property/communications/whatsapp',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            '{"object":"whatsapp_business_account","entry":[]}',
        );
        $request->headers->set('X-Hub-Signature-256', 'sha256=invalid');

        $response = app(PropertyCommunicationWebhookController::class)->whatsapp(
            $request,
            Mockery::mock(PropertyCommunicationService::class),
        );

        $this->assertSame(401, $response->getStatusCode());
    }

    public function test_post_accepts_a_validly_signed_empty_event(): void
    {
        $secret = 'test-app-secret';
        $body = '{"object":"whatsapp_business_account","entry":[]}';
        config(['services.whatsapp.app_secret' => $secret]);
        $request = Request::create(
            '/webhooks/property/communications/whatsapp',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            $body,
        );
        $signature = 'sha256='.hash_hmac('sha256', $body, $secret);
        $request->headers->set('X-Hub-Signature-256', $signature);

        $response = app(PropertyCommunicationWebhookController::class)->whatsapp(
            $request,
            Mockery::mock(PropertyCommunicationService::class),
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['ok' => true, 'processed' => 0], json_decode($response->getContent(), true));
    }
}
