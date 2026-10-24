@php
    use App\Support\Property\PropertyPortalTheme;

    $isTenant = $portal === 'tenant';
    $propertyPortalThemeClass = PropertyPortalTheme::htmlClass();
    $companyName = \App\Models\PropertyPortalSetting::getValue('company_name', '') ?: config('app.name', 'Application');
    $companyLogoUrl = trim((string) \App\Models\PropertyPortalSetting::getValue('company_logo_url', ''));
    $displayName = strtolower($companyName) === 'laravel' ? 'Property Management System' : $companyName;
    $heroImage = $isTenant
        ? 'https://images.unsplash.com/photo-1560185007-cde436f6a4d0?auto=format&fit=crop&w=1800&q=80'
        : 'https://images.unsplash.com/photo-1486406146926-c627a92ad1ab?auto=format&fit=crop&w=1800&q=80';
    $pageTitle = $isTenant ? __('Tenant portal') : __('Landlord portal');
    $pageSubtitle = $isTenant
        ? __('Sign in to pay rent, report maintenance, and view your lease.')
        : __('Sign in to portfolio, earnings, and property reports.');
    $badgeClass = $isTenant
        ? 'inline-flex items-center rounded-full bg-[#4d8d82]/15 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-[#3f7a70] ring-1 ring-[#4d8d82]/35'
        : 'inline-flex items-center rounded-full bg-[#6a9f97]/15 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-[#386f66] ring-1 ring-[#6a9f97]/35';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-pwa-context="portal-guest" data-pwa-sw="{{ asset('sw.js') }}" data-turbo="false" class="{{ $propertyPortalThemeClass }}" {!! \App\Support\Property\PropertyBrandPalette::htmlRootAttributes('guest') !!}>
    <head>
        @include('layouts.partials.property-portal-theme')
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="turbo-visit-control" content="reload">

        <title>{{ $pageTitle }} — {{ $displayName }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=roboto-condensed:400,500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/guest-portal.js'])
        @include('layouts.partials.auth-layout-styles')
        <style>[x-cloak]{display:none!important}</style>
        @php
            $siteFaviconUrl = \App\Models\PropertyPortalSetting::getValue('site_favicon_url', '');
            $faviconHref = $siteFaviconUrl !== '' ? $siteFaviconUrl : asset('favicon.ico');
            $faviconVersioned = $faviconHref.'?v='.rawurlencode(substr(md5($faviconHref), 0, 12));
        @endphp
        <link rel="icon" href="{{ $faviconVersioned }}" />
        <link rel="shortcut icon" href="{{ $faviconVersioned }}" />
        <link rel="apple-touch-icon" href="{{ asset('pwa/apple-touch-icon.png') }}" />
        <link rel="manifest" href="{{ route('pwa.manifest.portal') }}" />
        <meta name="theme-color" content="{{ \App\Support\Property\PropertyBrandPalette::color(\App\Support\Property\PropertyBrandPalette::resolve('guest'), 'primary') }}" />
        <script src="{{ asset('js/pwa-install.js') }}?v=4" defer></script>
    </head>
    <body class="auth-page antialiased">
        <x-swal-flash />
        <main class="auth-stage"><div class="auth-shell">
            <section class="auth-panel">
                <a href="{{ url('/') }}" class="auth-brand" aria-label="{{ $displayName }} home">
                    @if($companyLogoUrl !== '')<img src="{{ $companyLogoUrl }}" alt="{{ $displayName }}">@else<span class="auth-brand-mark"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 20V6.5L12 3l8 3.5V20M8 20v-5h8v5M8 9h2m4 0h2m-8 3h2m4 0h2" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span>{{ $displayName }}<small>{{ $isTenant ? __('Tenant portal') : __('Landlord portal') }}</small></span>@endif
                </a>
                <div class="auth-content">
                    <div class="mb-5"><p class="{{ $badgeClass }}">{{ $isTenant ? __('Resident access') : __('Owner access') }}</p><h1 class="mt-3 text-xl sm:text-2xl font-bold tracking-tight text-slate-900">{{ $pageTitle }}</h1><p class="mt-1.5 text-sm leading-snug text-slate-500">{{ $pageSubtitle }}</p></div>
                    {{ $slot }}
                    <div class="mt-6 text-center text-xs text-slate-500"><p>@if($isTenant)<a href="{{ route('property.landlord.login') }}" class="font-semibold underline underline-offset-2">{{ __('Landlord sign-in') }}</a>@else<a href="{{ route('property.tenant.login') }}" class="font-semibold underline underline-offset-2">{{ __('Tenant sign-in') }}</a>@endif<span class="mx-2 text-slate-300">·</span><a href="{{ route('login') }}" class="font-semibold underline underline-offset-2">{{ __('Staff / loan system') }}</a></p></div>
                </div>
                <div class="auth-panel-footer">{{ __('Secure access to your account') }}</div>
            </section>
            <aside class="auth-visual" style="background-image:url('{{ $heroImage }}')" aria-label="Property architecture" role="img"><div class="auth-visual-copy"><span class="eyebrow">{{ __('Portal Access') }}</span><h2>{{ $isTenant ? __('Your home, made easier to manage.') : __('Your portfolio, always in view.') }}</h2><p>{{ $pageSubtitle }}</p></div></aside>
        </div></main>
        <x-public.pwa-install-prompt context="portal" position="left" />
    </body>
</html>
