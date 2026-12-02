<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" {!! \App\Support\Property\PropertyBrandPalette::htmlRootAttributes('guest') !!}>
    <head>
        @php
            $companyName = \App\Support\Property\PropertyWorkspaceBranding::forGuestPage('company_name') ?: config('app.name');
            $companyLogoUrl = trim((string) (\App\Support\Property\PropertyWorkspaceBranding::forGuestPage('company_logo_url', '') ?? ''));
            $siteFaviconUrl = \App\Support\Property\PropertyWorkspaceBranding::forGuestPage('site_favicon_url', '') ?? '';
            $faviconHref = $siteFaviconUrl !== '' ? $siteFaviconUrl : route('platform.favicon', ['brand' => $companyName]);
            $faviconVersioned = $faviconHref.'?v='.rawurlencode(substr(md5($faviconHref), 0, 12));
            $resolvedTitle = str_replace(config('app.name'), $companyName, $title);
            $heroImage = \App\Support\Property\PlatformWebsiteContent::get('hero_image')
                ?: 'https://images.unsplash.com/photo-1600585154340-be6161a56a0c?auto=format&fit=crop&w=1800&q=85';
            $heroTitle = $heroTitle ?? __('A clearer view of your property operations.');
            $heroSubtitle = $heroSubtitle ?? __('Manage your portfolio, tenants, collections and reports from one secure workspace.');
        @endphp
        <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $resolvedTitle }}</title><link rel="icon" href="{{ $faviconVersioned }}"><link rel="shortcut icon" href="{{ $faviconVersioned }}"><link rel="apple-touch-icon" href="{{ $faviconVersioned }}">
        <link rel="preconnect" href="https://fonts.bunny.net"><link href="https://fonts.bunny.net/css?family=roboto-condensed:400,500,600,700&display=swap" rel="stylesheet">
        @vite(['resources/css/app.css', 'resources/js/guest-portal.js'])
        @include('layouts.partials.auth-layout-styles')
        <style>[x-cloak]{display:none!important}</style>
    </head>
    <body class="auth-page antialiased">
        <x-swal-flash />
        <turbo-frame id="auth-main" data-turbo-action="advance">
        <main class="auth-stage">
            <div class="auth-shell">
                <section class="auth-panel">
                    <a href="{{ url('/') }}" data-turbo-frame="_top" class="auth-brand" aria-label="{{ $companyName }} home">
                        @if($companyLogoUrl !== '')<img src="{{ $companyLogoUrl }}" alt="{{ $companyName }}">@else<span class="auth-brand-mark"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 20V6.5L12 3l8 3.5V20M8 20v-5h8v5M8 9h2m4 0h2m-8 3h2m4 0h2" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>{{ $companyName }}<small>Property management</small></span>@endif
                    </a>
                    <div class="auth-content">
                        @hasSection('content')
                            @yield('content')
                        @else
                            {{ $slot }}
                        @endif
                    </div>
                    <div class="auth-panel-footer">
                        <p>Secure access to your workspace</p>
                        <nav class="mt-2 flex items-center justify-center gap-4" aria-label="Legal information">
                            <a href="{{ route('public.terms') }}" data-turbo-frame="_top" class="underline underline-offset-2 hover:text-[#3f7a70]">Terms of Service</a>
                            <a href="{{ route('public.privacy') }}" data-turbo-frame="_top" class="underline underline-offset-2 hover:text-[#3f7a70]">Privacy Policy</a>
                        </nav>
                    </div>
                </section>
                <aside class="auth-visual" style="background-image:url('{{ $heroImage }}')" aria-label="Residential property" role="img">
                    <div class="auth-visual-copy"><span class="eyebrow">{{ $heroCardLabel ?? $companyName }}</span><h2>{{ $heroTitle }}</h2><p>{{ $heroSubtitle }}</p></div>
                </aside>
            </div>
        </main>
        </turbo-frame>
        @include('layouts.partials.module-chooser-frame-escape')
    </body>
</html>
