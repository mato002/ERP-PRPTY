<?php

namespace App\Support\Property;

use App\Models\PropertyPortalSetting;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PropertyWorkspaceBranding
{
    /** @var list<string> */
    public const KEYS = [
        'company_name',
        'company_tagline',
        'document_header_note',
        'company_logo_url',
        'official_stamp_url',
        'site_favicon_url',
        'footer_note',
        'social_facebook',
        'social_instagram',
        'social_linkedin',
        'social_x',
        'social_tiktok',
        'public_website_domain',
        'public_workspace_slug',
        'custom_domain_verification_token',
        'custom_domain_verified_at',
        'custom_domain_addon_enabled',
        'contact_email_primary',
        'contact_email_support',
        'contact_phone',
        'contact_whatsapp',
        'contact_address',
        'contact_reg_no',
        'contact_kra_pin',
        'contact_earb_no',
        'contact_boraqs_no',
        'contact_map_embed_url',
        'portal_color_theme',
        'brand_palette',
        'branding',
    ];

    public static function isBrandingKey(string $key): bool
    {
        return in_array($key, self::KEYS, true);
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (! self::isBrandingKey($key)) {
            return PropertyPortalSetting::getGlobalValue($key, $default);
        }

        $agentUserId = self::resolveViewerAgentUserId();
        if ($agentUserId !== null) {
            $scoped = self::readScopedValue($key, $agentUserId);
            if ($scoped !== null && $scoped !== '') {
                return $scoped;
            }
        }

        if ($agentUserId === null) {
            return $default ?? config('app.name', 'Property Platform');
        }

        return $default ?? config('app.name', 'Property ERP');
    }

    public static function set(string $key, ?string $value, ?int $agentUserId = null): void
    {
        if (! Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
            PropertyPortalSetting::setGlobalValue($key, $value);

            return;
        }

        $agentUserId = $agentUserId ?? self::storeAgentUserId();

        PropertyPortalSetting::query()->updateOrCreate(
            [
                'agent_user_id' => $agentUserId,
                'key' => $key,
            ],
            ['value' => $value]
        );
    }

    /**
     * Agent user id whose branding the current viewer should see.
     * Null = platform operator (super admin) — not an agent workspace.
     */
    public static function resolveViewerAgentUserId(?User $user = null): ?int
    {
        $user = $user ?? Auth::user();
        if (! $user instanceof User) {
            return null;
        }

        if (($user->is_super_admin ?? false) === true) {
            return null;
        }

        $role = strtolower(trim((string) ($user->property_portal_role ?? '')));

        if ($role === 'agent') {
            return \App\Models\Concerns\AgentWorkspaceScope::currentAgentUserId() ?? (int) $user->id;
        }

        if ($role === 'tenant') {
            return self::tenantAgentUserId($user);
        }

        if ($role === 'landlord') {
            return self::landlordAgentUserId($user);
        }

        return null;
    }

    /** User id to stamp when saving branding from Settings. */
    public static function storeAgentUserId(?User $user = null): ?int
    {
        $user = $user ?? Auth::user();
        if (! $user instanceof User) {
            return null;
        }

        if (strtolower(trim((string) ($user->property_portal_role ?? ''))) === 'agent') {
            return (int) $user->id;
        }

        return null;
    }

    /**
     * Agent workspace whose branding the Settings → Branding form should load and save.
     */
    public static function settingsEditorAgentUserId(?User $user = null): ?int
    {
        $user = $user ?? Auth::user();
        if (! $user instanceof User) {
            return null;
        }

        $agentUserId = self::storeAgentUserId($user);
        if ($agentUserId !== null) {
            return $agentUserId;
        }

        if (($user->is_super_admin ?? false) === true) {
            if (request()->has('branding_agent_id')) {
                $selectedAgentId = (int) request()->input('branding_agent_id', 0);
                if ($selectedAgentId <= 0) {
                    return null;
                }

                $selectedAgentId = (int) User::query()
                    ->whereKey($selectedAgentId)
                    ->where('property_portal_role', 'agent')
                    ->value('id');

                return $selectedAgentId > 0 ? $selectedAgentId : null;
            }

            return self::loginBrandingAgentUserId();
        }

        return null;
    }

    public static function getForSettings(string $key, ?string $default = ''): ?string
    {
        if (! self::isBrandingKey($key)) {
            return PropertyPortalSetting::getGlobalValue($key, $default);
        }

        $agentUserId = self::settingsEditorAgentUserId();
        if ($agentUserId !== null) {
            $scoped = self::readScopedValue($key, $agentUserId);
            if ($scoped !== null && $scoped !== '') {
                return $scoped;
            }
        }

        $global = PropertyPortalSetting::getGlobalValue($key);
        if ($global !== null && $global !== '') {
            return $global;
        }

        return $default;
    }

    /**
     * Read branding for a specific agent workspace (Super Admin editing without impersonation).
     */
    public static function getForAgent(string $key, int $agentUserId, ?string $default = ''): ?string
    {
        if ($agentUserId <= 0) {
            return $default;
        }

        if (! self::isBrandingKey($key)) {
            return PropertyPortalSetting::getGlobalValue($key, $default);
        }

        $scoped = self::readScopedValue($key, $agentUserId);
        if ($scoped !== null && $scoped !== '') {
            return $scoped;
        }

        return $default;
    }

    public static function setForSettings(string $key, ?string $value, ?User $user = null): void
    {
        if (! self::isBrandingKey($key)) {
            PropertyPortalSetting::setGlobalValue($key, $value);

            return;
        }

        $user = $user ?? Auth::user();
        $agentUserId = self::settingsEditorAgentUserId($user);

        if ($agentUserId !== null) {
            self::set($key, $value, $agentUserId);

            return;
        }

        if ($user instanceof User && ($user->is_super_admin ?? false) === true) {
            PropertyPortalSetting::setGlobalValue($key, $value);

            return;
        }

        self::set($key, $value);
    }

    public static function canEditSettingsBranding(?User $user = null): bool
    {
        $user = $user ?? Auth::user();
        if (! $user instanceof User) {
            return false;
        }

        if (self::settingsEditorAgentUserId($user) !== null) {
            return true;
        }

        return ($user->is_super_admin ?? false) === true;
    }

    public static function cacheScopeKey(): string
    {
        return (string) (self::resolveViewerAgentUserId() ?? 'platform');
    }

    /**
     * Branding for unauthenticated pages (staff login, password reset, etc.).
     * Resolve a workspace from the current host first, then use the explicit login
     * workspace fallback. Shared platform hosts use global branding when neither
     * source identifies an agent.
     */
    public static function forGuestPage(string $key, ?string $default = null): ?string
    {
        if (! self::isBrandingKey($key)) {
            return PropertyPortalSetting::getGlobalValue($key, $default);
        }

        $loginAgentUserId = self::resolvePublicSiteAgentUserId();
        if ($loginAgentUserId !== null) {
            $scoped = self::readScopedValue($key, $loginAgentUserId);
            if ($scoped !== null && $scoped !== '') {
                return $scoped;
            }
        }

        $global = PropertyPortalSetting::getGlobalValue($key);
        if ($global !== null && $global !== '') {
            return $global;
        }

        if ($key === 'company_name') {
            return $default ?? config('app.name', 'Property Platform');
        }

        return $default;
    }

    /**
     * Branding for the public marketing site (unauthenticated).
     * Resolves tenant from request host → agent-scoped settings → global → APP_NAME.
     */
    public static function forPublicSite(string $key, ?string $default = null): ?string
    {
        if (! self::isBrandingKey($key)) {
            return PropertyPortalSetting::getGlobalValue($key, $default);
        }

        if ($key === 'public_website_domain') {
            return self::readPublicWebsiteDomainForAgent(self::resolvePublicSiteAgentUserId());
        }

        $agentUserId = self::resolvePublicSiteAgentUserId();
        if ($agentUserId !== null) {
            $scoped = self::readScopedValue($key, $agentUserId);
            if ($scoped !== null && $scoped !== '') {
                return $scoped;
            }
        }

        $global = PropertyPortalSetting::getGlobalValue($key);
        if ($global !== null && $global !== '') {
            return $global;
        }

        if ($key === 'company_name') {
            return $default ?? config('app.name', 'Property Platform');
        }

        return $default;
    }

    /**
     * @return array{
     *     company_name: string,
     *     company_logo_url: string,
     *     site_favicon_url: string,
     *     contact_email_primary: string,
     *     contact_email_support: string,
     *     contact_phone: string,
     *     contact_whatsapp: string,
     *     contact_address: string,
     *     contact_reg_no: string,
     *     contact_map_embed_url: string,
     *     public_site_agent_user_id: int|null
     * }
     */
    public static function publicSiteSnapshot(?string $defaultCompanyName = null): array
    {
        $agentUserId = self::resolvePublicSiteAgentUserId();
        $fallbackCompanyName = $defaultCompanyName ?? config('app.name', 'Property Platform');
        $companyName = $agentUserId === null && filled($defaultCompanyName)
            ? $defaultCompanyName
            : (self::forPublicSite('company_name', $fallbackCompanyName) ?? $fallbackCompanyName);

        return [
            'company_name' => (string) $companyName,
            'company_tagline' => (string) (self::forPublicSite('company_tagline', '') ?? ''),
            'company_logo_url' => self::resolveAssetUrl((string) (self::forPublicSite('company_logo_url', '') ?? '')),
            'site_favicon_url' => self::resolveAssetUrl((string) (self::forPublicSite('site_favicon_url', '') ?? '')),
            'contact_email_primary' => (string) (self::forPublicSite('contact_email_primary', '') ?? ''),
            'contact_email_support' => (string) (self::forPublicSite('contact_email_support', '') ?? ''),
            'contact_phone' => (string) (self::forPublicSite('contact_phone', '') ?? ''),
            'contact_whatsapp' => (string) (self::forPublicSite('contact_whatsapp', '') ?? ''),
            'contact_address' => (string) (self::forPublicSite('contact_address', '') ?? ''),
            'contact_reg_no' => (string) (self::forPublicSite('contact_reg_no', '') ?? ''),
            'contact_map_embed_url' => (string) (self::forPublicSite('contact_map_embed_url', '') ?? ''),
            'social_facebook' => (string) (self::forPublicSite('social_facebook', '') ?? ''),
            'social_instagram' => (string) (self::forPublicSite('social_instagram', '') ?? ''),
            'social_linkedin' => (string) (self::forPublicSite('social_linkedin', '') ?? ''),
            'social_x' => (string) (self::forPublicSite('social_x', '') ?? ''),
            'social_tiktok' => (string) (self::forPublicSite('social_tiktok', '') ?? ''),
            'public_site_agent_user_id' => $agentUserId,
        ];
    }

    /**
     * WhatsApp wa.me digits. Falls back to the public phone when WhatsApp is empty.
     */
    public static function whatsappDigitsForWeb(?string $whatsapp = null, ?string $phone = null): string
    {
        $raw = trim((string) $whatsapp);
        if ($raw === '') {
            $raw = trim((string) $phone);
        }

        return self::normalizeKenyanMobileDigits($raw);
    }

    public static function normalizeKenyanMobileDigits(string $value): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($digits, '254') && strlen($digits) >= 12) {
            return $digits;
        }

        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            return '254'.substr($digits, 1);
        }

        if (strlen($digits) === 9 && str_starts_with($digits, '7')) {
            return '254'.$digits;
        }

        return $digits;
    }

    /**
     * Branding for receipts, prints, PDF exports, and browser print letterheads.
     * Prefers the viewing agent's workspace, then Settings branding / login tenant, then global.
     *
     * @param  int|null  $agentUserId  Optional property/agent owner to brand the document for.
     * @return array{
     *     company_name: string,
     *     company_logo_url: string,
     *     logo_url: string,
     *     logo_src: string,
     *     logo_embed: string,
     *     contact_email_primary: string,
     *     contact_phone: string,
     *     contact_address: string,
     *     contact_reg_no: string,
     *     colour: string,
     *     address: string,
     *     phone: string,
     *     email: string,
     *     contact_line: string
     * }
     */
    public static function documentSnapshot(?int $agentUserId = null): array
    {
        $companyName = self::documentValue('company_name', $agentUserId, config('app.name', 'Property Manager'));
        $logoRaw = self::documentValue('company_logo_url', $agentUserId, '');
        $logoUrl = self::resolveAssetUrl($logoRaw);
        $logoSrc = self::resolveLocalFileSrc($logoRaw) ?: $logoUrl;
        $phone = self::documentValue('contact_phone', $agentUserId, '');
        $email = self::documentValue('contact_email_primary', $agentUserId, '');
        $address = self::documentValue('contact_address', $agentUserId, '');
        $regNo = self::documentValue('contact_reg_no', $agentUserId, '');
        $kraPin = self::documentValue('contact_kra_pin', $agentUserId, '');
        $earbNo = self::documentValue('contact_earb_no', $agentUserId, '');
        $boraqsNo = self::documentValue('contact_boraqs_no', $agentUserId, '');
        $stampRaw = self::documentValue('official_stamp_url', $agentUserId, '');
        $stampPath = self::resolveLocalFileSrc($stampRaw);
        $paletteKey = PropertyBrandPalette::normalize(self::documentValue('brand_palette', $agentUserId, PropertyBrandPalette::DEFAULT));
        $colour = PropertyBrandPalette::color($paletteKey, 'primary');

        $brandingRaw = self::documentValue('branding', $agentUserId, '');
        if ($brandingRaw !== '') {
            $decoded = json_decode($brandingRaw, true);
            if (is_array($decoded)) {
                if (! empty($decoded['colour']) && self::documentValue('brand_palette', $agentUserId, '') === '') {
                    $colour = (string) $decoded['colour'];
                }
                if ($companyName === '' && ! empty($decoded['company_name'])) {
                    $companyName = (string) $decoded['company_name'];
                }
                if ($logoUrl === '' && ! empty($decoded['logo_url'])) {
                    $logoUrl = self::resolveAssetUrl((string) $decoded['logo_url']);
                    $logoSrc = self::resolveLocalFileSrc((string) $decoded['logo_url']) ?: $logoUrl;
                }
                if ($address === '' && ! empty($decoded['address'])) {
                    $address = (string) $decoded['address'];
                }
                if ($phone === '' && ! empty($decoded['phone'])) {
                    $phone = (string) $decoded['phone'];
                }
                if ($email === '' && ! empty($decoded['email'])) {
                    $email = (string) $decoded['email'];
                }
            }
        }

        $companyName = trim($companyName) !== '' ? trim($companyName) : (string) config('app.name', 'Property Manager');
        if (in_array(strtolower($companyName), ['laravel', 'property manager'], true)) {
            $appName = trim((string) config('app.name', 'Property Management System'));
            if ($appName !== '' && strtolower($appName) !== 'laravel') {
                $companyName = $appName;
            } elseif (strtolower($companyName) === 'laravel') {
                $companyName = 'Property Management System';
            }
        }

        $contactLine = collect([$phone, $email, $address, $regNo !== '' ? 'Reg: '.$regNo : '', $kraPin !== '' ? 'KRA PIN: '.$kraPin : '', $earbNo !== '' ? 'EARB: '.$earbNo : '', $boraqsNo !== '' ? 'BORAQS: '.$boraqsNo : ''])
            ->filter(static fn ($part) => trim((string) $part) !== '')
            ->implode(' · ');

        $doc = [
            'company_name' => $companyName,
            'company_tagline' => self::documentValue('company_tagline', $agentUserId, ''),
            'document_header_note' => self::documentValue('document_header_note', $agentUserId, ''),
            'footer_note' => self::documentValue('footer_note', $agentUserId, ''),
            'official_stamp_url' => self::resolveAssetUrl($stampRaw),
            'official_stamp_embed' => $stampPath !== '' && is_file($stampPath) ? self::fileToDataUri($stampPath) : self::resolveAssetUrl($stampRaw),
            'company_logo_url' => $logoUrl,
            'logo_url' => $logoUrl,
            'logo_src' => $logoSrc,
            'contact_email_primary' => $email,
            'contact_phone' => $phone,
            'contact_address' => $address,
            'contact_reg_no' => $regNo,
            'contact_kra_pin' => $kraPin,
            'contact_earb_no' => $earbNo,
            'contact_boraqs_no' => $boraqsNo,
            'colour' => $colour,
            'address' => $address,
            'phone' => $phone,
            'email' => $email,
            'contact_line' => $contactLine,
        ];
        $doc['logo_embed'] = self::embeddableLogoSrc($doc);

        return $doc;
    }

    /**
     * Logo src safe for browser print and Dompdf: data-URI when a local file exists,
     * otherwise the public URL. Windows file paths (C:\…) never work in <img> tags.
     *
     * @param  array<string, mixed>|null  $doc
     */
    public static function embeddableLogoSrc(?array $doc = null, ?int $agentUserId = null): string
    {
        $doc ??= self::documentSnapshot($agentUserId);
        $src = trim((string) ($doc['logo_src'] ?? ''));
        $url = trim((string) (($doc['logo_url'] ?? '') ?: ($doc['company_logo_url'] ?? '')));

        if ($src !== '' && is_file($src)) {
            $dataUri = self::fileToDataUri($src);
            if ($dataUri !== '') {
                return $dataUri;
            }
        }

        if ($url !== '' && (str_starts_with($url, 'http://') || str_starts_with($url, 'https://') || str_starts_with($url, 'data:'))) {
            return $url;
        }

        if ($src !== '' && (str_starts_with($src, 'http://') || str_starts_with($src, 'https://') || str_starts_with($src, 'data:'))) {
            return $src;
        }

        return $url !== '' ? $url : '';
    }

    public static function fileToDataUri(string $path): string
    {
        if (! is_file($path) || ! is_readable($path)) {
            return '';
        }

        $content = @file_get_contents($path);
        if ($content === false || $content === '') {
            return '';
        }

        $mime = @mime_content_type($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode($content);
    }

    public static function resolveAssetUrl(?string $raw): string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return '';
        }

        // Branding uploads: serve via app route so logos work without public/storage symlink.
        $brandingPath = self::extractBrandingDiskPath($raw);
        if ($brandingPath !== null) {
            return url('/media/branding/'.$brandingPath);
        }

        if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://') || str_starts_with($raw, 'data:')) {
            return $raw;
        }

        if (str_starts_with($raw, '/')) {
            return url($raw);
        }

        if (str_starts_with($raw, 'storage/')) {
            return url('/'.$raw);
        }

        return url('/storage/'.ltrim($raw, '/'));
    }

    /**
     * Normalize stored branding logo/favicon values to a public-disk relative path
     * under property/branding/… (without that prefix), or null if not a branding asset.
     */
    public static function extractBrandingDiskPath(?string $raw): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '' || str_starts_with($raw, 'data:')) {
            return null;
        }

        $path = $raw;
        if (preg_match('#^https?://[^/]+(/.*)$#i', $raw, $matches) === 1) {
            $path = (string) $matches[1];
        }

        $path = str_replace('\\', '/', $path);
        $path = '/'.ltrim($path, '/');

        foreach (['/storage/property/branding/', '/media/branding/', '/property/branding/'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $relative = ltrim(substr($path, strlen($prefix)), '/');

                return $relative !== '' ? $relative : null;
            }
        }

        if (str_starts_with(ltrim($path, '/'), 'property/branding/')) {
            $relative = substr(ltrim($path, '/'), strlen('property/branding/'));

            return $relative !== '' ? $relative : null;
        }

        return null;
    }

    /**
     * Prefer a local filesystem path for DomPDF / data-URI embeds.
     */
    public static function resolveLocalFileSrc(?string $raw): string
    {
        $raw = trim((string) $raw);
        if ($raw === '' || str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://') || str_starts_with($raw, 'data:')) {
            return '';
        }

        $brandingRelative = self::extractBrandingDiskPath($raw);
        if ($brandingRelative !== null) {
            foreach ([
                storage_path('app/public/property/branding/'.$brandingRelative),
                public_path('storage/property/branding/'.$brandingRelative),
            ] as $candidate) {
                if (is_file($candidate)) {
                    return $candidate;
                }
            }
        }

        $relative = $raw;
        if (str_starts_with($relative, '/storage/')) {
            $relative = substr($relative, strlen('/storage/'));
        } elseif (str_starts_with($relative, 'storage/')) {
            $relative = substr($relative, strlen('storage/'));
        }

        $path = public_path('storage/'.ltrim($relative, '/'));
        if (is_file($path)) {
            return $path;
        }

        $storagePublic = storage_path('app/public/'.ltrim($relative, '/'));
        if (is_file($storagePublic)) {
            return $storagePublic;
        }

        return '';
    }

    private static function documentValue(string $key, ?int $preferredAgentUserId, ?string $default = null): string
    {
        $candidates = array_values(array_unique(array_filter([
            $preferredAgentUserId,
            self::resolveViewerAgentUserId(),
            self::settingsEditorAgentUserId(),
            self::loginBrandingAgentUserId(),
        ], static fn ($id) => $id !== null && (int) $id > 0)));

        foreach ($candidates as $agentUserId) {
            $scoped = self::readScopedValue($key, (int) $agentUserId);
            if ($scoped !== null && trim($scoped) !== '') {
                return trim($scoped);
            }
        }

        $global = PropertyPortalSetting::getGlobalValue($key);
        if ($global !== null && trim((string) $global) !== '') {
            return trim((string) $global);
        }

        return trim((string) ($default ?? ''));
    }

    public static function resolvePublicSiteAgentUserId(?string $host = null): ?int
    {
        $request = request();
        $normalizedHost = self::normalizePublicHost($host ?? (string) request()->getHost());
        $cache = $request->attributes->get('__property_public_site_agent_by_host', []);
        if (array_key_exists($normalizedHost, $cache)) {
            return $cache[$normalizedHost];
        }
        $remember = static function (?int $agentUserId) use ($request, $normalizedHost): ?int {
            $hosts = $request->attributes->get('__property_public_site_agent_by_host', []);
            $hosts[$normalizedHost] = $agentUserId;
            $request->attributes->set('__property_public_site_agent_by_host', $hosts);

            return $agentUserId;
        };

        $map = config('property.public_site_domains', []);
        if ($normalizedHost !== '' && isset($map[$normalizedHost])) {
            return $remember((int) $map[$normalizedHost]);
        }

        $baseDomain = self::normalizePublicHost((string) config('property.public_base_domain', ''));
        if ($baseDomain !== '' && str_ends_with($normalizedHost, '.'.$baseDomain)) {
            $slug = substr($normalizedHost, 0, -strlen('.'.$baseDomain));
            if ($slug !== '' && ! str_contains($slug, '.') && Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
                $slugMatch = PropertyPortalSetting::query()
                    ->where('key', 'public_workspace_slug')
                    ->where('value', $slug)
                    ->whereNotNull('agent_user_id')
                    ->first(['agent_user_id']);

                if ($slugMatch) {
                    return $remember((int) $slugMatch->agent_user_id);
                }
            }

            // Never fall through to a platform/default workspace for an unknown
            // wildcard tenant host.
            return $remember(null);
        }

        if ($normalizedHost !== '' && Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
            $match = PropertyPortalSetting::query()
                ->where('key', 'public_website_domain')
                ->whereNotNull('agent_user_id')
                ->where('value', $normalizedHost)
                ->first(['agent_user_id']);

            if ($match) {
                $agentUserId = (int) $match->agent_user_id;
                $verificationToken = self::readScopedValue('custom_domain_verification_token', $agentUserId);
                $verifiedAt = self::readScopedValue('custom_domain_verified_at', $agentUserId);
                // Existing manually configured domains remain available. New domains
                // are not resolved until their DNS ownership check is complete.
                if (trim((string) $verificationToken) !== '' && trim((string) $verifiedAt) === '') {
                    return $remember(null);
                }

                if (trim((string) $verificationToken) !== '') {
                    $domainOwner = User::query()->find($agentUserId);
                    $subscription = $domainOwner?->agentSubscription();
                    if (self::readScopedValue('custom_domain_addon_enabled', $agentUserId) !== '1'
                        || ! $subscription?->isActive()
                        || (int) ($subscription?->subscriptionPackage?->min_units ?? 0) < 151) {
                        return $remember(null);
                    }
                }

                return $remember($agentUserId);
            }
        }

        $configured = config('property.public_site_agent_user_id');
        if ($configured !== null && $configured !== '') {
            return $remember((int) $configured);
        }

        $loginAgent = self::loginBrandingAgentUserId();
        if ($loginAgent !== null) {
            return $remember($loginAgent);
        }

        return $remember(null);
    }

    public static function publicUrlForAgent(int $agentUserId, string $path = '/'): string
    {
        $slug = trim((string) self::readScopedValue('public_workspace_slug', $agentUserId));
        if ($slug === '') $slug = str((string) self::readScopedValue('company_name', $agentUserId))->slug()->toString() ?: 'agency-'.$agentUserId;
        $baseDomain = self::normalizePublicHost((string) config('property.public_base_domain', 'bomaledger.co.ke'));
        $customDomain = self::normalizePublicHost((string) self::readScopedValue('public_website_domain', $agentUserId));
        $verifiedAt = trim((string) self::readScopedValue('custom_domain_verified_at', $agentUserId));
        $customEnabled = self::readScopedValue('custom_domain_addon_enabled', $agentUserId) === '1';
        $host = $customDomain !== '' && $verifiedAt !== '' && $customEnabled ? $customDomain : trim($slug.'.'.$baseDomain, '.');
        return 'https://'.$host.'/'.ltrim($path, '/');
    }

    public static function publicUrlForCurrentWorkspace(string $path = '/'): string
    {
        $agentId = \App\Models\Concerns\AgentWorkspaceScope::currentAgentUserId()
            ?? self::settingsEditorAgentUserId();
        return $agentId ? self::publicUrlForAgent((int) $agentId, $path) : url($path);
    }

    public static function isManagedPublicWorkspaceHost(?string $host = null): bool
    {
        $normalizedHost = self::normalizePublicHost($host ?? (string) request()->getHost());
        $baseDomain = self::normalizePublicHost((string) config('property.public_base_domain', ''));
        if ($baseDomain !== '' && str_ends_with($normalizedHost, '.'.$baseDomain)) {
            return true;
        }

        if (isset(config('property.public_site_domains', [])[$normalizedHost])) {
            return true;
        }

        $request = request();
        $cache = $request->attributes->get('__property_managed_public_hosts', []);
        if (array_key_exists($normalizedHost, $cache)) {
            return $cache[$normalizedHost];
        }

        $remember = static function (bool $managed) use ($request, $normalizedHost): bool {
            $hosts = $request->attributes->get('__property_managed_public_hosts', []);
            $hosts[$normalizedHost] = $managed;
            $request->attributes->set('__property_managed_public_hosts', $hosts);

            return $managed;
        };

        if (! Schema::hasTable('property_portal_settings')) {
            return $remember(false);
        }

        $query = PropertyPortalSetting::query()
            ->where('key', 'public_website_domain')
            ->where('value', $normalizedHost);
        if (Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
            $query->whereNotNull('agent_user_id');
        }

        return $remember($query->exists());
    }

    public static function normalizePublicHost(string $host): string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;

        return $host;
    }

    private static function readPublicWebsiteDomainForAgent(?int $agentUserId): ?string
    {
        if ($agentUserId === null) {
            return null;
        }

        return self::readScopedValue('public_website_domain', $agentUserId);
    }

    private static function loginBrandingAgentUserId(): ?int
    {
        $configured = config('property.login_branding_agent_user_id');
        if ($configured !== null && $configured !== '') {
            return (int) $configured;
        }

        if (! Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
            return null;
        }

        $agentIds = PropertyPortalSetting::query()
            ->where('key', 'company_name')
            ->whereNotNull('agent_user_id')
            ->where('value', '!=', '')
            ->pluck('agent_user_id')
            ->unique()
            ->values();

        if ($agentIds->count() === 1) {
            return (int) $agentIds->first();
        }

        return null;
    }

    private static function readScopedValue(string $key, int $agentUserId): ?string
    {
        if (! Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
            return PropertyPortalSetting::getGlobalValue($key);
        }

        return PropertyPortalSetting::query()
            ->where('key', $key)
            ->where('agent_user_id', $agentUserId)
            ->value('value');
    }

    private static function tenantAgentUserId(User $user): ?int
    {
        if (! Schema::hasTable('pm_tenants') || ! Schema::hasColumn('pm_tenants', 'agent_user_id')) {
            return null;
        }

        $tenantId = $user->pm_tenant_id ?? null;
        if ($tenantId) {
            $agentId = \App\Models\PmTenant::query()
                ->whereKey((int) $tenantId)
                ->value('agent_user_id');
            if ($agentId) {
                return (int) $agentId;
            }
        }

        if (Schema::hasColumn('pm_tenants', 'user_id')) {
            $agentId = DB::table('pm_tenants')
                ->where('user_id', $user->id)
                ->whereNotNull('agent_user_id')
                ->orderByDesc('id')
                ->value('agent_user_id');

            return $agentId ? (int) $agentId : null;
        }

        return null;
    }

    private static function landlordAgentUserId(User $user): ?int
    {
        if (Schema::hasColumn('users', 'agent_user_id')) {
            $agentId = $user->agent_user_id ?? null;
            if ($agentId) {
                return (int) $agentId;
            }
        }

        // Landlords are commonly linked to agents through managed properties,
        // rather than a direct users.agent_user_id assignment.
        if (! Schema::hasTable('property_landlord') || ! Schema::hasTable('properties')
            || ! Schema::hasColumn('properties', 'agent_user_id')) {
            return null;
        }

        $agentId = DB::table('property_landlord as pl')
            ->join('properties as p', 'p.id', '=', 'pl.property_id')
            ->where('pl.user_id', $user->id)
            ->whereNotNull('p.agent_user_id')
            ->groupBy('p.agent_user_id')
            ->orderByRaw('COUNT(DISTINCT p.id) DESC')
            ->value('p.agent_user_id');

        return $agentId ? (int) $agentId : null;
    }
}
