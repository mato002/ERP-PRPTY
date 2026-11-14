@extends('platform.layout')
@section('title', 'Property ERP | Property operations, all in one place')
@section('content')
@php
    $websiteQrUrl = route('public.home');
    $websiteQrCode = (new \chillerlan\QRCode\QRCode())->render($websiteQrUrl);
@endphp
<style>
.hero{height:min(680px,calc(100vh - 82px));min-height:570px}.wrap{padding-top:56px;padding-bottom:56px}.section-head{margin-bottom:28px}.card{padding:21px}.card .icon-box{margin-bottom:16px}.logo-strip-inner{padding-top:20px;padding-bottom:20px}.wide-cta-inner{padding-top:60px;padding-bottom:60px}
@media(max-width:760px){.hero{height:650px;min-height:560px}.wrap{padding-top:42px;padding-bottom:42px}.card{padding:18px}.wide-cta-inner{padding-top:44px;padding-bottom:44px}}
.website-qr-section{padding:24px 34px 42px;background:#f5f8f6}.website-qr-card{max-width:920px;margin:auto;display:flex;align-items:center;gap:24px;padding:20px 24px;border:1px solid var(--line);border-radius:16px;background:#fff;box-shadow:0 8px 30px #092d2908}.website-qr-card img{width:128px;height:128px;flex:0 0 128px;padding:6px;border:1px solid var(--line);border-radius:12px;background:#fff}.website-qr-card h2{font-size:22px;margin:0 0 6px}.website-qr-actions{display:flex;flex-wrap:wrap;gap:9px}.website-qr-actions .button{padding:9px 13px;font-size:13px}.website-qr-url{font-size:12px;color:var(--muted);overflow-wrap:anywhere;margin:0 0 12px}@media(max-width:560px){.website-qr-section{padding:18px 18px 30px}.website-qr-card{align-items:flex-start;gap:14px;padding:16px}.website-qr-card img{width:96px;height:96px;flex-basis:96px}.website-qr-card h2{font-size:18px}}
</style>
<section class="hero" aria-label="Property ERP overview">
    <div class="hero-slides" aria-hidden="true">
        <div class="hero-slide is-active" data-title="Know what’s paid. Know what needs attention." data-caption="Keep property records, leases, rent invoices, payment records and service requests together—so your team can spend less time chasing updates." style="background-image:url('https://images.unsplash.com/photo-1600585154340-be6161a56a0c?auto=format&fit=crop&w=2200&q=88')"></div>
        <div class="hero-slide" data-title="A clearer view of your portfolio." data-caption="Keep property and unit status, tenant records and rent activity organized in one workspace." style="background-image:url('https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?auto=format&fit=crop&w=2200&q=88')"></div>
        <div class="hero-slide" data-title="Built for the way property teams work." data-caption="Record rent payments, follow arrears and coordinate maintenance across your portfolio." style="background-image:url('https://images.unsplash.com/photo-1600607687920-4e2a09cf159d?auto=format&fit=crop&w=2200&q=88')"></div>
    </div>
    <div class="hero-content"><div class="eyebrow">Property management, built for Kenya</div><h1 data-hero-title>Know what’s paid. Know what needs attention.</h1><p data-hero-caption>Keep property records, leases, rent invoices, payment records and service requests together—so your team can spend less time chasing updates.</p><div class="hero-actions"><a class="button" href="{{ route('platform.pricing') }}">Explore packages <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg></a><a class="button secondary" href="{{ route('public.contact', ['intent' => 'platform_demo']) }}">Book a product demo</a></div><div class="hero-note"><strong>M-Pesa and card checkout</strong> for your subscription. Rent payment recording and tracking inside the workspace.</div></div>
    <div class="hero-index" data-hero-count>01 / 03</div><div class="hero-controls"><button class="hero-arrow" data-slide-prev aria-label="Previous slide"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>@foreach([0,1,2] as $i)<button class="slide-dot {{ $i === 0 ? 'is-active' : '' }}" aria-label="Show slide {{ $i+1 }}" aria-current="{{ $i === 0 ? 'true' : 'false' }}"></button>@endforeach<button class="hero-arrow" data-slide-next aria-label="Next slide"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 18 6-6-6-6" stroke-linecap="round" stroke-linejoin="round"/></svg></button></div>
</section>

<div class="logo-strip"><div class="logo-strip-inner"><span class="logo-strip-label">One workspace across</span><div class="module-pills"><span class="module-pill">Portfolio</span><span class="module-pill">Tenants & leasing</span><span class="module-pill">Collections</span><span class="module-pill">Maintenance</span><span class="module-pill">Accounting</span><span class="module-pill">Analytics</span></div></div></div>

<section class="wrap" id="platform"><div class="split"><div class="photo-frame reveal"><img src="https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?auto=format&fit=crop&w=1200&q=85" alt="Contemporary apartment interior in a sample property portfolio"><div class="photo-tag">A clearer rent workflow<small>Invoices · payment records · arrears</small></div></div><div class="reveal reveal-delay-1"><div class="eyebrow">Designed for real operations</div><h2>Stop matching rent records by hand.</h2><p class="lead">Bring property records, tenant activity, rent invoices, recorded payments and maintenance into one workspace that stays organized as your portfolio grows.</p><div class="checks"><div class="check-row"><span class="icon-box"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 20V6l8-3 8 3v14M8 20v-5h8v5M8 9h.01M12 9h.01M16 9h.01" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>See property and unit status in one portfolio</span></div><div class="check-row"><span class="icon-box"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 5h16v14H4zM8 9h8m-8 4h5m-9-8 4 4" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>Keep leases and tenant records together</span></div><div class="check-row"><span class="icon-box"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19V5m0 14h16M8 15l3-4 3 2 5-7" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>Record M-Pesa, bank, cash and other rent payments against tenant accounts</span></div></div><a class="button outline" href="{{ route('public.about') }}">How the platform works</a></div></div></section>

<section class="capabilities"><div class="wrap"><div class="section-head center reveal"><div class="eyebrow">Property operations</div><h2>One workspace, with features that scale by plan.</h2><p class="lead" style="margin-left:auto;margin-right:auto">Every package includes property and tenant records, rent invoicing, payment recording and core reports. Higher packages unlock additional tools. Compare the included features below; SMS and bulk email usage are charged separately.</p></div><div class="grid">
@php($capabilities = [
    ['Portfolio management','Organize properties, units, landlords and occupancy.','M4 20V6l8-3 8 3v14M8 20v-5h8v5'],
    ['Leasing & tenants','Manage tenant records, applications, leases and notices.','M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m8-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8'],
    ['Collections','Track rent, invoices, payments, arrears and reminders.','M12 2v20m5-16H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6'],
    ['Maintenance','Coordinate requests, jobs, vendors and work progress.','M14.7 6.3a5 5 0 0 0-6.4 6.4L3 18l3 3 5.3-5.3a5 5 0 0 0 6.4-6.4L14 12l-2-2z'],
    ['Accounting','Connect property income, bills, expenses and reconciliation.','M4 4h16v16H4zM8 8h8m-8 4h8m-8 4h4'],
    ['Team & HR','Coordinate staff, roles, attendance and leave workflows.','M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m8-10a4 4 0 1 0 0-8'],
    ['Listings & websites','Publish available units on your branded agent website.','M3 5h18v14H3zM3 10h18m-12 9 3-5 3 3 2-2 4 4'],
    ['Reports & analytics','Turn daily activity into useful portfolio insight.','M4 19V5m0 14h16M8 15l3-4 3 2 5-7'],
])
@foreach($capabilities as $index => [$name,$description,$path])<article class="card reveal reveal-delay-{{ ($index % 3)+1 }}"><span class="icon-box"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $path }}"/></svg></span><h3>{{ $name }}</h3><p>{{ $description }}</p></article>@endforeach
</div></div></section>

<section class="wrap" id="walkthrough" aria-labelledby="walkthrough-title">
    <div class="section-head center reveal">
        <div class="eyebrow">A look inside</div>
        <h2 id="walkthrough-title">See how a normal workday connects.</h2>
        <p class="lead" style="margin-left:auto;margin-right:auto">Explore a sample portfolio, tenancy, collections or maintenance screen. The records shown are fictional examples of the product workflow.</p>
    </div>
    <div style="max-width:1000px;margin:auto;border:1px solid var(--line);border-radius:20px;background:#f5f9f7;padding:clamp(14px,3vw,28px);box-shadow:var(--shadow)" class="reveal" data-product-preview>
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

<section class="pricing-band"><div class="wrap"><div class="section-head reveal"><div class="eyebrow">Straightforward packages</div><h2>Choose your portfolio size.</h2><p>Every tier has a clear unit allowance and feature list. Business is a popular fit for growing teams that need staff access and reconciliation.</p></div><div class="grid">@forelse($packages as $index => $package)<article class="card price-card reveal reveal-delay-{{ ($index % 3)+1 }}" style="position:relative;{{ $package->name === 'Business' ? 'border:2px solid var(--green);box-shadow:0 18px 42px #0a8b6820' : '' }}">@if($package->name === 'Business')<span style="position:absolute;right:14px;top:14px;border-radius:99px;background:#e4f5ec;color:#08734f;padding:5px 9px;font-size:10px;font-weight:800">POPULAR</span>@endif<span class="capacity">{{ $package->unit_range }}</span><h3 style="margin-top:12px">{{ $package->name }}</h3><div class="price">KES {{ number_format((float)$package->monthly_price_ksh) }} <small>/ month</small></div><p>{{ $package->description }}</p><ul class="feature-list">@foreach(array_slice($package->features ?? [], 0, 5) as $feature)<li><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="m4 10 4 4 8-8"/></svg>{{ $feature }}</li>@endforeach</ul><a class="button outline" href="{{ route('platform.signup', $package) }}">Choose {{ $package->name }}</a></article>@empty<div class="card">Packages are being configured.</div>@endforelse</div><div class="center" style="margin-top:28px"><a class="button light" style="color:var(--green)!important;border:1px solid var(--line)" href="{{ route('platform.pricing') }}">Compare all package details</a></div></div></section>

<section class="wide-cta"><div class="wide-cta-inner"><div><div class="eyebrow" style="color:#b2e6d0">Get started</div><h2>Give your property team one clear place to work.</h2><p>Choose a package, create your workspace and complete checkout online.</p></div><a class="button light" href="{{ route('platform.signup') }}">Start your subscription <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg></a></div></section>
<section class="website-qr-section" aria-labelledby="website-qr-title">
    <div class="website-qr-card">
        <img src="{{ $websiteQrCode }}" alt="QR code linking to the Property ERP website">
        <div>
            <div class="eyebrow">Share Property ERP</div>
            <h2 id="website-qr-title">Take our website to your next poster.</h2>
            <p class="website-qr-url">{{ $websiteQrUrl }}</p>
            <div class="website-qr-actions">
                <button type="button" class="button" data-website-qr-print data-qr-image="{{ $websiteQrCode }}" data-qr-url="{{ $websiteQrUrl }}">Print website QR</button>
                <a class="button outline" href="{{ $websiteQrCode }}" download="property-erp-website-qr.svg">Download QR code</a>
            </div>
        </div>
    </div>
</section>
<style>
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
})();
</script>
<script>
document.querySelectorAll('[data-website-qr-print]').forEach(button => button.addEventListener('click', () => {
    const popup = window.open('', '_blank', 'width=520,height=640');
    if (!popup) return;
    const url = button.dataset.qrUrl;
    popup.document.write(`<!doctype html><html><head><title>Property ERP website QR</title><style>body{font:16px Arial,sans-serif;text-align:center;padding:36px;color:#102e2a}img{width:300px;height:300px}h1{font-size:24px}p{font-size:14px;overflow-wrap:anywhere}</style></head><body><h1>Visit Property ERP</h1><img src="${button.dataset.qrImage}" alt="QR code linking to the website"><p>Scan to visit our website</p><p>${url}</p></body></html>`);
    popup.document.close();
    popup.onload = () => { popup.focus(); popup.print(); };
}));
</script>
@endsection
