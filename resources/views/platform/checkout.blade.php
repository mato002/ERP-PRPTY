@extends('platform.layout')

@section('title', 'Subscription payment | Property ERP')

@section('content')
<style>
    .checkout-wrap { max-width: 820px; padding-top: 62px; padding-bottom: 80px; }
    .checkout-card { padding: clamp(24px, 4vw, 42px); }
    .checkout-status-icon { display: grid; place-items: center; width: 56px; height: 56px; margin: 0 auto 18px; border-radius: 18px; background: #e8f5ef; color: var(--green); }
    .checkout-status-icon svg { width: 27px; height: 27px; }
    .checkout-card h1 { font-size: clamp(32px, 5vw, 44px); margin: 12px 0; }
    .checkout-amount { font-size: 20px; color: var(--ink); margin-bottom: 22px; }
    .checkout-info { max-width: 560px; margin: 0 auto 22px; padding: 15px; border: 1px solid var(--line); border-radius: 12px; background: #f7faf8; color: #49635b; text-align: left; font-size: 14px; }
    .checkout-action { min-width: min(100%, 300px); }
    .checkout-error { color: #9f2530; font-size: 13px; margin-top: 14px; }
    .checkout-secondary { display: inline-block; margin-top: 15px; color: var(--green-dark); font-size: 13px; font-weight: 700; }
</style>

<main class="wrap checkout-wrap">
    <section class="form-card center checkout-card" aria-live="polite">
        @php($activationResult = data_get($checkout->meta, 'activation_result'))
        @php($activationIssue = data_get($checkout->meta, 'activation_issue'))
        <div class="eyebrow">{{ $checkout->package->name }} · {{ ucfirst($checkout->billing_term) }}</div>

        @if ($checkoutStatus === 'paid')
            <div class="checkout-status-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 12 4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
            <p class="checkout-amount">Payment received: <strong>KES {{ number_format((float) $checkout->amount) }}</strong></p>
            @if($activationIssue)
                <h1>Payment received · action needed</h1>
                <div class="notice error">{{ $activationIssue }}</div>
                <a class="button checkout-action" href="{{ route('property.dashboard') }}">Open Property ERP</a>
            @elseif($activationResult === 'capacity_topup')
                <h1>Unit capacity increased</h1>
                <div class="notice">Your paid allowance is now {{ number_format((int) data_get($checkout->meta, 'unit_capacity_topup.new_allowance')) }} managed units. The change is active now.</div>
                <a class="button checkout-action" href="{{ route('property.dashboard') }}">Open Property ERP</a>
            @elseif($activationResult === 'scheduled_renewal')
                <h1>Plan upgrade scheduled</h1>
                <div class="notice">Payment is confirmed. Your new {{ $checkout->package->name }} plan starts on {{ data_get($checkout->meta, 'activation_starts_at') }} after your current subscription period ends.</div>
                <a class="button checkout-action" href="{{ route('property.dashboard') }}">Open Property ERP</a>
            @else
                <h1>Workspace active</h1>
                <div class="notice">Your subscription is active and your Property workspace is ready.</div>
                <a class="button checkout-action" href="{{ route('property.dashboard') }}">Open Property ERP</a>
            @endif
        @elseif ($checkoutStatus === 'pending')
            <div class="checkout-status-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
            <h1>Complete your payment</h1>
            <p class="checkout-amount">Amount due: <strong>KES {{ number_format((float) $checkout->amount) }}</strong></p>
            <div class="checkout-info">Paystack checkout opens securely in a window over this page. Choose card or M-Pesa there. @if(data_get($checkout->meta, 'purchase_type') === 'unit_capacity_topup')Your paid unit allowance increases immediately after payment confirmation.@else Your subscription activates after Paystack confirms the payment.@endif</div>

            @if ($accessCode)
                <button type="button" id="open-paystack-checkout" class="button checkout-action">Continue to secure checkout</button>
                <p id="paystack-checkout-error" class="checkout-error" role="alert" hidden></p>
                @if ($authorizationUrl)
                    <a class="checkout-secondary" href="{{ $authorizationUrl }}" target="_blank" rel="noopener">Having trouble opening checkout? Open Paystack directly</a>
                @endif
            @elseif ($authorizationUrl)
                <p class="notice">Inline checkout could not be prepared. You can still complete the payment securely with Paystack.</p>
                <a class="button checkout-action" href="{{ $authorizationUrl }}" target="_blank" rel="noopener">Open secure Paystack checkout</a>
            @else
                <p class="notice">Checkout is still being prepared. Refresh this page in a moment.</p>
            @endif
            <p class="checkout-secondary">This page will update automatically when payment is confirmed.</p>
        @else
            <div class="checkout-status-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 8v4m0 4h.01M10.3 3.9 2.7 17a2 2 0 0 0 1.7 3h15.2a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
            <h1>Payment needs attention</h1>
            <p class="checkout-amount">Amount: <strong>KES {{ number_format((float) $checkout->amount) }}</strong></p>
            @if (session('error'))<div class="notice">{{ session('error') }}</div>@endif
            <div class="notice">Checkout status: {{ ucfirst($checkoutStatus) }}. You can retry payment securely through Paystack.</div>
            <form method="post" action="{{ $retryUrl }}">@csrf<button class="button checkout-action" type="submit">Retry payment</button></form>
            <p><a class="checkout-secondary" href="{{ route('platform.pricing') }}">Review packages</a> · <a class="checkout-secondary" href="{{ route('login') }}">Agent login</a></p>
        @endif
    </section>
</main>

@if ($checkoutStatus === 'pending' && $accessCode)
    <script src="https://js.paystack.co/v2/inline.js" defer></script>
    <script>
        (() => {
            const accessCode = @json($accessCode);
            const button = document.getElementById('open-paystack-checkout');
            const error = document.getElementById('paystack-checkout-error');
            let popupOpened = false;

            const launchCheckout = () => {
                if (typeof PaystackPop === 'undefined') {
                    error.hidden = false;
                    error.textContent = 'Paystack checkout did not load. Check your connection or use the direct checkout link below.';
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
                    error.textContent = 'We could not open Paystack checkout. Please try again.';
                }
            };

            button?.addEventListener('click', launchCheckout);
            window.addEventListener('load', () => {
                if (typeof PaystackPop === 'undefined') {
                    error.hidden = false;
                    error.textContent = 'Paystack checkout is unavailable right now. You can use the direct checkout link below.';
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
@endsection
