@php
    $companyName = config('app.name', 'Application');
    $displayName = strtolower($companyName) === 'laravel' ? 'Property Management System' : $companyName;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="superadmin-document" data-system-font="{{ auth()->user()?->ui_font_family ?? 'roboto_condensed' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? ('Super Admin — '.$displayName) }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=roboto-condensed:400,500,600,700&family=inter:400,500,600,700&family=open-sans:400,500,600,700&family=plus-jakarta-sans:400,500,600,700&family=ibm-plex-sans:400,500,600,700&family=dm-sans:400,500,600,700&family=lato:400,700&family=jetbrains-mono:400,500,600,700&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <style>
            @media (min-width: 1024px) {
                .superadmin-sidebar[data-collapsed="1"] .sa-collapse-text { display: none !important; }
                .superadmin-sidebar[data-collapsed="1"] .sa-collapse-center { justify-content: center !important; }
            }

            /* Keep Super Admin pages compact and predictable: page headings,
               filters, actions and tables form one work area. */
            #superadmin-main { width: 100%; max-width: 100%; min-width: 0; }
            #superadmin-main > div:first-child:has(h1),
            #superadmin-main > div:first-child:has(h2) { margin-bottom: .75rem !important; }
            #superadmin-main > div:first-child:has(h1) p,
            #superadmin-main > div:first-child:has(h2) p { margin-top: .2rem !important; }
            #superadmin-main .mb-7,
            #superadmin-main .mb-6 { margin-bottom: .75rem !important; }
            #superadmin-main .mb-5 { margin-bottom: .625rem !important; }
            #superadmin-main .mb-4 { margin-bottom: .5rem !important; }
            #superadmin-main .mt-6 { margin-top: .875rem !important; }
            #superadmin-main .gap-6 { column-gap: 1.5rem !important; row-gap: .875rem !important; }
            #superadmin-main .space-y-6 > :not([hidden]) ~ :not([hidden]) { margin-top: .875rem !important; }
            #superadmin-main h1 { line-height: 1.2; }
            #superadmin-main form[data-sa-auto-filter] {
                display: flex !important;
                flex: 1 1 0;
                min-width: 0;
                max-width: 100%;
                flex-wrap: wrap;
                align-items: end;
                gap: .375rem !important;
            }
            #superadmin-main form[data-sa-auto-filter] > .grid {
                display: flex !important;
                flex: 1 1 100%;
                min-width: 0;
                max-width: 100%;
                flex-wrap: wrap;
                align-items: end;
                gap: .375rem !important;
            }
            #superadmin-main form[data-sa-auto-filter] > input,
            #superadmin-main form[data-sa-auto-filter] > .grid > input {
                flex: 1 1 10rem;
                width: auto;
                min-width: 0;
                max-width: 100%;
            }
            #superadmin-main form[data-sa-auto-filter] > input[type="text"],
            #superadmin-main form[data-sa-auto-filter] > input[type="search"] {
                flex: 2 1 0;
                width: auto;
                min-width: 0;
                max-width: 100%;
            }
            #superadmin-main form[data-sa-auto-filter] > label {
                flex: 1 1 10rem;
                min-width: 0;
                max-width: 100%;
            }
            #superadmin-main form[data-sa-auto-filter] > label input,
            #superadmin-main form[data-sa-auto-filter] > label select {
                width: 100%;
                min-width: 0;
                max-width: 100%;
            }
            #superadmin-main form[data-sa-auto-filter] > input[type="number"] {
                flex: .7 1 0;
                width: auto;
                min-width: 0;
                max-width: 100%;
            }
            #superadmin-main form[data-sa-auto-filter] > select,
            #superadmin-main form[data-sa-auto-filter] > .grid > select {
                flex: 1 1 0;
                width: auto;
                min-width: 0;
                max-width: 100%;
            }
            #superadmin-main form[data-sa-auto-filter] > .grid > input[type="text"],
            #superadmin-main form[data-sa-auto-filter] > .grid > input[type="search"] {
                flex: 2 1 0;
                width: auto;
                min-width: 0;
                max-width: 100%;
            }
            #superadmin-main form[data-sa-auto-filter] > .grid > div {
                flex: 0 1 auto;
                min-width: 0;
                max-width: 100%;
            }
            #superadmin-main form[data-sa-auto-filter] > div[data-property-searchable-root],
            #superadmin-main form[data-sa-auto-filter] > .grid > div[data-property-searchable-root] {
                flex: 1 1 0;
                width: auto !important;
                min-width: 0;
                max-width: 100%;
            }
            #superadmin-main form[data-sa-auto-filter] > .grid > div > *,
            #superadmin-main form[data-sa-auto-filter] > div > * {
                min-width: 0;
                max-width: 100%;
            }
            #superadmin-main form[data-sa-auto-filter] > div {
                display: flex;
                flex: 0 1 auto;
                min-width: 0;
                max-width: 100%;
                flex-wrap: wrap;
                gap: .375rem;
            }
            #superadmin-main form[data-sa-auto-filter] > .grid > select { flex: 1 1 0; }
            #superadmin-main form[data-sa-auto-filter] > .grid > input[type="text"],
            #superadmin-main form[data-sa-auto-filter] > .grid > input[type="search"] { flex-grow: 2; }
            #superadmin-main form[data-sa-auto-filter] input,
            #superadmin-main form[data-sa-auto-filter] select,
            #superadmin-main form[data-sa-auto-filter] button,
            #superadmin-main form[data-sa-auto-filter] a {
                min-height: 2.5rem;
                padding-top: .5rem !important;
                padding-bottom: .5rem !important;
            }
            #superadmin-main form[data-sa-auto-filter] button,
            #superadmin-main form[data-sa-auto-filter] a { white-space: nowrap; }
            #superadmin-main form[id$="-bulk-form"],
            #superadmin-main #audit-export-form { padding: .625rem .75rem !important; }
            #superadmin-main form[id$="-bulk-form"] p,
            #superadmin-main #audit-export-form p { margin-bottom: .375rem !important; }

            /* Tables show more useful rows without reducing text size. */
            #superadmin-main table thead th { padding-top: .625rem !important; padding-bottom: .625rem !important; }
            #superadmin-main table tbody td { padding-top: .625rem !important; padding-bottom: .625rem !important; }

            @media (min-width: 1024px) {
                #superadmin-main form[data-sa-auto-filter],
                #superadmin-main form[data-sa-auto-filter] > .grid {
                    flex-wrap: nowrap !important;
                }
            }

        </style>
    </head>
    <body class="superadmin-shell h-screen min-h-0 overflow-hidden bg-[#f4f7fb] text-slate-900 antialiased">
        <div
            class="h-full min-h-0 flex overflow-hidden"
            x-data="{
                saSidebarOpen: false,
                saProfileOpen: false,
                saNotificationsOpen: false,
                saSearchOpen: false,
                saSearchQuery: '',
                saSearchItems: [],
                saSidebarDesktopOpen: true,
                init() {
                    const saved = window.localStorage.getItem('superadmin.sidebar.desktop.open');
                    if (saved !== null) {
                        this.saSidebarDesktopOpen = saved === '1';
                    }
                },
                openSaSearch() {
                    this.saSearchItems = Array.from(document.querySelectorAll('.superadmin-sidebar nav a, aside.lg\\:hidden nav a'))
                        .map((link) => ({
                            label: (link.innerText || link.textContent || '').replace(/\s+/g, ' ').trim(),
                            href: link.getAttribute('href'),
                            frame: link.getAttribute('data-turbo-frame')
                        }))
                        .filter((item) => item.label && item.href && item.href !== '#')
                        .filter((item, index, items) => items.findIndex((match) => match.href === item.href) === index);
                    this.saSearchQuery = '';
                    this.saSearchOpen = true;
                    this.$nextTick(() => this.$refs.saSearchInput?.focus());
                },
                get saSearchResults() {
                    const query = this.saSearchQuery.trim().toLowerCase();
                    const items = query
                        ? this.saSearchItems.filter((item) => item.label.toLowerCase().includes(query))
                        : this.saSearchItems;
                    return items.slice(0, 12);
                },
                toggleSaDesktopSidebar() {
                    this.saSidebarDesktopOpen = !this.saSidebarDesktopOpen;
                    window.localStorage.setItem('superadmin.sidebar.desktop.open', this.saSidebarDesktopOpen ? '1' : '0');
                }
            }"
        >
            {{-- Mobile sidebar overlay --}}
            <div
                x-show="saSidebarOpen"
                x-cloak
                class="fixed inset-0 z-40 bg-slate-900/50 lg:hidden"
                @click="saSidebarOpen = false"
            ></div>

            {{-- Mobile sidebar drawer --}}
            <aside
                x-show="saSidebarOpen"
                x-cloak
                class="fixed inset-y-0 left-0 z-50 w-72 lg:hidden flex flex-col border-r border-slate-200 bg-white shadow-xl"
                @keydown.escape.window="saSidebarOpen = false"
            >
                <div class="h-16 px-6 flex items-center justify-between border-b border-slate-200">
                    <div class="flex items-center gap-3">
                        <span class="h-10 w-10 rounded-xl bg-emerald-600 text-white flex items-center justify-center font-black">
                            SA
                        </span>
                        <div class="leading-tight">
                            <div class="text-sm font-black text-slate-900">{{ $displayName }}</div>
                            <div class="text-xs font-bold text-slate-500 uppercase tracking-widest">Super Admin</div>
                            <div class="text-[10px] text-slate-400 mt-0.5">Platform control</div>
                        </div>
                    </div>
                    <button type="button" class="rounded-lg border border-slate-300 px-2 py-1 text-xs text-slate-700" @click="saSidebarOpen = false">
                        Close
                    </button>
                </div>

                <nav class="flex-1 px-4 py-5 space-y-2 overflow-y-auto">
                    <div class="px-3 pt-1 pb-0.5 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-400">Overview</div>
                    <a
                        href="{{ route('superadmin.dashboard') }}" data-turbo-frame="superadmin-main"
                        class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition
                            {{ request()->routeIs('superadmin.dashboard') ? 'bg-emerald-700 text-white border border-emerald-800 shadow-sm' : 'text-slate-700 hover:bg-emerald-50 hover:text-emerald-900 border border-transparent' }}"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z" />
                        </svg>
                        Platform overview
                    </a>

                    <div class="px-3 pt-3 pb-0.5 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-400">People &amp; access</div>
                    <a
                        href="{{ route('superadmin.users.index') }}" data-turbo-frame="superadmin-main"
                        data-turbo-frame="superadmin-main"
                        class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition
                            {{ request()->routeIs('superadmin.users.*') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        People
                    </a>

                    <a href="{{ route('superadmin.access_approvals') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('superadmin.access_approvals') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6M7 4h10a2 2 0 012 2v12a2 2 0 01-2 2H7a2 2 0 01-2-2V6a2 2 0 012-2z" /></svg>
                        Access approvals
                    </a>
                    <a href="{{ route('superadmin.roles_permissions') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('superadmin.roles_permissions') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z" /></svg>
                        Roles & permissions
                    </a>
                    <div class="px-3 pt-3 pb-0.5 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-400">Platform communication</div>
                    <a href="{{ route('superadmin.communications') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('superadmin.communications*') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}"><span aria-hidden="true">✉</span> Communications</a>
                    <a href="{{ route('superadmin.sms_wallets') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('superadmin.sms_wallets*') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}"><span aria-hidden="true">💳</span> SMS wallets</a>
                    <a href="{{ route('superadmin.integration_health') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('superadmin.integration_health*') || request()->routeIs('superadmin.webhook_logs*') || request()->routeIs('superadmin.integrations*') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}"><span aria-hidden="true">🔌</span> Integration health</a>
                    <div class="px-3 pt-3 pb-0.5 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-400">Workspace management</div>
                    <a href="{{ route('superadmin.agent_workspaces') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('superadmin.agent_workspaces') || request()->routeIs('superadmin.agent_workspaces.show') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7H4m16 0l-2 12H6L4 7m5 0V5a3 3 0 016 0v2" /></svg>
                        Property workspaces
                    </a>
                    <div class="px-3 pt-3 pb-0.5 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-400">Website &amp; experience</div>
                    <a href="{{ route('superadmin.mobile_navigation') }}" data-turbo-frame="superadmin-main" data-turbo-preload @click="saSidebarOpen = false" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('superadmin.mobile_navigation*') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 3h10a2 2 0 012 2v14a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2zm3 14h4" /></svg>
                        Mobile navigation
                    </a>
                    <a href="{{ route('superadmin.agent_branding') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('superadmin.agent_branding') || request()->routeIs('superadmin.agent_workspaces.branding*') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01" /></svg>
                        Agent branding
                    </a>
                    <a href="{{ route('superadmin.website_content') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('superadmin.website_content*') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}"><span aria-hidden="true">▣</span> Public website content</a>
                    <a href="{{ route('superadmin.testimonials') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('superadmin.testimonials*') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}"><span aria-hidden="true">❝</span> Customer feedback</a>
                    <div class="px-3 pt-3 pb-0.5 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-400">Operations</div>
                    <a href="{{ route('superadmin.audit_trail') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('superadmin.audit_trail') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                        Audit trail
                    </a>
                    <a href="{{ route('superadmin.ops.index') }}" data-turbo="false" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('superadmin.ops.*') && request('tab') !== 'maintenance' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                        Operations console
                    </a>
                    <a href="{{ route('superadmin.maintenance') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('superadmin.ops.*') && request('tab') === 'maintenance' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 4h2l1 3 3 1 2-1 1 2-2 2v3l2 2-1 2-3-1-2 2h-2l-1-3-3-1-2 1-1-2 2-2v-3L4 9l1-2 3 1 2-2z" /></svg>
                        Maintenance
                    </a>

                    <div class="border-t border-slate-200 my-2"></div>
                    
                    <div class="px-4 py-2">
                        <div class="text-xs font-bold text-slate-400 uppercase tracking-widest mb-2">Subscriptions</div>
                    </div>

                    <a href="{{ route('superadmin.financials') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('superadmin.financials*') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3v18h18M7 14l4-4 4 4 6-7" /></svg>
                        Financial overview
                    </a>
                    
                    <a href="{{ route('superadmin.console.packages') }}" data-turbo-frame="_top" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('superadmin.console.packages*') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                        Subscription Packages
                    </a>
                    
                    <a href="{{ route('superadmin.console.subscriptions') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition {{ request()->routeIs('superadmin.console.subscriptions*') ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'text-slate-700 hover:bg-slate-50 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path></svg>
                        Workspace Subscriptions
                    </a>

                    <a
                        href="{{ route('dashboard') }}"
                        class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 border border-transparent transition"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                        </svg>
                        Back to dashboard
                    </a>
                </nav>
            </aside>

            {{-- Sidebar --}}
            <aside
                class="superadmin-sidebar hidden lg:flex flex-col border-r border-slate-200 bg-white text-slate-700 sticky top-0 h-screen min-h-0 overflow-hidden transition-all duration-300 shadow-sm"
                :class="saSidebarDesktopOpen ? 'w-[17rem] min-w-[17rem] max-w-[17rem] opacity-100' : 'w-[4.75rem] min-w-[4.75rem] max-w-[4.75rem] opacity-100'"
                :style="window.matchMedia('(min-width: 1024px)').matches
                    ? (saSidebarDesktopOpen
                        ? 'width: 17rem; min-width: 17rem; max-width: 17rem;'
                        : 'width: 4.75rem; min-width: 4.75rem; max-width: 4.75rem;')
                    : ''"
                :data-collapsed="saSidebarDesktopOpen ? '0' : '1'"
            >
                <div class="h-[4.5rem] px-4 flex items-center justify-between border-b border-slate-200 bg-white">
                    <div class="flex items-center gap-3 sa-collapse-center">
                        <span class="h-10 w-10 rounded-xl bg-emerald-700 text-white flex items-center justify-center font-black shadow-sm">
                            SA
                        </span>
                        <div class="sa-collapse-text leading-tight">
                            <div class="text-sm font-black text-slate-900">{{ $displayName }}</div>
                            <div class="text-xs font-bold text-emerald-700 uppercase tracking-widest">Super Admin</div>
                            <div class="text-[10px] text-slate-500 mt-0.5">Platform control</div>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="inline-flex items-center justify-center rounded-lg p-2 text-slate-500 hover:text-slate-900 hover:bg-slate-100 transition-colors"
                        @click="toggleSaDesktopSidebar()"
                        :title="saSidebarDesktopOpen ? 'Collapse sidebar' : 'Expand sidebar'"
                        :aria-label="saSidebarDesktopOpen ? 'Collapse sidebar' : 'Expand sidebar'"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path x-show="saSidebarDesktopOpen" x-cloak stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                            <path x-show="!saSidebarDesktopOpen" x-cloak stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                        </svg>
                    </button>
                </div>

                <nav class="flex-1 min-h-0 px-3 py-5 space-y-1 overflow-y-auto overscroll-contain">
                    <div class="px-3 pt-1 pb-0.5 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500 sa-collapse-text">Overview</div>
                    <a
                        href="{{ route('superadmin.dashboard') }}" data-turbo-frame="superadmin-main"
                        class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center
                            {{ request()->routeIs('superadmin.dashboard') ? 'bg-emerald-700 text-white border border-emerald-800 shadow-sm' : 'text-slate-700 hover:bg-emerald-50 hover:text-emerald-900 border border-transparent' }}"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z" />
                        </svg>
                        <span class="sa-collapse-text">Platform overview</span>
                    </a>

                    <div class="px-3 pt-3 pb-0.5 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500 sa-collapse-text">People &amp; access</div>
                    <a
                        href="{{ route('superadmin.users.index') }}" data-turbo-frame="superadmin-main"
                        class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center
                            {{ request()->routeIs('superadmin.users.*') ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span class="sa-collapse-text">People</span>
                    </a>

                    <a href="{{ route('superadmin.access_approvals') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center {{ request()->routeIs('superadmin.access_approvals') ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6M7 4h10a2 2 0 012 2v12a2 2 0 01-2 2H7a2 2 0 01-2-2V6a2 2 0 012-2z" /></svg>
                        <span class="sa-collapse-text">Access approvals</span>
                    </a>
                    <a href="{{ route('superadmin.roles_permissions') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center {{ request()->routeIs('superadmin.roles_permissions') ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z" /></svg>
                        <span class="sa-collapse-text">Roles & permissions</span>
                    </a>
                    <div class="px-3 pt-3 pb-0.5 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500 sa-collapse-text">Platform communication</div>
                    <a href="{{ route('superadmin.communications') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center {{ request()->routeIs('superadmin.communications*') ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}"><span class="sa-collapse-text">✉ Communications</span></a>
                    <a href="{{ route('superadmin.sms_wallets') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center {{ request()->routeIs('superadmin.sms_wallets*') ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}"><span class="sa-collapse-text">💳 SMS wallets</span></a>
                    <a href="{{ route('superadmin.integration_health') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center {{ request()->routeIs('superadmin.integration_health*') || request()->routeIs('superadmin.webhook_logs*') || request()->routeIs('superadmin.integrations*') ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}"><span class="sa-collapse-text">🔌 Integration health</span></a>
                    <div class="px-3 pt-3 pb-0.5 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500 sa-collapse-text">Workspace management</div>
                    <a href="{{ route('superadmin.agent_workspaces') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center {{ request()->routeIs('superadmin.agent_workspaces') || request()->routeIs('superadmin.agent_workspaces.show') ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7H4m16 0l-2 12H6L4 7m5 0V5a3 3 0 016 0v2" /></svg>
                        <span class="sa-collapse-text">Property workspaces</span>
                    </a>
                    <div class="px-3 pt-3 pb-0.5 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500 sa-collapse-text">Website &amp; experience</div>
                    <a href="{{ route('superadmin.mobile_navigation') }}" data-turbo-frame="superadmin-main" data-turbo-preload class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center {{ request()->routeIs('superadmin.mobile_navigation*') ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 3h10a2 2 0 012 2v14a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2zm3 14h4" /></svg>
                        <span class="sa-collapse-text">Mobile navigation</span>
                    </a>
                    <a href="{{ route('superadmin.agent_branding') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center {{ request()->routeIs('superadmin.agent_branding') || request()->routeIs('superadmin.agent_workspaces.branding*') ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01" /></svg>
                        <span class="sa-collapse-text">Agent branding</span>
                    </a>
                    <a href="{{ route('superadmin.website_content') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center {{ request()->routeIs('superadmin.website_content*') ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}"><span aria-hidden="true">▣</span><span class="sa-collapse-text">Public website content</span></a>
                    <a href="{{ route('superadmin.testimonials') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center {{ request()->routeIs('superadmin.testimonials*') ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}"><span aria-hidden="true">❝</span><span class="sa-collapse-text">Customer feedback</span></a>
                    <div class="px-3 pt-3 pb-0.5 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500 sa-collapse-text">Operations</div>
                    <a href="{{ route('superadmin.audit_trail') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center {{ request()->routeIs('superadmin.audit_trail') ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                        <span class="sa-collapse-text">Audit trail</span>
                    </a>
                    <a href="{{ route('superadmin.ops.index') }}" data-turbo="false" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center {{ request()->routeIs('superadmin.ops.*') && request('tab') !== 'maintenance' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                        <span class="sa-collapse-text">Operations console</span>
                    </a>
                    <a href="{{ route('superadmin.maintenance') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center {{ request()->routeIs('superadmin.ops.*') && request('tab') === 'maintenance' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 4h2l1 3 3 1 2-1 1 2-2 2v3l2 2-1 2-3-1-2 2h-2l-1-3-3-1-2 1-1-2 2-2v-3L4 9l1-2 3 1 2-2z" /></svg>
                        <span class="sa-collapse-text">Maintenance</span>
                    </a>

                    <div class="border-t border-slate-200 my-2"></div>
                    
                    <div class="px-4 py-2 sa-collapse-text">
                        <div class="text-xs font-bold text-slate-500 uppercase tracking-widest mb-2">Subscriptions</div>
                    </div>

                    <a href="{{ route('superadmin.financials') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center {{ request()->routeIs('superadmin.financials*') ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3v18h18M7 14l4-4 4 4 6-7" /></svg>
                        <span class="sa-collapse-text">Financial overview</span>
                    </a>
                    
                    <a href="{{ route('superadmin.console.packages') }}" data-turbo-frame="_top" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center {{ request()->routeIs('superadmin.console.packages*') ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                        <span class="sa-collapse-text">Subscription Packages</span>
                    </a>
                    
                    <a href="{{ route('superadmin.console.subscriptions') }}" data-turbo-frame="superadmin-main" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition sa-collapse-center {{ request()->routeIs('superadmin.console.subscriptions*') ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent' }}">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path></svg>
                        <span class="sa-collapse-text">Workspace Subscriptions</span>
                    </a>

                    <a
                        href="{{ route('dashboard') }}"
                        class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-100 hover:text-slate-900 border border-transparent transition sa-collapse-center"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                        </svg>
                        <span class="sa-collapse-text">Back to dashboard</span>
                    </a>
                </nav>

                <div class="border-t border-slate-200 px-4 py-4 bg-slate-50">
                    <div class="flex items-center gap-3 sa-collapse-center">
                        <div class="h-10 w-10 overflow-hidden rounded-full bg-emerald-100 border border-emerald-200 flex items-center justify-center font-black text-emerald-800">
                            @if (auth()->check() && filled(auth()->user()->profile_photo_url))
                                <img src="{{ auth()->user()->profile_photo_url }}" alt="" class="h-full w-full object-cover">
                            @else
                                {{ auth()->check() && auth()->user()->name ? mb_substr(auth()->user()->name, 0, 1) : 'U' }}
                            @endif
                        </div>
                        <div class="sa-collapse-text min-w-0">
                            <div class="text-sm font-bold text-slate-900 truncate">{{ auth()->user()->name ?? 'User' }}</div>
                            <div class="text-xs text-slate-500 truncate">{{ auth()->user()->email ?? '' }}</div>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('logout') }}" class="mt-4">
                        @csrf
                        <button class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-100 hover:text-slate-900 transition-colors">
                            <span class="sa-collapse-text">Log out</span>
                        </button>
                    </form>
                </div>
            </aside>

            {{-- Main --}}
            <div class="flex-1 min-w-0 min-h-0 flex flex-col overflow-hidden">
                {{-- Header --}}
                <header class="border-b border-slate-200 bg-white z-20 shrink-0 text-slate-900 shadow-sm">
                    <div class="px-3 sm:px-6 lg:px-8 py-2.5 flex flex-wrap items-center gap-3">
                        <div class="flex items-center gap-2 sm:gap-3 min-w-0 flex-1 basis-[16rem]">
                            <div class="lg:hidden shrink-0">
                                <button
                                    type="button"
                                    class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white p-2.5 text-slate-700 shadow-sm hover:bg-slate-50"
                                    @click="saSidebarOpen = true"
                                    aria-label="Open navigation"
                                >
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" /></svg>
                                </button>
                            </div>
                            <div class="min-w-0">
                                <div class="text-[10px] sm:text-xs font-bold text-emerald-700 uppercase tracking-[0.16em]">Platform administration</div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <div class="text-sm sm:text-lg font-bold text-slate-900 leading-snug break-words" data-open-task-title>{{ $title ?? 'Console' }}</div>
                                    <span class="rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 text-[10px] font-bold text-slate-500">v{{ config('app.version', '1.0.0') }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="ml-auto flex items-center gap-1.5 sm:gap-2 shrink-0">
                            <span class="hidden 2xl:inline-flex rounded-lg bg-slate-50 px-2.5 py-2 text-xs font-semibold text-slate-600" title="Application timezone">{{ now()->format('T') }}</span>
                            <button type="button" @click="openSaSearch()" @keydown.window.prevent.meta.k="openSaSearch()" @keydown.window.prevent.ctrl.k="openSaSearch()" aria-label="Search platform administration" title="Search pages (Ctrl/⌘ K)" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-600 shadow-sm transition hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-800">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8" stroke-width="2"/><path d="m16 16 4.5 4.5" stroke-width="2" stroke-linecap="round"/></svg>
                                <span class="hidden md:inline">Search</span>
                                <kbd class="hidden 2xl:inline rounded border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[10px] font-medium text-slate-400">Ctrl K</kbd>
                            </button>
                            <a href="{{ route('public.home') }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm font-bold text-emerald-800 shadow-sm transition hover:border-emerald-300 hover:bg-emerald-100" aria-label="Open public website in a new tab" title="Open public website">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M3 10.5 12 3l9 7.5M5.5 9v11h13V9M9 20v-6h6v6"/></svg>
                                <span class="hidden sm:inline">Website</span>
                                <svg class="hidden sm:block h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M14 4h6v6m0-6-9 9M18 13v5a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h5"/></svg>
                            </a>
                            <a href="{{ route('superadmin.roles_permissions') }}" data-turbo-frame="superadmin-main" aria-label="System settings" title="System settings" class="hidden sm:inline-flex rounded-xl border border-slate-200 p-2 text-slate-600 hover:bg-slate-50">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M12 8.5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7Z"/><path stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="m19.4 15 .1.1a1.7 1.7 0 0 1-2.4 2.4l-.1-.1a1.7 1.7 0 0 0-2.9 1.2v.2a1.7 1.7 0 0 1-3.4 0v-.2a1.7 1.7 0 0 0-2.9-1.2l-.1.1a1.7 1.7 0 0 1-2.4-2.4l.1-.1a1.7 1.7 0 0 0-1.2-2.9H4a1.7 1.7 0 0 1 0-3.4h.2a1.7 1.7 0 0 0 1.2-2.9l-.1-.1a1.7 1.7 0 0 1 2.4-2.4l.1.1a1.7 1.7 0 0 0 2.9-1.2V2a1.7 1.7 0 0 1 3.4 0v.2a1.7 1.7 0 0 0 2.9 1.2l.1-.1a1.7 1.7 0 0 1 2.4 2.4l-.1.1a1.7 1.7 0 0 0 1.2 2.9h.2a1.7 1.7 0 0 1 0 3.4h-.2a1.7 1.7 0 0 0-1.2 2.9Z"/></svg>
                            </a>
                            @php($saUnreadNotifications = auth()->user()?->unreadNotifications()->latest()->limit(5)->get() ?? collect())
                                <div class="relative">
                                    <button type="button" @click="saNotificationsOpen = !saNotificationsOpen" :aria-expanded="saNotificationsOpen" aria-label="Notifications" title="Notifications" class="relative inline-flex rounded-xl border border-slate-200 p-2 text-slate-600 hover:bg-slate-50">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12h4"/></svg>
                                        @if ($saUnreadNotifications->isNotEmpty())<span class="absolute -right-1 -top-1 min-w-4 rounded-full bg-rose-600 px-1 text-[9px] font-bold leading-4 text-white">{{ $saUnreadNotifications->count() }}</span>@endif
                                    </button>
                                    <div x-show="saNotificationsOpen" x-cloak @click.outside="saNotificationsOpen = false" @keydown.escape.window="saNotificationsOpen = false" class="absolute right-0 z-50 mt-2 w-80 max-w-[calc(100vw-2rem)] overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">
                                        <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                                            <span class="text-sm font-bold text-slate-900">Notifications</span>
                                            <span class="text-xs text-slate-500">{{ $saUnreadNotifications->count() }} unread shown</span>
                                        </div>
                                        @forelse ($saUnreadNotifications as $notification)
                                            <div class="border-b border-slate-100 px-4 py-3 last:border-0">
                                                <p class="text-sm font-semibold text-slate-800">{{ data_get($notification->data, 'title', data_get($notification->data, 'subject', 'System notification')) }}</p>
                                                <p class="mt-1 line-clamp-2 text-xs text-slate-500">{{ data_get($notification->data, 'message', data_get($notification->data, 'body', 'You have a new system notification.')) }}</p>
                                                <p class="mt-1 text-[10px] text-slate-400">{{ $notification->created_at?->diffForHumans() }}</p>
                                            </div>
                                        @empty
                                            <p class="px-4 py-5 text-sm text-slate-500">You’re all caught up.</p>
                                        @endforelse
                                        <a href="{{ route('superadmin.audit_trail') }}" data-turbo-frame="superadmin-main" class="block border-t border-slate-100 px-4 py-3 text-sm font-semibold text-indigo-700 hover:bg-slate-50">Open audit log</a>
                                    </div>
                                </div>

                            <div class="relative">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-2.5 sm:px-3 py-1.5 sm:py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 shadow-sm"
                                    @click="saProfileOpen = !saProfileOpen"
                                    aria-haspopup="menu"
                                    :aria-expanded="saProfileOpen ? 'true' : 'false'"
                                >
                                    <span class="relative inline-flex h-8 w-8 items-center justify-center overflow-hidden rounded-full bg-emerald-100 text-emerald-800 text-xs font-black">
                                        @if (auth()->check() && filled(auth()->user()->profile_photo_url))
                                            <img src="{{ auth()->user()->profile_photo_url }}" alt="" class="absolute inset-0 h-full w-full object-cover">
                                        @else
                                            {{ auth()->check() && auth()->user()->name ? mb_substr(auth()->user()->name, 0, 1) : 'U' }}
                                        @endif
                                        <span class="absolute bottom-0 right-0 h-2.5 w-2.5 rounded-full border-2 border-white bg-emerald-500" title="Online"></span>
                                    </span>
                                    <span class="hidden sm:flex sm:max-w-[10rem] sm:flex-col sm:items-start sm:leading-tight">
                                        <span class="max-w-full truncate">{{ auth()->user()->name ?? 'User' }}</span>
                                        <span class="max-w-full truncate text-[10px] font-normal text-slate-500">{{ auth()->user()->email ?? '' }}</span>
                                    </span>
                                    <svg class="h-4 w-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                    </svg>
                                </button>

                                <div
                                    x-show="saProfileOpen"
                                    x-cloak
                                    @click.outside="saProfileOpen = false"
                                    @keydown.escape.window="saProfileOpen = false"
                                    class="absolute right-0 mt-2 w-56 rounded-xl border border-slate-200 bg-white shadow-lg z-50 overflow-hidden"
                                    role="menu"
                                >
                                    <div class="px-4 py-3 border-b border-slate-100">
                                        <p class="text-sm font-semibold text-slate-900 truncate">{{ auth()->user()->name ?? 'User' }}</p>
                                        <p class="text-xs text-slate-500 truncate">{{ auth()->user()->email ?? '' }}</p>
                                    </div>
                                    <a
                                        href="{{ route('profile.edit') }}"
                                        data-turbo="false"
                                        class="block px-4 py-2.5 text-sm text-slate-700 hover:bg-slate-50"
                                        role="menuitem"
                                        @click="saProfileOpen = false"
                                    >
                                        My profile
                                    </a>
                                    <a
                                        href="{{ route('module.switch', ['module' => 'property']) }}"
                                        data-staff-module-switch="1"
                                        class="flex items-center gap-2 px-4 py-2.5 text-sm text-slate-700 hover:bg-slate-50"
                                        role="menuitem"
                                        @click="saProfileOpen = false"
                                    >
                                        <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M3 10.5 12 3l9 7.5M5.5 9v11h13V9M9 20v-6h6v6" /></svg>
                                        Property workspace
                                    </a>
                                    <form method="POST" action="{{ route('logout') }}" class="border-t border-slate-100">
                                        @csrf
                                        <button type="submit" class="w-full text-left px-4 py-2.5 text-sm font-medium text-rose-700 hover:bg-rose-50">
                                            Log out
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </header>

                <div x-show="saSearchOpen" x-cloak @click.self="saSearchOpen = false" @keydown.escape.window="saSearchOpen = false" class="fixed inset-0 z-[100] flex items-start justify-center bg-slate-950/40 px-4 pt-[12vh] backdrop-blur-sm" role="dialog" aria-modal="true" aria-label="Search platform administration">
                    <section class="w-full max-w-xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                        <div class="flex items-center gap-3 border-b border-slate-100 px-4 py-3 sm:px-5">
                            <svg class="h-5 w-5 shrink-0 text-emerald-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8" stroke-width="2"/><path d="m16 16 4.5 4.5" stroke-width="2" stroke-linecap="round"/></svg>
                            <input x-ref="saSearchInput" x-model="saSearchQuery" @keydown.escape="saSearchOpen = false" type="search" placeholder="Search admin pages…" class="min-w-0 flex-1 border-0 bg-transparent py-2 text-base text-slate-900 outline-none ring-0 placeholder:text-slate-400 focus:border-0 focus:outline-none focus:ring-0" autocomplete="off">
                            <kbd class="rounded-md border border-slate-200 bg-slate-50 px-2 py-1 text-[10px] font-semibold text-slate-500">ESC</kbd>
                        </div>
                        <div class="max-h-[55vh] overflow-y-auto p-2">
                            <template x-for="(item, index) in saSearchResults" :key="item.href + index">
                                <a :href="item.href" :data-turbo-frame="item.frame || null" @click="saSearchOpen = false" class="flex items-center gap-3 rounded-xl px-3 py-3 text-sm font-semibold text-slate-700 transition hover:bg-emerald-50 hover:text-emerald-900 focus:bg-emerald-50 focus:outline-none">
                                    <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-emerald-50 text-emerald-700"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M4 5h16M4 12h16M4 19h16"/></svg></span>
                                    <span x-text="item.label"></span>
                                    <svg class="ml-auto h-4 w-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6"/></svg>
                                </a>
                            </template>
                            <p x-show="saSearchResults.length === 0" class="px-3 py-8 text-center text-sm text-slate-500">No admin pages match that search.</p>
                        </div>
                        <div class="flex items-center justify-between border-t border-slate-100 bg-slate-50/70 px-4 py-2.5 text-[11px] text-slate-500"><span>Search platform administration pages</span><span>Choose a result to open it</span></div>
                    </section>
                </div>

                @include('layouts.partials.open-tasks', ['openTasksScope' => 'superadmin', 'openTasksFrame' => ''])

                {{-- Content --}}
                <main class="relative flex-1 min-w-0 min-h-0 overflow-y-auto overflow-x-hidden overscroll-x-contain px-4 sm:px-5 lg:px-6 py-3 bg-[#F1F5F9]">
                    <div id="superadmin-frame-loading" class="absolute inset-0 z-40 hidden items-center justify-center bg-slate-900/15 p-4 backdrop-blur-[2px]" role="status" aria-live="polite" aria-atomic="true">
                        <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-white/95 px-5 py-4 shadow-xl">
                            <svg class="h-6 w-6 shrink-0 animate-spin text-emerald-700" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                            </svg>
                            <span class="grid gap-0.5 text-left">
                                <strong class="text-sm font-semibold text-slate-900">Loading workspace</strong>
                                <span class="text-xs text-slate-500">Please wait while this view loads.</span>
                            </span>
                        </div>
                    </div>
                    <turbo-frame id="superadmin-main" class="block min-h-full">
                        <x-swal-flash />
                        @yield('content')
                    </turbo-frame>
                </main>

                {{-- Footer --}}
                <footer class="border-t border-slate-200 bg-white shrink-0">
                    <div class="px-4 sm:px-6 lg:px-8 py-3 text-xs text-slate-500 flex flex-col gap-1.5 sm:flex-row sm:items-center sm:justify-between sm:gap-3">
                        <span class="break-words">© {{ date('Y') }} {{ $displayName }}</span>
                        <span class="flex flex-wrap items-center gap-x-3 gap-y-1 font-medium text-slate-500">
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-2 py-1">
                                <span class="h-1.5 w-1.5 rounded-full {{ app()->environment('production') ? 'bg-emerald-500' : 'bg-amber-500' }}" aria-hidden="true"></span>
                                {{ app()->environment('production') ? 'Production' : ucfirst(app()->environment()) }}
                            </span>
                            <span>Version {{ config('app.version', '1.0.0') }}</span>
                            <span class="text-slate-400">Platform administration</span>
                        </span>
                    </div>
                </footer>
            </div>
        </div>
        @include('layouts.partials.mobile-filter-collapse')
        @include('layouts.partials.module-chooser-frame-escape')
        @include('layouts.partials.workspace-palette-turbo-sync')
    </body>
</html>

