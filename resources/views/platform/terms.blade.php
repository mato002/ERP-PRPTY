@extends('platform.layout')

@section('title', 'Terms of Service | '.$siteContent['site_name'])

@section('content')
    @php
        $legalSections = [
            'accounts' => ['terms_account_title', 'terms_account_body'],
            'subscription' => ['terms_subscription_title', 'terms_subscription_body'],
            'records' => ['terms_records_title', 'terms_records_body'],
            'personal-data' => ['terms_personal_data_title', 'terms_personal_data_body'],
            'acceptable-use' => ['terms_acceptable_use_title', 'terms_acceptable_use_body'],
            'integrations' => ['terms_integrations_title', 'terms_integrations_body'],
            'availability' => ['terms_service_title', 'terms_service_body'],
            'ownership' => ['terms_ownership_title', 'terms_ownership_body'],
            'cancellation' => ['terms_suspension_title', 'terms_suspension_body'],
            'responsibility' => ['terms_liability_title', 'terms_liability_body'],
            'law-contact' => ['terms_law_title', 'terms_law_body'],
        ];
    @endphp
    <style>
        body:has(.legal-wrap){background:#f4f7f6}
        .legal-wrap{padding-top:64px;padding-bottom:88px}
        .legal-heading{max-width:850px;margin-bottom:34px}
        .legal-heading h1{margin:16px 0 18px}
        .legal-lead{font-size:18px;line-height:1.8;max-width:790px;color:#334155}
        .legal-layout{display:grid;grid-template-columns:minmax(210px,270px) minmax(0,820px);gap:44px;align-items:start}
        .legal-nav{position:sticky;top:104px;padding:20px;border:1px solid #e2e8f0;border-radius:14px;background:#fff;box-shadow:0 8px 24px #102e2a0a;isolation:isolate}
        .legal-nav:before{content:"";position:absolute;z-index:-1;left:20px;top:var(--legal-marker-top,52px);width:3px;height:var(--legal-marker-height,34px);border-radius:99px;background:#0d7a5f;transition:top .22s ease,height .22s ease}
        .legal-nav strong{display:block;margin-bottom:10px;font:800 13px Manrope,sans-serif;color:var(--ink)}
        .legal-nav a{display:block;padding:8px 10px 8px 13px;border-left:3px solid transparent;border-radius:0 7px 7px 0;color:#475569;font-size:14px;text-decoration:none;line-height:1.5;transition:color .15s,background .15s,border-color .15s}
        .legal-nav a:hover{color:var(--green);text-decoration:underline;text-underline-offset:3px}
        .legal-nav a[aria-current="location"]{background:#ecfdf5;color:#07664e;font-weight:800;text-decoration:none}
        .legal-content{min-width:0;padding:26px 30px;border:1px solid #e2e8f0;border-radius:14px;background:#fff;box-shadow:0 8px 24px #102e2a0a}
        .legal-note{margin:0 0 26px;padding:18px 20px;border:1px solid #e2e8f0;border-left:5px solid #0d7a5f;border-radius:10px;background:#fff;color:#1e293b;font-size:15px;line-height:1.75}
        .legal-section{padding:24px 0 20px;border-top:1px solid #e2e8f0;scroll-margin-top:106px}
        .legal-section h2{font-size:23px;margin:0 0 12px;letter-spacing:-.035em}
        .legal-section p{font-size:16px;line-height:1.85;color:#334155;margin:0}
        .legal-contact{margin-top:26px;padding:22px;border:1px solid #bae6fd;border-left:5px solid #0ea5e9;border-radius:14px;background:linear-gradient(110deg,#eaf8ff,#f0fbf5 70%,#fff8e5);color:#173b35}
        .legal-contact h2{font-size:23px;color:#173b35;margin:0 0 8px}
        .legal-contact p{color:#405650;margin-bottom:14px}
        .legal-contact a{color:#075985;text-underline-offset:3px}
        @media(max-width:760px){.legal-wrap{padding:44px 22px 64px}.legal-heading{margin-bottom:24px}.legal-layout{grid-template-columns:1fr;gap:18px}.legal-nav{position:static}.legal-nav:before{display:none}.legal-nav a[aria-current="location"]{box-shadow:inset 3px 0 #0d7a5f}.legal-content{padding:20px 18px}.legal-nav-links{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));column-gap:8px}.legal-section{padding:20px 0 16px}.legal-section h2{font-size:20px}}
        @media(max-width:420px){.legal-nav-links{grid-template-columns:1fr}}
    </style>
    <main class="wrap legal-wrap">
        <header class="legal-heading">
            <div class="eyebrow">{{ $siteContent['site_name'] }} · Service terms</div>
            <h1>Terms of Service</h1>
            <p class="legal-lead">{{ $siteContent['terms_intro'] }}</p>
        </header>

        <div class="legal-layout">
            <nav class="legal-nav reveal" aria-label="Terms contents">
                <strong>On this page</strong>
                <div class="legal-nav-links">
                    @foreach($legalSections as $id => [$headingKey, $bodyKey])
                        <a href="#{{ $id }}">{{ $siteContent[$headingKey] }}</a>
                    @endforeach
                </div>
            </nav>

            <div class="legal-content">
                <p class="legal-note reveal">These platform terms describe use of the service. They do not replace a signed tenancy agreement, a payment provider’s terms, or advice from a qualified professional. Please also read the <a href="{{ route('public.privacy') }}">Privacy Policy</a>.</p>
                @foreach($legalSections as $id => [$headingKey, $bodyKey])
                    <section class="legal-section" id="{{ $id }}" aria-labelledby="{{ $id }}-heading">
                        <h2 id="{{ $id }}-heading">{{ $siteContent[$headingKey] }}</h2>
                        <p>{{ $siteContent[$bodyKey] }}</p>
                    </section>
                @endforeach

                <section class="legal-contact" aria-labelledby="terms-contact-heading">
                    <h2 id="terms-contact-heading">Contact {{ $siteContent['site_name'] }}</h2>
                    <p><strong>Service operator:</strong> {{ $publicBrand['company_name'] }}</p>
                    @if(filled($publicBrand['contact_reg_no'] ?? ''))<p><strong>Registration:</strong> {{ $publicBrand['contact_reg_no'] }}</p>@endif
                    @if(filled($publicBrand['contact_address'] ?? ''))<p><strong>Address:</strong> {{ $publicBrand['contact_address'] }}</p>@endif
                    <p>For account, subscription or service questions, contact us using the details configured for this website.</p>
                    @if(filled($publicBrand['contact_email_primary'] ?? ''))
                        <p><a href="mailto:{{ $publicBrand['contact_email_primary'] }}">{{ $publicBrand['contact_email_primary'] }}</a></p>
                    @endif
                    @if(filled($publicBrand['contact_phone'] ?? ''))
                        <p><a href="tel:{{ preg_replace('/[^+0-9]/', '', $publicBrand['contact_phone']) }}">{{ $publicBrand['contact_phone'] }}</a></p>
                    @endif
                    <a href="{{ route('public.contact') }}">Open contact page →</a>
                </section>
            </div>
        </div>
    </main>
    <script>
        (() => {
            const links = [...document.querySelectorAll('.legal-nav a[href^="#"]')];
            const sections = links.map(link => document.getElementById(decodeURIComponent(link.hash.slice(1)))).filter(Boolean);
            if (!links.length || !sections.length) return;
            const nav = document.querySelector('.legal-nav');
            const activate = id => {
                const active = links.find(link => decodeURIComponent(link.hash.slice(1)) === id);
                links.forEach(link => {
                    if (link === active) link.setAttribute('aria-current', 'location');
                    else link.removeAttribute('aria-current');
                });
                if (nav && active && window.innerWidth > 760) {
                    nav.style.setProperty('--legal-marker-top', `${active.offsetTop}px`);
                    nav.style.setProperty('--legal-marker-height', `${active.offsetHeight}px`);
                }
            };
            links.forEach(link => link.addEventListener('click', () => activate(decodeURIComponent(link.hash.slice(1)))));
            if ('IntersectionObserver' in window) {
                const observer = new IntersectionObserver(entries => {
                    const visible = entries.filter(entry => entry.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
                    if (visible[0]) activate(visible[0].target.id);
                }, { rootMargin: '-16% 0px -72% 0px', threshold: 0 });
                sections.forEach(section => observer.observe(section));
            }
            activate(sections[0].id);
            window.addEventListener('resize', () => {
                const active = links.find(link => link.getAttribute('aria-current') === 'location');
                if (active) activate(decodeURIComponent(active.hash.slice(1)));
            }, { passive: true });
        })();
    </script>
@endsection
