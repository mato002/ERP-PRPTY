@extends('platform.layout')

@section('title', (($workspaceType ?? 'agency') === 'self_managed_landlord' ? 'Create your landlord workspace | ' : 'Create your property manager workspace | ').\App\Support\Property\PlatformWebsiteContent::get('site_name'))

@section('content')
<style>
    .signup-page { background: linear-gradient(180deg, #f5faf7 0, #fff 340px); }
    .signup-wrap { max-width: 1180px; padding-top: 34px; padding-bottom: 44px; }
    .signup-heading { max-width: 680px; margin-bottom: 20px; }
    .signup-heading h1 { font-size: clamp(34px, 4vw, 48px); margin: 12px 0; }
    .signup-grid { display: grid; grid-template-columns: minmax(0, 1.55fr) minmax(280px, .8fr); gap: 24px; align-items: start; }
    .signup-card, .summary-card { border: 1px solid var(--line); border-radius: 16px; background: #fff; box-shadow: var(--shadow); }
    .signup-card { padding: clamp(18px, 2.5vw, 26px); }
    .summary-card { padding: 20px; position: sticky; top: 102px; }
    .signup-section + .signup-section { border-top: 1px solid var(--line); margin-top: 20px; padding-top: 19px; }
    .signup-section-heading { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 13px; }
    .signup-number { width: 30px; height: 30px; border-radius: 50%; flex: 0 0 30px; display: grid; place-items: center; background: #e8f5ef; color: var(--green-dark); font-weight: 800; font-size: 13px; }
    .signup-section-heading h2 { font-size: 19px; margin: 0 0 3px; }
    .signup-section-heading p { margin: 0; font-size: 13px; }
    .signup-fields { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 14px; }
    .signup-field { min-width: 0; }
    .signup-field label { margin: 0; color: #314b44; }
    .signup-field input, .signup-field select { display: block; margin-top: 7px; background: #fff; }
    .signup-field small { display: block; margin-top: 5px; color: var(--muted); font-size: 12px; font-weight: 400; }
    .signup-capacity-error { margin-top: 10px; padding: 11px 13px; border: 1px solid #f3c6c9; border-radius: 10px; background: #fff5f5; color: #9f2530; font-size: 13px; }
    .signup-capacity-error button { margin-left: 6px; color: #8e1c27; font-weight: 800; text-decoration: underline; text-underline-offset: 2px; }
    .signup-capacity-error button:hover { color: #63121a; }
    .signup-field.full { grid-column: 1 / -1; }
    .signup-payment-help { min-height: 20px; }
    .signup-login-link { margin: -18px 0 24px; font-size: 14px; }
    .signup-login-link a { color: var(--green-dark); font-weight: 700; text-decoration: underline; text-underline-offset: 3px; }
    .signup-submit { width: 100%; margin-top: 20px; }
    .signup-trust { display: flex; flex-wrap: wrap; gap: 10px 18px; margin-top: 14px; color: #526a62; font-size: 12px; }
    .signup-trust span { display: inline-flex; align-items: center; gap: 6px; }
    .signup-trust svg { width: 15px; height: 15px; color: var(--green); }
    .summary-card h2 { font-size: 21px; margin: 0 0 5px; }
    .summary-card > p { font-size: 13px; margin-bottom: 20px; }
    .summary-line { display: flex; align-items: flex-start; justify-content: space-between; gap: 14px; padding: 10px 0; border-bottom: 1px solid #edf2ef; font-size: 13px; }
    .summary-line span:first-child { color: var(--muted); }
    .summary-line strong { text-align: right; color: var(--ink); }
    .summary-total { margin-top: 10px; padding: 14px; border-radius: 12px; background: #f1f8f4; }
    .summary-total div { display: flex; justify-content: space-between; gap: 10px; align-items: baseline; }
    .summary-total strong { font: 800 23px Manrope, sans-serif; color: var(--ink); }
    .summary-total small { display: block; margin-top: 5px; color: var(--muted); }
    .summary-note { display: flex; align-items: flex-start; gap: 9px; margin-top: 12px; padding: 10px; border-radius: 10px; background: #f8faf9; color: #526a62; font-size: 12px; }
    .summary-note svg { width: 16px; height: 16px; color: var(--green); flex: 0 0 16px; margin-top: 1px; }
    @media (max-width: 820px) { .signup-grid { grid-template-columns: 1fr; } .summary-card { position: static; grid-row: 1; } }
    @media (max-width: 560px) { .signup-wrap { padding-top: 34px; } .signup-fields { grid-template-columns: 1fr; } .signup-field.full { grid-column: auto; } }
</style>

<main class="wrap signup-page signup-wrap">
    @php($isSelfManagedSignup = ($workspaceType ?? 'agency') === 'self_managed_landlord')
    <div class="signup-heading">
        <span class="eyebrow">{{ $isSelfManagedSignup ? 'Landlord onboarding' : 'Property manager onboarding' }}</span>
        <h1>{{ $isSelfManagedSignup ? 'Manage your properties directly' : 'Create your property management workspace' }}</h1>
        <p class="lead">{{ $isSelfManagedSignup ? 'Set up a workspace for the properties you own and manage. Your subscription belongs to you; no managing agent is required.' : 'Set up your agency, select unit capacity and continue to secure checkout. Each package lists its included tools.' }}</p>
    </div>

    @if (session('error'))
        <div class="notice" role="alert">{{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="notice error" role="alert">{{ $errors->first() }}</div>
        @if ($errors->has('email'))
            <p class="signup-login-link">Already created an account? <a href="{{ route('login') }}">Log in to continue your setup.</a></p>
        @endif
    @endif

    <div class="signup-grid" data-signup-pricing>
        <section class="signup-card reveal" aria-label="Workspace registration">
            <form method="post" action="{{ route($isSelfManagedSignup ? 'platform.landlord_signup.store' : 'platform.signup.store') }}" id="agent-signup-form">
                @csrf

                <section class="signup-section" aria-labelledby="signup-account-heading">
                    <div class="signup-section-heading">
                        <span class="signup-number" aria-hidden="true">1</span>
                        <div><h2 id="signup-account-heading">Account &amp; business details</h2><p>Who will manage this workspace?</p></div>
                    </div>
                    <div class="signup-fields">
                        <div class="signup-field"><label for="signup-name">Your name</label><input id="signup-name" name="name" value="{{ old('name') }}" required autocomplete="name" placeholder="e.g. Alex Kimani"></div>
                        <div class="signup-field"><label for="signup-company">{{ $isSelfManagedSignup ? 'Portfolio / business name' : 'Company / agency name' }}</label><input id="signup-company" name="company_name" value="{{ old('company_name') }}" required autocomplete="organization" placeholder="{{ $isSelfManagedSignup ? 'e.g. Greenfield Properties' : 'e.g. Acme Properties' }}"></div>
                        <div class="signup-field full"><label for="signup-email">Work email</label><input id="signup-email" type="email" name="email" value="{{ old('email') }}" required autocomplete="email" placeholder="you@company.com"></div>
                        <div class="signup-field"><label for="signup-password">Password</label><input id="signup-password" type="password" name="password" required minlength="10" autocomplete="new-password" placeholder="At least 10 characters"></div>
                        <div class="signup-field"><label for="signup-password-confirm">Confirm password</label><input id="signup-password-confirm" type="password" name="password_confirmation" required minlength="10" autocomplete="new-password" placeholder="Enter password again"></div>
                        @if(in_array(($paymentGateway ?? 'daraja'), ['daraja', 'tingg'], true))<div class="signup-field full"><label for="signup-phone">Mobile money phone number</label><input id="signup-phone" name="phone" type="tel" value="{{ old('phone') }}" required autocomplete="tel" placeholder="07xx xxx xxx"><small>{{ $paymentGateway === 'daraja' ? 'We’ll send a Daraja STK prompt to this number.' : 'Tingg uses this number to prefill the secure checkout.' }}</small></div>@endif
                    </div>
                </section>

                <section class="signup-section" aria-labelledby="signup-plan-heading">
                    <div class="signup-section-heading">
                        <span class="signup-number" aria-hidden="true">2</span>
                        <div><h2 id="signup-plan-heading">Plan &amp; billing</h2><p>Select a package that covers your portfolio.</p></div>
                    </div>
                    <div class="signup-fields">
                        <div class="signup-field"><label for="signup-units">Portfolio unit count</label><input id="signup-units" type="number" min="1" name="units" value="{{ old('units', '') }}" required inputmode="numeric" placeholder="Number of units"><small>Include all registered rentable units, vacant or occupied.</small></div>
                        <div class="signup-field"><label for="signup-package">Package</label><select id="signup-package" name="package_id" required>
                            @foreach (\App\Models\SubscriptionPackage::query()->active()->ordered()->get() as $option)
                                <option value="{{ $option->id }}" data-name="{{ $option->name }}" data-range="{{ $option->unit_range }}" data-included="{{ (int) ($option->included_units ?? $option->max_units ?? 1) }}" data-extra="{{ (float) ($option->extra_unit_price_ksh ?? 0) }}" data-monthly="{{ (float) $option->monthly_price_ksh }}" data-annual="{{ $option->annual_price_ksh !== null ? (float) $option->annual_price_ksh : '' }}" @selected(old('package_id', $package?->id) == $option->id)>{{ $option->name }} · {{ $option->unit_range }} · KES {{ number_format((float) $option->monthly_price_ksh) }}/mo</option>
                            @endforeach
                        </select></div>
                        <div class="signup-field"><label for="signup-billing">Billing term</label><select id="signup-billing" name="billing_term"><option value="monthly" @selected(old('billing_term') !== 'annual')>Monthly</option><option value="annual" @selected(old('billing_term') === 'annual')>Annual</option></select></div>
                        <div class="signup-field full"><label style="display:flex;align-items:center;gap:9px"><input type="checkbox" name="onboarding" value="1" @checked(old('onboarding')) style="width:auto"> Add one-time onboarding for KSh 5,000</label></div>
                        <div class="signup-field full"><div class="notice" style="margin:0"><strong>{{ ($paymentGateway ?? 'daraja') === 'daraja' ? 'M-Pesa Daraja STK' : strtoupper($paymentGateway ?? 'daraja').' secure checkout' }}</strong><br>{{ ($paymentGateway ?? 'daraja') === 'daraja' ? 'Approve the payment prompt sent to your phone. Your workspace activates after Daraja confirms payment.' : 'Complete payment on the secure provider checkout page. Your workspace activates after payment is verified.' }}</div></div>
                    </div>
                    <div id="unit-capacity-error" class="signup-capacity-error" role="alert" hidden>
                        <span data-capacity-message></span>
                        <button type="button" data-capacity-upgrade hidden></button>
                    </div>
                </section>

                <button class="button signup-submit" id="signup-submit" type="submit">Create account and continue to payment</button>
                <div class="signup-trust">
                    <span><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M10 2 3.5 5v4.5c0 4 2.7 6.7 6.5 8.5 3.8-1.8 6.5-4.5 6.5-8.5V5L10 2Z"/><path d="m7 10 2 2 4-4"/></svg>Secure payment handoff</span>
                    <span><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m4 10 4 4 8-8"/></svg>Features depend on your package</span>
                </div>
            </form>
        </section>

        <aside class="summary-card reveal reveal-delay-1" aria-labelledby="signup-summary-heading" aria-live="polite">
            <h2 id="signup-summary-heading">Order summary</h2>
            <p>Review your package before continuing to payment.</p>
            <div class="summary-line"><span>Package</span><strong data-summary-package>—</strong></div>
            <div class="summary-line"><span>Included units</span><strong data-summary-capacity>—</strong></div>
            <div class="summary-line"><span>Your units</span><strong data-summary-units>Not entered</strong></div>
            <div class="summary-line"><span>Additional units</span><strong data-summary-extra>—</strong></div>
            <div class="summary-line"><span>Billing cycle</span><strong data-summary-billing>Monthly</strong></div>
            <div class="summary-total"><div><span>Total due today</span><strong data-summary-total>—</strong></div><small data-summary-frequency>Choose a package to see the price.</small></div>
            <div class="summary-note"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="8"/><path d="M10 9v5m0-8h.01" stroke-linecap="round"/></svg><span>Your subscription starts after your payment is securely confirmed.</span></div>
        </aside>
    </div>
</main>

<script>
(() => {
    const packageSelect = document.getElementById('signup-package');
    const billingSelect = document.getElementById('signup-billing');
    const unitsInput = document.getElementById('signup-units');
    const capacityError = document.getElementById('unit-capacity-error');
    const capacityMessage = document.querySelector('[data-capacity-message]');
    const upgradeButton = document.querySelector('[data-capacity-upgrade]');
    const submitButton = document.getElementById('signup-submit');
    if (!packageSelect || !billingSelect || !unitsInput) return;

    const updateSummary = () => {
        const selected = packageSelect.selectedOptions[0];
        const annualOption = billingSelect.querySelector('option[value="annual"]');
        if (annualOption) annualOption.disabled = selected?.dataset.annual === '';
        if (annualOption?.disabled && billingSelect.value === 'annual') billingSelect.value = 'monthly';
        const annual = billingSelect.value === 'annual';
        const base = selected ? Number(selected.dataset.monthly || 0) : 0;
        const units = Number.parseInt(unitsInput.value, 10);
        const hasUnits = Number.isFinite(units) && units > 0;
        const included = Number.parseInt(selected?.dataset.included || '0', 10);
        const extraUnits = hasUnits ? Math.max(0, units - included) : 0;
        const monthly = base + extraUnits * Number(selected?.dataset.extra || 0);
        const recurring = annual ? Number(selected.dataset.annual || 0) + (extraUnits * Number(selected?.dataset.extra || 0) * 10) : monthly;
        const onboarding = document.querySelector('input[name="onboarding"]')?.checked ? 5000 : 0;
        const price = recurring + onboarding;
        document.querySelector('[data-summary-package]').textContent = selected?.dataset.name || 'No package available';
        document.querySelector('[data-summary-capacity]').textContent = included ? `${included.toLocaleString()} units` : '—';
        document.querySelector('[data-summary-units]').textContent = unitsInput.value ? Number(unitsInput.value).toLocaleString() : 'Not entered';
        document.querySelector('[data-summary-extra]').textContent = `${extraUnits.toLocaleString()} · KES ${(extraUnits * Number(selected?.dataset.extra || 0)).toLocaleString()} / month`;
        document.querySelector('[data-summary-billing]').textContent = annual ? 'Annual' : 'Monthly';
        document.querySelector('[data-summary-total]').textContent = price > 0 ? `KES ${price.toLocaleString(undefined, { maximumFractionDigits: 2 })}` : '—';
        document.querySelector('[data-summary-frequency]').textContent = price > 0 ? (annual ? 'Billed annually; two months free' : 'Billed monthly') + (onboarding ? ' · includes one-time onboarding' : '') : 'Price not configured.';
        capacityError.hidden = true;
        submitButton.disabled = !hasUnits;
        submitButton.setAttribute('aria-disabled', String(!hasUnits));
        submitButton.style.opacity = hasUnits ? '' : '.55';
        submitButton.style.cursor = hasUnits ? '' : 'not-allowed';
    };

    packageSelect.addEventListener('change', updateSummary);
    billingSelect.addEventListener('change', updateSummary);
    unitsInput.addEventListener('input', updateSummary);
    document.querySelector('input[name="onboarding"]')?.addEventListener('change', updateSummary);
    updateSummary();
})();
</script>
@endsection
