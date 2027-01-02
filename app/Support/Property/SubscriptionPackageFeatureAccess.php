<?php

namespace App\Support\Property;

use App\Models\AgentSubscription;
use App\Models\SubscriptionPackage;
use App\Models\User;

/** Keeps package feature visibility aligned with the route middleware. */
final class SubscriptionPackageFeatureAccess
{
    /** @var list<array{prefix: string, minimum_units: int, package: string}> */
    public const FEATURES = [
        ['prefix' => 'property.revenue.utilities', 'minimum_units' => 11, 'package' => 'Starter'],
        ['prefix' => 'property.maintenance', 'minimum_units' => 11, 'package' => 'Starter'],
        ['prefix' => 'property.revenue.arrears', 'minimum_units' => 11, 'package' => 'Starter'],
        ['prefix' => 'property.notifications.bulk', 'minimum_units' => 11, 'package' => 'Starter'],
        ['prefix' => 'property.hr', 'minimum_units' => 51, 'package' => 'Business'],
        ['prefix' => 'property.settings.team_users', 'minimum_units' => 51, 'package' => 'Business'],
        ['prefix' => 'property.settings.roles', 'minimum_units' => 51, 'package' => 'Business'],
        ['prefix' => 'property.settings.permissions', 'minimum_units' => 51, 'package' => 'Business'],
        ['prefix' => 'property.performance', 'minimum_units' => 51, 'package' => 'Business'],
        ['prefix' => 'property.properties.performance', 'minimum_units' => 51, 'package' => 'Business'],
        ['prefix' => 'property.vendors.performance', 'minimum_units' => 51, 'package' => 'Business'],
        ['prefix' => 'property.equity', 'minimum_units' => 51, 'package' => 'Business'],
        ['prefix' => 'property.revenue.statements', 'minimum_units' => 51, 'package' => 'Business'],
        ['prefix' => 'property.accounting.reconciliation', 'minimum_units' => 51, 'package' => 'Business'],
        ['prefix' => 'property.accounting.financial_reconciliation', 'minimum_units' => 51, 'package' => 'Business'],
        ['prefix' => 'property.reports.financial', 'minimum_units' => 51, 'package' => 'Business'],
        ['prefix' => 'property.communications.bulk', 'minimum_units' => 51, 'package' => 'Business'],
        ['prefix' => 'property.communications.messages.bulk', 'minimum_units' => 51, 'package' => 'Business'],
        ['prefix' => 'property.communications.messages.export', 'minimum_units' => 51, 'package' => 'Business'],
        ['prefix' => 'property.exports.performance_snapshot', 'minimum_units' => 51, 'package' => 'Business'],
    ];

    /** @var array<int, int> */
    private static array $unitThresholdByOwner = [];

    /** @return array{prefix: string, minimum_units: int, package: string}|null */
    public static function featureForRoute(string $routeName): ?array
    {
        foreach (self::FEATURES as $feature) {
            if ($routeName === $feature['prefix'] || str_starts_with($routeName, $feature['prefix'].'.')) {
                return $feature;
            }
        }

        return null;
    }

    public static function allowsRoute(?User $user, string $routeName): bool
    {
        // Self-managed landlords can manage caretaker profiles on every plan;
        // the route-access middleware limits this exception to caretaker tasks.
        if ($user?->isSelfManagedLandlordWorkspace()
            && (str_starts_with($routeName, 'property.field_officers.')
                || str_starts_with($routeName, 'property.hr.employees.'))) {
            return true;
        }

        if (! $user || $user->is_super_admin || $user->property_portal_role !== 'agent') {
            return true;
        }

        $package = self::packageForUser($user);
        if ($package?->isListingsOnly()) {
            foreach (['property.dashboard', 'property.properties', 'property.units', 'property.listings', 'property.settings.branding', 'property.profile'] as $allowedPrefix) {
                if ($routeName === $allowedPrefix || str_starts_with($routeName, $allowedPrefix.'.')) return true;
            }
            return in_array($routeName, ['logout', 'subscription.required'], true);
        }

        $feature = self::featureForRoute($routeName);
        if ($feature === null) {
            return true;
        }

        $ownerId = $user->subscriptionOwnerId();
        if (! array_key_exists($ownerId, self::$unitThresholdByOwner)) {
            $package = self::packageForUser($user);
            self::$unitThresholdByOwner[$ownerId] = (int) ($package?->min_units ?? 0);
        }

        return self::$unitThresholdByOwner[$ownerId] >= $feature['minimum_units'];
    }

    public static function packageForUser(?User $user): ?SubscriptionPackage
    {
        if (! $user || $user->property_portal_role !== 'agent') {
            return null;
        }

        $ownerId = $user->subscriptionOwnerId();
        $subscription = AgentSubscription::getActiveSubscriptionForUser($ownerId);
        if ($subscription?->subscriptionPackage) {
            return $subscription->subscriptionPackage;
        }

        $owner = (int) $user->id === $ownerId ? $user : User::query()->find($ownerId);
        if (! $owner?->property_trial_ends_at?->isFuture() || ! $owner->property_trial_package_id) {
            return null;
        }

        return SubscriptionPackage::query()->find((int) $owner->property_trial_package_id);
    }
}
