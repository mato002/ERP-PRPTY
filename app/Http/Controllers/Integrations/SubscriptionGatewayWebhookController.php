<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Models\AgentSubscriptionCheckout;
use App\Services\Payments\HostedSubscriptionGatewayService;
use App\Services\Payments\PaystackSubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

final class SubscriptionGatewayWebhookController extends Controller
{
    public function handle(Request $request, string $provider, HostedSubscriptionGatewayService $hosted, PaystackSubscriptionService $billing): JsonResponse|RedirectResponse
    {
        abort_unless(in_array($provider, ['pesapal', 'intasend', 'flutterwave', 'tingg', 'dpo'], true), 404);
        $payload = $request->all();
        $checkoutId = $this->checkoutId($provider, $payload, $request);
        abort_unless($checkoutId > 0, 404);
        $checkout = AgentSubscriptionCheckout::query()->whereKey($checkoutId)->where('payment_method', $provider)->firstOrFail();
        if ($checkout->status === 'paid') return $this->respond($request, $checkout, 'paid');
        if ($checkout->status === 'reconciliation_required') return $this->respond($request, $checkout, 'reconciliation_required');

        $verified = $hosted->verify($provider, $checkout, $payload, $request->headers->all());
        if ($verified['paid']) {
            $valid = strtoupper($verified['currency']) === 'KES' && abs(round($verified['amount'] * 100) - round((float) $checkout->amount * 100)) === 0 && filled($verified['reference']);
            if (! $valid) {
                $meta = is_array($checkout->meta) ? $checkout->meta : [];
                $meta['activation_issue'] = 'The provider confirmed a payment, but its amount, currency, or receipt did not match this checkout. Contact platform support to reconcile it.';
                $meta[$provider.'_callback'] = $verified['raw'];
                $checkout->update(['status' => 'reconciliation_required', 'paid_at' => now(), 'meta' => $meta]);
                return $this->respond($request, $checkout, 'reconciliation_required');
            }
            $activated = $billing->activateFromVerifiedGateway($checkout, [
                'result_code' => 0, 'amount' => $verified['amount'], 'receipt' => $verified['reference'],
                'checkout_request_id' => data_get($verified['raw'], 'checkout_request_id'), 'merchant_request_id' => data_get($verified['raw'], 'merchant_request_id'),
                'paid_at' => data_get($verified['raw'], 'created_at'),
            ], $provider);
            if (! $activated) {
                $meta = is_array($checkout->meta) ? $checkout->meta : [];
                $meta['activation_issue'] = 'The provider verified payment, but subscription activation could not be completed. Contact platform support to reconcile it.';
                $meta[$provider.'_callback'] = $verified['raw'];
                $checkout->update(['status' => 'reconciliation_required', 'paid_at' => now(), 'meta' => $meta]);
                return $this->respond($request, $checkout, 'reconciliation_required');
            }
            return $this->respond($request, $checkout->fresh(), 'paid');
        }

        if ($verified['failed'] && $checkout->status === 'pending') {
            $meta = is_array($checkout->meta) ? $checkout->meta : [];
            $meta[$provider.'_callback'] = $verified['raw'];
            $checkout->update(['status' => 'failed', 'meta' => $meta]);
        }
        return $this->respond($request, $checkout->fresh(), $verified['failed'] ? 'failed' : 'pending');
    }

    private function checkoutId(string $provider, array $payload, Request $request): int
    {
        if ($provider === 'dpo') return (int) $request->query('checkout', 0);
        $reference = match ($provider) {
            'pesapal' => (string) ($payload['OrderMerchantReference'] ?? ''),
            'intasend' => (string) ($payload['api_ref'] ?? ''),
            'flutterwave' => (string) (data_get($payload, 'data.tx_ref') ?? $payload['tx_ref'] ?? ''),
            'tingg' => (string) ($payload['merchant_transaction_id'] ?? ''),
            default => '',
        };
        return match ($provider) {
            'pesapal' => preg_match('/^SUB-(\d+)-/', $reference, $m) ? (int) $m[1] : 0,
            'intasend' => preg_match('/^subscription-(\d+)$/', $reference, $m) ? (int) $m[1] : 0,
            'flutterwave' => preg_match('/^SUB-(\d+)-/', $reference, $m) ? (int) $m[1] : 0,
            'tingg' => preg_match('/^S(\d+)-/', $reference, $m) ? (int) $m[1] : 0,
            default => 0,
        };
    }

    private function respond(Request $request, AgentSubscriptionCheckout $checkout, string $status): JsonResponse|RedirectResponse
    {
        if ($request->isMethod('GET')) {
            $parameters = ['checkout' => $checkout->id];
            if ((bool) data_get($checkout->meta, 'workspace_modal_checkout')) {
                $parameters['embed'] = 1;
            }

            return redirect(URL::signedRoute('platform.checkout.status', $parameters));
        }
        return response()->json(['ok' => true, 'status' => $status]);
    }
}
