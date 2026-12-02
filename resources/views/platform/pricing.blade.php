@extends('platform.layout')
@section('title', \App\Support\Property\PlatformWebsiteContent::get('site_name').' | '.\App\Support\Property\PlatformWebsiteContent::get('pricing_page_title'))
@section('content')
<style>
    .pricing-wrap{max-width:1440px;padding:30px 28px 48px}.pricing-head{text-align:center;max-width:960px;margin:0 auto 22px}.pricing-head h1{font-size:clamp(32px,4.2vw,46px);margin:8px 0}.pricing-head .lead{font-size:16px;line-height:1.55;margin:0 auto;max-width:760px}.pricing-options{display:flex;justify-content:center;align-items:center;gap:14px;flex-wrap:wrap;margin-top:18px}.audience-tabs,.billing-toggle{display:flex;align-items:center;gap:6px;padding:5px;border:1px solid #dce7e1;border-radius:12px;background:#fff}.audience-tabs .button{padding:9px 13px;font-size:13px;box-shadow:none}.billing-toggle button{border:0;border-radius:8px;background:transparent;padding:9px 12px;color:#405650;font-family:inherit;font-size:13px;font-weight:700;line-height:1.3;cursor:pointer;white-space:nowrap}.billing-toggle button[aria-pressed="true"]{background:#087a5b;color:#fff}.billing-toggle .save-note{color:#087a5b;font-size:11px;font-weight:800;white-space:nowrap}.pricing-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));align-items:stretch;gap:14px}.plan-card,.estimator{border:1px solid #dce7e1;border-radius:14px;background:white;padding:18px;box-shadow:0 8px 24px #0b32200a}.plan-card{display:flex;flex-direction:column;align-items:flex-start;min-width:0;position:relative}.plan-card.is-popular{border:2px solid #07845f;box-shadow:0 14px 34px #0a8b6824}.popular-badge{position:absolute;top:12px;right:12px;border-radius:99px;background:#e4f5ec;color:#07664e;padding:5px 8px;font-size:10px;font-weight:800;letter-spacing:.04em}.plan-card h2{font-size:22px;margin:7px 0}.plan-price{font-size:clamp(20px,1.7vw,26px);font-weight:800;color:#123b2e;white-space:nowrap;letter-spacing:-.04em}.plan-card p{font-size:12px;line-height:1.45;margin:7px 0;color:#667a75}.plan-tag{font-size:11px;color:#4c6b5f}.plan-card>.button{margin-top:auto;width:100%;padding:10px 12px;font-size:13px}.plan-features-toggle{margin:8px 0 14px;width:100%;border-top:1px solid #e8efeb;padding-top:9px;font-size:12px;color:#23634f}.plan-features-toggle summary,.extra-panel summary{cursor:pointer;font-weight:700;list-style:none;display:flex;align-items:center;justify-content:space-between;gap:10px}.plan-features-toggle summary::-webkit-details-marker,.extra-panel summary::-webkit-details-marker{display:none}.plan-features-toggle summary:after,.extra-panel summary:after{content:'+';font-size:18px;line-height:1;color:#07845f}.plan-features-toggle[open] summary:after,.extra-panel[open] summary:after{content:'−'}.plan-features{list-style:none;padding:9px 0 0;margin:0;display:grid;gap:6px;line-height:1.45;font-size:12px}.plan-features li{display:flex;align-items:flex-start;gap:7px}.plan-features svg{width:15px;height:15px;flex:0 0 15px;margin-top:1px;color:#07845f}.pricing-extras{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:20px 0 0}.extra-panel{border:1px solid #dce7e1;border-radius:12px;background:#f8fbf9;padding:14px 16px;min-width:0}.extra-panel summary{font-size:13px;color:#123b2e}.extra-panel p{font-size:12px;line-height:1.5;margin:10px 0 0}.extra-panel .estimator-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:14px 0}.extra-panel.estimator{max-width:none;margin:0}.estimator h2{margin:0 0 5px;font-size:17px}.estimator>p{font-size:12px;margin:0}.estimator label{display:block;font-size:12px;font-weight:700}.estimator input,.estimator select{width:100%;margin-top:5px;padding:8px;border:1px solid #cfdbd5;border-radius:8px;background:#fff;font:inherit;font-size:12px}.estimator input[type=checkbox]{width:auto}.estimate-lines{border-top:1px solid #e7eeea}.estimate-line{display:flex;justify-content:space-between;gap:10px;padding:6px 0;border-bottom:1px solid #eef2f0;font-size:12px}.estimate-total{font-size:16px;font-weight:800}.pricing-foot{font-size:11px;color:#66786f;margin-top:9px}.pricing-extras .button{padding:8px 12px;font-size:12px}.pricing-fine-print{margin:12px auto 0;max-width:980px;text-align:center;font-size:11px;color:#74847e}.pricing-trust{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin:20px 0 0}.pricing-trust-item{border:1px solid #dce7e1;border-radius:11px;background:#fff;padding:12px 14px}.pricing-trust-item strong{display:block;color:#123b2e;font-size:12px}.pricing-trust-item span{display:block;color:#52665f;font-size:11px;line-height:1.4;margin-top:3px}@media(max-width:1120px){.pricing-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}@media(max-width:720px){.pricing-wrap{padding:24px 18px 38px}.pricing-head{margin-bottom:18px}.pricing-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.plan-card{padding:15px}.pricing-extras{grid-template-columns:1fr;gap:8px}.pricing-trust{grid-template-columns:repeat(2,minmax(0,1fr))}.extra-panel .estimator-grid{grid-template-columns:1fr 1fr}}@media(max-width:480px){.pricing-grid{grid-template-columns:1fr}.pricing-trust{grid-template-columns:1fr}.plan-card{padding:17px}.extra-panel .estimator-grid{grid-template-columns:1fr}}
</style>
@include('platform.partials.public-content-hero', ['eyebrow' => $siteContent['pricing_eyebrow'], 'title' => $audience === 'landlord' ? 'Plans for landlords managing their own properties' : 'Plans for property managers and agencies', 'lead' => $audience === 'landlord' ? 'Choose a workspace for properties you own and manage directly. You subscribe as the owner; an agent is not required.' : $siteContent['pricing_page_body'], 'meta' => 'Compare unit allowances, included tools and billing options', 'cardTitle' => 'Find your fit', 'cardText' => 'Plans that grow with your portfolio'])
<main class="wrap pricing-wrap">
    <header class="pricing-head"><div class="pricing-options"><div class="audience-tabs" role="group" aria-label="Choose your customer type"><a class="button {{ $audience === 'manager' ? '' : 'outline' }}" href="{{ route('platform.pricing', ['audience' => 'manager']) }}" @if($audience === 'manager') aria-current="page" @endif>Property managers</a><a class="button {{ $audience === 'landlord' ? '' : 'outline' }}" href="{{ route('platform.pricing', ['audience' => 'landlord']) }}" @if($audience === 'landlord') aria-current="page" @endif>Self-managing landlords</a></div><div class="billing-toggle" role="group" aria-label="Choose billing period"><button type="button" data-pricing-term="monthly" aria-pressed="true">Monthly</button><button type="button" data-pricing-term="annual" aria-pressed="false">Yearly</button><span class="save-note">Save 2 months</span></div></div></header>
    <section class="pricing-grid" aria-label="Subscription packages">
        @php
            $popularName = mb_strtolower(trim((string) ($siteContent['popular_package'] ?? '')));
            $popularMinUnits = match ($popularName) { 'standard', 'business' => 51, 'premium', 'professional' => 151, default => null };
            $popularPackageId = $packages->first(fn ($item) => mb_strtolower(trim((string) $item->name)) === $popularName)?->id
                ?? ($popularMinUnits !== null ? $packages->firstWhere('min_units', $popularMinUnits)?->id : null)
                ?? $packages->firstWhere('min_units', 51)?->id;
            $defaultFeatureSets = [
                1 => ['Property and tenant records', 'Rent invoicing', 'Payment recording', 'Basic expenses', 'Tenant statements', 'Basic reports'],
                11 => ['All Micro features', 'Landlord statements', 'Utility billing', 'Arrears tracking', 'Maintenance requests', 'Tenant notifications'],
                51 => ['All Starter features', 'Multiple properties', 'Staff accounts and permissions', 'Payment reconciliation', 'Advanced financial reports', 'Bulk communication tools', 'Property performance reports'],
                151 => ['All Business features', 'Multiple branches', 'Advanced user management', 'Custom reports', 'Portfolio analytics', 'API access where available', 'Priority support'],
                501 => ['Custom unit allowance', 'Multiple branches and teams', 'Custom integrations', 'Dedicated onboarding', 'Advanced reporting', 'Negotiated service-level agreement'],
            ];
        @endphp
        @forelse($packages as $index => $package)
            @php
                $includedUnits = (int) ($package->included_units ?? 0);
                if ($includedUnits < (int) $package->min_units) {
                    $includedUnits = (int) ($package->max_units ?? $package->min_units);
                }
                $packageName = ucfirst(mb_strtolower(trim((string) $package->name)));
                $packageFeatures = is_array($package->features) ? array_values(array_filter($package->features, fn ($feature) => is_string($feature) && trim($feature) !== '')) : [];
                if ($packageFeatures === []) {
                    $featureTier = (int) $package->min_units;
                    $packageFeatures = $defaultFeatureSets[$featureTier] ?? [];
                }
                $visibleFeatures = array_slice($packageFeatures, 0, 4);
                $extraFeatures = array_slice($packageFeatures, 4);
                $annualPrice = (float) ($package->annual_price_ksh ?? 0);
                $isPopular = (int) $package->id === (int) $popularPackageId;
                $planIcon = match (true) { (int) $package->min_units <= 10 => 'fa-house', (int) $package->min_units <= 50 => 'fa-house-user', (int) $package->min_units <= 150 => 'fa-city', default => 'fa-building' };
            @endphp
            <article class="plan-card {{ $isPopular ? 'is-popular' : '' }} reveal reveal-delay-{{ ($index % 3) + 1 }}" data-plan-card data-monthly="{{ (float) $package->monthly_price_ksh }}" data-annual="{{ $annualPrice }}">
                @if($isPopular)<span class="popular-badge">Most popular</span>@endif
                <span class="plan-tag">{{ $package->max_units === null ? '501+ units' : $package->unit_range }}</span>
                <h2><i class="fa-solid {{ $planIcon }}" aria-hidden="true" style="color:#0ea5e9;font-size:.78em;margin-right:5px"></i>{{ $packageName }}</h2>
                <div class="plan-price"><span data-card-price>KSh {{ number_format((float) $package->monthly_price_ksh) }}</span><small data-card-period style="font-size:13px;font-weight:500"> / month</small></div>
                <p><strong>{{ number_format($includedUnits) }} units included</strong>@if($package->extra_unit_price_ksh > 0) · KSh {{ number_format((float) $package->extra_unit_price_ksh, 2) }} per additional unit/month @endif</p>
                @if($package->max_units === null)<p class="plan-tag">501 units included; units above that are billed at the additional-unit rate.</p>@endif
                @if($annualPrice > 0)<p data-annual-note class="hidden">Save 2 months with annual billing.</p>@else<p data-annual-note class="hidden">Annual pricing by quote.</p>@endif
                <ul class="plan-features" aria-label="{{ $packageName }} package highlights">
                    @foreach($visibleFeatures as $feature)
                        <li><svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 5.29a1 1 0 010 1.42l-7.2 7.2a1 1 0 01-1.415.005l-3.79-3.75a1 1 0 011.407-1.425l3.083 3.05 6.495-6.5a1 1 0 011.42 0z" clip-rule="evenodd"/></svg><span>{{ $feature }}</span></li>
                    @endforeach
                </ul>
                @if($extraFeatures !== [])<details class="plan-features-toggle"><summary>More included features ({{ count($extraFeatures) }})</summary><ul class="plan-features" aria-label="More {{ $packageName }} features">@foreach($extraFeatures as $feature)<li><svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 5.29a1 1 0 010 1.42l-7.2 7.2a1 1 0 01-1.415.005l-3.79-3.75a1 1 0 011.407-1.425l3.083 3.05 6.495-6.5a1 1 0 011.42 0z" clip-rule="evenodd"/></svg><span>{{ $feature }}</span></li>@endforeach</ul></details>@endif
                <a class="button" href="{{ route($audience === 'landlord' ? 'platform.landlord_signup' : 'platform.signup', $package) }}">{{ $audience === 'landlord' ? 'Choose landlord plan' : 'Choose '.$packageName }}</a>
            </article>
        @empty<div class="plan-card">No active packages are configured yet.</div>@endforelse
    </section>
    <section class="pricing-extras" aria-label="Pricing tools and details">
    <details class="extra-panel estimator" aria-labelledby="estimator-heading">
        <summary><i class="fa-solid fa-calculator" aria-hidden="true" style="color:#0ea5e9;margin-right:7px"></i>Estimate your cost</summary><div style="padding-top:12px"><h2 id="estimator-heading">Estimate your subscription</h2><p>Change the portfolio size, package and billing term.</p>
        <div class="estimator-grid">
            <div><label for="estimate-units">Managed rentable units</label><input id="estimate-units" type="number" min="1" value="120"></div>
            <div><label for="estimate-package">Package</label><select id="estimate-package">@foreach($packages as $package)@php($estimatorIncluded = (int) ($package->included_units ?? 0) < (int) $package->min_units ? (int) ($package->max_units ?? $package->min_units) : (int) $package->included_units)<option value="{{ $package->id }}" data-name="{{ $package->name }}" data-included="{{ $estimatorIncluded }}" data-monthly="{{ (float) $package->monthly_price_ksh }}" data-extra="{{ (float) ($package->extra_unit_price_ksh ?? 0) }}" data-annual="{{ (float) ($package->annual_price_ksh ?? 0) }}" @selected((int) $package->id === (int) $popularPackageId)>{{ ucfirst(mb_strtolower($package->name)) }}</option>@endforeach</select></div>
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
        <p class="pricing-foot">New workspaces include a one-hour free trial from account creation. Payment is required when the trial ends to keep workspace access. Annual billing uses the listed annual price; taxes, usage charges and separately scoped services are excluded.</p></div>
    </details>
    <details class="extra-panel"><summary><i class="fa-solid fa-puzzle-piece" aria-hidden="true" style="color:#fb7185;margin-right:7px"></i>Optional services</summary><div><p><strong>Onboarding:</strong> KSh 5,000 one time at checkout. <strong>Data migration:</strong> scoped separately before work starts. <strong>Custom domain:</strong> setup quoted separately; domain registration may also be required.</p><p><strong>SMS and bulk email:</strong> usage based, not included in subscription. Integrations and custom reporting are quoted separately. Staff access is managed in your workspace.</p></div></details>
    <details class="extra-panel"><summary><i class="fa-solid fa-circle-question" aria-hidden="true" style="color:#fb7185;margin-right:7px"></i>Common questions</summary><div><p><strong>{{ $siteContent['pricing_units_question'] }}</strong> {{ $siteContent['pricing_units_answer'] }}</p><p><strong>{{ $siteContent['pricing_payment_question'] }}</strong> {{ $siteContent['pricing_payment_answer'] }}</p><p><strong>{{ $siteContent['pricing_demo_question'] }}</strong> {{ $siteContent['pricing_demo_answer'] }} <a href="{{ route('public.contact', ['intent' => 'platform_demo']) }}">Book a product demo.</a></p></div></details>
    </section>
    <section class="pricing-trust" aria-label="Pricing and onboarding information">
        <div class="pricing-trust-item"><strong><i class="fa-solid fa-coins" aria-hidden="true" style="color:#0a8b68;margin-right:6px"></i>Prices shown in KSh</strong><span>Clear package totals in Kenyan shillings.</span></div>
        <div class="pricing-trust-item"><strong><i class="fa-solid fa-credit-card" aria-hidden="true" style="color:#0284c7;margin-right:6px"></i>Subscription checkout</strong><span>M-Pesa and card options are available; provider setup applies.</span></div>
        <div class="pricing-trust-item"><strong><i class="fa-solid fa-headset" aria-hidden="true" style="color:#b45309;margin-right:6px"></i>Onboarding available</strong><span>One-time onboarding is KSh 5,000.</span></div>
        <div class="pricing-trust-item"><strong><i class="fa-solid fa-database" aria-hidden="true" style="color:#be3451;margin-right:6px"></i>Import scope agreed first</strong><span>Data migration is scoped separately before work starts.</span></div>
    </section>
    <p class="pricing-fine-print">Need help choosing a package? <a href="{{ route('public.contact', ['intent' => 'platform_demo']) }}">Talk to our team</a>.</p>
</main>
<style>
    .pricing-wrap{--pricing-font-scale:{{ \App\Support\Property\PlatformWebsiteContent::publicFontSizeScale($siteContent['public_font_size'] ?? null) }}}
    .pricing-wrap .pricing-head .eyebrow,.pricing-wrap .pricing-head .lead{font-size:calc(14px * var(--pricing-font-scale))}
    .pricing-wrap .plan-tag{font-size:calc(11px * var(--pricing-font-scale))}
    .pricing-wrap .plan-card h2{font-size:calc(22px * var(--pricing-font-scale))}
    .pricing-wrap .plan-price{font-size:calc(26px * var(--pricing-font-scale))}
    .pricing-wrap .plan-price small{font-size:calc(13px * var(--pricing-font-scale))!important}
    .pricing-wrap .plan-card p,.pricing-wrap .plan-features,.pricing-wrap .plan-features-toggle,.pricing-wrap .extra-panel p,.pricing-wrap .extra-panel label,.pricing-wrap .estimate-line{font-size:calc(14px * var(--pricing-font-scale))}
    .pricing-wrap .plan-card>.button,.pricing-wrap .pricing-foot,.pricing-wrap .pricing-fine-print{font-size:calc(13px * var(--pricing-font-scale))}
</style>
<style id="pricing-accent-palette">
    .pricing-wrap{background:radial-gradient(ellipse at 3% 13%,#dff6ff 0,transparent 27%),radial-gradient(ellipse at 97% 19%,#fff1d6 0,transparent 28%)}
    .audience-tabs,.billing-toggle{border-color:#bae6fd;background:linear-gradient(100deg,#f0faff,#fffdf4)}
    .billing-toggle button[aria-pressed="true"]{background:#38bdf8;color:#07334d}
    .billing-toggle .save-note{padding:5px 8px;border-radius:999px;background:#fff1f2;color:#be3451}
    .plan-card:nth-child(4n + 1){background:linear-gradient(155deg,#fff 72%,#e8faf3)}
    .plan-card:nth-child(4n + 2){background:linear-gradient(155deg,#fff 72%,#eaf8ff)}
    .plan-card:nth-child(4n + 3){background:linear-gradient(155deg,#fff 72%,#fff7df)}
    .plan-card:nth-child(4n + 4){background:linear-gradient(155deg,#fff 72%,#fff0f2)}
    .plan-card:not(.is-popular){border-color:#d5e6e3}
    .plan-card.is-popular{border-color:#fb7185;box-shadow:0 14px 34px #fb71853d}
    .popular-badge{background:#ffe4e8;color:#9f1239}
    .plan-card>.button{background:#dc2626;border-color:#dc2626}
    .plan-card>.button:hover{background:#b91c1c;border-color:#b91c1c}
    .plan-tag{display:inline-flex;width:fit-content;padding:4px 8px;border-radius:999px;background:#e0f2fe;color:#075985}
    .plan-card:nth-child(4n + 3) .plan-tag{background:#fff1c2;color:#805b17}
    .plan-card:nth-child(4n + 4) .plan-tag{background:#ffe4e8;color:#9f2944}
    .plan-features-toggle{border-color:#bae6fd;color:#075985}
    .plan-features-toggle summary:after,.extra-panel summary:after{color:#fb7185}
    .plan-features svg{color:#0ea5e9}
    .plan-card:nth-child(4n + 1) .plan-features svg{color:#10b981}
    .plan-card:nth-child(4n + 3) .plan-features svg{color:#e9a400}
    .plan-card:nth-child(4n + 4) .plan-features svg{color:#f43f5e}
    .pricing-extras .extra-panel:nth-child(3n + 1){background:#eaf8ff;border-color:#bae6fd}
    .pricing-extras .extra-panel:nth-child(3n + 2){background:#fff8e5;border-color:#f4dda2}
    .pricing-extras .extra-panel:nth-child(3n){background:#fff1f2;border-color:#fecdd3}
    .pricing-extras .extra-panel summary{color:#173b35}
    .pricing-trust-item:nth-child(4n + 1){background:#eafaf2;border-color:#a7f3d0}
    .pricing-trust-item:nth-child(4n + 2){background:#eaf8ff;border-color:#bae6fd}
    .pricing-trust-item:nth-child(4n + 3){background:#fff8e5;border-color:#f4dda2}
    .pricing-trust-item:nth-child(4n + 4){background:#fff1f2;border-color:#fecdd3}
    .pricing-fine-print a{color:#0284c7;font-weight:800}
</style>
<script>
(() => {
 const brandName=@json($siteContent['site_name']);
 const pricingCards=[...document.querySelectorAll('[data-plan-card]')], termButtons=[...document.querySelectorAll('[data-pricing-term]')];
 const setCardTerm=(billing)=>{pricingCards.forEach(card=>{const annual=billing==='annual',annualPrice=Number(card.dataset.annual),price=card.querySelector('[data-card-price]'),period=card.querySelector('[data-card-period]'),note=card.querySelector('[data-annual-note]');if(annual&&annualPrice>0){price.textContent=`KSh ${annualPrice.toLocaleString(undefined,{maximumFractionDigits:0})}`;period.textContent=' / year'}else if(annual){price.textContent='Annual price by quote';period.textContent=''}else{price.textContent=`KSh ${Number(card.dataset.monthly).toLocaleString(undefined,{maximumFractionDigits:0})}`;period.textContent=' / month'}note?.classList.toggle('hidden',!annual)});termButtons.forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.pricingTerm===billing)))};
 termButtons.forEach(button=>button.addEventListener('click',()=>{setCardTerm(button.dataset.pricingTerm);const estimatorTerm=document.getElementById('estimate-billing');if(estimatorTerm){const annualOption=estimatorTerm.querySelector('option[value="annual"]');if(button.dataset.pricingTerm==='annual'&&annualOption&&!annualOption.disabled)estimatorTerm.value='annual';else estimatorTerm.value='monthly';estimatorTerm.dispatchEvent(new Event('change',{bubbles:true}))}}));
 const units=document.getElementById('estimate-units'), plan=document.getElementById('estimate-package'), term=document.getElementById('estimate-billing'), setup=document.getElementById('estimate-onboarding');
 if(!units||!plan||!plan.options.length)return;
 const money=n=>`KSh ${Number(n).toLocaleString(undefined,{maximumFractionDigits:2})}`;
 const update=()=>{const o=plan.selectedOptions[0], annualOption=term.querySelector('option[value="annual"]');if(annualOption)annualOption.disabled=Number(o.dataset.annual)<=0;if(annualOption?.disabled&&term.value==='annual')term.value='monthly';const count=Math.max(0,parseInt(units.value||'0',10)), included=Number(o.dataset.included), extraUnits=Math.max(0,count-included), base=Number(o.dataset.monthly), extra=extraUnits*Number(o.dataset.extra), monthly=base+extra, annualBase=Number(o.dataset.annual)||base*10, annual=annualBase+extra*10, oneTime=setup.checked?5000:0, first=(term.value==='annual'?annual:monthly)+oneTime;
 document.getElementById('estimate-base').textContent=money(term.value==='annual'?annualBase:base)+(term.value==='annual'?' / year':' / month');document.getElementById('estimate-extra-label').textContent=`Extra units (${extraUnits})`;document.getElementById('estimate-extra').textContent=money(term.value==='annual'?extra*10:extra)+(term.value==='annual'?' / year':' / month');document.getElementById('estimate-monthly').textContent=money(monthly);document.getElementById('estimate-first').textContent=money(first)+(oneTime?` (includes ${money(oneTime)} onboarding)`: '');};
 [units,plan,term,setup].forEach(el=>el.addEventListener('input',update));[plan,term,setup].forEach(el=>el.addEventListener('change',update));update();setCardTerm('monthly');
 document.getElementById('copy-estimate').addEventListener('click',async()=>{const o=plan.selectedOptions[0], count=Math.max(0,parseInt(units.value||'0',10)), included=Number(o.dataset.included), extraUnits=Math.max(0,count-included), monthly=Number(o.dataset.monthly)+extraUnits*Number(o.dataset.extra), annual=(Number(o.dataset.annual)||Number(o.dataset.monthly)*10)+extraUnits*Number(o.dataset.extra)*10, first=(term.value==='annual'?annual:monthly)+(setup.checked?5000:0), lines=[`${brandName} ${o.dataset.name} quotation`,`Managed units: ${count}`,`Included units: ${included}`,`Extra units: ${extraUnits}`,`Estimated monthly recurring: ${money(monthly)}`,`Billing: ${term.value==='annual'?'Annual':'Monthly'}`,`First payment: ${money(first)}`,`Usage charges, taxes and optional services excluded.`];try{await navigator.clipboard.writeText(lines.join('\n'));document.getElementById('copy-estimate-status').textContent='Quotation copied.'}catch{document.getElementById('copy-estimate-status').textContent='Clipboard access unavailable.'}});
})();
</script>
@endsection
