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
            $locked->update(['status' => 'paid', 'paid_at' => now(), 'meta' => $meta]);
        });

        return true;
    }
}
