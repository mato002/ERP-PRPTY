<?php

namespace App\Support\Auth;

use App\Models\User;
use Illuminate\Http\Request;

final class StaffModuleRedirect
{
    public const PREFERRED_MODULE_COOKIE = 'staff_preferred_module';

    /**
     * @return list<string>
     */
    public static function approvedModules(User $user): array
    {
        // Only grant the retained Property workspace to users already approved
        // for Property. Existing Loan access records remain untouched.
        if (($user->is_super_admin ?? false) === true || $user->isModuleApproved('property')) {
            return ['property'];
        }

        return [];
    }

    public static function isModuleAllowed(User $user, string $module): bool
    {
        return in_array($module, self::approvedModules($user), true);
    }

    public static function hasDualModuleAccess(?User $user): bool
    {
        return $user !== null && count(self::approvedModules($user)) >= 2;
    }

    public static function switchTargetModule(User $user, string $currentModule): ?string
    {
        return null;
    }

    public static function moduleShortLabel(string $module): string
    {
        return match ($module) {
            'property' => 'Property',
            'loan' => 'Loan',
            default => ucfirst($module),
        };
    }

    public static function moduleSwitchUrl(string $targetModule): string
    {
        return route('module.switch', ['module' => $targetModule]);
    }

    public static function preferredModule(Request $request): ?string
    {
        $fromSession = (string) $request->session()->get('active_system', '');
        if ($fromSession === 'property') {
            return $fromSession;
        }

        $fromCookie = (string) $request->cookie(self::PREFERRED_MODULE_COOKIE, '');
        if ($fromCookie === 'property') {
            return $fromCookie;
        }

        return null;
    }

    public static function defaultModuleFor(User $user): ?string
    {
        return self::approvedModules($user)[0] ?? null;
    }

    public static function destinationRouteName(User $user, string $activeSystem): string
    {
        if ($activeSystem === 'property') {
            $role = (string) ($user->property_portal_role ?? 'agent');

            return match ($role) {
                'landlord' => 'property.landlord.portfolio',
                'tenant' => 'property.tenant.home',
                default => 'property.dashboard',
            };
        }

        return 'property.dashboard';
    }

    public static function rememberModule(Request $request, string $module): void
    {
        $request->session()->put('active_system', $module);
        $request->session()->forget('url.intended');
    }
}
