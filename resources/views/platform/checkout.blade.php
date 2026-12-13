@extends('platform.layout')

@section('title', 'Subscription payment | '.\App\Support\Property\PlatformWebsiteContent::get('site_name'))

@section('content')
<style>
    .checkout-wrap { max-width: 820px; padding-top: 38px; padding-bottom: 44px; }
    .checkout-card { padding: clamp(22px, 3vw, 34px); }
    .checkout-status-icon { display: grid; place-items: center; width: 52px; height: 52px; margin: 0 auto 14px; border-radius: 16px; background: #e8f5ef; color: var(--green); }
    .checkout-status-icon svg { width: 27px; height: 27px; }
    .checkout-card h1 { font-size: clamp(32px, 5vw, 44px); margin: 12px 0; }
    .checkout-amount { font-size: 20px; color: var(--ink); margin-bottom: 16px; }
    .checkout-info { max-width: 560px; margin: 0 auto 16px; padding: 13px; border: 1px solid var(--line); border-radius: 12px; background: #f7faf8; color: #49635b; text-align: left; font-size: 14px; }
    .checkout-action { min-width: min(100%, 300px); }
    .checkout-error { color: #9f2530; font-size: 13px; margin-top: 14px; }
    .checkout-secondary { display: inline-block; margin-top: 15px; color: var(--green-dark); font-size: 13px; font-weight: 700; }
    body.subscription-embed .checkout-wrap { padding: 24px 22px 32px; }
    body.subscription-embed .checkout-card { padding: clamp(20px, 3vw, 30px); }
    body.subscription-embed .checkout-card h1 { font-size: clamp(28px, 4vw, 38px); }
</style>

<main class="wrap checkout-wrap">
    <section class="form-card center checkout-card reveal" aria-live="polite">
        @php($activationResult = data_get($checkout->meta, 'activation_result'))
        @php($activationIssue = data_get($checkout->meta, 'activation_issue'))
        <div class="eyebrow">{{ $checkout->package->name }} · {{ ucfirst($checkout->billing_term) }}</div>

        @if ($checkoutStatus === 'paid')
            <div class="checkout-status-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 12 4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
            <p class="checkout-amount">Payment received: <strong>KES {{ number_format((float) $checkout->amount) }}</strong></p>
            @if($activationIssue)
                <h1>Payment received · action needed</h1>
                <div class="notice error">{{ $activationIssue }}</div>
                <a class="button checkout-action" href="{{ route('property.dashboard') }}" @if(request()->boolean('embed')) target="_top" @endif>Open your workspace</a>
            @elseif($activationResult === 'capacity_topup')
                <h1>Unit capacity increased</h1>
                <div class="notice">Your paid allowance is now {{ number_format((int) data_get($checkout->meta, 'unit_capacity_topup.new_allowance')) }} managed units. The change is active now.</div>
                <a class="button checkout-action" href="{{ route('property.dashboard') }}" @if(request()->boolean('embed')) target="_top" @endif>Open your workspace</a>
            @elseif($activationResult === 'scheduled_renewal')
                <h1>Plan upgrade scheduled</h1>
                <div class="notice">Payment is confirmed. Your new {{ $checkout->package->name }} plan starts on {{ data_get($checkout->meta, 'activation_starts_at') }} after your current subscription period ends.</div>
                <a class="button checkout-action" href="{{ route('property.dashboard') }}" @if(request()->boolean('embed')) target="_top" @endif>Open your workspace</a>
            @else
                <h1>Workspace active</h1>
                <div class="notice">Your subscription is active and your Property workspace is ready.</div>
                <a class="button checkout-action" href="{{ route('property.dashboard') }}" @if(request()->boolean('embed')) target="_top" @endif>Open your workspace</a>
            @endif
        @elseif ($checkoutStatus === 'pending')
            <div class="checkout-status-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
            <h1>Complete your payment</h1>
            <p class="checkout-amount">Amount due: <strong>KES {{ number_format((float) $checkout->amount) }}</strong></p>
            <div class="checkout-info">@if($paymentGateway === 'daraja')A Safaricom M-Pesa STK prompt was sent to {{ $checkout->phone }}. Enter your M-Pesa PIN to approve it.@elseif($paymentGateway === 'paystack')Secure Paystack checkout is ready; choose card or M-Pesa there.@else Complete payment on the {{ strtoupper($paymentGateway) }} secure checkout page.@endif @if(data_get($checkout->meta, 'purchase_type') === 'unit_capacity_topup')Your paid unit allowance increases immediately after payment confirmation.@else Your subscription activates after your payment is confirmed.@endif</div>

            @if ($paymentGateway === 'daraja')
                <div class="notice">Waiting for Daraja payment confirmation. Keep this page open while you approve the prompt.</div>
            @elseif ($accessCode)
                <button type="button" id="open-payment-checkout" class="button checkout-action">Continue to secure checkout</button>
                <p id="payment-checkout-error" class="checkout-error" role="alert" hidden></p>
                @if ($authorizationUrl)
                    <a class="checkout-secondary" href="{{ $authorizationUrl }}" target="_blank" rel="noopener">Having trouble opening checkout? Open the secure payment page</a>
                @endif
            @elseif ($authorizationUrl)
                <p class="notice">Inline checkout could not be prepared. You can still complete the payment on the secure payment page.</p>
                <a class="button checkout-action" href="{{ $authorizationUrl }}" target="_blank" rel="noopener">Open secure payment page</a>
            @else
                <p class="notice">Checkout is still being prepared. Refresh this page in a moment.</p>
            @endif
            <p class="checkout-secondary">This page will update automatically when payment is confirmed.</p>
        @elseif ($checkoutStatus === 'reconciliation_required')
            <div class="checkout-status-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 8v4m0 4h.01M10.3 3.9 2.7 17a2 2 0 0 0 1.7 3h15.2a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
            <h1>Payment needs reconciliation</h1>
            <p class="checkout-amount">Payment reference: <strong>{{ $checkout->mpesa_receipt ?: $checkout->paystack_reference ?: 'received' }}</strong></p>
            <div class="notice">The provider reported a payment, but its details need review before access can be activated. Please contact platform support and quote checkout #{{ $checkout->id }}.</div>
        @else
            <div class="checkout-status-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 8v4m0 4h.01M10.3 3.9 2.7 17a2 2 0 0 0 1.7 3h15.2a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
            <h1>Payment needs attention</h1>
            <p class="checkout-amount">Amount: <strong>KES {{ number_format((float) $checkout->amount) }}</strong></p>
            @if (session('error'))<div class="notice">{{ session('error') }}</div>@endif
            <div class="notice">Checkout status: {{ ucfirst($checkoutStatus) }}. You can retry your payment securely.</div>
            <form method="post" action="{{ $retryUrl }}">@csrf<button class="button checkout-action" type="submit">Retry payment</button></form>
            @unless(request()->boolean('embed'))<p><a class="checkout-secondary" href="{{ route('platform.pricing') }}">Review packages</a> · <a class="checkout-secondary" href="{{ route('login') }}">Agent login</a></p>@endunless
        @endif
    </section>
</main>

@if ($checkoutStatus === 'pending' && $accessCode && $paymentGateway === 'paystack')
    <script src="https://js.paystack.co/v2/inline.js" defer></script>
    <script>
        (() => {
            const accessCode = @json($accessCode);
            const button = document.getElementById('open-payment-checkout');
            const error = document.getElementById('payment-checkout-error');
            let popupOpened = false;

            const launchCheckout = () => {
                if (typeof PaystackPop === 'undefined') {
                    error.hidden = false;
                    error.textContent = 'Secure checkout did not load. Check your connection or use the link below.';
                    return;
                }
                try {
                    const popup = new PaystackPop();
                    popup.resumeTransaction(accessCode);
                    popupOpened = true;
                    button.textContent = 'Reopen secure checkout';
                    error.hidden = true;
                } catch (exception) {
                    error.hidden = false;
                    error.textContent = 'We could not open secure checkout. Please try again.';
                }
            };

            button?.addEventListener('click', launchCheckout);
            window.addEventListener('load', () => {
                if (typeof PaystackPop === 'undefined') {
                    error.hidden = false;
                    error.textContent = 'Secure checkout is unavailable right now. You can use the link below.';
                }
            }, { once: true });

            window.setInterval(async () => {
                try {
                    const response = await fetch(window.location.href, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (!response.ok) return;
                    const result = await response.json();
                    if (result.status === 'paid' || ['failed', 'cancelled', 'abandoned'].includes(result.status)) {
                        window.location.reload();
                    }
                } catch (exception) {
                    // Keep checkout available; the user can refresh if the connection drops.
                }
            }, 5000);
        })();
    </script>
@endif
@if ($checkoutStatus === 'pending')
    <script>
        window.setInterval(async () => {
            try {
                const response = await fetch(window.location.href, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!response.ok) return;
                const result = await response.json();
                if (result.status !== 'pending') window.location.reload();
            } catch (error) { /* Keep the page open; user can refresh if offline. */ }
        }, 5000);
    </script>
@endif
@endsection
