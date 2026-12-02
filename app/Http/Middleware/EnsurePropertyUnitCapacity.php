<?php

namespace App\Http\Middleware;

use App\Models\AgentSubscription;
use App\Models\AgentSubscriptionCheckout;
use App\Models\SubscriptionPackage;
use App\Models\User;
use App\Services\Property\PropertyRegisterImportService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EnsurePropertyUnitCapacity
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user || $user->property_portal_role !== 'agent' || ! Schema::hasTable('agent_subscriptions')) {
            return $next($request);
        }
        $workspaceOwnerId = $user->subscriptionOwnerId();
        $subscription = AgentSubscription::getActiveSubscriptionForUser($workspaceOwnerId);
        $workspaceOwner = (int) $user->id === $workspaceOwnerId ? $user : User::query()->find($workspaceOwnerId);
        $trialActive = $workspaceOwner?->property_trial_ends_at?->isFuture() ?? false;
        if (! $subscription && ! $trialActive) {
            return $next($request); // The subscription middleware provides the access gate.
        }

        $allowance = null;
        if (! $subscription && $trialActive) {
            $trialPackage = $workspaceOwner?->property_trial_package_id
                ? SubscriptionPackage::query()->find((int) $workspaceOwner->property_trial_package_id)
                : null;
            $allowance = (int) ($workspaceOwner?->property_trial_units ?? $trialPackage?->included_units ?? $trialPackage?->max_units ?? 0);
        } else {
            if (Schema::hasTable('subscription_usage')) {
                $usage = DB::table('subscription_usage')
                    ->where('agent_subscription_id', $subscription->id)
                    ->where('metric', 'rentable_units')
                    ->orderByDesc('period_end')
                    ->first(['quantity']);
                if ($usage) {
                    $allowance = (int) $usage->quantity;
                }
            }
            if ($allowance === null && $subscription->payment_reference && Schema::hasTable('agent_subscription_checkouts')) {
                $checkout = AgentSubscriptionCheckout::query()
                    ->where('user_id', $workspaceOwnerId)
                    ->where('paystack_reference', $subscription->payment_reference)
                    ->where('status', 'paid')
                    ->first(['units_count']);
                if ($checkout) {
                    $allowance = (int) $checkout->units_count;
                }
            }
            if ($allowance === null) {
                $package = $subscription->subscriptionPackage;
                $allowance = (int) ($package?->included_units ?? $package?->max_units ?? 0);
            }
        }
        if (! Schema::hasTable('properties') || ! Schema::hasTable('property_units')) {
            return $next($request);
        }

        $currentUnits = DB::table('property_units')
            ->join('properties', 'properties.id', '=', 'property_units.property_id')
            ->where('properties.agent_user_id', $workspaceOwnerId)
            ->count();
        $requestedUnits = $this->requestedUnitCount($request);
        if ($requestedUnits <= 0) {
            return $next($request);
        }
        if ($currentUnits + $requestedUnits <= $allowance) {
            return $next($request);
        }

        $message = sprintf(
            'Your subscription covers %d managed units, and your workspace already has %d. This request would exceed the paid allowance. Activate a subscription with more paid capacity before adding units.',
            $allowance,
            $currentUnits,
        );
        $topupUnits = max(1, $currentUnits + $requestedUnits - $allowance);
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'current_units' => $currentUnits,
                'paid_allowance' => $allowance,
                'capacity_url' => route('platform.capacity', ['additional_units' => $topupUnits]),
            ], 422);
        }

        if ($request->route()?->getName() === 'property.properties.register_import.store') {
            return back()->withErrors(['register_file' => $message])->with('capacity_topup_units', $topupUnits)->withInput();
        }

        return back()->withErrors(['unit_capacity' => $message])->with('capacity_topup_units', $topupUnits)->withInput();
    }

    private function requestedUnitCount(Request $request): int
    {
        if ($request->route()?->getName() === 'property.properties.register_import.store' && $request->hasFile('register_file')) {
            try {
                $cachedDryRun = $request->attributes->get('property_register_import_dry_run');
                if (is_array($cachedDryRun)) {
                    return max(0, (int) ($cachedDryRun['units_created'] ?? 0));
                }
                $path = $request->file('register_file')->getRealPath();
                if (is_string($path) && $path !== '') {
                    $result = app(PropertyRegisterImportService::class)->importFromPath($path, (int) $request->user()->id, true);
                    return max(0, (int) ($result['units_created'] ?? 0));
                }
            } catch (\Throwable) {
                return 0; // Let the import controller report file/format errors.
            }
        }

        $groups = $request->input('unit_groups');
        if (is_array($groups) && $groups !== []) {
            return max(0, array_sum(array_map(
                static fn ($group): int => is_array($group) ? max(0, (int) ($group['unit_count'] ?? 0)) : 0,
                $groups,
            )));
        }

        $unitCount = (int) $request->input('unit_count', 1);
        if ((string) $request->input('status_mode') === 'split') {
            $splitTotal = (int) $request->input('vacant_count', 0)
                + (int) $request->input('occupied_count', 0)
                + (int) $request->input('notice_count', 0);
            $unitCount = max($unitCount, $splitTotal);
        }

        return max(0, $unitCount);
    }
}
