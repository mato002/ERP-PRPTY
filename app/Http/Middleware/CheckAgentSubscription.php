<?php

namespace App\Http\Middleware;

use App\Models\AgentSubscription;
use App\Models\AgentSubscriptionCheckout;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

class CheckAgentSubscription
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();

        // Skip check for non-agents or super admins
        if (!$user || $user->is_super_admin || $user->property_portal_role !== 'agent') {
            return $next($request);
        }

        // Skip check if subscription tables don't exist yet
        if (!Schema::hasTable('agent_subscriptions') || !Schema::hasTable('subscription_packages')) {
            return $next($request);
        }

        // Employee logins are covered by the subscription owned by their workspace.
        $subscriptionOwnerId = $user->subscriptionOwnerId();
        $activeSubscription = AgentSubscription::getActiveSubscriptionForUser($subscriptionOwnerId);
        $isWorkspaceRead = $request->isMethodSafe()
            && (str_starts_with($request->path(), 'property/') || $request->routeIs('property.dashboard'));

        if (!$activeSubscription) {
            if ($request->routeIs('property.billing') && ! $user->isScopedStaffLogin()) return $next($request);
            $trialEndsAtValue = User::query()->whereKey($subscriptionOwnerId)->value('property_trial_ends_at');
            $trialEndsAt = $trialEndsAtValue ? \Illuminate\Support\Carbon::parse($trialEndsAtValue) : null;
            if ($trialEndsAt && $trialEndsAt->isFuture()) {
                $request->attributes->set('property_trial_ends_at', $trialEndsAt);

                return $next($request);
            }

            if ($user->isScopedStaffLogin()) {
                return redirect()->route('subscription.required')
                    ->with('error', 'Your workspace needs an active subscription. Ask the workspace owner to activate or renew its plan.')
                    ->with('subscription_type', 'workspace_owner_required');
            }

            $pendingCheckout = Schema::hasTable('agent_subscription_checkouts')
                ? AgentSubscriptionCheckout::query()
                    ->where('user_id', $subscriptionOwnerId)->whereIn('status', ['pending', 'initiating'])
                    ->latest('id')->first()
                : null;
            if ($pendingCheckout && ($pendingCheckout->checkout_request_id || $pendingCheckout->paystack_reference)) {
                if ($isWorkspaceRead) {
                    $request->attributes->set('subscription_checkout', $pendingCheckout);
                    if ($trialEndsAt && $trialEndsAt->isPast()) {
                        $request->attributes->set('subscription_trial_expired', $trialEndsAt);
                    }
                    $response = $next($request);
                    if ($request->headers->has('Turbo-Frame')) {
                        $response->headers->set('Turbo-Visit-Control', 'reload');
                    }

                    return $response;
                }

                return redirect(URL::signedRoute('platform.checkout.status', ['checkout' => $pendingCheckout->id]));
            }

            $latestSubscription = AgentSubscription::query()
                ->with('subscriptionPackage')
                ->forUser($subscriptionOwnerId)
                ->orderByDesc('ends_at')
                ->orderByDesc('id')
                ->first();
            if ($latestSubscription?->isExpired()) {
                $graceDays = max(0, (int) config('services.subscription_grace_days', 7));
                $graceEndsAt = $latestSubscription->ends_at?->copy()->endOfDay()->addDays($graceDays);
                $withinGrace = $graceEndsAt && now()->lte($graceEndsAt);
                if ($withinGrace) {
                    $request->attributes->set('subscription_grace', [
                        'subscription' => $latestSubscription,
                        'days_remaining' => max(0, (int) now()->startOfDay()->diffInDays($graceEndsAt->copy()->startOfDay(), false)),
                        'grace_ends_at' => $graceEndsAt,
                    ]);
                    return $next($request);
                }

                // Keep workspace pages and exports readable after grace, while blocking writes.
                if ($isWorkspaceRead) {
                    $request->attributes->set('subscription_read_only', $latestSubscription);
                    $response = $next($request);
                    if ($request->headers->has('Turbo-Frame')) $response->headers->set('Turbo-Visit-Control', 'reload');
                    return $response;
                }

                $packageName = $latestSubscription->subscriptionPackage?->name ?? 'Your subscription';
                return redirect()->route('subscription.required')
                    ->with('error', $packageName.' ended on '.$latestSubscription->ends_at->format('F j, Y').'. Renew to restore write access.')
                    ->with('subscription_type', 'expired');
            }

            if ($trialEndsAt) {
                // Keep the property workspace visible behind its blocking plan gate
                // after the trial ends, just as we do for an expired paid plan.
                if ($isWorkspaceRead) {
                    $request->attributes->set('subscription_trial_expired', $trialEndsAt);
                    $response = $next($request);
                    if ($request->headers->has('Turbo-Frame')) {
                        $response->headers->set('Turbo-Visit-Control', 'reload');
                    }

                    return $response;
                }

                return redirect()->route('subscription.required')
                    ->with('error', 'Your one-hour free trial has ended. Choose a package to continue using your workspace.')
                    ->with('subscription_type', 'trial_expired');
            }

            // Redirect to subscription page or show subscription required message
            return redirect()->route('subscription.required')->with('error', 'An active subscription is required to access this feature.');
        }

        // Check if subscription has expired
        if ($activeSubscription->isExpired()) {
            return redirect()->route('subscription.expired')->with('error', 'Your subscription has expired. Please renew to continue using the service.');
        }

        // Add subscription data to request for potential use in controllers
        $request->attributes->set('active_subscription', $activeSubscription);
        $request->attributes->set('subscription_package', $activeSubscription->subscriptionPackage);

        return $next($request);
    }
}
