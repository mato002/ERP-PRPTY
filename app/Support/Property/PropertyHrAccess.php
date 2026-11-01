<?php

namespace App\Support\Property;

use App\Models\User;
use Illuminate\Http\Request;

final class PropertyHrAccess
{
    public static function isWorkspaceOwner(?User $user): bool
    {
        return $user !== null
            && (string) ($user->property_portal_role ?? '') === 'agent'
            && ! $user->isScopedStaffLogin();
    }

    public static function canManage(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return ($user->is_super_admin ?? false) === true
            || self::isWorkspaceOwner($user)
            || $user->hasPmPermission('team.users.manage')
            || $user->hasPmPermission('properties.manage');
    }

    public static function canManageRequest(Request $request): bool
    {
        return self::canManage($request->user());
    }
}
