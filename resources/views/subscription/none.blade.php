@extends('platform.layout')

@section('title', 'Choose your '.\App\Support\Property\PlatformWebsiteContent::get('site_name').' plan')

@section('content')
<style>
    .resume-page { background: linear-gradient(180deg, #f1f8f5 0, #fff 430px); }
    .resume-wrap { max-width: 1120px; padding-top: 52px; padding-bottom: 84px; }
    .resume-intro { max-width: 740px; margin-bottom: 30px; }
    .resume-intro h1 { font-size: clamp(36px, 5vw, 54px); margin: 14px 0 12px; }
    .resume-intro .lead { max-width: 700px; }
    .resume-grid { display: grid; grid-template-columns: minmax(0, 1.25fr) minmax(300px, .75fr); gap: 24px; align-items: start; }
    .resume-form-card, .resume-summary { border: 1px solid var(--line); border-radius: 18px; background: #fff; box-shadow: var(--shadow); }
    .resume-form-card { padding: clamp(22px, 3.2vw, 36px); }
    .resume-summary { padding: 26px; position: sticky; top: 104px; }
    .resume-heading { display: flex; align-items: flex-start; gap: 13px; margin-bottom: 24px; }
    .resume-step { display: grid; place-items: center; width: 34px; height: 34px; flex: 0 0 34px; border-radius: 50%; color: var(--green-dark); background: #e8f5ef; font-weight: 800; }
    .resume-heading h2, .resume-summary h2 { margin: 0 0 4px; font-size: 20px; }
    .resume-heading p, .resume-summary > p { margin: 0; font-size: 13px; }
    .resume-fields { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
    .resume-field { min-width: 0; }
    .resume-field.full { grid-column: 1 / -1; }
    .resume-field label { display: block; margin: 0; color: #314b44; font-weight: 700; font-size: 14px; }
    .resume-field input, .resume-field select { display: block; width: 100%; margin-top: 7px; background: #fff; }
    .resume-field small { display: block; margin-top: 6px; color: var(--muted); font-size: 12px; }
    .resume-payment-note { display: flex; gap: 12px; align-items: flex-start; padding: 15px; border: 1px solid #dcefe7; border-radius: 12px; background: #f3faf6; color: #365c50; font-size: 13px; }
    .resume-payment-note svg { width: 19px; height: 19px; flex: 0 0 19px; color: var(--green); }
    .resume-submit { width: 100%; margin-top: 24px; }
    .resume-summary h2 { font-size: 22px; }
    .resume-summary > p { margin-bottom: 18px; }
    .resume-line { display: flex; justify-content: space-between; gap: 14px; padding: 14px 0; border-bottom: 1px solid #edf2ef; font-size: 14px; }
    .resume-line span { color: var(--muted); }
    .resume-line strong { color: var(--ink); text-align: right; }
    .resume-total { margin-top: 16px; padding: 18px; border-radius: 13px; background: #eff8f3; }
    .resume-total div { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; }
    .resume-total strong { font: 800 24px Manrope, sans-serif; color: var(--ink); }
    .resume-total small { display: block; margin-top: 5px; color: var(--muted); }
    .resume-included { margin: 19px 0 0; padding: 0; list-style: none; display: grid; gap: 10px; color: #49635b; font-size: 13px; }
    .resume-included li { display: flex; gap: 9px; align-items: center; }
    .resume-included svg { width: 16px; height: 16px; color: var(--green); flex: 0 0 16px; }
    .resume-alert { margin-bottom: 20px; }
    .resume-capacity-alert { margin-top: 12px; padding: 12px 14px; border: 1px solid #f3c6c9; border-radius: 11px; background: #fff5f5; color: #9f2530; font-size: 13px; }
    .resume-capacity-alert button { margin-left: 6px; color: #8e1c27; font-weight: 800; text-decoration: underline; text-underline-offset: 2px; }
    body.subscription-embed { background: #f8fafc !important; }
    body.subscription-embed .site-header, body.subscription-embed .site-footer { display: none !important; }
    body.subscription-embed #public-main { display: block; }
    body.subscription-embed .resume-wrap { max-width: 1120px; padding: 24px 22px 36px; }
    body.subscription-embed .resume-intro { margin-bottom: 20px; }
    body.subscription-embed .resume-intro h1 { font-size: clamp(28px, 4vw, 40px); margin: 8px 0; }
    body.subscription-embed .resume-intro .lead { font-size: 15px; line-height: 1.5; }
    body.subscription-embed .resume-summary { top: 16px; }
    @media (max-width: 820px) { .resume-grid { grid-template-columns: 1fr; } .resume-summary { position: static; grid-row: 1; } }
    @media (max-width: 560px) { .resume-wrap { padding-top: 36px; } .resume-fields { grid-template-columns: 1fr; } .resume-field.full { grid-column: auto; } }
</style>

<main class="wrap resume-page resume-wrap">
    <header class="resume-intro">
        <span class="eyebrow">Welcome to {{ \App\Support\Property\PlatformWebsiteContent::brandNameForCurrentSite() }}</span>
            <h1>{{ ($isWorkspaceStaff ?? false) ? 'Workspace subscription' : ($activeSubscription ? 'Choose your next package.' : (($trialActive ?? false) ? 'Your trial is active.' : ((request('type') === 'trial_expired' || session('subscription_type') === 'trial_expired') ? 'Your free trial has ended.' : 'Choose a plan to open your workspace.'))) }}</h1>
            @if ($isWorkspaceStaff ?? false)
                <p class="lead">Subscription access is managed by your workspace owner. Employee accounts do not need a separate plan.</p>
            @else
                <p class="lead">{{ $activeSubscription ? 'Your current '.$activeSubscription->subscriptionPackage?->name.' plan remains active until '.($activeSubscription->ends_at?->format('F j, Y') ?? 'its end date').'. A plan purchased here starts after that period ends. For more units right now, purchase an immediate prorated capacity top-up.' : (($trialActive ?? false) ? 'Your workspace is open during its one-hour trial, which ends at '.($trialEndsAt?->format('F j, Y g:i A') ?? 'the time shown in your workspace').'. You can start a paid plan now or continue using the trial.' : ((request('type') === 'trial_expired' || session('subscription_type') === 'trial_expired') ? 'Your one-hour trial is over. Select a package and paid unit capacity to restore workspace access.' : 'Your account is ready. Select a package and paid unit capacity to open your workspace. Higher packages include additional tools for growing property teams.')) }}</p>
            @endif
            @if($activeSubscription)<a class="checkout-secondary" href="{{ route('platform.capacity') }}">Add paid unit capacity now →</a>@endif
    </header>

    @if (session('error'))
        <div class="notice error resume-alert" role="alert">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="notice error resume-alert" role="alert">{{ $errors->first() }}</div>
    @endif

    @if ($isWorkspaceStaff ?? false)
        <section class="resume-form-card" aria-labelledby="workspace-subscription-title">
            <h2 id="workspace-subscription-title">{{ $activeSubscription ? 'Your login is covered' : 'Ask your workspace owner to activate a plan' }}</h2>
            @if ($activeSubscription)
                <p class="mt-2">The {{ $activeSubscription->subscriptionPackage?->name ?? 'workspace' }} plan covers employee logins through {{ $activeSubscription->ends_at?->format('F j, Y') ?? 'the current billing period' }}. No employee payment is required. Some features may require the workspace owner to upgrade the plan.</p>
            @else
                <p class="mt-2">{{ $workspaceOwnerName ? $workspaceOwnerName.' manages this workspace subscription.' : 'Your workspace owner manages its subscription.' }} Please contact them to activate or renew the workspace plan. Do not purchase a separate employee plan.</p>
            @endif
        </section>
    @elseif ($packages->isEmpty())
        <div class="notice error" role="alert">No subscription packages are available right now. Please contact the platform team.</div>
    @else
        <div class="resume-grid" data-resume-pricing>
            <section class="resume-form-card" aria-labelledby="resume-form-title">
                <div class="resume-heading">
                    <span class="resume-step" aria-hidden="true">1</span>
                    <div><h2 id="resume-form-title">{{ $activeSubscription ? 'Set your next plan' : 'Set your plan' }}</h2><p>Match the package to your portfolio.</p></div>
                </div>

                <form method="post" action="{{ route('platform.checkout.resume') }}" id="resume-checkout-form" @if(request()->boolean('embed')) target="_top" @endif>
                    @csrf
                    <div class="resume-fields">
                        <div class="resume-field full">
                            <label for="resume-package">Package</label>
                            <select id="resume-package" name="package_id" required>
                                @foreach ($packages as $package)
                                    <option value="{{ $package->id }}" data-name="{{ $package->name }}" data-range="{{ $package->unit_range }}" data-min="{{ (int) $package->min_units }}" data-max="{{ $package->max_units !== null ? (int) $package->max_units : '' }}" data-included="{{ (int) ($package->included_units ?? $package->max_units ?? 1) }}" data-extra="{{ (float) ($package->extra_unit_price_ksh ?? 0) }}" data-monthly="{{ (float) $package->monthly_price_ksh }}" data-annual="{{ $package->annual_price_ksh !== null ? (float) $package->annual_price_ksh : '' }}" @selected(old('package_id', request('package_id', $trialPackageId ?? null)) == $package->id)>
                                        {{ $package->name }} · {{ $package->unit_range }} · KES {{ number_format((float) $package->monthly_price_ksh) }}/month
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="resume-field">
                            <label for="resume-units">Portfolio unit count</label>
                            <input id="resume-units" name="units" type="number" min="1" value="{{ old('units', request('units', $trialUnits ?? 1)) }}" required inputmode="numeric" placeholder="e.g. 46">
                            <small>Enter every unit. Units above the included allowance are charged at the package’s additional-unit rate.</small>
                        </div>
                        <div class="resume-field">
                            <label for="resume-billing">Billing term</label>
                            <select id="resume-billing" name="billing_term" required>
                                <option value="monthly" @selected(old('billing_term', request('billing_term', $trialBillingTerm ?? 'monthly')) === 'monthly')>Monthly</option>
                                <option value="annual" @selected(old('billing_term', request('billing_term', $trialBillingTerm ?? 'monthly')) === 'annual')>Annual</option>
                            </select>
                        </div>
                        <div class="resume-field full"><label style="display:flex;align-items:center;gap:9px"><input type="checkbox" name="onboarding" value="1" @checked(old('onboarding', request('onboarding', $trialOnboarding ?? false))) style="width:auto"> Add one-time onboarding for KSh 5,000</label></div>
                        @if(in_array(($paymentGateway ?? 'daraja'), ['daraja', 'tingg'], true))<div class="resume-field full"><label for="resume-phone">Mobile money phone number</label><input id="resume-phone" name="phone" type="tel" value="{{ old('phone') }}" required autocomplete="tel" placeholder="07xx xxx xxx"><small>{{ $paymentGateway === 'daraja' ? 'We’ll send a Daraja STK prompt to this number.' : 'Tingg uses this number to prefill secure checkout.' }}</small></div>@endif
                        <div class="resume-field full">
                            <div class="resume-payment-note">
                                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M10 2 3.5 5v4.5c0 4 2.7 6.7 6.5 8.5 3.8-1.8 6.5-4.5 6.5-8.5V5L10 2Z"/><path d="m7 10 2 2 4-4"/></svg>
                                <span><strong>{{ ($paymentGateway ?? 'daraja') === 'daraja' ? 'M-Pesa Daraja STK.' : strtoupper($paymentGateway ?? 'daraja').' secure checkout.' }}</strong> {{ ($paymentGateway ?? 'daraja') === 'daraja' ? 'Approve the payment prompt on your phone; your plan activates after confirmation.' : 'Complete checkout on the payment provider page; your plan activates after the payment is verified.' }}</span>
                            </div>
                        </div>
                    </div>
                    <div id="resume-capacity-alert" class="resume-capacity-alert" role="alert" hidden>
                        <span data-resume-capacity-message></span>
                        <button type="button" data-resume-capacity-upgrade hidden></button>
                    </div>
                    <button type="submit" class="button resume-submit" id="resume-submit">{{ ($paymentGateway ?? 'daraja') === 'daraja' ? 'Send M-Pesa prompt' : 'Continue to secure checkout' }}</button>
                </form>
            </section>

            <aside class="resume-summary" aria-labelledby="resume-summary-title" aria-live="polite">
                <h2 id="resume-summary-title">Order summary</h2>
                <p>Review your plan before payment.</p>
                <div class="resume-line"><span>Package</span><strong data-resume-package>—</strong></div>
                <div class="resume-line"><span>Package tier</span><strong data-resume-capacity>—</strong></div>
                <div class="resume-line"><span>Included units</span><strong data-resume-included>—</strong></div>
                <div class="resume-line"><span>Your units</span><strong data-resume-units>1</strong></div>
                <div class="resume-line"><span>Additional units</span><strong data-resume-extra>—</strong></div>
                <div class="resume-line"><span>Billing cycle</span><strong data-resume-billing>Monthly</strong></div>
                <div class="resume-total"><div><span>Total due today</span><strong data-resume-total>—</strong></div><small data-resume-frequency>Price is based on your selected billing term.</small></div>
                <ul class="resume-included">
                    <li><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 10 4 4 8-8"/></svg>Core Property workspace included</li>
                    <li><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 10 4 4 8-8"/></svg>{{ ($paymentGateway ?? 'daraja') === 'daraja' ? 'Safaricom Daraja M-Pesa STK' : strtoupper($paymentGateway ?? 'daraja').' secure gateway checkout' }}</li>
                </ul>
            </aside>
        </div>
    @endif
</main>

<script>
(() => {
    const packageSelect = document.getElementById('resume-package');
    const billingSelect = document.getElementById('resume-billing');
    const unitsInput = document.getElementById('resume-units');
    const capacityAlert = document.getElementById('resume-capacity-alert');
    const capacityMessage = document.querySelector('[data-resume-capacity-message]');
    const upgradeButton = document.querySelector('[data-resume-capacity-upgrade]');
    const submitButton = document.getElementById('resume-submit');
    if (!packageSelect || !billingSelect || !unitsInput) return;

    const updateSummary = () => {
        const selected = packageSelect.selectedOptions[0];
        const annualOption = billingSelect.querySelector('option[value="annual"]');
        if (annualOption) annualOption.disabled = selected?.dataset.annual === '';
        if (annualOption?.disabled && billingSelect.value === 'annual') billingSelect.value = 'monthly';
        const annual = billingSelect.value === 'annual';
        const onboarding = document.querySelector('input[name="onboarding"]')?.checked ? 5000 : 0;
        const basePrice = Number(selected?.dataset[annual ? 'annual' : 'monthly'] || 0);
        const price = basePrice + onboarding;
        const units = Number.parseInt(unitsInput.value, 10);
        const includedUnits = Number.parseInt(selected?.dataset.included || '0', 10);
        const extraUnits = Number.isFinite(units) && units > 0 ? Math.max(0, units - includedUnits) : 0;
        const extraRate = Number(selected?.dataset.extra || 0);
        const extraCost = extraUnits * extraRate * (annual ? 10 : 1);
        const minUnits = Number.parseInt(selected?.dataset.min || '1', 10);
        const hasUnits = Number.isFinite(units) && units > 0;
        const fitsPackage = !hasUnits || units >= minUnits;
        document.querySelector('[data-resume-package]').textContent = selected?.dataset.name || '—';
        document.querySelector('[data-resume-capacity]').textContent = selected?.dataset.range || '—';
        document.querySelector('[data-resume-included]').textContent = `${includedUnits.toLocaleString()} units`;
        document.querySelector('[data-resume-units]').textContent = Number.isFinite(units) && units > 0 ? units.toLocaleString() : 'Enter units';
        document.querySelector('[data-resume-billing]').textContent = annual ? 'Annual' : 'Monthly';
        document.querySelector('[data-resume-extra]').textContent = `${extraUnits.toLocaleString()} · KES ${(extraUnits * extraRate).toLocaleString(undefined, { maximumFractionDigits: 2 })} / month`;
        const total = price + extraCost;
        document.querySelector('[data-resume-total]').textContent = total > 0 ? `KES ${total.toLocaleString(undefined, { maximumFractionDigits: 2 })}` : '—';
        document.querySelector('[data-resume-frequency]').textContent = total > 0 ? (annual ? 'Billed annually; additional units billed at 10× the monthly rate' : 'Billed monthly') + (onboarding ? ' · includes one-time onboarding' : '') : 'Price not configured for this term.';

        capacityAlert.hidden = fitsPackage;
        submitButton.disabled = !fitsPackage;
        submitButton.setAttribute('aria-disabled', String(!fitsPackage));
        submitButton.style.opacity = fitsPackage ? '' : '.55';
        submitButton.style.cursor = fitsPackage ? '' : 'not-allowed';
        if (!fitsPackage) {
            const nextFit = [...packageSelect.options].find(option => {
                const optionMin = Number.parseInt(option.dataset.min || '1', 10);
                const optionMax = option.dataset.max ? Number.parseInt(option.dataset.max, 10) : Number.POSITIVE_INFINITY;
                return units >= optionMin && units <= optionMax;
            });
            capacityMessage.textContent = `Your portfolio has ${units} units, below ${selected.dataset.name}'s minimum of ${minUnits}. Choose a package for a smaller portfolio.`;
            upgradeButton.hidden = !nextFit || nextFit.value === selected.value;
            if (nextFit && nextFit.value !== selected.value) {
                upgradeButton.textContent = `Switch to ${nextFit.dataset.name} (${nextFit.dataset.range})`;
                upgradeButton.onclick = () => {
                    packageSelect.value = nextFit.value;
                    updateSummary();
                };
            }
        } else {
            upgradeButton.hidden = true;
            capacityMessage.textContent = '';
        }
    };

    packageSelect.addEventListener('change', updateSummary);
    billingSelect.addEventListener('change', updateSummary);
    unitsInput.addEventListener('input', updateSummary);
    document.querySelector('input[name="onboarding"]')?.addEventListener('change', updateSummary);
    updateSummary();
})();
</script>
@endsection
