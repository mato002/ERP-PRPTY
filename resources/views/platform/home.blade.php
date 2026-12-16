@extends('platform.layout')
@section('title', \App\Support\Property\PlatformWebsiteContent::get('site_name').' | Property operations, all in one place')
@section('content')
@php
    $websiteQrUrl = route('public.home');
    $websiteQrCode = (new \chillerlan\QRCode\QRCode())->render($websiteQrUrl);
@endphp
<style>
.hero{height:min(680px,calc(100vh - 82px));min-height:570px}.wrap{padding-top:56px;padding-bottom:56px}.section-head{margin-bottom:28px}.card{padding:21px}.card .icon-box{margin-bottom:16px}.logo-strip-inner{padding-top:20px;padding-bottom:20px}.wide-cta-inner{padding-top:60px;padding-bottom:60px}
@media(max-width:760px){.hero{height:650px;min-height:560px}.wrap{padding-top:42px;padding-bottom:42px}.card{padding:18px}.wide-cta-inner{padding-top:44px;padding-bottom:44px}}
</style>
<section class="hero" aria-label="{{ $siteContent['site_name'] }} overview">
    <div class="hero-slides" aria-hidden="true">
        <div class="hero-slide is-active" data-title="{{ $siteContent['hero_title'] }}" data-caption="{{ $siteContent['hero_caption'] }}" style="background-image:url('{{ $siteContent['hero_image'] }}')"></div>
        <div class="hero-slide" data-title="{{ $siteContent['hero_slide2_title'] }}" data-caption="{{ $siteContent['hero_slide2_caption'] }}" style="background-image:url('{{ $siteContent['hero_slide2_image'] }}')"></div>
        <div class="hero-slide" data-title="{{ $siteContent['hero_slide3_title'] }}" data-caption="{{ $siteContent['hero_slide3_caption'] }}" style="background-image:url('{{ $siteContent['hero_slide3_image'] }}')"></div>
    </div>
    <div class="hero-content"><div class="eyebrow">{{ $siteContent['hero_eyebrow'] }}</div><h1 data-hero-title>{{ $siteContent['hero_title'] }}</h1><p data-hero-caption>{{ $siteContent['hero_caption'] }}</p><div class="hero-actions"><a class="button" href="{{ route('platform.pricing', ['audience' => 'manager']) }}">For property managers <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg></a><a class="button secondary" href="{{ route('platform.pricing', ['audience' => 'landlord']) }}">For self-managing landlords</a></div><nav class="hero-preview-links" aria-label="Explore product screens"><span>Explore the product</span><a href="#product-preview" data-preview-jump="portfolio"><i class="fa-solid fa-building" aria-hidden="true"></i> Portfolio</a><a href="#product-preview" data-preview-jump="collections"><i class="fa-solid fa-money-bill-wave" aria-hidden="true"></i> Collections</a><a href="#product-preview" data-preview-jump="maintenance"><i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i> Maintenance</a></nav></div>
    <div class="hero-index" data-hero-count>01 / 03</div><div class="hero-controls"><button class="hero-arrow" data-slide-prev aria-label="Previous slide"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>@foreach([0,1,2] as $i)<button class="slide-dot {{ $i === 0 ? 'is-active' : '' }}" aria-label="Show slide {{ $i+1 }}" aria-current="{{ $i === 0 ? 'true' : 'false' }}"></button>@endforeach<button class="hero-arrow" data-slide-next aria-label="Next slide"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 18 6-6-6-6" stroke-linecap="round" stroke-linejoin="round"/></svg></button></div>
</section>

<div class="logo-strip"><div class="logo-strip-inner"><span class="logo-strip-label">{{ $siteContent['module_strip_label'] }}</span><div class="module-pills">@foreach(explode('|', $siteContent['module_pills']) as $module)<span class="module-pill">{{ trim($module) }}</span>@endforeach</div></div></div>

@if(!empty($clientLogos))
<section class="wrap client-logo-section" aria-labelledby="client-logos-title">
    <div class="section-head center reveal"><div class="eyebrow">TRUSTED BY PROPERTY TEAMS</div><h2 id="client-logos-title">Property teams we work with</h2><p class="lead" style="margin-left:auto;margin-right:auto">A few of the organizations using our property management solutions.</p></div>
    <div class="client-logo-grid">
        @foreach($clientLogos as $clientLogo)
            @if($clientLogo['url'])<a class="client-logo-tile" href="{{ $clientLogo['url'] }}" target="_blank" rel="noopener noreferrer" aria-label="Visit {{ $clientLogo['name'] }} website">@else<div class="client-logo-tile">@endif
                <img src="{{ $clientLogo['logo'] }}" alt="{{ $clientLogo['name'] }} logo" loading="lazy">
            @if($clientLogo['url'])</a>@else</div>@endif
        @endforeach
    </div>
</section>
@endif

<section class="wrap" id="platform"><div class="split"><div class="photo-frame reveal"><img src="https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?auto=format&fit=crop&w=1200&q=85" alt="Contemporary apartment interior in a sample property portfolio"><div class="photo-tag">A clearer rent workflow<small>Invoices · payment records · arrears</small></div></div><div class="reveal reveal-delay-1"><div class="eyebrow">{{ $siteContent['intro_eyebrow'] }}</div><h2>{{ $siteContent['intro_title'] }}</h2><p class="lead">{{ $siteContent['intro_body'] }}</p><div class="checks"><div class="check-row"><span class="icon-box"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 20V6l8-3 8 3v14M8 20v-5h8v5M8 9h.01M12 9h.01M16 9h.01" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>{{ $siteContent['intro_bullet1'] }}</span></div><div class="check-row"><span class="icon-box"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 5h16v14H4zM8 9h8m-8 4h5m-9-8 4 4" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>{{ $siteContent['intro_bullet2'] }}</span></div><div class="check-row"><span class="icon-box"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19V5m0 14h16M8 15l3-4 3 2 5-7" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>{{ $siteContent['intro_bullet3'] }}</span></div></div><a class="button outline" href="{{ route('public.about') }}">How the platform works</a></div></div></section>

<section class="capabilities"><div class="wrap"><div class="section-head center reveal"><div class="eyebrow">{{ $siteContent['features_eyebrow'] }}</div><h2>{{ $siteContent['features_title'] }}</h2><p class="lead" style="margin-left:auto;margin-right:auto">{{ $siteContent['features_body'] }}</p></div><div class="grid">
@php($capabilities = [
    [$siteContent['feature1_title'],$siteContent['feature1_body'],'M4 20V6l8-3 8 3v14M8 20v-5h8v5'],
    [$siteContent['feature2_title'],$siteContent['feature2_body'],'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m8-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8'],
    [$siteContent['feature3_title'],$siteContent['feature3_body'],'M12 2v20m5-16H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6'],
    [$siteContent['feature4_title'],$siteContent['feature4_body'],'M14.7 6.3a5 5 0 0 0-6.4 6.4L3 18l3 3 5.3-5.3a5 5 0 0 0 6.4-6.4L14 12l-2-2z'],
    [$siteContent['feature5_title'],$siteContent['feature5_body'],'M4 4h16v16H4zM8 8h8m-8 4h8m-8 4h4'],
    [$siteContent['feature6_title'],$siteContent['feature6_body'],'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m8-10a4 4 0 1 0 0-8'],
    [$siteContent['feature7_title'],$siteContent['feature7_body'],'M3 5h18v14H3zM3 10h18m-12 9 3-5 3 3 2-2 4 4'],
    [$siteContent['feature8_title'],$siteContent['feature8_body'],'M4 19V5m0 14h16M8 15l3-4 3 2 5-7'],
])
@php($capabilityIcons = ['fa-building', 'fa-users', 'fa-money-bill-transfer', 'fa-screwdriver-wrench', 'fa-file-invoice-dollar', 'fa-user-group', 'fa-chart-pie', 'fa-chart-line'])
@foreach($capabilities as $index => [$name,$description,$path])<article class="card reveal reveal-delay-{{ ($index % 3)+1 }}"><span class="icon-box"><i class="fa-solid {{ $capabilityIcons[$index % count($capabilityIcons)] }}" aria-hidden="true"></i></span><h3>{{ $name }}</h3><p>{{ $description }}</p></article>@endforeach
</div></div></section>

<section class="wrap" style="padding-top:0;padding-bottom:34px"><div style="display:flex;align-items:center;justify-content:space-between;gap:20px;flex-wrap:wrap;border:1px solid var(--line);border-radius:14px;background:var(--wash);padding:20px 24px"><div style="min-width:240px;flex:1"><div class="eyebrow">{{ $siteContent['import_eyebrow'] }}</div><h2 style="font-size:clamp(21px,2.5vw,28px);margin:6px 0">{{ $siteContent['import_title'] }}</h2><p style="font-size:13px;line-height:1.5;margin:0;max-width:790px">{{ $siteContent['import_body'] }}</p></div><a class="button outline" href="{{ route('public.contact', ['intent' => 'platform_demo']) }}">{{ $siteContent['import_button'] }}</a></div></section>

<section class="wrap" id="walkthrough" aria-labelledby="walkthrough-title">
    <div class="section-head center reveal">
        <div class="eyebrow">{{ $siteContent['walkthrough_eyebrow'] }}</div>
        <h2 id="walkthrough-title">{{ $siteContent['walkthrough_title'] }}</h2>
        <p class="lead" style="margin-left:auto;margin-right:auto">{{ $siteContent['walkthrough_body'] }}</p>
    </div>
    @if (trim($siteContent['walkthrough_video_url']) !== '')
        <figure class="reveal" style="width:100%;max-width:100%;margin:0 auto 24px;border:1px solid var(--line);border-radius:20px;overflow:hidden;background:#092d29;box-shadow:var(--shadow)">
            <video controls playsinline preload="none" class="walkthrough-video" poster="{{ $siteContent['walkthrough_poster_url'] !== '' ? $siteContent['walkthrough_poster_url'] : $siteContent['hero_slide2_image'] }}">
                <source src="{{ $siteContent['walkthrough_video_url'] }}">
                Your browser does not support the product walkthrough video.
            </video>
            <figcaption class="walkthrough-caption">A short, on-demand product walkthrough. No video loads until you press play.</figcaption>
        </figure>
    @endif
    <div id="product-preview" style="width:100%;max-width:100%;margin:auto;border:1px solid var(--line);border-radius:20px;background:#f5f9f7;padding:clamp(14px,3vw,28px);box-shadow:var(--shadow);scroll-margin-top:100px" class="reveal" data-product-preview>
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:18px">
            <div><span class="eyebrow">Interactive product preview</span><h3 style="margin:8px 0 0" data-preview-title>Portfolio operations</h3></div>
            <span style="border-radius:99px;background:#e4f5ec;color:#08734f;padding:6px 11px;font-size:12px;font-weight:800">Fictional sample data</span>
        </div>
        <div role="tablist" aria-label="Product preview screens" style="display:flex;gap:8px;overflow:auto;margin-bottom:14px">
            <button type="button" role="tab" aria-selected="true" data-preview-tab="portfolio" class="preview-tab">Portfolio</button><button type="button" role="tab" aria-selected="false" data-preview-tab="tenancy" class="preview-tab">Tenancy</button><button type="button" role="tab" aria-selected="false" data-preview-tab="collections" class="preview-tab">Collections</button><button type="button" role="tab" aria-selected="false" data-preview-tab="maintenance" class="preview-tab">Maintenance</button>
        </div>
        <div role="tabpanel" data-preview-panel style="min-height:245px;border:1px solid var(--line);background:#fff;border-radius:14px;padding:clamp(16px,3vw,24px)"></div>
        <p style="font-size:11px;margin:12px 0 0">Illustrative interface with fictional example records; not a live customer account.</p>
    </div>
    <div class="center" style="margin-top:22px"><a class="button outline" href="{{ route('public.contact', ['intent' => 'platform_demo']) }}">Talk through your workflow</a></div>
</section>

<section class="pricing-band"><div class="wrap"><div class="section-head reveal"><div class="eyebrow">{{ $siteContent['pricing_eyebrow'] }}</div><h2>{{ $siteContent['pricing_title'] }}</h2><p>{{ $siteContent['pricing_body'] }}</p></div><div class="grid">@forelse($packages as $index => $package)<article class="card price-card reveal reveal-delay-{{ ($index % 3)+1 }}" style="position:relative;{{ $package->name === $siteContent['popular_package'] ? 'border:2px solid var(--accent-coral);box-shadow:0 18px 42px #fb718533' : '' }}">@if($package->name === $siteContent['popular_package'])<span style="position:absolute;right:14px;top:14px;border-radius:99px;background:#ffe4e8;color:#9f1239;padding:5px 9px;font-size:10px;font-weight:800">POPULAR</span>@endif<span class="capacity">{{ $package->unit_range }}</span><h3 style="margin-top:12px">{{ $package->name }}</h3><div class="price">KES {{ number_format((float)$package->monthly_price_ksh) }} <small>/ month</small></div><p>{{ $package->description }}</p><ul class="feature-list">@foreach(array_slice($package->features ?? [], 0, 5) as $feature)<li><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="m4 10 4 4 8-8"/></svg>{{ $feature }}</li>@endforeach</ul><a class="button outline" href="{{ route('platform.signup', $package) }}">Choose {{ $package->name }}</a></article>@empty<div class="card">Packages are being configured.</div>@endforelse</div><div class="center" style="margin-top:28px"><a class="button outline" href="{{ route('platform.pricing') }}">Compare all package details</a></div></div></section>

@if($testimonials->isNotEmpty())
<section class="wrap" aria-labelledby="customer-feedback-title"><div class="section-head reveal"><div class="eyebrow">CUSTOMER FEEDBACK</div><h2 id="customer-feedback-title">Property teams share their experience</h2><p>Hear how property professionals use the platform in their day-to-day work.</p></div><div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,280px),1fr));gap:18px">
    @foreach($testimonials as $testimonial)
        <article class="card reveal reveal-delay-{{ $loop->iteration }}" style="display:flex;flex-direction:column;min-height:245px">@if($testimonial->logo_path)<div style="height:72px;display:flex;align-items:center;margin-bottom:12px"><img src="{{ route('public.branding_media', ['path' => $testimonial->logo_path]) }}" alt="{{ $testimonial->company ?: $testimonial->name }} logo" loading="lazy" style="display:block;max-width:190px;max-height:64px;width:auto;height:auto;object-fit:contain"></div>@endif<span aria-hidden="true" style="font-size:32px;font-weight:900;color:var(--green)">“</span><blockquote style="margin:8px 0 24px;line-height:1.7;color:var(--ink);flex:1">{{ $testimonial->quote }}</blockquote><div style="font-weight:800">{{ $testimonial->name }}@if($testimonial->portfolio_units)<span style="color:var(--green)"> · {{ number_format($testimonial->portfolio_units) }}+ units</span>@endif</div><div style="font-size:13px;color:var(--muted)">{{ collect([$testimonial->role, $testimonial->company])->filter()->join(', ') }}</div></article>
    @endforeach
</div><div class="center" style="margin-top:24px"><a class="button outline" href="{{ route('public.feedback') }}">Read stories or share feedback</a></div></section>
@else
<section class="wrap" aria-label="Customer feedback invitation"><div class="card" style="display:flex;justify-content:space-between;align-items:center;gap:20px;flex-wrap:wrap"><div><h2 style="margin:0">Using Property ERP?</h2><p style="margin:6px 0 0">Share your experience with our team and customers.</p></div><a class="button outline" href="{{ route('public.feedback') }}">Share feedback</a></div></section>
@endif
@if(!empty($paymentPartners))
<section class="wrap payment-partners-section" aria-labelledby="payment-partners-title">
    <div class="section-head center reveal"><div class="eyebrow">PAYMENTS & BANKING</div><h2 id="payment-partners-title">Payment and banking channels</h2></div>
    <div class="partner-marquee" role="region" aria-label="Payment and banking provider logos" tabindex="0">
        <div class="partner-marquee-track">
            @foreach([false, true] as $isDuplicate)
                <div class="partner-marquee-group" @if($isDuplicate) aria-hidden="true" @endif>
                    @foreach($paymentPartners as $partner)
                        <div class="partner-logo" @if(!$isDuplicate) aria-label="{{ $partner['name'] }}" @endif>
                            @if($partner['logo'] !== '')<img src="{{ $partner['logo'] }}" alt="{{ $isDuplicate ? '' : $partner['name'] }}" loading="lazy" onerror="this.hidden=true;this.nextElementSibling.hidden=false">@endif
                            <span {{ $partner['logo'] !== '' ? 'hidden' : '' }}>{{ $partner['name'] }}</span>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</section>
@endif
<section class="wide-cta"><div class="wide-cta-inner"><div><div class="eyebrow" style="color:#b2e6d0">{{ $siteContent['cta_eyebrow'] }}</div><h2>{{ $siteContent['cta_title'] }}</h2><p>{{ $siteContent['cta_body'] }}</p></div><a class="button light" href="{{ route('platform.signup') }}">{{ $siteContent['cta_button'] }} <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg></a></div></section>
<style>
.walkthrough-video{display:block;width:100%;max-height:620px;aspect-ratio:16/9;object-fit:contain;background:#092d29}.walkthrough-caption{padding:11px 16px;color:var(--muted);background:#fff;font-size:12px}
.client-logo-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,170px),1fr));gap:18px}.client-logo-tile{display:flex;min-height:112px;align-items:center;justify-content:center;padding:20px;border:1px solid var(--line);border-radius:16px;background:#fff;transition:transform .2s ease,box-shadow .2s ease}.client-logo-tile[href]:hover{transform:translateY(-3px);box-shadow:var(--shadow)}.client-logo-tile img{display:block;max-width:100%;width:auto;height:auto;max-height:62px;object-fit:contain}
.partner-marquee{overflow:hidden;position:relative;width:100%;padding:10px 0 18px;mask-image:linear-gradient(90deg,transparent,#000 7%,#000 93%,transparent)}.partner-marquee-track{display:flex;align-items:center;width:max-content;animation:partner-scroll 34s linear infinite}.partner-marquee-group{display:flex;align-items:center;gap:36px;padding-right:36px}.partner-marquee:hover .partner-marquee-track,.partner-marquee:focus-within .partner-marquee-track{animation-play-state:paused}.partner-logo{display:flex;align-items:center;justify-content:center;flex:0 0 240px;width:240px;height:118px;padding:20px 28px;border-radius:15px;background:#f7f9f8}.partner-logo img{display:block;max-width:100%;max-height:68px;width:auto;height:auto;object-fit:contain;filter:grayscale(1);opacity:.68;transition:filter .2s ease,opacity .2s ease}.partner-logo:hover img{filter:none;opacity:1}.partner-logo span{font:800 18px Manrope,sans-serif;color:var(--ink);text-align:center}@keyframes partner-scroll{from{transform:translateX(0)}to{transform:translateX(-50%)}}@media(max-width:560px){.partner-marquee-group{gap:20px;padding-right:20px}.partner-marquee-track{animation-duration:28s}.partner-logo{flex-basis:190px;width:190px;height:100px;padding:18px}.partner-logo img{max-height:58px}}@media(prefers-reduced-motion:reduce){.partner-marquee-track{animation:none}.partner-marquee{overflow-x:auto;mask-image:none}}
.preview-tab{border:1px solid var(--line);border-radius:9px;background:#fff;padding:9px 14px;color:var(--ink);font:700 13px/1.4 "DM Sans",sans-serif;white-space:nowrap;cursor:pointer}.preview-tab[aria-selected="true"]{background:var(--green);border-color:var(--green);color:#fff}.preview-metrics{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.preview-metric{background:var(--wash);border:1px solid var(--line);padding:14px;border-radius:10px}.preview-metric small{display:block;color:var(--muted);font-size:11px}.preview-metric strong{font:800 20px Manrope,sans-serif;color:var(--ink)}.preview-table{width:100%;border-collapse:collapse;margin-top:14px;font-size:13px}.preview-table th,.preview-table td{text-align:left;padding:10px 8px;border-bottom:1px solid var(--line)}.preview-table th{color:var(--muted);font-size:11px;text-transform:uppercase;letter-spacing:.06em}.preview-status{color:#08734f;background:#e4f5ec;border-radius:99px;padding:3px 8px;font-size:11px;font-weight:700}@media(max-width:560px){.preview-metrics{grid-template-columns:1fr}.preview-table{font-size:12px}}
</style>
<script>
(() => {
 const root=document.querySelector('[data-product-preview]');if(!root)return;
 const screens={
  portfolio:{title:'Portfolio overview',metrics:[['Properties','12'],['Managed units','148'],['Occupancy','92%']],rows:[['Kilimani Heights','Nairobi · 48 units','36 occupied'],['Lakeview Court','Nakuru · 32 units','29 occupied'],['Coastline Apartments','Mombasa · 24 units','22 occupied']]},
  tenancy:{title:'Tenancy records',metrics:[['Active tenants','136'],['Leases ending soon','8'],['Pending applications','5']],rows:[['Amina Wanjiku','Kilimani Heights · A-204','Active lease'],['Brian Otieno','Lakeview Court · B-12','Renewal due'],['Faith Njeri','Coastline Apartments · C-07','Application']]},
  collections:{title:'Rent collections',metrics:[['Invoiced this month','KES 2.84m'],['Recorded payments','KES 2.31m'],['Open balance','KES 530k']],rows:[['Kilimani Heights · A-204','Rent · KES 45,000','M-Pesa · recorded'],['Lakeview Court · B-12','Rent · KES 28,000','Bank · recorded'],['Coastline Apartments · C-07','Rent · KES 32,000','Awaiting payment']]},
  maintenance:{title:'Maintenance requests',metrics:[['Open requests','14'],['In progress','6'],['Completed this month','31']],rows:[['Water leak inspection','Kilimani Heights · A-204','In progress'],['Gate motor service','Lakeview Court · Main gate','Scheduled'],['Lighting repair','Coastline Apartments · C-07','Open']]}
 };
 const panel=root.querySelector('[data-preview-panel]'),title=root.querySelector('[data-preview-title]');
 const render=(key)=>{const s=screens[key];title.textContent=s.title;panel.innerHTML=`<div class="preview-metrics">${s.metrics.map(([label,value])=>`<div class="preview-metric"><small>${label}</small><strong>${value}</strong></div>`).join('')}</div><table class="preview-table"><thead><tr><th>${key==='portfolio'?'Property':key==='tenancy'?'Tenant':key==='collections'?'Account':'Request'}</th><th>Details</th><th>Status</th></tr></thead><tbody>${s.rows.map(row=>`<tr>${row.map((cell,i)=>`<td>${i===2?`<span class="preview-status">${cell}</span>`:cell}</td>`).join('')}</tr>`).join('')}</tbody></table>`};
 root.querySelectorAll('[data-preview-tab]').forEach(tab=>tab.addEventListener('click',()=>{root.querySelectorAll('[data-preview-tab]').forEach(item=>item.setAttribute('aria-selected',String(item===tab)));render(tab.dataset.previewTab)}));render('portfolio');
 document.querySelectorAll('[data-preview-jump]').forEach(link=>link.addEventListener('click',event=>{const tab=root.querySelector(`[data-preview-tab="${link.dataset.previewJump}"]`);if(!tab)return;event.preventDefault();tab.click();root.scrollIntoView({behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'start'});tab.focus({preventScroll:true});}));
 const hero=document.querySelector('.hero');
 if(hero){
  const stop=()=>{if(window.__platformHeroInterval){window.clearInterval(window.__platformHeroInterval);window.__platformHeroInterval=null}};
  const start=()=>{if(!window.matchMedia('(prefers-reduced-motion: reduce)').matches&&!document.hidden&&!window.__platformHeroInterval){window.__platformHeroInterval=window.setInterval(()=>document.querySelector('[data-slide-next]')?.click(),6500)}};
  hero.addEventListener('mouseenter',stop);hero.addEventListener('mouseleave',start);hero.addEventListener('focusin',stop);hero.addEventListener('focusout',event=>{if(!hero.contains(event.relatedTarget))start()});
  document.addEventListener('visibilitychange',()=>document.hidden?stop():start());
 }
})();
</script>
@endsection
