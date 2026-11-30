<?php

namespace App\Services\Payments;

use App\Models\PropertyPortalSetting;

final class SubscriptionGatewayManager
{
    /** @return array<string,array{label:string,configured:bool,supported:bool,detail:string}> */
    public function catalog(): array
    {
        $darajaConfig = $this->darajaConfiguration();
        $darajaConfigured = collect(['consumer_key', 'consumer_secret', 'passkey', 'stk_shortcode', 'stk_callback_url'])->every(fn (string $key): bool => filled($darajaConfig[$key] ?? null));
        $paystackConfigured = filled(config('services.paystack.secret_key'));
        $pesapalConfigured = filled(config('services.pesapal.consumer_key')) && filled(config('services.pesapal.consumer_secret')) && filled(config('services.pesapal.ipn_id'));
        $intasendConfigured = filled(config('services.intasend.publishable_key')) && filled(config('services.intasend.secret_key')) && filled(config('services.intasend.webhook_challenge'));
        $flutterwaveConfigured = filled(config('services.flutterwave.secret_key')) && filled(config('services.flutterwave.webhook_secret_hash'));
        $tinggConfigured = filled(config('services.tingg.api_key')) && filled(config('services.tingg.client_id')) && filled(config('services.tingg.client_secret')) && filled(config('services.tingg.service_code'));
        $dpoConfigured = filled(config('services.dpo.company_token')) && filled(config('services.dpo.service_type_id'));

        return [
            'daraja' => ['label' => 'M-Pesa Daraja STK', 'configured' => $darajaConfigured, 'supported' => true, 'detail' => $darajaConfigured ? 'Safaricom STK push is ready.' : 'Add Daraja consumer key, secret, shortcode, passkey and callback URL.'],
            'paystack' => ['label' => 'Paystack (card / M-Pesa)', 'configured' => $paystackConfigured, 'supported' => true, 'detail' => $paystackConfigured ? 'Paystack checkout is ready.' : 'Add PAYSTACK_SECRET_KEY.'],
            'pesapal' => ['label' => 'Pesapal', 'configured' => $pesapalConfigured, 'supported' => true, 'detail' => $pesapalConfigured ? 'Pesapal hosted checkout and IPN verification are ready.' : 'Configure consumer credentials and register the Pesapal IPN URL.'],
            'intasend' => ['label' => 'IntaSend', 'configured' => $intasendConfigured, 'supported' => true, 'detail' => $intasendConfigured ? 'IntaSend hosted checkout and challenge-verified webhook are ready.' : 'Configure publishable/secret keys and the webhook challenge.'],
            'flutterwave' => ['label' => 'Flutterwave', 'configured' => $flutterwaveConfigured, 'supported' => true, 'detail' => $flutterwaveConfigured ? 'Flutterwave checkout and signature-verified webhook are ready.' : 'Configure the secret key and webhook secret hash.'],
            'tingg' => ['label' => 'Cellulant / Tingg', 'configured' => $tinggConfigured, 'supported' => true, 'detail' => $tinggConfigured ? 'Tingg Express Checkout and status verification are ready.' : 'Configure API key, client credentials and service code.'],
            'dpo' => ['label' => 'DPO Pay', 'configured' => $dpoConfigured, 'supported' => true, 'detail' => $dpoConfigured ? 'DPO hosted checkout and verifyToken reconciliation are ready.' : 'Configure company token and service type ID.'],
        ];
    }

    public function selected(): string
    {
        $selected = strtolower(trim((string) PropertyPortalSetting::getGlobalValue('subscription_payment_gateway', (string) config('services.subscription_gateway', 'daraja'))));
        $entry = $this->catalog()[$selected] ?? null;

        return $entry && $entry['supported'] && $entry['configured'] ? $selected : $this->firstReady() ?? 'daraja';
    }

    public function firstReady(): ?string
    {
        foreach ($this->catalog() as $key => $entry) if ($entry['supported'] && $entry['configured']) return $key;
        return null;
    }

    public function isReady(string $key): bool
    {
        $entry = $this->catalog()[$key] ?? null;

        return (bool) ($entry && $entry['supported'] && $entry['configured']);
    }

    public function setSelected(string $key): void
    {
        abort_unless($this->isReady($key), 422, 'The selected gateway is not configured and supported.');
        PropertyPortalSetting::setGlobalValue('subscription_payment_gateway', $key);
    }

    public function darajaConfiguration(): array
    {
        $env = (array) config('services.mpesa', []);
        $value = static function (string $key, string $fallback = ''): string {
            $stored = trim((string) PropertyPortalSetting::getGlobalValue($key, ''));
            if ($stored !== '' && in_array($key, ['mpesa_consumer_secret', 'mpesa_passkey'], true)) {
                try { $stored = decrypt($stored); } catch (\Throwable) { /* Legacy plaintext settings are supported. */ }
            }
            return $stored !== '' ? $stored : trim($fallback);
        };
        return array_merge($env, [
            'consumer_key' => $value('mpesa_consumer_key', (string) ($env['consumer_key'] ?? '')),
            'consumer_secret' => $value('mpesa_consumer_secret', (string) ($env['consumer_secret'] ?? '')),
            'passkey' => $value('mpesa_passkey', (string) ($env['passkey'] ?? '')),
            'stk_shortcode' => $value('mpesa_shortcode', (string) ($env['stk_shortcode'] ?? $env['shortcode'] ?? '')),
            'stk_callback_url' => $value('mpesa_callback_url', url('/webhooks/mpesa/stk-callback')),
        ]);
    }
}
