<?php

namespace App\Http\Middleware;

use App\Models\AgentSubscription;
use App\Models\PropertyUnit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class EnsurePropertyUnitCapacity
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user || $user->property_portal_role !== 'agent' || ! Schema::hasTable('agent_subscriptions')) {
            return $next($request);
        }
        $subscription = AgentSubscription::getActiveSubscriptionForUser((int) $user->id);
        $limit = $subscription?->subscriptionPackage?->max_units;
        if ($limit === null) return $next($request);

        $used = PropertyUnit::query()->count();
        if ($used < (int) $limit) return $next($request);

        $message = 'Your '.$subscription->subscriptionPackage->name.' package allows up to '.$limit.' units. Upgrade your package to add more.';
        if ($request->expectsJson()) return response()->json(['message' => $message], 422);

        return back()->withErrors(['unit_capacity' => $message]);
    }
}
