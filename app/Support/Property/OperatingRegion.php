<?php

namespace App\Support\Property;

use App\Models\Concerns\AgentWorkspaceScope;
use App\Models\PropertyPortalSetting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

final class OperatingRegion
{
    public const SETTING_KEY = 'operating_country_code';

    /** @return array<string, array{name:string,currency:string,timezone:string,locale:string,calling_code:string,fraction_digits:int}> */
    public static function countries(): array
    {
        return (array) config('property_regions.countries', []);
    }

    /** @return array{code:string,name:string,currency:string,timezone:string,locale:string,calling_code:string,fraction_digits:int} */
    public static function current(): array
    {
        $code = self::currentCountryCode();
        $country = self::countries()[$code] ?? self::countries()['KE'];

        return ['code' => $code] + $country;
    }

    public static function currentCountryCode(): string
    {
        $request = request();
        $cacheKey = '__property_operating_country_code';
        if ($request->attributes->has($cacheKey)) {
            return (string) $request->attributes->get($cacheKey);
        }

        $default = strtoupper((string) config('property_regions.default_country', 'KE'));
        if (! isset(self::countries()[$default])) {
            $default = 'KE';
        }

        $agentId = AgentWorkspaceScope::currentAgentUserId();
        if ($agentId === null && Auth::check() && ! (Auth::user()->is_super_admin ?? false)) {
            $agentId = (int) Auth::id();
        }
        if ($agentId === null && ! Auth::check()) {
            $agentId = PropertyWorkspaceBranding::resolvePublicSiteAgentUserId();
        }

        $code = $default;
        if ($agentId && Schema::hasTable('property_portal_settings') && Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
            $saved = PropertyPortalSetting::query()
                ->where('agent_user_id', $agentId)
                ->where('key', self::SETTING_KEY)
                ->value('value');
            $saved = strtoupper(trim((string) $saved));
            if (isset(self::countries()[$saved])) {
                $code = $saved;
            }
        }

        $request->attributes->set($cacheKey, $code);

        return $code;
    }

    public static function forCountry(string $code): ?array
    {
        $code = strtoupper(trim($code));
        $country = self::countries()[$code] ?? null;

        return $country ? ['code' => $code] + $country : null;
    }

    /** @return array{code:string,name:string,currency:string,timezone:string,locale:string,calling_code:string,fraction_digits:int} */
    public static function forAgentId(?int $agentId): array
    {
        $default = strtoupper((string) config('property_regions.default_country', 'KE'));
        if (! isset(self::countries()[$default])) {
            $default = 'KE';
        }
        $code = $default;
        if ($agentId && Schema::hasTable('property_portal_settings') && Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
            $saved = strtoupper(trim((string) PropertyPortalSetting::query()
                ->where('agent_user_id', $agentId)
                ->where('key', self::SETTING_KEY)
                ->value('value')));
            if (isset(self::countries()[$saved])) {
                $code = $saved;
            }
        }

        return ['code' => $code] + self::countries()[$code];
    }

    public static function currency(): string
    {
        return self::current()['currency'];
    }

    public static function currencyForAgentId(?int $agentId): string
    {
        return self::forAgentId($agentId)['currency'];
    }

    public static function timezone(): string
    {
        return self::current()['timezone'];
    }

    public static function locale(): string
    {
        return self::current()['locale'];
    }

    public static function saveForWorkspace(int $agentId, string $countryCode): void
    {
        $countryCode = strtoupper(trim($countryCode));
        if (! isset(self::countries()[$countryCode])) {
            throw new \InvalidArgumentException('Select a supported EAC country.');
        }

        PropertyPortalSetting::query()->updateOrCreate(
            ['agent_user_id' => $agentId, 'key' => self::SETTING_KEY],
            ['value' => $countryCode],
        );
        request()->attributes->set('__property_operating_country_code', $countryCode);
    }

    public static function formatMoney(float|int|string|null $amount, ?string $currency = null, ?int $fractionDigits = null): string
    {
        $region = self::current();
        $currency ??= $region['currency'];
        $fractionDigits ??= $currency === $region['currency'] ? $region['fraction_digits'] : 2;

        return $currency.' '.number_format((float) $amount, max(0, min(4, $fractionDigits)));
    }
}
