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
        <div class="grid gap-6 lg:grid-cols-2">
            <form method="post" action="{{ route('property.settings.branding.store') }}" enctype="multipart/form-data" class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-5 shadow-sm space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Company name</label>
                    <input type="text" name="company_name" value="{{ old('company_name', $companyName) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="e.g. Acme Properties Ltd" />
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Shown on the public website, login page, invoices, and portal.</p>
                    @error('company_name')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Company tagline / slogan</label>
                    <input type="text" name="company_tagline" maxlength="180" value="{{ old('company_tagline', $companyTagline ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Trusted property managers in Nakuru" />
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Used on public pages and branded sign-in screens.</p>
                    @error('company_tagline')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div class="rounded-xl border border-teal-200 bg-teal-50/60 p-4 dark:border-teal-900 dark:bg-teal-950/20">
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-200">Document header note</label>
                    <textarea name="document_header_note" rows="2" maxlength="500" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900" placeholder="Optional line below your company contact details">{{ old('document_header_note', $documentHeaderNote ?? '') }}</textarea>
                    <p class="mt-1 text-xs text-slate-600 dark:text-slate-400">Appears below the company name and contacts on invoices, receipts, lease agreements, notices, payslips, and statements.</p>
                    @error('document_header_note')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>

                @include('property.agent.settings.partials.brand_palette_field')

                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Portal color theme</label>
                    <select name="portal_color_theme" class="mt-1 w-full min-h-[44px] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                        <option value="light" @selected(old('portal_color_theme', $portalColorTheme ?? 'light') === 'light')>Light (default)</option>
                        <option value="dark" @selected(old('portal_color_theme', $portalColorTheme ?? 'light') === 'dark')>Dark</option>
                    </select>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Controls the property portal appearance for this workspace. This does not follow each user&apos;s browser theme.</p>
                    @error('portal_color_theme')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Default public website address</label>
                    <input type="text" name="public_workspace_slug" value="{{ old('public_workspace_slug', $publicWorkspaceSlug ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="e.g. agency-name" pattern="[a-zA-Z0-9]+(-[a-zA-Z0-9]+)*" maxlength="48" />
                    @if (($publicBaseDomain ?? '') !== '')
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Your standard website will use <span class="font-semibold text-slate-700 dark:text-slate-200">{{ old('public_workspace_slug', $publicWorkspaceSlug ?: 'your-agency') }}.{{ $publicBaseDomain }}</span>. Wildcard DNS and HTTPS must be configured for the platform host.</p>
                    @else
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Choose the subdomain visitors will use for your standard public website.</p>
                    @endif
                    @error('public_workspace_slug')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div class="rounded-xl border border-slate-200 dark:border-slate-700 p-4">
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Custom client subdomain <span class="font-normal">(premium add-on)</span></label>
                    <input type="text" name="public_website_domain" value="{{ old('public_website_domain', $publicWebsiteDomain ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="portal.youragency.co.ke" autocomplete="off" />
                    <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Use a subdomain such as <span class="font-medium">portal.youragency.co.ke</span>. Root domains are not accepted. Available on Professional and Enterprise plans, plus a separate setup fee.</p>
                    @error('public_website_domain')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Upload logo</label>
                    <input type="file" name="company_logo" accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml" class="mt-1 block w-full text-sm text-slate-600 dark:text-slate-300 file:mr-2 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 dark:file:bg-slate-800" />
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Recommended: optimized PNG/JPG/WebP, maximum 5MB.</p>
                    @error('company_logo')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Logo URL (optional)</label>
                    <input type="text" name="company_logo_url" value="{{ old('company_logo_url', $companyLogoUrl) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="https://example.com/logo.png or /storage/property/branding/logo.png" />
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Used only if no new file is uploaded in this save.</p>
                    @error('company_logo_url')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                    <input type="checkbox" name="remove_logo" value="1" />
                    Remove current logo
                </label>

                <div class="pt-2 border-t border-slate-200 dark:border-slate-700">
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Upload favicon</label>
                    <input type="file" name="site_favicon" accept="image/png,image/x-icon,image/vnd.microsoft.icon,image/svg+xml" class="mt-1 block w-full text-sm text-slate-600 dark:text-slate-300 file:mr-2 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 dark:file:bg-slate-800" />
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Best size: 32×32 or 48×48 icon. Maximum 512KB.</p>
                    @error('site_favicon')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Favicon URL (optional)</label>
                    <input type="text" name="site_favicon_url" value="{{ old('site_favicon_url', $siteFaviconUrl) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="https://example.com/favicon.ico or /storage/property/branding/favicon.png" />
                    @error('site_favicon_url')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div class="rounded-xl border border-slate-200 dark:border-slate-700 p-4 space-y-2">
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Official stamp / signature (PNG)</label>
                    <input type="file" name="official_stamp" accept="image/png" class="mt-1 block w-full text-sm text-slate-600 dark:text-slate-300 file:mr-2 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 dark:file:bg-slate-800" />
                    <p class="text-xs text-slate-500 dark:text-slate-400">Transparent PNG, maximum 2MB. Available to branded PDF documents.</p>
                    @if (!empty($officialStampUrl))<img src="{{ $officialStampUrl }}" alt="Current official stamp" class="h-16 max-w-48 object-contain border rounded bg-white p-1">@endif
                    <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200"><input type="checkbox" name="remove_stamp" value="1" /> Remove current stamp</label>
                    @error('official_stamp')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                    <input type="checkbox" name="remove_favicon" value="1" />
                    Remove current favicon
                </label>

                <div class="pt-2 border-t border-slate-200 dark:border-slate-700 space-y-3">
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Public contact details</h3>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Primary email</label>
                        <input type="email" name="contact_email_primary" value="{{ old('contact_email_primary', $contactEmailPrimary) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                        @error('contact_email_primary')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Support email</label>
                        <input type="email" name="contact_email_support" value="{{ old('contact_email_support', $contactEmailSupport) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                        @error('contact_email_support')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Phone</label>
                            <input type="text" name="contact_phone" value="{{ old('contact_phone', $contactPhone) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                            @error('contact_phone')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">WhatsApp number</label>
                            <input type="text" name="contact_whatsapp" value="{{ old('contact_whatsapp', $contactWhatsapp) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="e.g. +254712345678" />
                            @error('contact_whatsapp')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Address</label>
                        <textarea name="contact_address" rows="2" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">{{ old('contact_address', $contactAddress) }}</textarea>
                        @error('contact_address')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Registration number</label>
                        <input type="text" name="contact_reg_no" value="{{ old('contact_reg_no', $contactRegNo) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                        @error('contact_reg_no')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">KRA PIN</label>
                        <input type="text" name="contact_kra_pin" value="{{ old('contact_kra_pin', $contactKraPin) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" autocomplete="off" />
                        @error('contact_kra_pin')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">EARB registration (optional)</label>
                            <input type="text" name="contact_earb_no" value="{{ old('contact_earb_no', $contactEarbNo) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                            @error('contact_earb_no')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">BORAQS registration (optional)</label>
                            <input type="text" name="contact_boraqs_no" value="{{ old('contact_boraqs_no', $contactBoraqsNo) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                            @error('contact_boraqs_no')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Map embed URL</label>
                        <input type="url" name="contact_map_embed_url" value="{{ old('contact_map_embed_url', $contactMapEmbedUrl) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                        @error('contact_map_embed_url')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-200 dark:border-slate-700 space-y-3">
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Document footer & social links</h3>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Document footer note / payment instructions</label>
                        <textarea name="footer_note" rows="3" maxlength="1000" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Payment instructions, accepted channels, or a short standard note">{{ old('footer_note', $footerNote ?? '') }}</textarea>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Printed at the bottom of invoices, receipts, lease agreements, notices, payslips, and statements.</p>
                        @error('footer_note')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @php $socialValues = ['facebook' => $socialFacebook ?? '', 'instagram' => $socialInstagram ?? '', 'linkedin' => $socialLinkedin ?? '', 'x' => $socialX ?? '', 'tiktok' => $socialTiktok ?? '']; @endphp
                        @foreach (['facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'x' => 'X', 'tiktok' => 'TikTok'] as $network => $label)
                            <div>
                                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">{{ $label }} URL</label>
                                <input type="url" name="social_{{ $network }}" value="{{ old('social_'.$network, $socialValues[$network]) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="https://" />
                                @error('social_'.$network)<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="sticky bottom-0 z-20 -mx-5 -mb-5 mt-4 flex items-center justify-between gap-3 border-t border-slate-200 bg-white/95 px-5 py-3 backdrop-blur dark:border-slate-700 dark:bg-gray-900/95">
                    <span class="text-xs text-slate-500 dark:text-slate-400">Changes take effect after saving.</span>
                    <button type="submit" class="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow hover:bg-blue-700">Save branding</button>
                </div>
            </form>

            <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-5 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Document header and footer preview</h2>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Save your changes, then preview a real invoice, receipt, lease, notice, payslip, or statement.</p>

                <div class="mt-4 rounded-xl border border-slate-200 dark:border-slate-700 p-4">
                    <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ $companyName !== '' ? $companyName : 'Company name not set' }}</p>
                    @if (filled(old('document_header_note', $documentHeaderNote ?? '')))<p class="mt-1 whitespace-pre-line text-xs text-slate-600">{{ old('document_header_note', $documentHeaderNote ?? '') }}</p>@endif
                    <div class="mt-4 border-t border-slate-200 pt-3 text-xs text-slate-600 dark:border-slate-700">
                        <span class="font-semibold uppercase tracking-wide text-slate-400">Sample document footer</span>
                        <p class="mt-1 whitespace-pre-line">{{ old('footer_note', $footerNote ?? '') ?: 'Your footer note or payment instructions will appear here.' }}</p>
                    </div>
                    @if ($companyLogoUrl)
                        <img src="{{ $companyLogoUrl }}" alt="Company logo" class="mt-3 h-16 w-auto object-contain rounded border border-slate-200 dark:border-slate-700 bg-white p-1" />
                    @else
                        <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">No logo configured yet.</p>
                    @endif
                    @if ($siteFaviconUrl)
                        <div class="mt-3 flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                            <img src="{{ $siteFaviconUrl }}" alt="Favicon" class="h-5 w-5 rounded-sm border border-slate-200 dark:border-slate-700 bg-white p-0.5" />
                            <span>Favicon configured</span>
                        </div>
                    @endif
                </div>
            </div>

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

