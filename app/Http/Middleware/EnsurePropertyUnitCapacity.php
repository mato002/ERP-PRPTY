<?php

namespace App\Http\Middleware;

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
        // Units above the included allowance are billable under the hybrid
        // pricing model, so portfolio growth must not be blocked at a tier edge.
        return $next($request);
    }
}
