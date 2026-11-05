@extends('platform.layout')
@section('title', 'Packages and pricing | Property ERP')
@section('content')
<style>
    .pricing-wrap{max-width:1240px;padding:54px 24px 76px}.pricing-head{text-align:center;max-width:760px;margin:0 auto 34px}.pricing-head h1{font-size:clamp(34px,5vw,52px);margin:10px 0}.pricing-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));align-items:stretch;gap:20px}.plan-card,.estimator{border:1px solid #dce7e1;border-radius:16px;background:white;padding:22px;box-shadow:0 10px 32px #0b32200d}.plan-card{display:flex;flex-direction:column;align-items:flex-start;min-width:0}.plan-card h2{font-size:23px;margin:10px 0}.plan-price{font-size:27px;font-weight:800;color:#123b2e;white-space:nowrap}.plan-features{list-style:none;padding:0;margin:4px 0 20px;display:grid;gap:6px;line-height:1.5;font-size:13px}.plan-features li{display:flex;align-items:flex-start;gap:8px}.plan-features svg{width:16px;height:16px;flex:0 0 16px;margin-top:2px;color:#07845f}.plan-tag{font-size:12px;color:#4c6b5f}.plan-card>.button{margin-top:auto}.pricing-estimator{max-width:820px;margin:48px auto 0}.estimator h2{margin:0 0 8px}.estimator-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin:20px 0}.estimator label{display:block;font-size:13px;font-weight:700}.estimator input,.estimator select{width:100%;margin-top:6px;padding:11px;border:1px solid #cfdbd5;border-radius:9px;background:#fff}.estimate-lines{border-top:1px solid #e7eeea}.estimate-line{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid #eef2f0;font-size:14px}.estimate-total{font-size:20px;font-weight:800}.pricing-foot{font-size:12px;color:#66786f;margin-top:12px}@media(max-width:560px){.estimator-grid{grid-template-columns:1fr}}
</style>
<main class="wrap pricing-wrap">
    <header class="pricing-head"><span class="eyebrow">Straightforward portfolio pricing</span><h1>A base price that grows with your portfolio</h1><p class="lead">Choose a plan by its included allowance. Keep it as you grow and pay the listed monthly charge for each additional rentable unit. Vacant and occupied units both count.</p></header>
    <section class="pricing-grid" aria-label="Subscription packages">
        @forelse($packages as $package)
            <article class="plan-card">
                <span class="plan-tag">{{ $package->unit_range }} recommended</span>
                <h2>{{ $package->name }}</h2>
                <div class="plan-price">KSh {{ number_format((float) $package->monthly_price_ksh) }}<small style="font-size:13px;font-weight:500"> / month</small></div>
                @if($package->annual_price_ksh)<p><strong>KSh {{ number_format((float) $package->annual_price_ksh) }}</strong> / year · two months free</p>@else<p>Annual Enterprise pricing is negotiated.</p>@endif
                <p>Includes {{ number_format((int) ($package->included_units ?? $package->max_units ?? 1)) }} units</p>
                <p>Additional units: KSh {{ number_format((float) ($package->extra_unit_price_ksh ?? 0), 2) }} each/month</p>
                <h3 style="margin:4px 0 2px;font-size:13px">Included features</h3>
                <ul class="plan-features" aria-label="{{ $package->name }} package inclusions">
                    @foreach(($package->features ?? []) as $feature)
                        <li><svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 5.29a1 1 0 010 1.42l-7.2 7.2a1 1 0 01-1.415.005l-3.79-3.75a1 1 0 011.407-1.425l3.083 3.05 6.495-6.5a1 1 0 011.42 0z" clip-rule="evenodd"/></svg><span>{{ $feature }}</span></li>
                    @endforeach
                </ul>
                <a class="button" href="{{ route('platform.signup', $package) }}">Choose {{ $package->name }}</a>
            </article>
        @empty<div class="plan-card">No active packages are configured yet.</div>@endforelse
    </section>
    <section class="pricing-estimator" style="margin-top:42px" aria-labelledby="addons-heading">
        <h2 id="addons-heading">Optional services</h2>
        <div class="pricing-grid" style="margin-top:16px">
            <article class="plan-card"><h2>Setup &amp; onboarding</h2><p>KSh 5,000 once when selected at checkout. The same amount is used in the signup quote.</p></article>
            <article class="plan-card"><h2>Data migration</h2><p>Not included in the subscription or checkout total. Contact the team to scope an import before work starts.</p></article>
            <article class="plan-card"><h2>Custom domain</h2><p>Ask the team for a setup quote. Domain registration, if needed, is separate.</p></article>
            <article class="plan-card"><h2>Additional staff</h2><p>Staff access is managed in the workspace. Contact the team for any separately quoted onboarding or setup needs.</p></article>
            <article class="plan-card"><h2>Messages &amp; email</h2><p>SMS and bulk email are usage based. They are not included in the subscription estimate.</p></article>
            <article class="plan-card"><h2>Other services</h2><p>Integrations, custom reporting and development are scoped separately. Request a written quote before authorizing extra work.</p></article>
        </div>
    </section>
    <section class="pricing-estimator estimator" aria-labelledby="estimator-heading">
        <h2 id="estimator-heading">Estimate your subscription</h2><p>Try different portfolio sizes and billing terms. Add-ons and usage charges are separate.</p>
        <div class="estimator-grid">
            <div><label for="estimate-units">Managed rentable units</label><input id="estimate-units" type="number" min="1" value="120"></div>
            <div><label for="estimate-package">Package</label><select id="estimate-package">@foreach($packages as $package)<option value="{{ $package->id }}" data-name="{{ $package->name }}" data-included="{{ (int) ($package->included_units ?? $package->max_units ?? 1) }}" data-monthly="{{ (float) $package->monthly_price_ksh }}" data-extra="{{ (float) ($package->extra_unit_price_ksh ?? 0) }}" data-annual="{{ (float) ($package->annual_price_ksh ?? 0) }}" @selected($package->name === 'Business')>{{ $package->name }}</option>@endforeach</select></div>
            <div><label for="estimate-billing">Billing</label><select id="estimate-billing"><option value="monthly">Monthly</option><option value="annual">Annual · two months free</option></select></div>
            <div style="display:flex;align-items:end"><label style="display:flex;align-items:center;gap:9px"><input id="estimate-onboarding" type="checkbox" style="width:auto;margin:0"> Add KSh 5,000 onboarding</label></div>
        </div>
        <div class="estimate-lines" aria-live="polite">
            <div class="estimate-line"><span>Base package</span><strong id="estimate-base">—</strong></div>
            <div class="estimate-line"><span id="estimate-extra-label">Extra units</span><strong id="estimate-extra">—</strong></div>
            <div class="estimate-line"><span>Estimated monthly recurring payment</span><strong id="estimate-monthly">—</strong></div>
            <div class="estimate-line"><span>First payment</span><strong class="estimate-total" id="estimate-first">—</strong></div>
        </div>
        <button type="button" class="button" id="copy-estimate" style="margin-top:16px">Copy quotation</button><span id="copy-estimate-status" role="status" style="margin-left:10px;font-size:13px"></span>
        <p class="pricing-foot">Annual billing uses the package’s listed annual price. SMS, email, taxes and separately scoped services are excluded. The first payment includes the selected billing term and, if selected, KSh 5,000 one-time onboarding. No free-trial period is offered through self-service signup; subscription access follows payment confirmation.</p>
    </section>
    <section class="pricing-estimator" style="margin-top:42px" aria-labelledby="pricing-answers">
        <h2 id="pricing-answers">Before you subscribe</h2>
        <div class="pricing-grid" style="margin-top:16px">
            <article class="plan-card"><h2>What counts as a unit?</h2><p>Every rentable unit in the managed portfolio counts, whether currently vacant or occupied.</p></article>
            <article class="plan-card"><h2>What happens after payment?</h2><p>Checkout is confirmed by the payment provider; the subscription is activated after confirmation.</p></article>
            <article class="plan-card"><h2>Can I see the workflow first?</h2><p>Yes. Request a product walkthrough with your unit count and the work your team wants to improve.</p><a href="{{ route('public.contact', ['intent' => 'platform_demo']) }}" class="button outline">Book a product demo</a></article>
        </div>
    </section>
</main>
<script>
(() => {
 const units=document.getElementById('estimate-units'), plan=document.getElementById('estimate-package'), term=document.getElementById('estimate-billing'), setup=document.getElementById('estimate-onboarding');
 if(!units||!plan||!plan.options.length)return;
 const money=n=>`KSh ${Number(n).toLocaleString(undefined,{maximumFractionDigits:2})}`;
 const update=()=>{const o=plan.selectedOptions[0], count=Math.max(0,parseInt(units.value||'0',10)), included=Number(o.dataset.included), extraUnits=Math.max(0,count-included), base=Number(o.dataset.monthly), extra=extraUnits*Number(o.dataset.extra), monthly=base+extra, annual=monthly*10, oneTime=setup.checked?5000:0, first=(term.value==='annual'?annual:monthly)+oneTime;
 document.getElementById('estimate-base').textContent=money(base)+(term.value==='annual'?' × 10 months':' / month');document.getElementById('estimate-extra-label').textContent=`Extra units (${extraUnits})`;document.getElementById('estimate-extra').textContent=money(extra)+(term.value==='annual'?' × 10 months':' / month');document.getElementById('estimate-monthly').textContent=money(monthly);document.getElementById('estimate-first').textContent=money(first)+(oneTime?` (includes ${money(oneTime)} onboarding)`: '');};
 [units,plan,term,setup].forEach(el=>el.addEventListener('input',update));[plan,term,setup].forEach(el=>el.addEventListener('change',update));update();
 document.getElementById('copy-estimate').addEventListener('click',async()=>{const o=plan.selectedOptions[0], count=Math.max(0,parseInt(units.value||'0',10)), included=Number(o.dataset.included), extraUnits=Math.max(0,count-included), monthly=Number(o.dataset.monthly)+extraUnits*Number(o.dataset.extra), first=(term.value==='annual'?monthly*10:monthly)+(setup.checked?5000:0), lines=[`Pradytech ${o.dataset.name} quotation`,`Managed units: ${count}`,`Included units: ${included}`,`Extra units: ${extraUnits}`,`Estimated monthly recurring: ${money(monthly)}`,`Billing: ${term.value==='annual'?'Annual (10 monthly-equivalent payments upfront)':'Monthly'}`,`First payment: ${money(first)}`,`Usage charges, taxes and optional services excluded.`];try{await navigator.clipboard.writeText(lines.join('\n'));document.getElementById('copy-estimate-status').textContent='Quotation copied.'}catch{document.getElementById('copy-estimate-status').textContent='Clipboard access unavailable.'}});
})();
</script>
@endsection
