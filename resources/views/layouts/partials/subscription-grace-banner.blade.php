<div class="mx-auto my-3 max-w-7xl px-4">
    @if ($grace = request()->attributes->get('subscription_grace'))
        <div role="status" class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950"><strong>Subscription expired.</strong> Your workspace is in its {{ (int) config('services.subscription_grace_days', 7) }} day grace period. Renew by {{ $grace['grace_ends_at']->format('F j, Y') }} to avoid read-only access. <a class="ml-2 font-bold underline" href="{{ route('property.billing') }}">Billing &amp; Plan</a></div>
    @elseif ($readOnlySubscription = request()->attributes->get('subscription_read_only'))
        <div role="status" class="rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-950"><strong>Read-only workspace.</strong> The {{ $readOnlySubscription->subscriptionPackage?->name ?? 'subscription' }} plan expired {{ $readOnlySubscription->ends_at?->format('F j, Y') }}. Renew to restore write access. <a class="ml-2 font-bold underline" href="{{ route('property.billing') }}">Billing &amp; Plan</a></div>
    @endif
</div>
