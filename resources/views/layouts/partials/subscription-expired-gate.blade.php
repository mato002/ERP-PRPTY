@php($expiredSubscription = request()->attributes->get('subscription_expired'))
@php($trialExpiredAt = request()->attributes->get('subscription_trial_expired'))
@php($pendingCheckout = request()->attributes->get('subscription_checkout'))
@if ($expiredSubscription || $trialExpiredAt || $pendingCheckout)
    <style>
        html.subscription-expired-locked,
        html.subscription-expired-locked body { overflow: hidden !important; }
        #subscription-expired-gate {
            position: fixed; inset: 0; z-index: 2147483000; display: grid; place-items: center;
            padding: clamp(12px, 3vw, 36px); background: rgb(15 23 42 / 42%);
            backdrop-filter: blur(7px); -webkit-backdrop-filter: blur(7px);
        }
        #subscription-expired-gate dialog {
            display: block; position: relative; inset: auto; width: min(980px, 100%); height: min(820px, 94vh);
            max-width: none; max-height: none; overflow: hidden; padding: 0; border: 1px solid #dbe3ee;
            border-radius: 20px; background: #fff; box-shadow: 0 28px 90px rgb(15 23 42 / 35%);
        }
        #subscription-expired-gate header { padding: 18px 24px; border-bottom: 1px solid #e2e8f0; background: #fff; }
        #subscription-expired-gate header strong { display: block; color: #0f172a; font-size: 18px; }
        #subscription-expired-gate header span { display: block; margin-top: 4px; color: #64748b; font-size: 13px; }
        #subscription-expired-gate iframe { display: block; width: 100%; height: calc(100% - 76px); border: 0; background: #f8fafc; }
        @media (max-width: 640px) {
            #subscription-expired-gate { padding: 0; }
            #subscription-expired-gate dialog { width: 100%; height: 100%; border-radius: 0; }
            #subscription-expired-gate header { padding: 14px 18px; }
        }
    </style>
    <script>
        document.documentElement.classList.add('subscription-expired-locked');
        document.addEventListener('DOMContentLoaded', function () {
            const gate = document.getElementById('subscription-expired-gate');
            if (!gate || !gate.parentElement) return;
            Array.from(gate.parentElement.children).forEach(function (element) {
                if (element !== gate) element.inert = true;
            });
        });
    </script>
    <div id="subscription-expired-gate" role="presentation">
        <dialog open aria-modal="true" aria-labelledby="subscription-expired-title">
            <header>
                <strong id="subscription-expired-title">{{ $pendingCheckout ? 'Complete your workspace payment' : ($trialExpiredAt ? 'Choose a workspace plan' : 'Renew your workspace subscription') }}</strong>
                <span>{{ $pendingCheckout ? 'Finish the pending checkout to activate your workspace plan.' : ($trialExpiredAt ? 'Your free trial has ended. Choose a package to continue.' : (($expiredSubscription->subscriptionPackage?->name ?? 'Your plan').' ended '.($expiredSubscription->ends_at?->format('F j, Y') ?? '').'. Choose a plan below to restore access.')) }}</span>
            </header>
            @if($pendingCheckout)
                <iframe src="{{ \Illuminate\Support\Facades\URL::signedRoute('platform.checkout.status', ['checkout' => $pendingCheckout->id, 'embed' => 1]) }}" title="Complete subscription payment" referrerpolicy="same-origin"></iframe>
            @else
                <iframe src="{{ route('subscription.required', ['embed' => 1, 'type' => $trialExpiredAt ? 'trial_expired' : 'expired']) }}" title="Choose a subscription plan" referrerpolicy="same-origin"></iframe>
            @endif
        </dialog>
    </div>
@endif
