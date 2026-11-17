<?php

namespace App\Support\Property;

use App\Models\PropertyPortalSetting;

/** Controls where the agent's primary module navigation is displayed. */
final class PropertyNavPlacement
{
    public const SIDEBAR = 'sidebar';

    public const HEADER = 'header';

    public const BOTH = 'both';

    public static function current(): string
    {
        $placement = strtolower(trim((string) PropertyPortalSetting::getGlobalValue('property_nav_placement', self::HEADER)));

        return in_array($placement, [self::SIDEBAR, self::HEADER, self::BOTH], true)
            ? $placement
            : self::HEADER;
    }
}
