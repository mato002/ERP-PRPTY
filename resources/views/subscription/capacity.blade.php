@extends('platform.layout')

@section('title', 'Add managed unit capacity | '.\App\Support\Property\PlatformWebsiteContent::get('site_name'))

@section('content')
<style>
    .capacity-wrap{max-width:980px;padding-top:56px;padding-bottom:80px}.capacity-grid{display:grid;grid-template-columns:1.15fr .85fr;gap:24px;align-items:start}.capacity-card{padding:clamp(24px,4vw,40px)}.capacity-summary{position:sticky;top:100px}.capacity-stat{padding:16px;border-radius:12px;background:#f3faf6;margin-top:12px}.capacity-stat span{display:block;font-size:12px;color:var(--muted)}.capacity-stat strong{display:block;font:800 24px Manrope,sans-serif;color:var(--ink);margin-top:4px}.capacity-card label{display:block;font-weight:700;color:#314b44;font-size:14px}.capacity-card input{margin-top:7px;width:100%}.capacity-note{margin-top:16px;padding:14px;border:1px solid #dcefe7;border-radius:12px;background:#f3faf6;color:#365c50;font-size:13px;line-height:1.55}.capacity-total{margin-top:18px;padding:18px;border-radius:13px;background:#eff8f3}.capacity-total div{display:flex;justify-content:space-between;align-items:baseline;gap:12px}.capacity-total strong{font:800 25px Manrope,sans-serif}.capacity-submit{width:100%;margin-top:22px}.capacity-error{margin:14px 0;padding:12px;border-radius:10px;background:#fff3f3;color:#9f2530;font-size:13px}@media(max-width:760px){.capacity-grid{grid-template-columns:1fr}.capacity-summary{position:static;grid-row:1}}
</style>
<main class="wrap capacity-wrap">
    <header class="page-intro" style="max-width:760px;margin-bottom:26px">
        <span class="eyebrow">Active subscription · {{ $subscription->subscriptionPackage?->name ?? 'Current plan' }}</span>
        <h1 style="font-size:clamp(34px,5vw,48px);margin:12px 0">Add unit capacity now.</h1>
        <p class="lead">Pay a prorated charge for extra units through {{ $paymentGateway === 'daraja' ? 'Safaricom Daraja M-Pesa' : strtoupper($paymentGateway) }}. Capacity increases after payment is verified and remains available through {{ $subscription->ends_at?->format('F j, Y') }}.</p>
    </header>
    @if($errors->any())<div class="notice error capacity-error" role="alert">{{ $errors->first() }}</div>@endif
    <div class="capacity-grid" data-capacity-pricing data-current="{{ $allowance }}" data-rate="{{ $extraUnitRate }}" data-factor="{{ $billingTerm === 'annual' ? 10 : 1 }}" data-remaining="{{ $remainingDays }}" data-period="{{ $periodDays }}">
        <section class="form-card capacity-card">
            <div class="section-heading"><span class="step-number">1</span><div><h2>Choose additional units</h2><p>Additional-unit rate: KSh {{ number_format($extraUnitRate, 2) }} per unit per month.</p></div></div>
            @if($extraUnitRate > 0)
                <form method="POST" action="{{ route('platform.capacity.checkout') }}" id="capacity-checkout-form">
                    @csrf
                    <label for="capacity-additional">How many extra units?</label>
                    <input id="capacity-additional" name="additional_units" type="number" min="1" max="10000" step="1" value="{{ old('additional_units', request('additional_units', 1)) }}" required inputmode="numeric">
                    @if(in_array($paymentGateway, ['daraja', 'tingg'], true))<label for="capacity-phone" style="margin-top:14px">Mobile money phone number</label><input id="capacity-phone" name="phone" type="tel" value="{{ old('phone') }}" required autocomplete="tel" placeholder="07xx xxx xxx">@endif
                    <p class="capacity-note">The top-up is prorated over the remaining {{ $remainingDays }} day(s) of your current {{ $billingTerm }} period. @if($paymentGateway === 'daraja')Approve the Daraja STK prompt on your phone.@else Complete payment on the provider checkout page.@endif The new allowance applies after payment confirmation.</p>
                    <div class="capacity-total"><div><span>Due today</span><strong id="capacity-amount">KSh —</strong></div><small id="capacity-new-limit">New paid allowance: — units</small></div>
                    <button class="button capacity-submit" type="submit">{{ $paymentGateway === 'daraja' ? 'Send M-Pesa prompt' : 'Continue to secure checkout' }}</button>
                </form>
            @else
                <div class="notice error">This package has no per-unit top-up price. Please select a higher package or contact the platform team.</div>
                <a class="button" href="{{ route('subscription.required') }}">Review packages</a>
            @endif
        </section>
        <aside class="form-card capacity-card capacity-summary">
            <h2>Current capacity</h2>
            <div class="capacity-stat"><span>Paid unit allowance</span><strong>{{ number_format($allowance) }}</strong></div>
            <div class="capacity-stat"><span>Units currently managed</span><strong>{{ number_format($currentUnits) }}</strong></div>
            <div class="capacity-stat"><span>Current term ends</span><strong>{{ $subscription->ends_at?->format('M j, Y') ?? 'No end date' }}</strong></div>
            <p class="capacity-note">This purchase adds capacity to the active subscription. It does not change package features or extend the subscription end date.</p>
            <a class="button button-secondary" href="{{ route('property.dashboard') }}">Back to workspace</a>
        </aside>
    </div>
</main>
<script>
(() => {
    const root = document.querySelector('[data-capacity-pricing]');
    const input = document.getElementById('capacity-additional');
    const amount = document.getElementById('capacity-amount');
    const newLimit = document.getElementById('capacity-new-limit');
    if (!root || !input || !amount || !newLimit) return;
    const update = () => {
        const extra = Math.max(1, Number.parseInt(input.value || '1', 10));
        const raw = Number(root.dataset.rate || 0) * extra * Number(root.dataset.factor || 1) * Number(root.dataset.remaining || 1) / Number(root.dataset.period || 1);
        const due = Math.max(1, Math.round(raw * 100) / 100);
        amount.textContent = `KSh ${due.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
        newLimit.textContent = `New paid allowance: ${(Number(root.dataset.current || 0) + extra).toLocaleString()} units`;
    };
    input.addEventListener('input', update);
    update();
})();
</script>
@endsection
