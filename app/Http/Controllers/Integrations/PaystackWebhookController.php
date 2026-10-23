<?php

namespace App\Http\Controllers\Integrations;

use App\Http\Controllers\Controller;
use App\Services\Payments\PaystackSubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaystackWebhookController extends Controller
{
    public function handle(Request $request, PaystackSubscriptionService $paystack): JsonResponse
    {
        if (! $paystack->hasValidWebhookSignature($request->getContent(), $request->header('x-paystack-signature'))) {
            return response()->json(['ok' => false, 'message' => 'Invalid signature'], 401);
        }

        $payload = $request->json()->all();
        if (($payload['event'] ?? '') !== 'charge.success') {
            return response()->json(['ok' => true, 'ignored' => true]);
        }

        $reference = (string) data_get($payload, 'data.reference', '');
        $verified = $reference !== '' ? $paystack->verify($reference) : null;
        $settled = $verified ? $paystack->activateFromVerifiedData($verified) : false;

        return response()->json(['ok' => true, 'settled' => $settled]);
    }
}
