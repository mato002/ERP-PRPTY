<?php

namespace App\Support\Property;

use App\Models\PropertyPortalSetting;
use App\Models\User;

/** Controls where an agency and its landlord portal show primary navigation. */
final class PropertyNavPlacement
{
    public const SIDEBAR = 'sidebar';

    public const HEADER = 'header';

    public const BOTH = 'both';

    public static function current(?User $user = null): string
    {
        $agentUserId = PropertyWorkspaceBranding::resolveViewerAgentUserId($user);
        $fallback = (string) (PropertyPortalSetting::getGlobalValue('property_nav_placement') ?? self::HEADER);
        $stored = $agentUserId !== null
            ? PropertyPortalSetting::getWorkspaceValue('property_nav_placement', $fallback, $agentUserId)
            : $fallback;
        $placement = strtolower(trim((string) $stored));

        return in_array($placement, [self::SIDEBAR, self::HEADER, self::BOTH], true)
            ? $placement
            : self::HEADER;
    }
}
