<x-property-layout>
    <x-slot name="header">Branding</x-slot>
    @php $isSuperAdmin = (bool) (auth()->user()->is_super_admin ?? false); @endphp

    <x-property.page
        title="Branding"
        subtitle="Set company identity, favicon, public website domain, and contact details."
    >
        @include('property.agent.settings.partials.subnav', ['active' => 'property.settings.branding'])
        @unless ($isSuperAdmin)
            <div class="mb-4 flex flex-wrap gap-2">
                <a href="{{ route('property.settings.api_tokens') }}" class="inline-flex rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800">Manage API access</a>
                <a href="{{ route('property.settings.region') }}" class="inline-flex rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800">Country and region</a>
            </div>
        @endunless

        @if ($isSuperAdmin && ! empty($brandingEditorAgentUserId ?? null))
            <p class="mb-4 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900 dark:border-blue-800 dark:bg-blue-950/40 dark:text-blue-100">
                {{ __('You are editing the branding used on the login page and agent workspace for this deployment.') }}
                <a href="{{ route('superadmin.agent_branding') }}" class="mt-1 block font-semibold underline">{{ __('To set branding for a specific agent without impersonating, use Super Admin → Agent branding.') }}</a>
            </p>
        @elseif ($isSuperAdmin)
            <p class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                {{ __('This screen edits platform/login branding only.') }}
                <a href="{{ route('superadmin.agent_branding') }}" class="mt-1 block font-semibold underline">{{ __('Select an agent under Super Admin → Agent branding to set their workspace logo and details.') }}</a>
            </p>
        @endif
        <div class="space-y-4">
        @include('property.agent.settings.branding.form')

            @if (trim((string) ($publicWebsiteDomain ?? '')) !== '')
                <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-5 shadow-sm lg:col-start-2">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Custom domain connection</h2>
                            <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">{{ $publicWebsiteDomain }}</p>
                        </div>
                        @if (trim((string) ($customDomainVerifiedAt ?? '')) !== '')
                            @if ($customDomainEligible ?? false)
                                <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200">DNS verified</span>
                            @elseif (! ($customDomainPlanEligible ?? false))
                                <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-200">Plan upgrade required</span>
                            @else
                                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700 dark:bg-slate-700 dark:text-slate-200">Add-on inactive</span>
                            @endif
                        @elseif (trim((string) ($customDomainVerificationToken ?? '')) !== '')
                            <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-200">Awaiting DNS verification</span>
                        @else
                            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700 dark:bg-slate-700 dark:text-slate-200">Existing mapping</span>
                        @endif
                    </div>

                    <dl class="mt-4 space-y-3 text-xs">
                        <div>
                            <dt class="font-semibold text-slate-700 dark:text-slate-200">CNAME record</dt>
                            <dd class="mt-1 break-all text-slate-600 dark:text-slate-300"><code>{{ $publicWebsiteDomain }}</code> → <code>{{ $customDomainCnameTarget ?: 'Set PROPERTY_CUSTOM_DOMAIN_CNAME_TARGET on the server' }}</code></dd>
                        </div>
                        @if (trim((string) ($customDomainVerificationToken ?? '')) !== '')
                            <div>
                                <dt class="font-semibold text-slate-700 dark:text-slate-200">Ownership TXT record</dt>
                                <dd class="mt-1 break-all text-slate-600 dark:text-slate-300"><code>_property-verification.{{ $publicWebsiteDomain }}</code> = <code>{{ $customDomainVerificationToken }}</code></dd>
                            </div>
                        @endif
                    </dl>

                    @if (trim((string) ($customDomainVerificationToken ?? '')) !== '')
                        <form method="post" action="{{ route('property.settings.branding.domain.verify') }}" class="mt-4">
                            @csrf
                            <button type="submit" @disabled(!($customDomainEligible ?? false)) class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-50">Check DNS records</button>
                            @if (! ($customDomainPlanEligible ?? false))
                                <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Upgrade to Professional or Enterprise, then contact the platform team to purchase and activate the custom-domain setup add-on.</p>
                            @elseif (! ($customDomainAddonEnabled ?? false))
                                <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">The platform team must activate the custom-domain add-on after setup payment.</p>
                            @elseif (trim((string) ($customDomainVerifiedAt ?? '')) !== '')
                                <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">DNS ownership is confirmed. HTTPS still needs to be enabled at the hosting edge.</p>
                            @endif
                        </form>
                    @endif
                </div>
            @endif
        </div>

        <div class="mt-6">
            <a href="{{ route('property.settings.index') }}" class="text-sm font-medium text-blue-600 dark:text-blue-400 hover:underline">← Back to settings</a>
        </div>
    </x-property.page>
</x-property-layout>

