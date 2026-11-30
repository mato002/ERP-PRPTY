<?php

namespace App\Services\Payments;

use App\Models\AgentSubscription;
use App\Models\AgentSubscriptionCheckout;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class PaystackSubscriptionService
{
    public function isConfigured(): bool
    {
        return filled(config('services.paystack.secret_key'));
    }

    /** @return array{ok:bool,url:?string,access_code:?string,reference:?string,message:?string,body:array} */
    public function initialize(AgentSubscriptionCheckout $checkout): array
    {
        $reference = 'erp_sub_'.$checkout->id.'_'.Str::lower(Str::random(16));
        $response = Http::acceptJson()->withToken((string) config('services.paystack.secret_key'))
            ->timeout(25)->post('https://api.paystack.co/transaction/initialize', [
                'email' => $checkout->user->email,
                'amount' => (int) round((float) $checkout->amount * 100),
                'currency' => 'KES',
                'reference' => $reference,
                'callback_url' => route('platform.paystack.callback'),
                // Let Paystack Checkout present both card and Kenya mobile money (M-Pesa).
                'channels' => ['card', 'mobile_money'],
                'metadata' => [
                    'purpose' => 'agent_subscription',
                    'checkout_id' => $checkout->id,
                    'package_id' => $checkout->subscription_package_id,
                ],
            ]);
        $body = $response->json() ?? [];
        $data = $body['data'] ?? [];

        return [
            'ok' => $response->successful() && ($body['status'] ?? false) && filled($data['authorization_url'] ?? null),
            'url' => $data['authorization_url'] ?? null,
            'access_code' => $data['access_code'] ?? null,
            'reference' => $data['reference'] ?? $reference,
            'message' => $body['message'] ?? null,
            'body' => $body,
        ];
    }

    /** @return array<string,mixed>|null */
    public function verify(string $reference): ?array
    {
        if (! $this->isConfigured()) return null;
        $response = Http::acceptJson()->withToken((string) config('services.paystack.secret_key'))
            ->timeout(25)->get('https://api.paystack.co/transaction/verify/'.rawurlencode($reference));
        $body = $response->json();

        return $response->successful() && is_array($body) && ($body['status'] ?? false) && is_array($body['data'] ?? null)
            ? $body['data']
            : null;
    }

    public function hasValidWebhookSignature(string $rawBody, ?string $signature): bool
    {
        $secret = (string) config('services.paystack.secret_key');
        if ($secret === '' || ! is_string($signature) || $signature === '') return false;
        return hash_equals(hash_hmac('sha512', $rawBody, $secret), $signature);
    }

    /** Verify checkout identity, currency, amount and status before granting access. */
    public function activateFromVerifiedData(array $data): bool
    {
        $reference = (string) ($data['reference'] ?? '');
        if ($reference === '' || ($data['status'] ?? null) !== 'success' || strtoupper((string) ($data['currency'] ?? '')) !== 'KES') return false;

        $checkout = AgentSubscriptionCheckout::query()->where('paystack_reference', $reference)->first();
        if (! $checkout) return false;
        $expectedAmount = (int) round((float) $checkout->amount * 100);
        if ((int) ($data['amount'] ?? 0) !== $expectedAmount) return false;
        $email = strtolower((string) data_get($data, 'customer.email', ''));
        if ($email !== strtolower((string) $checkout->user->email)) return false;

        DB::transaction(function () use ($checkout, $data): void {
            $locked = AgentSubscriptionCheckout::query()->lockForUpdate()->find($checkout->id);
            if (! $locked || $locked->status === 'paid') return;
            $meta = is_array($locked->meta) ? $locked->meta : [];
            if (($meta['purchase_type'] ?? null) === 'unit_capacity_topup') {
                $topup = is_array($meta['unit_capacity_topup'] ?? null) ? $meta['unit_capacity_topup'] : [];
                $subscription = AgentSubscription::query()->active()->forUser($locked->user_id)
                    ->whereKey((int) ($topup['subscription_id'] ?? 0))->lockForUpdate()->first();
                $meta['paystack_verified'] = [
                    'transaction_id' => $data['id'] ?? null,
                    'channel' => $data['channel'] ?? null,
                    'paid_at' => $data['paid_at'] ?? null,
                    'verified_at' => now()->toIso8601String(),
                ];
                if (! $subscription || ! DB::getSchemaBuilder()->hasTable('subscription_usage')) {
                    $meta['activation_issue'] = 'The active subscription period ended before the capacity top-up could be applied. Contact platform support to reconcile this verified payment.';
                    $this->recordVerifiedCheckoutBilling($locked, $subscription, $data, ['description' => 'Verified unit capacity top-up pending reconciliation', 'quantity' => 1], 'paystack');
                    $locked->update(['status' => 'paid', 'paid_at' => now(), 'meta' => $meta]);
                    return;
                }

                $periodStart = $subscription->starts_at->toDateString();
                $periodEnd = $subscription->ends_at->toDateString();
                $usageQuery = DB::table('subscription_usage')->where('agent_subscription_id', $subscription->id)
                    ->where('metric', 'rentable_units')->where('period_start', $periodStart)->where('period_end', $periodEnd);
                $usage = $usageQuery->lockForUpdate()->first();
                $previousAllowance = (int) ($usage->quantity ?? $topup['previous_allowance'] ?? 0);
                $additionalUnits = max(1, (int) ($topup['additional_units'] ?? 0));
                $newAllowance = $previousAllowance + $additionalUnits;
                $usageMetadata = is_string($usage->metadata ?? null) ? (json_decode($usage->metadata, true) ?: []) : [];
                $topupIds = is_array($usageMetadata['capacity_topups'] ?? null) ? $usageMetadata['capacity_topups'] : [];
                $topupIds[] = $locked->id;
                DB::table('subscription_usage')->updateOrInsert(
                    ['agent_subscription_id' => $subscription->id, 'metric' => 'rentable_units', 'period_start' => $periodStart, 'period_end' => $periodEnd],
                    ['quantity' => $newAllowance, 'metadata' => json_encode(array_merge($usageMetadata, ['occupied_and_vacant_billable' => true, 'capacity_topups' => $topupIds])), 'created_at' => $usage->created_at ?? now(), 'updated_at' => now()],
                );
                $meta['activation_result'] = 'capacity_topup';
                $meta['unit_capacity_topup']['previous_allowance'] = $previousAllowance;
                $meta['unit_capacity_topup']['new_allowance'] = $newAllowance;
                if (DB::getSchemaBuilder()->hasTable('subscription_events')) {
                    DB::table('subscription_events')->insert([
                        'user_id' => $locked->user_id,
                        'agent_subscription_id' => $subscription->id,
                        'event_type' => 'unit_capacity_topup_paid',
                        'payload' => json_encode(['checkout_id' => $locked->id, 'additional_units' => $additionalUnits, 'previous_allowance' => $previousAllowance, 'new_allowance' => $newAllowance, 'amount_ksh' => (float) $locked->amount]),
                        'occurred_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $this->recordVerifiedCheckoutBilling($locked, $subscription, $data, ['description' => 'Additional unit capacity', 'quantity' => $additionalUnits], 'paystack');
                $locked->update(['status' => 'paid', 'paid_at' => now(), 'meta' => $meta]);
                return;
            }

            $package = $locked->package;
            $start = now()->startOfDay();
            $currentSubscription = AgentSubscription::query()
                ->active()
                ->forUser($locked->user_id)
                ->orderByDesc('ends_at')
                ->first();
            if ($currentSubscription?->ends_at && $currentSubscription->ends_at->gte($start)) {
                $start = $currentSubscription->ends_at->copy()->addDay()->startOfDay();
            }
            $end = $locked->billing_term === 'annual' ? $start->copy()->addYear()->subDay() : $start->copy()->addMonth()->subDay();
            $subscription = AgentSubscription::query()->create([
                'user_id' => $locked->user_id,
                'subscription_package_id' => $locked->subscription_package_id,
                'status' => AgentSubscription::STATUS_ACTIVE,
                'starts_at' => $start->toDateString(),
                'ends_at' => $end->toDateString(),
                'price_paid' => (float) $data['amount'] / 100,
                'payment_method' => ($data['channel'] ?? null) === 'mobile_money' ? 'paystack_mpesa' : 'paystack_card',
                'payment_reference' => $locked->paystack_reference,
                'notes' => ucfirst($locked->billing_term).' '.$package->name.' subscription via Paystack checkout #'.$locked->id,
            ]);
            if (Schema::hasTable('subscription_usage')) {
                DB::table('subscription_usage')->updateOrInsert(
                    [
                        'agent_subscription_id' => $subscription->id,
                        'metric' => 'rentable_units',
                        'period_start' => $start->toDateString(),
                        'period_end' => $end->toDateString(),
                    ],
                    [
                        'quantity' => (int) $locked->units_count,
                        'metadata' => json_encode(['occupied_and_vacant_billable' => true, 'checkout_id' => $locked->id]),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                );
            }
            $meta['paystack_verified'] = [
                'transaction_id' => $data['id'] ?? null,
                'channel' => $data['channel'] ?? null,
                'paid_at' => $data['paid_at'] ?? null,
                'verified_at' => now()->toIso8601String(),
            ];
            $meta['activation_result'] = $currentSubscription && $start->gt(now()->startOfDay())
                ? 'scheduled_renewal'
                : 'activated';
            $meta['activation_starts_at'] = $start->toDateString();
            $this->recordVerifiedCheckoutBilling($locked, $subscription, $data, ['package_name' => $package->name, 'units' => (int) $locked->units_count, 'billing_term' => $locked->billing_term], 'paystack');
            $locked->update(['status' => 'paid', 'paid_at' => now(), 'meta' => $meta]);
            if (Schema::hasTable('subscription_events')) DB::table('subscription_events')->insert([
                'user_id' => $locked->user_id, 'agent_subscription_id' => $subscription->id, 'event_type' => 'subscription_payment_verified',
                'payload' => json_encode(['checkout_id' => $locked->id, 'reference' => $reference, 'amount_ksh' => (float) $locked->amount, 'status' => 'active', 'recorded_by' => 'paystack_verification']),
                'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if (Schema::hasTable('user_module_accesses')) {
                DB::table('user_module_accesses')->where('user_id', $locked->user_id)->where('module', 'property')->where('status', 'pending')->update([
                    'status' => 'approved', 'approved_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        return true;
    }

    /** Activate subscription after a server-verified gateway payment. */
    public function activateFromVerifiedGateway(AgentSubscriptionCheckout $checkout, array $callback, string $provider = 'daraja'): bool
    {
        $receipt = trim((string) ($callback['receipt'] ?? ''));
        $amount = round((float) ($callback['amount'] ?? 0), 2);
        if ((int) ($callback['result_code'] ?? -1) !== 0 || $receipt === '' || round($amount * 100) !== round((float) $checkout->amount * 100)) return false;

        DB::transaction(function () use ($checkout, $callback, $amount, $receipt, $provider): void {
            $locked = AgentSubscriptionCheckout::query()->lockForUpdate()->find($checkout->id);
            if (! $locked || $locked->status === 'paid') return;
            if (data_get($locked->meta, 'purchase_type') === 'unit_capacity_topup') {
                $topup = is_array(data_get($locked->meta, 'unit_capacity_topup')) ? $locked->meta['unit_capacity_topup'] : [];
                $subscription = AgentSubscription::query()->active()->forUser($locked->user_id)->whereKey((int) ($topup['subscription_id'] ?? 0))->lockForUpdate()->first();
                $meta = is_array($locked->meta) ? $locked->meta : [];
                if (! $subscription || ! Schema::hasTable('subscription_usage')) {
                    $meta['activation_issue'] = 'Daraja confirmed payment, but the linked subscription capacity could not be updated. Contact platform support to reconcile it.';
                    $this->recordVerifiedCheckoutBilling($locked, $subscription, ['channel' => $provider === 'daraja' ? 'mpesa' : $provider], ['description' => 'Verified unit capacity top-up pending reconciliation', 'quantity' => max(1, (int) ($topup['additional_units'] ?? 0)), 'receipt' => $receipt], $provider);
                    $locked->update(['status' => 'paid', 'paid_at' => now(), 'mpesa_receipt' => $receipt, 'meta' => $meta]);
                    return;
                }
                $periodStart = $subscription->starts_at->toDateString();
                $periodEnd = $subscription->ends_at->toDateString();
                $usage = DB::table('subscription_usage')->where('agent_subscription_id', $subscription->id)->where('metric', 'rentable_units')->where('period_start', $periodStart)->where('period_end', $periodEnd)->lockForUpdate()->first();
                $previous = (int) ($usage->quantity ?? $topup['previous_allowance'] ?? 0);
                $additional = max(1, (int) ($topup['additional_units'] ?? 0));
                $newAllowance = $previous + $additional;
                $usageMeta = is_string($usage->metadata ?? null) ? (json_decode($usage->metadata, true) ?: []) : [];
                $topupIds = is_array($usageMeta['capacity_topups'] ?? null) ? $usageMeta['capacity_topups'] : [];
                $topupIds[] = $locked->id;
                DB::table('subscription_usage')->updateOrInsert(
                    ['agent_subscription_id' => $subscription->id, 'metric' => 'rentable_units', 'period_start' => $periodStart, 'period_end' => $periodEnd],
                    ['quantity' => $newAllowance, 'metadata' => json_encode(array_merge($usageMeta, ['occupied_and_vacant_billable' => true, 'capacity_topups' => $topupIds])), 'created_at' => $usage->created_at ?? now(), 'updated_at' => now()],
                );
                $meta['activation_result'] = 'capacity_topup';
                $meta['unit_capacity_topup']['previous_allowance'] = $previous;
                $meta['unit_capacity_topup']['new_allowance'] = $newAllowance;
                $this->recordVerifiedCheckoutBilling($locked, $subscription, ['channel' => $provider === 'daraja' ? 'mpesa' : $provider], ['description' => 'Additional unit capacity', 'quantity' => $additional, 'receipt' => $receipt], $provider);
                if (Schema::hasTable('subscription_events')) DB::table('subscription_events')->insert([
                    'user_id' => $locked->user_id, 'agent_subscription_id' => $subscription->id, 'event_type' => 'unit_capacity_topup_paid',
                    'payload' => json_encode(['checkout_id' => $locked->id, 'provider' => $provider, 'receipt' => $receipt, 'additional_units' => $additional, 'previous_allowance' => $previous, 'new_allowance' => $newAllowance, 'amount_ksh' => $amount]),
                    'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $locked->update(['status' => 'paid', 'paid_at' => now(), 'mpesa_receipt' => $receipt, 'meta' => $meta]);
                return;
            }
            $package = $locked->package;
            $start = now()->startOfDay();
            $current = AgentSubscription::query()->active()->forUser($locked->user_id)->orderByDesc('ends_at')->first();
            if ($current?->ends_at && $current->ends_at->gte($start)) $start = $current->ends_at->copy()->addDay()->startOfDay();
            $end = $locked->billing_term === 'annual' ? $start->copy()->addYear()->subDay() : $start->copy()->addMonth()->subDay();
            $subscription = AgentSubscription::query()->create([
                'user_id' => $locked->user_id, 'subscription_package_id' => $locked->subscription_package_id,
                'status' => AgentSubscription::STATUS_ACTIVE, 'starts_at' => $start->toDateString(), 'ends_at' => $end->toDateString(),
                'price_paid' => $amount, 'payment_method' => $provider === 'daraja' ? 'daraja_stk' : $provider, 'payment_reference' => $receipt,
                'notes' => ucfirst($locked->billing_term).' '.$package->name.' subscription via '.strtoupper($provider).' checkout #'.$locked->id,
            ]);
            $meta = is_array($locked->meta) ? $locked->meta : [];
            $meta['activation_result'] = $current && $start->gt(now()->startOfDay()) ? 'scheduled_renewal' : 'activated';
            $meta['activation_starts_at'] = $start->toDateString();
            $meta[$provider.'_verified'] = ['receipt' => $receipt, 'checkout_request_id' => $callback['checkout_request_id'] ?? null, 'merchant_request_id' => $callback['merchant_request_id'] ?? null, 'paid_at' => $callback['paid_at'] ?? null, 'verified_at' => now()->toIso8601String()];
            $locked->update(['status' => 'paid', 'paid_at' => now(), 'mpesa_receipt' => $receipt, 'meta' => $meta]);
            if (Schema::hasTable('subscription_usage')) DB::table('subscription_usage')->updateOrInsert(
                ['agent_subscription_id' => $subscription->id, 'metric' => 'rentable_units', 'period_start' => $start->toDateString(), 'period_end' => $end->toDateString()],
                ['quantity' => (int) $locked->units_count, 'metadata' => json_encode(['occupied_and_vacant_billable' => true, 'checkout_id' => $locked->id]), 'created_at' => now(), 'updated_at' => now()],
            );
            $this->recordVerifiedCheckoutBilling($locked, $subscription, ['channel' => $provider === 'daraja' ? 'mpesa' : $provider], ['package_name' => $package->name, 'units' => (int) $locked->units_count, 'billing_term' => $locked->billing_term, 'receipt' => $receipt], $provider);
            if (Schema::hasTable('subscription_events')) DB::table('subscription_events')->insert([
                'user_id' => $locked->user_id, 'agent_subscription_id' => $subscription->id, 'event_type' => 'subscription_payment_verified',
                'payload' => json_encode(['checkout_id' => $locked->id, 'provider' => $provider, 'receipt' => $receipt, 'amount_ksh' => $amount, 'result_code' => 0]),
                'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if (Schema::hasTable('user_module_accesses')) DB::table('user_module_accesses')->where('user_id', $locked->user_id)->where('module', 'property')->where('status', 'pending')->update(['status' => 'approved', 'approved_at' => now(), 'updated_at' => now()]);
        });

        return true;
    }

    /** Persist the same verified gateway payment in the billing ledger. */
    private function recordVerifiedCheckoutBilling(AgentSubscriptionCheckout $checkout, ?AgentSubscription $subscription, array $data, array $purchase, string $provider): void
    {
        if (! Schema::hasTable('subscription_invoices') || ! Schema::hasTable('subscription_payments')) return;
        $amount = round((float) $checkout->amount, 2);
        $periodStart = $subscription?->starts_at?->toDateString() ?? now()->toDateString();
        $periodEnd = $subscription?->ends_at?->toDateString() ?? $periodStart;
        $isTopup = data_get($checkout->meta, 'purchase_type') === 'unit_capacity_topup';
        $snapshot = [
            'purchase_type' => $isTopup ? 'unit_capacity_topup' : 'subscription',
            'package_name' => $purchase['package_name'] ?? $subscription?->subscriptionPackage?->name ?? $checkout->package?->name,
            'package_id' => $subscription?->subscription_package_id ?? $checkout->subscription_package_id,
            'units' => $purchase['units'] ?? (int) $checkout->units_count,
            'billing_term' => $purchase['billing_term'] ?? $checkout->billing_term,
            'items' => [['description' => $purchase['description'] ?? (($purchase['package_name'] ?? 'Subscription').' plan'), 'quantity' => $purchase['quantity'] ?? 1, 'amount_ksh' => $amount]],
            'subtotal_ksh' => $amount, 'total_ksh' => $amount, 'currency' => 'KES',
            'payment_provider' => $provider, 'reference' => $purchase['receipt'] ?? $checkout->paystack_reference,
            'transaction_id' => $data['id'] ?? null, 'channel' => $data['channel'] ?? null,
        ];
        $now = now();
        $invoiceId = DB::table('subscription_invoices')->insertGetId([
            'user_id' => $checkout->user_id, 'agent_subscription_id' => $subscription?->id,
            'invoice_number' => strtoupper($provider).'-'.now()->format('Ymd').'-'.strtoupper(Str::random(8)),
            'status' => 'paid', 'currency' => 'KES', 'period_start' => $periodStart, 'period_end' => $periodEnd,
            'due_at' => $now->toDateString(), 'subtotal_ksh' => $amount, 'total_ksh' => $amount,
            'items_snapshot' => json_encode($snapshot), 'issued_at' => $now, 'paid_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('subscription_payments')->insert([
            'subscription_invoice_id' => $invoiceId, 'user_id' => $checkout->user_id, 'provider' => $provider,
            'provider_reference' => $purchase['receipt'] ?? $checkout->paystack_reference, 'amount_ksh' => $amount, 'currency' => 'KES', 'status' => 'succeeded',
            'metadata' => json_encode(['checkout_id' => $checkout->id, 'transaction_id' => $data['id'] ?? null, 'channel' => $data['channel'] ?? null, 'gateway' => $provider, 'recorded_by' => 'verified_gateway']),
            'paid_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }
}
