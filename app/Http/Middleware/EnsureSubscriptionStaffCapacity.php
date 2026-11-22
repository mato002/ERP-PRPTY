<?php

namespace App\Http\Middleware;

use App\Models\AgentSubscription;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

final class EnsureSubscriptionStaffCapacity
{
    public function handle(Request $request, Closure $next): Response
    {
        $routeName = (string) $request->route()?->getName();
        $needsSeat = $routeName === 'property.settings.team_users.store'
            || $routeName === 'property.hr.employees.send_login'
            || ($request->boolean('provision_login') && in_array($routeName, ['property.hr.employees.store', 'property.hr.employees.update'], true));
        if (! $needsSeat) {
            return $next($request);
        }

        $user = $request->user();
        if (! $user || $user->is_super_admin || $user->property_portal_role !== 'agent') {
            return $next($request);
        }

        $ownerId = (int) $user->subscriptionOwnerId();
        if ($routeName === 'property.hr.employees.update' || $routeName === 'property.hr.employees.send_login') {
            $employeeId = (int) $request->route('employee');
            if ($employeeId > 0 && DB::table('employees')->where('id', $employeeId)->where('agent_user_id', $ownerId)->whereNotNull('user_id')->exists()) {
                return $next($request);
            }
        }
        $subscription = AgentSubscription::getActiveSubscriptionForUser($ownerId);
        if (! $subscription) {
            return $next($request); // CheckAgentSubscription owns the renewal gate.
        }
        if (! Schema::hasTable('employees') || ! Schema::hasColumn('employees', 'agent_user_id') || ! Schema::hasColumn('employees', 'user_id')) {
            return response()->json(['message' => 'Staff seat enforcement is unavailable until employee workspace-link migrations are applied.'], 503);
        }

        $package = $subscription->subscriptionPackage;
        $seatLimit = $package?->included_staff_users;
        if ($seatLimit === null && $package && Schema::hasColumn('subscription_packages', 'included_staff_users')) {
            // Null is the Enterprise unlimited value; a missing package is closed.
            $seatLimit = $package->name === 'Enterprise' ? null : 0;
        }
        if (! $package) {
            return response()->json(['message' => 'An active subscription package is required to add staff seats.'], 403);
        }
        if ($seatLimit === null) {
            return $next($request);
        }

        $used = (int) DB::table('employees')->where('agent_user_id', $ownerId)->whereNotNull('user_id')->count();
        if ($used >= (int) $seatLimit) {
            $message = sprintf('Your %s plan includes %d internal staff login seat(s), all currently in use. Upgrade your plan to add another login.', $package->name, (int) $seatLimit);
            if ($request->expectsJson()) {
                return response()->json(['message' => $message, 'used_seats' => $used, 'seat_limit' => (int) $seatLimit], 422);
            }

            return back()->withErrors(['staff_seats' => $message]);
        }

        return $next($request);
    }
}
