<?php

namespace App\Services\Payments;

use App\Models\AgentSubscriptionCheckout;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Hosted checkout adapters for non-Paystack subscription providers. */
final class HostedSubscriptionGatewayService
{
    private function statusUrl(AgentSubscriptionCheckout $checkout): string
    {
        $parameters = ['checkout' => $checkout->id];
        if ((bool) data_get($checkout->meta, 'workspace_modal_checkout')) {
            $parameters['embed'] = 1;
        }

        return URL::signedRoute('platform.checkout.status', $parameters);
    }

    /** @return array{ok:bool,url?:string,reference?:string,meta?:array,message?:string} */
    public function initiate(AgentSubscriptionCheckout $checkout, string $provider): array
    {
        try {
            return match ($provider) {
                'pesapal' => $this->pesapal($checkout),
                'intasend' => $this->intasend($checkout),
                'flutterwave' => $this->flutterwave($checkout),
                'tingg' => $this->tingg($checkout),
                'dpo' => $this->dpo($checkout),
                default => ['ok' => false, 'message' => 'Unsupported hosted checkout provider.'],
            };
        } catch (\Throwable $e) {
            logger()->warning('Hosted subscription gateway checkout initialization failed.', ['provider' => $provider, 'exception' => $e::class]);
            return ['ok' => false, 'message' => 'The payment provider could not start checkout. Check its credentials and try again.'];
        }
    }

    /** @return array{paid:bool,failed:bool,amount:float,currency:string,reference:string,raw:array} */
    public function verify(string $provider, AgentSubscriptionCheckout $checkout, array $payload, array $headers = []): array
    {
        return match ($provider) {
            'pesapal' => $this->verifyPesapal($checkout, $payload),
            'intasend' => $this->verifyIntasend($checkout, $payload),
            'flutterwave' => $this->verifyFlutterwave($checkout, $payload, $headers),
            'tingg' => $this->verifyTingg($checkout, $payload),
            'dpo' => $this->verifyDpo($checkout, $payload),
            default => ['paid' => false, 'failed' => false, 'amount' => 0, 'currency' => '', 'reference' => '', 'raw' => []],
        };
    }

    private function pesapal(AgentSubscriptionCheckout $checkout): array
    {
        $config = config('services.pesapal');
        $base = ($config['environment'] ?? 'sandbox') === 'production' ? 'https://pay.pesapal.com/v3/api' : 'https://cybqa.pesapal.com/pesapalv3/api';
        $token = Http::acceptJson()->post($base.'/Auth/RequestToken', ['consumer_key' => $config['consumer_key'], 'consumer_secret' => $config['consumer_secret']])->throw()->json('token');
        if (! filled($token)) return ['ok' => false, 'message' => 'Pesapal authentication failed.'];
        $reference = 'SUB-'.$checkout->id.'-'.Str::random(8);
        $name = $this->customer($checkout);
        $response = Http::withToken($token)->acceptJson()->post($base.'/Transactions/SubmitOrderRequest', [
            'id' => $reference, 'currency' => 'KES', 'amount' => round((float) $checkout->amount, 2),
            'description' => 'Property ERP subscription #'.$checkout->id, 'callback_url' => route('webhooks.subscription_gateway', ['provider' => 'pesapal']),
            'notification_id' => $config['ipn_id'], 'redirect_mode' => 'TOP_WINDOW',
            'billing_address' => ['email_address' => $checkout->user?->email, 'phone_number' => $checkout->phone, 'country_code' => 'KE', 'first_name' => $name[0], 'last_name' => $name[1]],
        ])->throw()->json();
        if (! filled($response['redirect_url'] ?? null) || ! filled($response['order_tracking_id'] ?? null)) return ['ok' => false, 'message' => 'Pesapal did not return a payment link.'];
        return ['ok' => true, 'url' => $response['redirect_url'], 'reference' => $reference, 'meta' => ['pesapal' => ['order_tracking_id' => $response['order_tracking_id'], 'merchant_reference' => $reference]]];
    }

    private function intasend(AgentSubscriptionCheckout $checkout): array
    {
        $name = $this->customer($checkout);
        $config = config('services.intasend');
        $response = Http::withHeaders(['X-IntaSend-Public-API-Key' => $config['publishable_key']])->acceptJson()->post('https://api.intasend.com/api/v1/checkout/', [
            'amount' => round((float) $checkout->amount, 2), 'currency' => 'KES', 'email' => $checkout->user?->email,
            'first_name' => $name[0], 'last_name' => $name[1], 'phone_number' => $this->phone($checkout->phone),
            'api_ref' => 'subscription-'.$checkout->id, 'unique_api_ref' => true,
            'redirect_url' => $this->statusUrl($checkout),
        ])->throw()->json();
        if (! filled($response['url'] ?? null) || ! filled($response['id'] ?? null)) return ['ok' => false, 'message' => 'IntaSend did not return a checkout link.'];
        return ['ok' => true, 'url' => $response['url'], 'reference' => (string) $response['id'], 'meta' => ['intasend' => ['checkout_id' => $response['id'], 'api_ref' => 'subscription-'.$checkout->id]]];
    }

    private function flutterwave(AgentSubscriptionCheckout $checkout): array
    {
        $config = config('services.flutterwave');
        $txRef = 'SUB-'.$checkout->id.'-'.Str::random(10);
        $response = Http::withToken($config['secret_key'])->acceptJson()->post('https://api.flutterwave.com/v3/payments', [
            'tx_ref' => $txRef, 'amount' => number_format((float) $checkout->amount, 2, '.', ''),
            'currency' => 'KES', 'redirect_url' => route('webhooks.subscription_gateway', ['provider' => 'flutterwave']),
            'customer' => ['email' => $checkout->user?->email, 'name' => $checkout->user?->name, 'phonenumber' => $this->phone($checkout->phone)],
            'customizations' => ['title' => config('app.name').' subscription', 'description' => 'Subscription checkout #'.$checkout->id],
            'meta' => ['checkout_id' => $checkout->id],
        ])->throw()->json();
        if (($response['status'] ?? '') !== 'success' || ! filled(data_get($response, 'data.link'))) return ['ok' => false, 'message' => 'Flutterwave did not return a checkout link.'];
        return ['ok' => true, 'url' => $response['data']['link'], 'reference' => $txRef, 'meta' => ['flutterwave' => ['tx_ref' => $txRef]]];
    }

    private function tingg(AgentSubscriptionCheckout $checkout): array
    {
        $config = config('services.tingg');
        $sandbox = ($config['environment'] ?? 'sandbox') !== 'production';
        $base = $sandbox ? 'https://api-approval.tingg.africa' : 'https://api.tingg.africa';
        $token = Http::withHeaders(['apiKey' => $config['api_key']])->acceptJson()->post($base.'/v1/oauth/token/request', ['client_id' => $config['client_id'], 'client_secret' => $config['client_secret'], 'grant_type' => 'client_credentials'])->throw()->json('access_token');
        if (! filled($token)) return ['ok' => false, 'message' => 'Tingg authentication failed.'];
        $name = $this->customer($checkout);
        $merchantRef = 'S'.$checkout->id.'-'.Str::random(8);
        $callback = route('webhooks.subscription_gateway', ['provider' => 'tingg']);
        $response = Http::withToken($token)->withHeaders(['apiKey' => $config['api_key']])->acceptJson()->post($base.'/v3/checkout-api/checkout-request/express-request', [
            'customer_first_name' => $name[0], 'customer_last_name' => $name[1], 'customer_email' => $checkout->user?->email,
            'msisdn' => $this->phone($checkout->phone), 'account_number' => 'SUB_'.$checkout->id, 'request_amount' => number_format((float) $checkout->amount, 2, '.', ''),
            'merchant_transaction_id' => $merchantRef, 'service_code' => $config['service_code'], 'country_code' => 'KEN', 'currency_code' => 'KES',
            'callback_url' => $callback, 'success_redirect_url' => $this->statusUrl($checkout), 'fail_redirect_url' => $this->statusUrl($checkout),
        ])->throw()->json();
        $url = data_get($response, 'results.short_url') ?: data_get($response, 'results.long_url');
        if (! filled($url)) return ['ok' => false, 'message' => 'Tingg did not return a checkout link.'];
        return ['ok' => true, 'url' => $url, 'reference' => $merchantRef, 'meta' => ['tingg' => ['merchant_transaction_id' => $merchantRef, 'checkout_request_id' => data_get($response, 'results.checkout_request_id'), 'service_code' => $config['service_code']]]];
    }

    private function dpo(AgentSubscriptionCheckout $checkout): array
    {
        $config = config('services.dpo');
        $companyRef = 'SUB-'.$checkout->id.'-'.Str::random(8);
        $name = $this->customer($checkout);
        $xml = '<API3G><CompanyToken>'.$this->xml($config['company_token']).'</CompanyToken><Request>createToken</Request><Transaction><PaymentAmount>'.number_format((float) $checkout->amount, 2, '.', '').'</PaymentAmount><PaymentCurrency>KES</PaymentCurrency><CompanyRef>'.$this->xml($companyRef).'</CompanyRef><CompanyRefUnique>1</CompanyRefUnique><RedirectURL>'.$this->xml(route('webhooks.subscription_gateway', ['provider' => 'dpo', 'checkout' => $checkout->id])).'</RedirectURL><BackURL>'.$this->xml($this->statusUrl($checkout)).'</BackURL><customerFirstName>'.$this->xml($name[0]).'</customerFirstName><customerLastName>'.$this->xml($name[1]).'</customerLastName><customerEmail>'.$this->xml((string) $checkout->user?->email).'</customerEmail></Transaction><Services><Service><ServiceType>'.$this->xml($config['service_type_id']).'</ServiceType><ServiceDescription>Property ERP subscription '.$checkout->id.'</ServiceDescription><ServiceDate>'.now()->format('Y/m/d H:i').'</ServiceDate></Service></Services></API3G>';
        $response = Http::withHeaders(['Accept' => 'application/xml', 'Content-Type' => 'application/xml; charset=utf-8'])->withBody($xml, 'application/xml')->post($this->dpoEndpoint($config));
        $response->throw();
        $parsed = @simplexml_load_string($response->body());
        $token = (string) ($parsed->TransToken ?? '');
        if ((string) ($parsed->Result ?? '') !== '000' || $token === '') return ['ok' => false, 'message' => (string) ($parsed->ResultExplanation ?? 'DPO did not create a payment token.')];
        return ['ok' => true, 'url' => 'https://secure.3gdirectpay.com/payv2.php?ID='.rawurlencode($token), 'reference' => $companyRef, 'meta' => ['dpo' => ['transaction_token' => $token, 'company_ref' => $companyRef]]];
    }

    private function verifyPesapal(AgentSubscriptionCheckout $checkout, array $payload): array
    {
        $tracking = (string) ($payload['OrderTrackingId'] ?? data_get($checkout->meta, 'pesapal.order_tracking_id', ''));
        if ($tracking === '') return $this->pending();
        $config = config('services.pesapal'); $base = ($config['environment'] ?? 'sandbox') === 'production' ? 'https://pay.pesapal.com/v3/api' : 'https://cybqa.pesapal.com/pesapalv3/api';
        $token = Http::acceptJson()->post($base.'/Auth/RequestToken', ['consumer_key' => $config['consumer_key'], 'consumer_secret' => $config['consumer_secret']])->throw()->json('token');
        $raw = Http::withToken($token)->acceptJson()->get($base.'/Transactions/GetTransactionStatus', ['orderTrackingId' => $tracking])->throw()->json();
        $success = strtoupper((string) ($raw['payment_status_description'] ?? '')) === 'COMPLETED' && ($raw['merchant_reference'] ?? '') === data_get($checkout->meta, 'pesapal.merchant_reference');
        return ['paid' => $success, 'failed' => in_array(strtoupper((string) ($raw['payment_status_description'] ?? '')), ['FAILED', 'REVERSED', 'INVALID'], true), 'amount' => (float) ($raw['amount'] ?? 0), 'currency' => (string) ($raw['currency'] ?? ''), 'reference' => (string) ($raw['confirmation_code'] ?? $tracking), 'raw' => $raw];
    }

    private function verifyIntasend(AgentSubscriptionCheckout $checkout, array $payload): array
    {
        if (! hash_equals((string) config('services.intasend.webhook_challenge'), (string) ($payload['challenge'] ?? ''))) return $this->pending();
        $invoice = (string) ($payload['invoice_id'] ?? data_get($checkout->meta, 'intasend.checkout_id', ''));
        if ($invoice === '') return $this->pending();
        $raw = Http::withToken((string) config('services.intasend.secret_key'))->acceptJson()->post('https://api.intasend.com/api/v1/payment/status/', ['invoice_id' => $invoice])->throw()->json();
        $data = (array) ($raw['invoice'] ?? $raw);
        return ['paid' => strtoupper((string) ($data['state'] ?? '')) === 'COMPLETE' && ($data['api_ref'] ?? '') === 'subscription-'.$checkout->id, 'failed' => in_array(strtoupper((string) ($data['state'] ?? '')), ['FAILED', 'CANCELED'], true), 'amount' => (float) ($data['value'] ?? 0), 'currency' => (string) ($data['currency'] ?? ''), 'reference' => (string) ($data['provider_ref'] ?? $invoice), 'raw' => $raw];
    }

    private function verifyFlutterwave(AgentSubscriptionCheckout $checkout, array $payload, array $headers): array
    {
        $hash = (string) ($headers['verif-hash'][0] ?? '');
        $expectedRef = data_get($checkout->meta, 'flutterwave.tx_ref');
        $isBrowserReturn = filled($expectedRef) && (string) ($payload['tx_ref'] ?? '') === (string) $expectedRef;
        if (! $isBrowserReturn && ($hash === '' || ! hash_equals((string) config('services.flutterwave.webhook_secret_hash'), $hash))) return $this->pending();
        $id = data_get($payload, 'data.id') ?? ($payload['transaction_id'] ?? null);
        if (! $id) return $this->pending();
        $raw = Http::withToken((string) config('services.flutterwave.secret_key'))->acceptJson()->get('https://api.flutterwave.com/v3/transactions/'.$id.'/verify')->throw()->json();
        $data = (array) ($raw['data'] ?? []);
        return ['paid' => ($data['status'] ?? '') === 'successful' && ($data['tx_ref'] ?? '') === $expectedRef, 'failed' => in_array(($data['status'] ?? ''), ['failed', 'cancelled'], true), 'amount' => (float) ($data['amount'] ?? 0), 'currency' => (string) ($data['currency'] ?? ''), 'reference' => (string) ($data['flw_ref'] ?? $expectedRef), 'raw' => $raw];
    }

    private function verifyTingg(AgentSubscriptionCheckout $checkout, array $payload): array
    {
        $merchantRef = (string) data_get($checkout->meta, 'tingg.merchant_transaction_id', '');
        if ($merchantRef === '' || (string) ($payload['merchant_transaction_id'] ?? $merchantRef) !== $merchantRef) return $this->pending();
        $config = config('services.tingg'); $sandbox = ($config['environment'] ?? 'sandbox') !== 'production'; $base = $sandbox ? 'https://api-approval.tingg.africa' : 'https://api.tingg.africa';
        $token = Http::withHeaders(['apiKey' => $config['api_key']])->acceptJson()->post($base.'/v1/oauth/token/request', ['client_id' => $config['client_id'], 'client_secret' => $config['client_secret'], 'grant_type' => 'client_credentials'])->throw()->json('access_token');
        $raw = Http::withToken($token)->withHeaders(['apiKey' => $config['api_key']])->acceptJson()->get($base.'/v3/checkout-api/query/'.$config['service_code'].'/'.$merchantRef)->throw()->json();
        $code = (string) data_get($raw, 'results.request_status_code', data_get($raw, 'request_status_code', ''));
        $amount = (float) data_get($raw, 'results.amount_paid', data_get($raw, 'amount_paid', 0));
        $payments = (array) data_get($raw, 'results.payments', data_get($raw, 'payments', []));
        $receipt = (string) data_get($payments, '0.payer_transaction_id', $merchantRef);
        if ($code === '178' && abs(round($amount * 100) - round((float) $checkout->amount * 100)) === 0) {
            $ack = Http::withToken($token)->withHeaders(['apiKey' => $config['api_key']])->acceptJson()->post($base.'/v3/checkout-api/acknowledgement/request', [
                'acknowledgement_amount' => number_format((float) $checkout->amount, 2, '.', ''),
                'acknowledgement_type' => 'Full', 'acknowledgement_narration' => 'Subscription payment verified and service activated.',
                'acknowledgment_reference' => 'ACK-SUB-'.$checkout->id, 'merchant_transaction_id' => $merchantRef,
                'service_code' => $config['service_code'], 'status_code' => 183, 'currency_code' => 'KES',
            ])->throw()->json();
            $ackCode = (string) data_get($ack, 'status.status_code', data_get($ack, 'status_code', ''));
            if ($ackCode === '200') $code = '183';
        }
        return ['paid' => in_array($code, ['178', '183'], true), 'failed' => in_array($code, ['129', '179'], true), 'amount' => $amount, 'currency' => (string) data_get($raw, 'results.original_request_currency_code', data_get($raw, 'original_request_currency_code', '')), 'reference' => $receipt, 'raw' => $raw];
    }

    private function verifyDpo(AgentSubscriptionCheckout $checkout, array $payload): array
    {
        $token = (string) ($payload['TransactionToken'] ?? data_get($checkout->meta, 'dpo.transaction_token', ''));
        $expectedToken = (string) data_get($checkout->meta, 'dpo.transaction_token', '');
        if ($token === '' || $expectedToken === '' || ! hash_equals($expectedToken, $token)) return $this->pending();
        $config = config('services.dpo');
        $xml = '<API3G><CompanyToken>'.$this->xml($config['company_token']).'</CompanyToken><Request>verifyToken</Request><TransactionToken>'.$this->xml($token).'</TransactionToken><VerifyTransaction>1</VerifyTransaction></API3G>';
        $response = Http::withHeaders(['Accept' => 'application/xml', 'Content-Type' => 'application/xml; charset=utf-8'])->withBody($xml, 'application/xml')->post($this->dpoEndpoint($config));
        $response->throw(); $parsed = @simplexml_load_string($response->body());
        $raw = $parsed ? json_decode(json_encode($parsed), true) : [];
        return ['paid' => (string) ($parsed->Result ?? '') === '000' && (float) ($parsed->TransactionAmount ?? 0) === (float) $checkout->amount && strtoupper((string) ($parsed->TransactionCurrency ?? '')) === 'KES', 'failed' => in_array((string) ($parsed->Result ?? ''), ['901', '903', '904'], true), 'amount' => (float) ($parsed->TransactionAmount ?? 0), 'currency' => (string) ($parsed->TransactionCurrency ?? ''), 'reference' => (string) ($parsed->TransactionApproval ?? $token), 'raw' => $raw];
    }

    private function customer(AgentSubscriptionCheckout $checkout): array
    {
        $parts = preg_split('/\s+/', trim((string) ($checkout->user?->name ?? 'Property customer')), 2) ?: ['Property', 'customer'];
        return [$parts[0] ?: 'Property', $parts[1] ?? 'customer'];
    }

    private function phone(?string $phone): ?string
    {
        if (! filled($phone)) return null;
        return app(\App\Services\Integrations\MpesaDarajaService::class)->normalizeMsisdn($phone);
    }

    private function xml(string $value): string { return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
    private function dpoEndpoint(array $config): string { return ($config['environment'] ?? 'sandbox') === 'production' ? 'https://secure.3gdirectpay.com/API/v6/' : 'https://secure.3gdirectpay.com/API/v6/'; }
    private function pending(): array { return ['paid' => false, 'failed' => false, 'amount' => 0.0, 'currency' => '', 'reference' => '', 'raw' => []]; }
}
