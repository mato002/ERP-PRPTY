<?php

namespace Tests\Feature\Property\Communications;

use App\Services\BulkSmsService;
use App\Services\Property\PropertyCommunicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmsDeliveryWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_delivery_report_is_rejected_when_authentication_is_not_configured(): void
    {
        $this->mock(BulkSmsService::class, function ($mock): void {
            $mock->shouldReceive('deliveryReportSecret')->once()->andReturn('');
        });
        $this->mock(PropertyCommunicationService::class, function ($mock): void {
            $mock->shouldNotReceive('markProviderCallback');
        });

        $this->postJson(route('webhooks.property.communications.sms_delivery'), [
            'provider_message_id' => 'msg-123',
            'status' => 'delivered',
        ])->assertStatus(503);
    }

    public function test_delivery_report_requires_the_configured_secret(): void
    {
        $this->mock(BulkSmsService::class, function ($mock): void {
            $mock->shouldReceive('deliveryReportSecret')->once()->andReturn('delivery-secret');
        });
        $this->mock(PropertyCommunicationService::class, function ($mock): void {
            $mock->shouldNotReceive('markProviderCallback');
        });

        $this->postJson(route('webhooks.property.communications.sms_delivery'), [
            'provider_message_id' => 'msg-123',
            'status' => 'delivered',
        ])->assertUnauthorized();
    }

    public function test_delivery_report_with_secret_is_processed(): void
    {
        $this->mock(BulkSmsService::class, function ($mock): void {
            $mock->shouldReceive('deliveryReportSecret')->once()->andReturn('delivery-secret');
        });
        $this->mock(PropertyCommunicationService::class, function ($mock): void {
            $mock->shouldReceive('markProviderCallback')->once()->withArgs(
                fn (string $provider, string $id, array $payload): bool => $provider === 'bulksms'
                    && $id === 'msg-123'
                    && ($payload['status'] ?? '') === 'delivered'
            );
        });

        $this->withHeader('X-Delivery-Report-Secret', 'delivery-secret')
            ->postJson(route('webhooks.property.communications.sms_delivery'), [
                'provider_message_id' => 'msg-123',
                'status' => 'delivered',
            ])->assertOk();
    }
}
