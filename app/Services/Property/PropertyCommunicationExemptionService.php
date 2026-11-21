<?php

namespace App\Services\Property;

use App\Models\Property;

/** Enforces property-level channel/category suppression rules. */
class PropertyCommunicationExemptionService
{
    public function isExempt(int $propertyId, string $channel, string $category): bool
    {
        if ($propertyId <= 0 || ! in_array($channel, ['sms', 'email'], true)) {
            return false;
        }

        $flags = Property::query()->whereKey($propertyId)->value('communication_exemptions');
        if (is_string($flags)) {
            $flags = json_decode($flags, true);
        }
        if (! is_array($flags)) {
            return false;
        }

        $type = $this->categoryType($category);
        return (bool) ($flags[$channel.'_all'] ?? false)
            || (bool) ($flags[$channel.'_'.$type] ?? false);
    }

    private function categoryType(string $category): string
    {
        $category = strtolower(trim($category));
        if (str_contains($category, 'invoice') || str_contains($category, 'billing')) {
            return 'invoice';
        }
        if (str_contains($category, 'receipt') || str_contains($category, 'payment')) {
            return 'receipt';
        }
        if (str_contains($category, 'balance') || str_contains($category, 'arrears') || str_contains($category, 'rent_reminder')) {
            return 'balance';
        }

        return 'general';
    }
}
