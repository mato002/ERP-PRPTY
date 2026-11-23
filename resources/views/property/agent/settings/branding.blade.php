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

        @if ($isSuperAdmin)
            <form method="get" action="{{ route('property.settings.branding') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-xl border border-blue-200 bg-blue-50 p-4 dark:border-blue-800 dark:bg-blue-950/40">
                <div class="min-w-[240px] flex-1">
                    <label for="branding_agent_id" class="block text-xs font-semibold text-blue-950 dark:text-blue-100">Edit agency branding</label>
                    <select id="branding_agent_id" name="branding_agent_id" class="mt-1 w-full rounded-lg border border-blue-200 bg-white px-3 py-2 text-sm text-slate-800 dark:border-blue-700 dark:bg-gray-900 dark:text-slate-100">
                        <option value="">Platform / login branding</option>
                        @foreach (($brandingAgents ?? collect()) as $brandingOption)
                            <option value="{{ $brandingOption->id }}" @selected((int) ($brandingEditorAgentUserId ?? 0) === (int) $brandingOption->id)>{{ $brandingOption->name }} — {{ $brandingOption->email }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800">Load branding</button>
                @if (! empty($brandingEditorAgentUserId ?? null))
                    <p class="w-full text-xs text-blue-900 dark:text-blue-100">Editing the selected agency’s workspace branding. Changes are saved to that agency.</p>
                @else
                    <p class="w-full text-xs text-blue-900 dark:text-blue-100">Select an agency to edit its branding here, or leave platform/login branding selected.</p>
                @endif
            </form>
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
                            @if ($isSuperAdmin)
                                <input type="hidden" name="branding_agent_id" value="{{ $brandingEditorAgentUserId ?? '' }}" />
                            @endif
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

