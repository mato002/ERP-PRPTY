<!doctype html>
<html lang="en" data-public-font-size="{{ \App\Support\Property\PlatformWebsiteContent::get('public_font_size') ?: 'large' }}">
<head>
    @php
        $platformSite = \App\Support\Property\PlatformWebsiteContent::all();
        $platformFavicon = trim((string) $platformSite['favicon_url']) !== ''
            ? $platformSite['favicon_url']
            : route('platform.favicon', ['brand' => $platformSite['site_name']]);
        $platformFavicon .= (str_contains($platformFavicon, '?') ? '&' : '?')
            .'v='.rawurlencode(substr(md5($platformSite['site_name'].'|'.$platformSite['favicon_url']), 0, 12));
        $platformFontFamily = \App\Support\Property\PlatformWebsiteContent::publicFontFamily($platformSite['public_font_family'] ?? null);
        $platformCanonicalUrl = url()->current();
        $platformPageTitle = trim((string) $__env->yieldContent('title', $platformSite['site_name']));
        $platformRouteName = request()->route()?->getName();
        $platformIndexableRoutes = ['public.home', 'platform.pricing', 'public.properties', 'public.property_details', 'public.about', 'public.contact', 'public.privacy', 'public.terms'];
        $platformRobots = in_array($platformRouteName, $platformIndexableRoutes, true) && ! request()->boolean('embed') ? 'index,follow' : 'noindex,nofollow';
        $platformDescription = $platformRouteName === 'platform.pricing'
            ? trim((string) ($platformSite['pricing_page_body'] ?? $platformSite['meta_description']))
            : trim((string) $platformSite['meta_description']);
        $platformDescription = $platformDescription !== '' ? $platformDescription : $platformSite['site_name'].' property management software for Kenya.';
        $configuredLogo = trim((string) ($platformSite['logo_url'] ?? ''));
        $platformLogoUrl = $configuredLogo === ''
            ? $platformFavicon
            : (\Illuminate\Support\Str::startsWith($configuredLogo, ['http://', 'https://']) ? $configuredLogo : url('/'.ltrim($configuredLogo, '/')));
        $platformShareImage = $configuredLogo !== '' ? $platformLogoUrl : (string) ($platformSite['hero_image'] ?? $platformFavicon);
        $platformSocialLinks = array_values(array_filter([
            $platformSite['footer_facebook_url'] ?? '',
            $platformSite['footer_instagram_url'] ?? '',
            $platformSite['footer_linkedin_url'] ?? '',
            $platformSite['footer_tiktok_url'] ?? '',
        ], fn ($url) => trim((string) $url) !== ''));
        $platformSchema = [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => 'https://matechgrid.co.ke/#organization',
                    'name' => 'MatechGrid Software',
                    'url' => 'https://matechgrid.co.ke/',
                ],
                [
                    '@type' => 'Organization',
                    '@id' => url('/').'#brand',
                    'name' => $platformSite['site_name'],
                    'url' => url('/'),
                    'parentOrganization' => ['@id' => 'https://matechgrid.co.ke/#organization'],
                    'sameAs' => $platformSocialLinks,
                    'logo' => $platformLogoUrl,
                    'telephone' => trim((string) ($platformSite['footer_phone'] ?? '')) ?: null,
                    'email' => trim((string) ($platformSite['footer_email'] ?? '')) ?: null,
                ],
                [
                    '@type' => 'WebApplication',
                    '@id' => url('/').'#application',
                    'name' => $platformSite['site_name'],
                    'url' => url('/'),
                    'applicationCategory' => 'BusinessApplication',
                    'operatingSystem' => 'Web',
                    'description' => $platformSite['meta_description'],
                    'provider' => ['@id' => 'https://matechgrid.co.ke/#organization'],
                ],
                [
                    '@type' => 'WebSite',
                    '@id' => url('/').'#website',
                    'name' => $platformSite['site_name'],
                    'url' => url('/'),
                    'publisher' => ['@id' => url('/').'#brand'],
                ],
            ],
        ];
    @endphp
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#092d29"><meta name="description" content="{{ $platformDescription }}">
    <meta name="robots" content="{{ $platformRobots }}">
    <link rel="canonical" href="{{ $platformCanonicalUrl }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $platformSite['site_name'] }}">
    <meta property="og:title" content="{{ $platformPageTitle }}">
    <meta property="og:description" content="{{ $platformDescription }}">
    <meta property="og:url" content="{{ $platformCanonicalUrl }}">
    <meta property="og:image" content="{{ $platformShareImage }}">
    <meta property="og:locale" content="en_KE">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $platformPageTitle }}">
    <meta name="twitter:description" content="{{ $platformDescription }}">
    <meta name="twitter:image" content="{{ $platformShareImage }}">
    <style>
        html[data-public-font-size="standard"]{font-size:100%}
        html[data-public-font-size="large"]{font-size:110%}
        html[data-public-font-size="extra_large"]{font-size:120%}
    </style>
    @if(request()->boolean('embed'))
        <style>
            body.subscription-embed { background:#f8fafc !important; }
            body.subscription-embed .site-header, body.subscription-embed .site-footer { display:none !important; }
            body.subscription-embed #public-main { display:block; }
        </style>
    @endif
    <link rel="icon" href="{{ $platformFavicon }}"><link rel="shortcut icon" href="{{ $platformFavicon }}">
    <title>@yield('title', $platformSite['site_name'])</title>
    @if($platformRobots === 'index,follow')<script type="application/ld+json">{!! json_encode($platformSchema, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) !!}</script>@endif
    <link rel="stylesheet" data-fontawesome-free href="{{ asset('vendor/fontawesome/css/all.min.css') }}?v=20261202">
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome/css/app-icons.css') }}?v=20261202">
    <link rel="preconnect" href="https://images.unsplash.com"><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    @if(\App\Support\Property\PlatformWebsiteContent::publicFontStylesheet($platformSite['public_font_family'] ?? null))<link href="{{ \App\Support\Property\PlatformWebsiteContent::publicFontStylesheet($platformSite['public_font_family'] ?? null) }}" rel="stylesheet">@endif
    @vite(['resources/js/public-site.js'])
    <style>
        :root{--green:#0a8b68;--green-dark:#07664e;--ink:#102e2a;--muted:#667a75;--line:#dce8e3;--wash:#f3f8f5;--cream:#fafbf8;--gold:#d7b67a;--shadow:0 24px 70px #092d2914}*{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;font:16px/1.6 "DM Sans",ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:var(--ink);background:#fff}a{color:inherit}img{max-width:100%}.site-header{height:82px;position:sticky;top:0;z-index:30;background:#ffffffed;backdrop-filter:blur(16px);border-bottom:1px solid #e8efeb}.header-inner{height:100%;max-width:1280px;margin:auto;padding:0 34px;display:flex;align-items:center;justify-content:space-between}.brand{display:inline-flex;gap:12px;align-items:center;text-decoration:none;color:var(--ink);font:800 20px/1 Manrope,sans-serif;letter-spacing:-.04em}.brand-mark{width:42px;height:42px;border-radius:14px;background:var(--green);color:white;display:grid;place-items:center;box-shadow:0 8px 18px #0a8b6838}.brand-mark svg{width:22px;height:22px}.brand span{color:var(--green)}.main-nav{display:flex;align-items:center;gap:32px}.main-nav a{text-decoration:none;color:#405650;font-size:14px;font-weight:700;transition:color .2s}.main-nav a:hover{color:var(--green)}.button{display:inline-flex;align-items:center;justify-content:center;gap:10px;border:1px solid transparent;border-radius:9px;padding:13px 19px;background:var(--green);color:#fff!important;text-decoration:none;font-weight:700;letter-spacing:-.01em;cursor:pointer;box-shadow:0 8px 20px #0a8b6825;transition:transform .2s,background .2s,box-shadow .2s}.button:hover{background:var(--green-dark);transform:translateY(-2px);box-shadow:0 12px 24px #0a8b6830}.button.secondary{background:#ffffff1a;color:#fff!important;border-color:#ffffff75;box-shadow:none}.button.light{background:#fff;color:var(--ink)!important;border-color:#fff;box-shadow:none}.button.outline{background:transparent;color:var(--green)!important;border-color:#b8d4ca;box-shadow:none}.button svg{width:17px;height:17px}.menu-toggle{display:none;border:1px solid var(--line);background:#fff;border-radius:9px;width:44px;height:44px;color:var(--ink)}.wrap{max-width:1280px;margin:auto;padding:76px 34px}.eyebrow{color:var(--green);font:800 12px/1.4 Manrope,sans-serif;letter-spacing:.15em;text-transform:uppercase;display:inline-flex;align-items:center;gap:10px}.eyebrow:before{content:"";height:2px;width:22px;background:var(--gold)}h1,h2,h3{font-family:Manrope,"DM Sans",sans-serif;letter-spacing:-.045em;color:var(--ink)}h1{font-size:clamp(42px,6.3vw,76px);line-height:1.02;font-weight:800;margin:20px 0}h2{font-size:clamp(30px,4vw,48px);line-height:1.12;font-weight:800;margin:12px 0 18px}h3{font-size:21px;line-height:1.25;margin:0 0 10px}p{color:var(--muted);margin:0 0 18px}.lead{font-size:19px;line-height:1.7;max-width:650px}.section-head{max-width:720px;margin-bottom:38px}.section-head.center{text-align:center;margin-left:auto;margin-right:auto}.section-head.center .eyebrow{justify-content:center}.center{text-align:center}.hero{min-height:690px;height:min(780px,calc(100vh - 82px));position:relative;overflow:hidden;background:#092d29;color:white}.hero-slides,.hero-slide{position:absolute;inset:0}.hero-slide{opacity:0;background-size:cover;background-position:center 52%;transform:scale(1.035);transition:opacity 1.15s ease,transform 7s ease;pointer-events:none}.hero-slide.is-active{opacity:1;transform:scale(1);pointer-events:auto}.hero-slide:after{content:"";position:absolute;inset:0;background:linear-gradient(90deg,#061a1beb 0%,#09221bcc 45%,#09221b42 100%),linear-gradient(0deg,#071e19aa 0%,transparent 48%)}.hero-content{position:relative;z-index:2;height:100%;max-width:1280px;margin:auto;padding:80px 34px 100px;display:flex;flex-direction:column;justify-content:center;align-items:flex-start}.hero .eyebrow{color:#a9e4cb}.hero h1{color:#fff;max-width:820px;text-shadow:0 4px 30px #0004;animation:copyIn .7s both}.hero p{color:#e0e9e6;max-width:690px;font-size:19px;line-height:1.7}.hero-actions{display:flex;gap:12px;flex-wrap:wrap;margin-top:16px}.hero-note{margin-top:42px;color:#e0e9e6;font-size:13px;display:flex;gap:12px;align-items:center}.hero-note strong{color:#fff}.hero-controls{position:absolute;z-index:4;right:max(34px,calc((100vw - 1212px)/2));bottom:44px;display:flex;gap:9px;align-items:center}.slide-dot{width:9px;height:9px;border:0;border-radius:20px;background:#ffffff80;padding:0;cursor:pointer;transition:width .25s,background .25s}.slide-dot.is-active{width:32px;background:#fff}.hero-arrow{width:42px;height:42px;border-radius:50%;border:1px solid #ffffff80;color:white;background:#ffffff17;display:grid;place-items:center;cursor:pointer;margin-left:9px}.hero-arrow svg{width:17px;height:17px}.hero-index{position:absolute;z-index:3;right:max(34px,calc((100vw - 1212px)/2));bottom:96px;font:700 13px Manrope,sans-serif;letter-spacing:.08em;color:#ffffffc9}.logo-strip{border-bottom:1px solid var(--line);background:#fff}.logo-strip-inner{max-width:1280px;padding:26px 34px;margin:auto;display:flex;align-items:center;justify-content:space-between;gap:20px}.logo-strip-label{font-size:12px;text-transform:uppercase;letter-spacing:.11em;font-weight:800;color:#899893}.module-pills{display:flex;flex-wrap:wrap;gap:10px}.module-pill{font-size:13px;font-weight:700;padding:9px 13px;border:1px solid var(--line);border-radius:7px;color:#536962;background:#fff}.split{display:grid;grid-template-columns:1fr 1fr;gap:76px;align-items:center}.photo-frame{min-height:500px;border-radius:16px;position:relative;overflow:hidden;box-shadow:var(--shadow);background:#dce8e3}.photo-frame img{position:absolute;width:100%;height:100%;object-fit:cover;inset:0}.photo-tag{position:absolute;left:22px;bottom:22px;padding:16px 19px;background:#fff;border-radius:9px;box-shadow:var(--shadow);font-weight:800}.photo-tag small{display:block;font-weight:600;color:var(--muted);font-size:12px}.checks{display:grid;gap:15px;margin:26px 0}.check-row{display:flex;gap:12px;align-items:flex-start;font-weight:700;color:#405650}.icon-box{width:42px;height:42px;flex:0 0 42px;border-radius:12px;background:#e8f5ef;color:var(--green);display:grid;place-items:center}.icon-box svg{width:21px;height:21px}.capabilities{background:var(--cream)}.grid{display:grid;grid-template-columns:repeat(4,1fr);gap:18px}.card{border:1px solid var(--line);border-radius:13px;padding:25px;background:#fff;box-shadow:0 8px 30px #092d2908;transition:transform .25s,box-shadow .25s,border-color .25s}.card:hover{transform:translateY(-5px);box-shadow:var(--shadow);border-color:#c3d9d0}.card p{font-size:14px;line-height:1.65;margin-bottom:0}.card .icon-box{margin-bottom:22px}.pricing-band{background:#f5f8f6}.price-card{display:flex;flex-direction:column;min-height:330px}.price-card .price{font:800 30px Manrope,sans-serif;letter-spacing:-.05em;margin:12px 0;color:var(--ink)}.price-card .price small{font:600 13px "DM Sans",sans-serif;letter-spacing:0;color:var(--muted)}.price-card .button{margin-top:auto;align-self:flex-start}.capacity{font-size:12px;font-weight:800;letter-spacing:.04em;color:var(--green);text-transform:uppercase}.feature-list{list-style:none;padding:0;margin:17px 0 24px;color:#5c716a;font-size:14px;display:grid;gap:10px}.feature-list li{display:flex;gap:9px;align-items:center}.feature-list svg{width:16px;height:16px;color:var(--green)}.wide-cta{position:relative;background:#092d29;color:#fff;overflow:hidden}.wide-cta:before{content:"";position:absolute;inset:0;background:linear-gradient(90deg,#092d29f2,#092d29c4 60%,#092d2966),url('https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?auto=format&fit=crop&w=2000&q=85') center 48%/cover;opacity:.95}.wide-cta-inner{position:relative;z-index:1;max-width:1280px;margin:auto;padding:76px 34px;display:flex;align-items:center;justify-content:space-between;gap:30px}.wide-cta h2{color:#fff;max-width:700px;margin-bottom:12px}.wide-cta p{color:#d0dfda}.site-footer{background:#082722;color:#dbe7e2}.footer-main{max-width:1280px;margin:auto;padding:58px 34px 42px;display:grid;grid-template-columns:1.5fr 1fr 1fr 1.1fr .8fr;gap:32px}.site-footer .brand{color:white;margin-bottom:17px}.site-footer p{color:#a9bdb6;font-size:14px;max-width:340px}.footer-title{font:800 12px Manrope,sans-serif;letter-spacing:.1em;text-transform:uppercase;color:white;margin-bottom:17px}.footer-links{display:grid;gap:11px}.footer-links a{color:#b8c9c3;text-decoration:none;font-size:14px}.footer-links a:hover{color:white}.footer-bottom{border-top:1px solid #ffffff20;max-width:1280px;margin:auto;padding:19px 34px;display:flex;justify-content:space-between;gap:18px;color:#91a79f;font-size:12px}.socials{display:flex;gap:12px}.socials a{color:#d6e5df}.socials svg{width:17px;height:17px}.reveal{opacity:0;transform:translateY(22px);transition:opacity .7s ease,transform .7s cubic-bezier(.2,.7,.2,1)}.reveal.is-visible{opacity:1;transform:translateY(0)}.reveal-delay-1{transition-delay:.1s}.reveal-delay-2{transition-delay:.2s}.reveal-delay-3{transition-delay:.3s}.form-card{max-width:760px;margin:auto;padding:34px;border:1px solid var(--line);border-radius:16px;background:white;box-shadow:var(--shadow)}.fields{display:grid;grid-template-columns:1fr 1fr;gap:16px}label{display:block;font-weight:700;font-size:14px;margin:4px 0}input,select{width:100%;border:1px solid #cfded9;border-radius:9px;padding:12px;font:inherit;margin-top:6px}small,.error{color:#b4233c}.error{margin:8px 0}.notice{padding:14px;border-radius:10px;background:#e8f5f0;margin-bottom:16px}.badge{display:inline-block;background:#e8f5f0;border-radius:30px;padding:5px 10px;color:var(--green);font-weight:700;font-size:13px}.section{padding-top:82px;padding-bottom:82px}.muted{color:var(--muted)}hr{border:0;border-top:1px solid var(--line)}@keyframes copyIn{from{opacity:0;transform:translateY(15px)}to{opacity:1;transform:translateY(0)}}@media(max-width:1000px){.grid{grid-template-columns:repeat(2,1fr)}.split{gap:38px}.footer-main{grid-template-columns:1.2fr 1fr 1fr}.footer-brand{grid-column:span 3}}@media(max-width:760px){.site-header{height:72px}.header-inner{padding:0 18px}.menu-toggle{display:grid;place-items:center}.main-nav{display:none;position:absolute;top:71px;left:0;right:0;padding:18px;background:white;border-bottom:1px solid var(--line);box-shadow:var(--shadow);align-items:stretch;flex-direction:column;gap:0}.main-nav.is-open{display:flex}.main-nav a{padding:13px 8px}.main-nav .button{margin-top:8px}.hero{height:720px;min-height:600px}.hero-content{padding:65px 23px 100px}.hero h1{font-size:clamp(42px,12vw,63px)}.hero p{font-size:17px}.hero-controls{right:22px;bottom:25px}.hero-index{right:22px;bottom:75px}.wrap{padding:58px 22px}.logo-strip-inner{padding:22px;align-items:flex-start;flex-direction:column}.split{grid-template-columns:1fr}.photo-frame{min-height:390px;order:2}.grid{grid-template-columns:1fr 1fr}.wide-cta-inner{padding:58px 22px;align-items:flex-start;flex-direction:column}.footer-main{padding:44px 22px 32px;grid-template-columns:1fr 1fr;gap:28px}.footer-brand{grid-column:span 2}.footer-bottom{padding:18px 22px;flex-direction:column}.fields{grid-template-columns:1fr}}@media(max-width:480px){.grid{grid-template-columns:1fr}.hero-actions{width:100%}.hero-actions .button{width:100%}.hero-note{margin-top:28px}.photo-frame{min-height:320px}.footer-main{grid-template-columns:1fr}.footer-brand{grid-column:auto}.section{padding-top:58px;padding-bottom:58px}}@media(prefers-reduced-motion:reduce){*,*:before,*:after{scroll-behavior:auto!important;animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}.reveal{opacity:1;transform:none}}
        .main-nav a[aria-current="page"]:not(.button){color:var(--green);position:relative}
        .main-nav a[aria-current="page"]:not(.button):after{content:"";position:absolute;left:0;right:0;bottom:-8px;height:2px;background:var(--green);border-radius:2px}
    </style>
    <style>
        .footer-main{padding:48px 34px 38px;grid-template-columns:minmax(250px,1.7fr) repeat(4,minmax(125px,1fr));gap:38px 30px;align-items:start}
        .footer-column{min-width:0}
        .footer-brand{max-width:350px}
        .footer-brand .brand{margin-bottom:14px}
        .footer-brand p{margin-bottom:0;line-height:1.65}
        .footer-title{margin-bottom:14px}
        .footer-links{gap:9px}
        .footer-links span{color:#91a79f;font-size:13px;line-height:1.5}
        .footer-bottom{padding:18px 34px 22px;align-items:center;min-height:62px}
        .footer-bottom span:last-child{text-align:right}
        .footer-qr{display:flex;align-items:center;gap:14px;margin-top:20px;padding:12px;border:1px solid #ffffff1c;border-radius:12px;background:#ffffff08}
        .footer-qr img{width:72px;height:72px;flex:0 0 72px;padding:4px;background:#fff;border-radius:8px}
        .footer-qr-copy{min-width:0}
        .footer-qr-copy strong{display:block;color:#fff;font:700 13px/1.4 Manrope,sans-serif;margin-bottom:3px}
        .footer-qr-copy span{display:block;color:#a9bdb6;font-size:11px;line-height:1.45;overflow-wrap:anywhere}
        .footer-qr-actions{display:flex;gap:12px;flex-wrap:wrap;margin-top:6px}
        .footer-qr-actions a,.footer-qr-actions button{padding:0;border:0;background:none;color:#c8d8d2;font:700 11px "DM Sans",sans-serif;text-decoration:underline;text-underline-offset:2px;cursor:pointer}
        .footer-qr-actions a:hover,.footer-qr-actions button:hover{color:#fff}
        .footer-contact{display:flex;flex-wrap:wrap;gap:8px 14px;margin-top:12px}.footer-contact a,.footer-contact span{color:#c8d8d2;font-size:12px;text-underline-offset:3px}.footer-contact a:hover{color:#fff}
        @media(max-width:1050px){.footer-main{grid-template-columns:repeat(3,minmax(0,1fr));gap:30px 24px}.footer-brand{grid-column:1/-1;max-width:560px}}
        @media(max-width:760px){.footer-main{padding:34px 20px 28px;grid-template-columns:repeat(2,minmax(0,1fr));gap:24px 18px}.footer-brand{grid-column:1/-1;max-width:560px}.footer-bottom{padding:15px 20px 18px;gap:6px;align-items:flex-start}.footer-bottom span:last-child{text-align:left}}
        @media(max-width:480px){.footer-main{padding:30px 18px 24px;gap:22px 14px}.footer-bottom{padding:14px 18px 18px}.footer-qr{align-items:flex-start;gap:10px;padding:10px}.footer-qr img{width:64px;height:64px;flex-basis:64px}}
    </style>
    <style>:root{--public-site-font:'{{ $platformFontFamily }}',system-ui,sans-serif}body,body *:not(svg):not(path){font-family:var(--public-site-font)!important}</style>
    <style id="public-contrast-system">
        :root{--ink:#0f2922;--muted:#64748b;--line:#e2e8f0;--wash:#f1f5f4;--cream:#f4f7f6}
        body{color:#334155;background:#f4f7f6}
        #public-main .lead,#public-main .card p,#public-main .plan-card p,#public-main .legal-lead,#public-main .legal-section p{color:#334155}
        #public-main .card,#public-main .plan-card,#public-main .estimator,#public-main .extra-panel{background:#fff;border-color:#e2e8f0}
    </style>
    <style id="public-motion-system">
        .button,button,.card,.plan-card,.estimator,.extra-panel,.legal-nav,.legal-note{transition:transform .18s ease,box-shadow .18s ease,border-color .18s ease,background-color .18s ease,color .18s ease}
        .button:hover,button:hover{transform:translateY(-1px)}
        .card:hover,.plan-card:hover,.estimator:hover,.extra-panel:hover{transform:translateY(-2px);box-shadow:0 14px 32px #102e2a16}
        .button:focus-visible,button:focus-visible,a:focus-visible,.legal-nav a:focus-visible{outline:3px solid #0d7a5f;outline-offset:3px}
        #public-main .reveal,#public-main .public-animate-in{opacity:1;transform:none;filter:none}
        html.public-motion-ready:not(.public-reduced-motion) #public-main .reveal:not(.is-visible),html.public-motion-ready:not(.public-reduced-motion) #public-main .public-animate-in:not(.is-visible){opacity:0;transform:translate3d(0,42px,0) scale(.985);filter:blur(5px)}
        html.public-motion-ready:not(.public-reduced-motion) #public-main .split>.reveal:first-child:not(.is-visible){transform:translate3d(-42px,0,0) scale(.985)}
        html.public-motion-ready:not(.public-reduced-motion) #public-main .split>.reveal:last-child:not(.is-visible){transform:translate3d(42px,0,0) scale(.985)}
        #public-main .reveal.is-visible,#public-main .public-animate-in.is-visible{opacity:1;transform:translate3d(0,0,0) scale(1);filter:blur(0);transition:opacity .82s ease,transform .82s cubic-bezier(.18,.72,.22,1),filter .82s ease;transition-delay:var(--reveal-delay,0ms)}
        #public-main .has-motion-orbs{position:relative;isolation:isolate;overflow:hidden}
        #public-main .public-motion-orb{position:absolute;z-index:-1;display:block;width:clamp(170px,25vw,390px);aspect-ratio:1;border-radius:50%;pointer-events:none;opacity:.56;filter:blur(1px);animation:publicOrbDrift 11s cubic-bezier(.45,0,.55,1) infinite alternate;animation-delay:calc(var(--orb-index,0)*-3.7s);will-change:transform}
        #public-main .public-motion-orb-blue{top:-24%;right:-6%;background:radial-gradient(circle at 34% 34%,#7dd3fcbb 0%,#38bdf855 38%,#0ea5e900 72%)}
        #public-main .public-motion-orb-coral{bottom:-34%;left:14%;width:clamp(120px,18vw,280px);background:radial-gradient(circle at 40% 35%,#fda4afaa 0%,#fb718544 42%,#fb718500 72%);animation-duration:15s}
        #public-main .hero .public-motion-orb{z-index:1;opacity:.32;mix-blend-mode:screen}
        #public-main .hero .public-motion-orb-blue{top:7%;right:9%}
        #public-main .hero .public-motion-orb-coral{bottom:6%;left:56%}
        #public-main .privacy-orbit-one{animation:publicOrbit 24s linear infinite}
        #public-main .privacy-orbit-two{animation:publicOrbit 32s linear infinite reverse}
        #public-main .card:hover,#public-main .plan-card:hover{transform:translateY(-7px) scale(1.01);box-shadow:0 20px 42px #102e2a20}
        @keyframes publicOrbDrift{0%{transform:translate3d(-8px,12px,0) scale(.92)}100%{transform:translate3d(32px,-34px,0) scale(1.12)}}
        @keyframes publicOrbit{to{rotate:335deg}}
        #public-main .hero-slide{transform:none;transition:opacity .7s ease}
        #public-main [data-hero-title],#public-main [data-hero-caption]{transition:opacity .18s ease,transform .18s ease}
        #public-main [data-hero-title].is-changing,#public-main [data-hero-caption].is-changing{opacity:.4;transform:translateY(4px)}
        #public-main .privacy-rail a{transition:color .18s ease,background-color .18s ease,box-shadow .18s ease}
        #public-main .privacy-rail a[aria-current="location"]{color:#07664e;font-weight:800;background:#ecfdf5;box-shadow:inset 3px 0 #0d7a5f}
        @media(prefers-reduced-motion:reduce){.button,button,.card,.plan-card,.estimator,.extra-panel,.legal-nav,.legal-note,#public-main .reveal,#public-main .public-animate-in,#public-main .hero-slide,#public-main .public-motion-orb,#public-main .privacy-orbit-one,#public-main .privacy-orbit-two,#public-main [data-hero-title],#public-main [data-hero-caption]{animation:none!important;transition:none!important;transform:none!important;filter:none!important}html.public-motion-ready #public-main .reveal,html.public-motion-ready #public-main .public-animate-in{opacity:1!important}}
    </style>
    <style id="public-accent-palette">
        :root{--accent-blue:#0ea5e9;--accent-blue-soft:#e0f2fe;--accent-gold:#fbbf24;--accent-gold-soft:#fff4cc;--accent-coral:#fb7185;--accent-coral-soft:#fff1f2;--accent-red:#dc2626;--accent-red-hover:#b91c1c;--accent-blue-ink:#075985;--accent-gold-ink:#805b17;--accent-coral-ink:#9f1239}
        .main-nav .button,#public-main .button:not(.outline):not(.secondary),#public-main .button.light,#public-main .signup-submit{background:var(--accent-red);border-color:var(--accent-red);color:#fff!important;box-shadow:0 8px 20px #dc262633}
        .main-nav .button:hover,#public-main .button:not(.outline):not(.secondary):hover,#public-main .button.light:hover,#public-main .signup-submit:hover{background:var(--accent-red-hover);border-color:var(--accent-red-hover);color:#fff!important;box-shadow:0 10px 24px #dc262644}
        #public-main .hero-actions .button.secondary{background:var(--accent-blue);border-color:var(--accent-blue);color:#07334d!important;box-shadow:0 8px 20px #0ea5e933}
        #public-main .hero-actions .button.secondary:hover{background:#38bdf8;border-color:#38bdf8;color:#07334d!important}
        .audience-tabs>.button:not(.outline){background:var(--accent-red);border-color:var(--accent-red)}
        .audience-tabs>.button:not(.outline):hover{background:var(--accent-red-hover);border-color:var(--accent-red-hover)}
        .popular-badge{background:#ffe4e8;color:#9f1239}
        .slide-dot.is-active{background:#fb7185}
        .hero-arrow:hover{background:#fb7185;border-color:#fb7185}
        .badge{background:#fff1f2;color:#be123c}
        .button.outline{background:var(--accent-blue-soft);color:#075985!important;border-color:#7dd3fc}
        .button.outline:hover{background:#7dd3fc;border-color:#0ea5e9;color:#07334d!important}
        .module-pill:nth-child(4n + 2){background:var(--accent-blue-soft);border-color:#7dd3fc;color:#075985}
        .module-pill:nth-child(4n + 3){background:var(--accent-gold-soft);border-color:#efdfbb;color:#805b17}
        .module-pill:nth-child(4n + 4){background:var(--accent-coral-soft);border-color:#fecdd3;color:#9f2944}
        .pricing-band{background:linear-gradient(120deg,#effbf6 0%,#f0f8ff 56%,#fff8ec 100%)}
        .checks .check-row:nth-child(3n + 2) .icon-box{background:#e0f2fe;color:#0284c7}
        .checks .check-row:nth-child(3n) .icon-box{background:#fff1f2;color:#e11d48}
        .capabilities .card:nth-child(3n + 1){border-top:3px solid #34d399}
        .capabilities .card:nth-child(3n + 2){border-top:3px solid #38bdf8}
        .capabilities .card:nth-child(3n){border-top:3px solid #fb7185}
        .wide-cta{background:linear-gradient(110deg,#dff6ff 0%,#e7fff3 52%,#fff1d6 100%);color:var(--ink)}
        .wide-cta:before{background:radial-gradient(ellipse at 82% 18%,#ffffffb8 0%,transparent 35%),radial-gradient(ellipse at 8% 90%,#ffffffa8 0%,transparent 36%);opacity:1}
        .wide-cta h2{color:var(--ink)}
        .wide-cta p{color:#405650}
        .wide-cta .button.light{background:#fb7185;border-color:#fb7185;color:#fff!important;box-shadow:0 8px 20px #fb718544}
        .wide-cta .button.light:hover{background:#f43f5e;border-color:#f43f5e}
        .site-footer{background:linear-gradient(115deg,#e0f2fe 0%,#effcf5 52%,#fff4d6 100%);color:#173b35}
        .site-footer .brand{color:#173b35}
        .site-footer p{color:#526a63}
        .site-footer .footer-title{color:#173b35}
        .site-footer .footer-links a,.site-footer .footer-contact a,.site-footer .footer-contact span,.site-footer .footer-bottom{color:#405c68}
        .site-footer .footer-links a:hover,.site-footer .footer-contact a:hover{color:#be3451}
        .site-footer .footer-bottom{border-color:#315a8620}
        .site-footer .footer-qr{border-color:#315a8622;background:#ffffff9c}
        .site-footer .footer-qr-copy strong{color:#173b35}
        .site-footer .footer-qr-copy span{color:#526a63}
        .site-footer .footer-qr-actions a,.site-footer .footer-qr-actions button{color:#075985}
        .site-footer .footer-qr-actions a:hover,.site-footer .footer-qr-actions button:hover{color:#be3451}
        #public-main a:not(.button){text-decoration-color:#7dd3fc;text-underline-offset:3px}
        #public-main a:not(.button):hover{color:var(--accent-blue-ink)}
        #public-main input:focus,#public-main select:focus,#public-main textarea:focus{outline:3px solid #bae6fd;border-color:var(--accent-blue);box-shadow:0 0 0 4px #0ea5e91a}
        #public-main input[type="checkbox"],#public-main input[type="radio"]{accent-color:var(--green)}
        #public-main .notice{border:1px solid #bae6fd;background:#eff8ff;color:#164e63}
        #public-main .notice.error,#public-main [role="alert"]{border-color:#fecdd3;background:#fff1f2;color:#9f1239}
        #public-main .notice.success,[role="status"]{border-color:#a7f3d0;background:#ecfdf5;color:#065f46}
        #public-main .form-card,#public-main .card,#public-main .plan-card,#public-main .legal-content{box-shadow:0 12px 32px #24526d0c}
        #public-main .form-card{border-top:3px solid #38bdf8}
        #public-main .section-head h1,#public-main .section-head h2{color:var(--ink)}
        #public-main .eyebrow{color:#087e61}
        .icon-box .fa-solid{font-size:19px}
        .main-nav a .fa-solid{font-size:13px;color:#0b8b69}.main-nav .button .fa-solid{font-size:14px;color:inherit}
        #public-main .fa-solid{line-height:1}
        #public-main .button .fa-solid{margin-right:2px}
        #public-main .public-content-hero{position:relative;isolation:isolate;overflow:hidden;background:radial-gradient(ellipse at 90% 14%,#bae6fdc9 0,transparent 27%),radial-gradient(ellipse at 12% 100%,#fde68a70 0,transparent 28%),linear-gradient(112deg,#f0f9ff 0%,#fff 52%,#f0fdf4 100%)}
        #public-main .public-content-hero:after{content:"";position:absolute;inset:auto 0 0;height:1px;background:linear-gradient(90deg,#38bdf855,#fbbf2480,#34d39955)}
        .public-content-hero-inner{position:relative;z-index:1;max-width:1280px;min-height:310px;margin:auto;padding:52px 34px;display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:38px;align-items:center}
        .public-content-hero-copy{max-width:800px}.public-content-hero .eyebrow{display:flex;align-items:center;gap:12px;font-size:11px;letter-spacing:.16em;font-weight:850;text-transform:uppercase}.public-content-hero .eyebrow>span{width:28px;height:2px;background:var(--accent-gold);display:inline-block}
        .public-content-hero h1{max-width:790px;margin:18px 0 13px;color:#102e2a;font-size:clamp(42px,6vw,72px);line-height:1.02;letter-spacing:-.055em}.public-content-hero-copy>p{max-width:720px;margin:0;color:#334155;font-size:clamp(17px,2vw,20px);line-height:1.65}
        .public-content-hero-meta{display:flex;align-items:center;gap:10px;margin-top:22px;color:#526a63;font-size:13px;font-weight:650}.public-content-hero-meta i{width:9px;height:9px;border-radius:50%;background:var(--accent-blue);box-shadow:0 0 0 5px #0ea5e91c}
        .public-content-hero-art{position:relative;width:340px;height:260px;justify-self:center}.public-content-orbit{position:absolute;display:block;border:1px solid #38bdf87a;border-radius:50%;top:50%;left:50%;transform:translate(-50%,-50%) rotate(-28deg)}.public-content-orbit-one{width:300px;height:178px;border-color:#38bdf88c}.public-content-orbit-two{width:214px;height:280px;border-color:#fbbf248f;transform:translate(-50%,-50%) rotate(38deg)}.public-content-orbit-dot{position:absolute;top:35px;right:48px;width:18px;height:18px;border-radius:50%;background:linear-gradient(135deg,#38bdf8,#34d399);box-shadow:0 0 0 9px #38bdf81c,0 10px 30px #0ea5e955}
        .public-content-hero-card{position:absolute;top:calc(50% - 31px);left:50%;transform:translateX(-50%);display:flex;align-items:center;gap:12px;min-width:232px;padding:15px 18px;border:1px solid #fff;background:#ffffffed;border-radius:17px;box-shadow:0 18px 46px #24526d1c;animation:publicHeroCardFloat 5s ease-in-out infinite}.public-content-hero-icon{width:40px;height:40px;display:grid;place-items:center;border-radius:14px;background:linear-gradient(145deg,#dcfce7,#dbeafe);color:#07845f;font-size:21px;font-weight:900}.public-content-hero-card b,.public-content-hero-card small{display:block}.public-content-hero-card b{color:#102e2a;font-size:15px}.public-content-hero-card small{margin-top:3px;color:#526a63;font-size:12px}
        @keyframes publicHeroCardFloat{0%,100%{translate:0 0}50%{translate:0 -9px}}
        @media(max-width:760px){.public-content-hero-inner{min-height:0;padding:43px 22px 39px;grid-template-columns:minmax(0,1fr) 170px;gap:0}.public-content-hero h1{font-size:clamp(39px,9vw,58px)}.public-content-hero-art{width:170px;height:200px;transform:scale(.75);transform-origin:center right;margin-right:-10px}.public-content-orbit-one{width:250px;height:150px}.public-content-orbit-two{height:240px}.public-content-hero-card{min-width:210px;padding:12px 14px}}
        @media(max-width:520px){.public-content-hero-inner{display:block;padding:42px 22px 30px}.public-content-hero-art{height:124px;width:100%;transform:scale(.7);transform-origin:top center;margin:14px 0 -52px}.public-content-hero h1{font-size:clamp(38px,11vw,52px)}.public-content-hero-meta{font-size:12px}}
        #public-main .badge{background:var(--accent-coral-soft);color:var(--accent-coral-ink)}
        @media(prefers-reduced-motion:reduce){.button.outline{transition:none!important}}
    </style>
</head>
<body @if(request()->boolean('embed')) class="subscription-embed" @endif>
<header class="site-header"><div class="header-inner">
    <a class="brand" href="{{ route('public.home') }}" aria-label="{{ $platformSite['site_name'] }} home">
        @if(trim($platformSite['logo_url']) !== '')
            <img src="{{ $platformSite['logo_url'] }}" alt="{{ $platformSite['site_name'] }}" style="max-height:44px;max-width:220px;width:auto;object-fit:contain">
        @else
            <span class="brand-mark" style="color:#fff" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($platformSite['site_name']), 0, 1)) }}</span><span>{{ $platformSite['site_name'] }}</span>
        @endif
    </a>
    <button class="menu-toggle" id="menu-toggle" aria-label="Open navigation" aria-expanded="false"><svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h16" stroke-linecap="round"/></svg></button>
    <nav class="main-nav" id="main-nav" aria-label="Main navigation"><a href="{{ route('public.home') }}#platform" @if(request()->routeIs('public.home')) aria-current="page" @endif><i class="fa-solid fa-layer-group" aria-hidden="true"></i> {{ $platformSite['nav_platform'] }}</a><a href="{{ route('platform.pricing') }}" @if(request()->routeIs('platform.pricing')) aria-current="page" @endif><i class="fa-solid fa-tags" aria-hidden="true"></i> {{ $platformSite['nav_packages'] }}</a><a href="{{ route('public.about') }}" @if(request()->routeIs('public.about')) aria-current="page" @endif><i class="fa-solid fa-circle-info" aria-hidden="true"></i> {{ $platformSite['nav_about'] }}</a><a href="{{ route('public.contact', ['intent' => 'platform_demo']) }}"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i> {{ $platformSite['nav_demo'] }}</a><a href="{{ route('login') }}" @if(request()->routeIs('login')) aria-current="page" @endif><i class="fa-solid fa-arrow-right-to-bracket" aria-hidden="true"></i> {{ $platformSite['nav_signin'] }}</a><a class="button" href="{{ route('platform.signup') }}">{{ $platformSite['nav_get_started'] }} <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></nav>
</div></header>
<turbo-frame id="public-main" data-turbo-action="advance">
    @yield('content')
</turbo-frame>
<footer class="site-footer">
    <div class="footer-main">
        <div class="footer-brand">
            <a class="brand" href="{{ route('public.home') }}" aria-label="{{ $platformSite['site_name'] }} home">
                @if(trim($platformSite['logo_url']) !== '')<img src="{{ $platformSite['logo_url'] }}" alt="{{ $platformSite['site_name'] }}" style="max-height:44px;max-width:220px;width:auto;object-fit:contain">@else<span class="brand-mark" style="color:#fff" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($platformSite['site_name']), 0, 1)) }}</span><span>{{ $platformSite['site_name'] }}</span>@endif
            </a>
            <p>{{ $platformSite['footer_description'] }}</p>
            @php
                $footerWebsiteQrUrl = rtrim((string) config('app.url'), '/') ?: route('public.home');
                $footerWebsiteQrCode = (new \chillerlan\QRCode\QRCode())->render($footerWebsiteQrUrl);
                $footerPhone = trim((string) ($platformSite['footer_phone'] ?? ''));
                $footerPhoneHref = preg_replace('/[^0-9+]/', '', $footerPhone);
                $footerWhatsapp = trim((string) ($platformSite['footer_whatsapp'] ?? ''));
                $footerWhatsappDigits = preg_replace('/\D+/', '', $footerWhatsapp);
                $footerEmail = trim((string) ($platformSite['footer_email'] ?? ''));
                $footerAddress = trim((string) ($platformSite['footer_address'] ?? ''));
                $footerSocialLinks = [
                    ['key' => 'footer_facebook_url', 'label' => 'Facebook', 'icon' => 'fa-facebook-f'],
                    ['key' => 'footer_instagram_url', 'label' => 'Instagram', 'icon' => 'fa-instagram'],
                    ['key' => 'footer_linkedin_url', 'label' => 'LinkedIn', 'icon' => 'fa-linkedin-in'],
                    ['key' => 'footer_tiktok_url', 'label' => 'TikTok', 'icon' => 'fa-tiktok'],
                ];
            @endphp
            <div class="footer-qr">
                <img src="{{ $footerWebsiteQrCode }}" alt="QR code linking to the {{ $platformSite['site_name'] }} website">
                <div class="footer-qr-copy">
                    <strong>{{ $platformSite['website_qr_title'] }}</strong>
                    <span>{{ $platformSite['website_qr_eyebrow'] }} · {{ $footerWebsiteQrUrl }}</span>
                    <div class="footer-qr-actions">
                        <button type="button" data-website-qr-print data-qr-image="{{ $footerWebsiteQrCode }}" data-qr-url="{{ $footerWebsiteQrUrl }}" data-brand-name="{{ $platformSite['site_name'] }}">Print</button>
                        <a href="{{ $footerWebsiteQrCode }}" download="{{ \Illuminate\Support\Str::slug($platformSite['site_name']) }}-website-qr.svg">Download</a>
                    </div>
                </div>
            </div>
            @if($footerPhone !== '' || $footerWhatsappDigits !== '' || $footerEmail !== '' || $footerAddress !== '')
                <div class="footer-contact" aria-label="Contact details">
                    @if($footerPhone !== '')<a href="tel:{{ $footerPhoneHref }}">Call {{ $footerPhone }}</a>@endif
                    @if($footerWhatsappDigits !== '')<a href="https://wa.me/{{ $footerWhatsappDigits }}" target="_blank" rel="noopener">WhatsApp</a>@endif
                    @if($footerEmail !== '')<a href="mailto:{{ $footerEmail }}">{{ $footerEmail }}</a>@endif
                    @if($footerAddress !== '')<span>{{ $footerAddress }}</span>@endif
                </div>
            @endif
            @if(collect($footerSocialLinks)->contains(fn (array $link): bool => trim((string) ($platformSite[$link['key']] ?? '')) !== ''))
                <nav class="footer-contact footer-social-links" aria-label="Social media">
                    @foreach($footerSocialLinks as $link)
                        @php($socialUrl = trim((string) ($platformSite[$link['key']] ?? '')))
                        @if($socialUrl !== '')<a href="{{ $socialUrl }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $link['label'] }} (opens in a new tab)"><i class="fa-brands {{ $link['icon'] }}" aria-hidden="true"></i> {{ $link['label'] }}</a>@endif
                    @endforeach
                </nav>
            @endif
        </div>
        <div class="footer-column">
            <div class="footer-title"><i class="fa-solid fa-compass" aria-hidden="true"></i> {{ $platformSite['footer_explore'] }}</div>
            <div class="footer-links"><a href="{{ route('public.home') }}#platform">{{ $platformSite['footer_platform_link'] }}</a><a href="{{ route('platform.pricing') }}">{{ $platformSite['footer_packages_link'] }}</a><a href="{{ route('public.about') }}">{{ $platformSite['footer_about_link'] }}</a></div>
        </div>
        <div class="footer-column">
            <div class="footer-title"><i class="fa-solid fa-people-group" aria-hidden="true"></i> {{ $platformSite['footer_for_agents'] }}</div>
            <div class="footer-links"><a href="{{ route('platform.signup') }}">{{ $platformSite['footer_signup_link'] }}</a><a href="{{ route('login') }}">{{ $platformSite['footer_signin_link'] }}</a><a href="{{ route('platform.pricing') }}">{{ $platformSite['footer_compare_link'] }}</a></div>
        </div>
        <div class="footer-column">
            <div class="footer-title"><i class="fa-solid fa-list-check" aria-hidden="true"></i> Plan details</div>
            <div class="footer-links"><a href="{{ route('platform.pricing') }}">Features vary by package</a><a href="{{ route('platform.pricing') }}">Unit capacity by plan</a><a href="{{ route('platform.pricing') }}">M-Pesa and card checkout</a></div>
        </div>
        <div class="footer-column">
            <div class="footer-title"><i class="fa-solid fa-scale-balanced" aria-hidden="true"></i> {{ $platformSite['footer_legal'] }}</div>
            <div class="footer-links"><a href="{{ route('public.terms') }}">{{ $platformSite['footer_terms_link'] }}</a><a href="{{ route('public.privacy') }}">{{ $platformSite['footer_privacy_link'] }}</a></div>
        </div>
    </div>
    <div class="footer-bottom">
        <span>© {{ date('Y') }} {{ $platformSite['site_name'] }}. All rights reserved.</span>
        <span>Product by <a href="https://matechgrid.co.ke/" target="_blank" rel="noopener noreferrer">MatechGrid Software</a></span>
        <a href="https://fontawesome.com" target="_blank" rel="noopener noreferrer">Icons by Font Awesome</a>
        <span>{{ $platformSite['footer_location'] }}</span>
    </div>
</footer>
<style id="public-mobile-layout">
    @media (max-width: 760px) {
        .main-nav.is-open {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 4px;
            max-height: calc(100dvh - 72px);
            overflow-y: auto;
        }
        .main-nav a:not(.button) {
            padding: 10px 9px;
            border: 1px solid var(--line);
            border-radius: 8px;
            background: var(--wash);
            font-size: 13px;
        }
        .main-nav .button { grid-column: 1 / -1; margin-top: 4px; }
        .hero { height: auto; min-height: min(72svh, 610px); }
        .hero-content { padding: 48px 22px 82px; }
        .hero-note { margin-top: 22px; font-size: 12px; }
        .wrap { padding: 40px 20px; }
        .section { padding-block: 42px; }
        .section-head { margin-bottom: 22px; }
        .grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
        .card { padding: 15px; }
        .card h3 { font-size: 17px; }
        .card p { font-size: 12px; line-height: 1.45; }
        .card .icon-box { width: 34px; height: 34px; margin-bottom: 12px; }
        .logo-strip-inner { align-items: center; gap: 10px; }
        .module-pills { width: 100%; flex-wrap: nowrap; overflow-x: auto; padding-bottom: 3px; }
        .module-pill { flex: 0 0 auto; }
        .split { gap: 24px; }
        .photo-frame { min-height: 260px; }
        .checks { gap: 9px; margin: 18px 0; }
        .check-row { font-size: 14px; }
        .wide-cta-inner { padding: 42px 20px; gap: 16px; }
        .footer-main { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px 14px; padding: 30px 20px 24px; }
        .footer-brand { grid-column: 1 / -1; }
        .footer-main > div { min-width: 0; }
        .footer-title { margin-bottom: 8px; font-size: 10px; }
        .footer-links { gap: 5px; }
        .footer-links a, .footer-links span { font-size: 12px; line-height: 1.4; }
        .footer-bottom { padding: 14px 20px; gap: 4px; font-size: 11px; }
    }
    @media (max-width: 480px) {
        .hero { min-height: min(72svh, 570px); }
        .hero h1 { font-size: clamp(36px, 10vw, 48px); }
        .hero p { font-size: 15px; line-height: 1.5; }
        .hero-actions { gap: 8px; }
        .hero-actions .button { padding: 11px 12px; font-size: 13px; }
        .wrap { padding: 34px 16px; }
        .grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
        .capabilities .card, .about-steps .card { padding: 13px; }
        .pricing-band .grid, .pricing-grid {
            display: flex;
            gap: 10px;
            overflow-x: auto;
            overscroll-behavior-x: contain;
            scroll-snap-type: x mandatory;
            padding: 2px 2px 12px;
            scrollbar-width: thin;
        }
        .pricing-band .price-card, .pricing-grid .plan-card {
            flex: 0 0 min(84vw, 340px);
            scroll-snap-align: start;
        }
        .pricing-wrap { padding: 22px 16px 32px; }
        .pricing-grid .plan-card { padding: 16px; }
        .pricing-grid .plan-price { font-size: 23px; }
        .pricing-extras { grid-template-columns: 1fr; }
        .footer-main { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .footer-brand { grid-column: 1 / -1; }
    }
</style>
<style id="public-site-design-system">
    :root {
        --public-primary: #087f5b;
        --public-primary-hover: #066747;
        --public-accent: #c99a45;
        --public-ink: #15332d;
        --public-muted: #60756e;
        --public-border: #dce8e2;
    }
    body { color: var(--public-ink); }
    .site-header { box-shadow: 0 5px 22px #15332d0a; }
    .brand { color: var(--public-ink); }
    .brand-mark { background: var(--public-primary); border-radius: 13px; }
    .brand span { color: var(--public-primary); }
    .main-nav { gap: clamp(16px, 2.2vw, 30px); }
    .main-nav a:not(.button) { color: #405b53; }
    .main-nav a:not(.button):hover,
    .main-nav a[aria-current="page"]:not(.button) { color: var(--public-primary); }
    .eyebrow, .capacity, .feature-list svg, .icon-box { color: var(--public-primary); }
    .icon-box { background: #eaf5ef; }
    #public-main a:not(.button):hover { color: var(--public-primary); }
    #public-main .form-card { border-top-color: var(--public-primary) !important; }
    #public-main .public-content-hero {
        background: radial-gradient(ellipse at 90% 14%, #d9f1e6 0, transparent 27%),
                    radial-gradient(ellipse at 12% 100%, #f7ecd5 0, transparent 28%),
                    linear-gradient(112deg, #eff8f3 0%, #fff 52%, #f1f8f3 100%) !important;
    }
    .capabilities .card:nth-child(3n + 1),
    .capabilities .card:nth-child(3n + 2),
    .capabilities .card:nth-child(3n) { border-top-color: var(--public-primary); }
    .price-card[style*="accent-coral"] { border-color: var(--public-primary) !important; box-shadow: 0 18px 42px #087f5b20 !important; }
    .price-card > span[style*="position:absolute"] { background: #eaf5ef !important; color: var(--public-primary) !important; }
    .button,
    #public-main .button,
    .main-nav .button {
        background: var(--public-primary) !important;
        border-color: var(--public-primary) !important;
        color: #fff !important;
        border-radius: 10px;
        box-shadow: 0 8px 20px #087f5b24;
        transition: transform .18s ease, background-color .18s ease, box-shadow .18s ease;
    }
    .button:hover,
    #public-main .button:hover,
    .main-nav .button:hover {
        background: var(--public-primary-hover) !important;
        border-color: var(--public-primary-hover) !important;
        box-shadow: 0 11px 24px #087f5b30;
        transform: translateY(-1px);
    }
    .button.secondary,
    #public-main .button.secondary {
        background: #ffffff16 !important;
        border-color: #ffffff9c !important;
        color: #fff !important;
        box-shadow: none;
    }
    .button.outline,
    #public-main .button.outline {
        background: #fff !important;
        border-color: #b8d6ca !important;
        color: var(--public-primary) !important;
        box-shadow: none;
    }
    .button.outline:hover,
    #public-main .button.outline:hover { background: #f0f8f4 !important; }
    .button.light,
    #public-main .button.light {
        background: #fff !important;
        border-color: #fff !important;
        color: var(--public-ink) !important;
        box-shadow: 0 8px 20px #092d2918;
    }
    .hero { min-height: 590px; height: min(720px, calc(100svh - 82px)); }
    .hero-slide:after {
        background: linear-gradient(90deg, #071e19ed 0%, #092d29d9 30%, #092d298c 54%, #092d292b 78%, #092d2910 100%),
                    linear-gradient(0deg, #071e19a8 0%, #071e1930 24%, transparent 58%);
    }
    .hero-content { padding-top: 64px; padding-bottom: 82px; }
    #public-main .hero .eyebrow { color: #ffe0a3; text-shadow: 0 1px 8px #071e1980; }
    .hero h1 {
        max-width: 760px;
        font-size: clamp(42px, 5.25vw, 68px);
        line-height: 1.04;
        letter-spacing: -.052em;
        text-shadow: 0 3px 22px #071e1966;
    }
    .hero p { max-width: 660px; font-size: clamp(17px, 1.6vw, 19px); text-shadow: 0 2px 12px #071e1980; }
    #public-main .hero-actions .button.secondary {
        background: #fff !important;
        border-color: #fff !important;
        color: #123b32 !important;
        box-shadow: 0 10px 26px #061d1940;
    }
    #public-main .hero-actions .button.secondary:hover {
        background: #f4ead7 !important;
        border-color: #f4ead7 !important;
        color: #123b32 !important;
    }
    .hero-preview-links { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 28px; }
    .hero-preview-links > span { margin-right: 4px; color: #f4dfb4; font-size: 11px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
    .hero-preview-links a { display: inline-flex; align-items: center; gap: 7px; padding: 8px 11px; border: 1px solid #ffffff55; border-radius: 999px; background: #071e1966; color: #fff; font-size: 12px; font-weight: 700; text-decoration: none; backdrop-filter: blur(8px); transition: background .18s ease, border-color .18s ease, transform .18s ease; }
    .hero-preview-links a:hover, .hero-preview-links a:focus-visible { background: #ffffff20; border-color: #ffffffaa; transform: translateY(-1px); }
    .hero-preview-links a:focus-visible { outline: 2px solid #ffe0a3; outline-offset: 2px; }
    .hero-preview-links i { color: #bdebd5; }
    .hero-controls { bottom: 30px; padding: 8px 10px; border: 1px solid #ffffff45; border-radius: 999px; background: #071e19a8; backdrop-filter: blur(10px); }
    .hero-arrow { background: #ffffff20; }
    .hero-index { bottom: 78px; }
    .card, .form-card, #public-main .legal-content {
        border-color: var(--public-border);
        border-radius: 16px;
        box-shadow: 0 10px 30px #15332d0b;
    }
    .card:hover { border-color: #b8d6ca; box-shadow: 0 18px 38px #15332d14; }
    .capabilities:not(.about-steps) .grid > .card {
        --feature-accent: #0a8b68;
        --feature-tint: #eff9f4;
        position: relative;
        overflow: hidden;
        border-top: 4px solid var(--feature-accent) !important;
        background: linear-gradient(145deg, var(--feature-tint) 0%, #fff 58%);
        box-shadow: 0 12px 30px #15332d0b;
        transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease;
    }
    .capabilities:not(.about-steps) .grid > .card:nth-child(8n + 2) { --feature-accent: #3278c7; --feature-tint: #eff6ff; }
    .capabilities:not(.about-steps) .grid > .card:nth-child(8n + 3) { --feature-accent: #b7791f; --feature-tint: #fffaeb; }
    .capabilities:not(.about-steps) .grid > .card:nth-child(8n + 4) { --feature-accent: #d45c68; --feature-tint: #fff1f2; }
    .capabilities:not(.about-steps) .grid > .card:nth-child(8n + 5) { --feature-accent: #7655b1; --feature-tint: #f5f3ff; }
    .capabilities:not(.about-steps) .grid > .card:nth-child(8n + 6) { --feature-accent: #087e8b; --feature-tint: #ecfeff; }
    .capabilities:not(.about-steps) .grid > .card:nth-child(8n + 7) { --feature-accent: #4f63bd; --feature-tint: #eef2ff; }
    .capabilities:not(.about-steps) .grid > .card:nth-child(8n + 8) { --feature-accent: #c45b27; --feature-tint: #fff7ed; }
    .capabilities:not(.about-steps) .grid > .card .icon-box {
        color: var(--feature-accent) !important;
        background: var(--feature-tint) !important;
        border: 1px solid color-mix(in srgb, var(--feature-accent) 18%, white);
        border-radius: 14px;
    }
    .capabilities:not(.about-steps) .grid > .card h3 { max-width: 17ch; }
    .capabilities:not(.about-steps) .grid > .card:hover {
        border-color: var(--feature-accent) !important;
        box-shadow: 0 20px 42px color-mix(in srgb, var(--feature-accent) 15%, transparent);
        transform: translateY(-5px);
    }
    #public-main .wide-cta .button.light { background: #fff !important; border-color: #fff !important; color: var(--public-ink) !important; }
    .site-footer { border-top: 1px solid var(--public-border); }
    @media (max-width: 760px) {
        .hero { height: auto; min-height: min(72svh, 610px); }
        .hero h1 { font-size: clamp(39px, 9.5vw, 58px); }
        .hero-content { padding-top: 44px; padding-bottom: 84px; }
        .hero-preview-links { margin-top: 22px; }
        .hero-preview-links > span { flex-basis: 100%; }
    }
</style>
</body></html>
