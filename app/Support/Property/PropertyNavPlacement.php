<?php

namespace App\Support\Property;

/** Controls where the agent's primary module navigation is displayed. */
final class PropertyNavPlacement
{
    public const SIDEBAR = 'sidebar';

    public const HEADER = 'header';

    public const BOTH = 'both';

    public static function current(): string
    {
        return self::HEADER;
    }
}
