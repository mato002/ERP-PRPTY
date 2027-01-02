<?php

namespace App\Http\Middleware;

use App\Services\Property\PropertyRegisterImportService;
use App\Support\Property\SubscriptionPackageFeatureAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class EnsureSubscriptionPackageFeature
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        if (! $user || $user->is_super_admin || $user->property_portal_role !== 'agent') {
            return $next($request);
        }

        $routeName = (string) ($request->route()?->getName() ?? '');
        $package = SubscriptionPackageFeatureAccess::packageForUser($user);
        if ($package?->isListingsOnly() && ! SubscriptionPackageFeatureAccess::allowsRoute($user, $routeName)) {
            return redirect()->route('property.listings.index')->with('error', 'This Marketing & Listings workspace does not include rent collection or accounting tools.');
        }
        $feature = SubscriptionPackageFeatureAccess::featureForRoute($routeName);
        if ($feature !== null && ! SubscriptionPackageFeatureAccess::allowsRoute($user, $routeName)) {
            return redirect()->route('subscription.required')->with(
                'error',
                $feature['package'].' package or higher is required for this feature. Choose a higher plan; it will take effect when your current subscription period ends.',
            );
        }

        // WhatsApp uses the Business tier described in the public package
        // catalogue as including bulk communication tools. The same gate is
        // applied to credential setup and one-to-one conversation replies so
        // a lower-tier account cannot bypass the bulk-send route gate.
        $whatsappSettingsSubmitted = $routeName === 'property.settings.sms.store'
            && collect(['whatsapp_cloud_api_token', 'whatsapp_phone_number_id', 'whatsapp_graph_api_version'])
                ->contains(fn (string $field): bool => filled($request->input($field)));
        $whatsappAction = ($routeName === 'property.communications.conversations.reply'
                && strtolower((string) $request->input('channel')) === 'whatsapp')
            || $whatsappSettingsSubmitted;
        if ($whatsappAction) {
            $package = SubscriptionPackageFeatureAccess::packageForUser($user);
            if (! $package || (int) ($package->min_units ?? 0) < 51) {
                $message = 'WhatsApp messaging is included from the Business package (51+ managed units).';
                if ($request->expectsJson()) {
                    return response()->json(['ok' => false, 'error' => $message], 403);
                }

                return redirect()->route('subscription.required')->with(
                    'error',
                    $message,
                );
            }
        }

        // eTIMS setup remains available on all active plans: it supports an
        // agency\'s own tax-invoice compliance and is not used as a paid tier lock.

        if (in_array($routeName, ['property.properties.store', 'property.properties.store_json', 'property.properties.register_import.store'], true)) {
            $package = SubscriptionPackageFeatureAccess::packageForUser($user);
            if ($package && (int) ($package->min_units ?? 0) < 51 && DB::getSchemaBuilder()->hasTable('properties')) {
                $existingProperties = (int) DB::table('properties')->where('agent_user_id', $user->subscriptionOwnerId())->count();
                if (in_array($routeName, ['property.properties.store', 'property.properties.store_json'], true) && $existingProperties >= 1) {
                    return redirect()->route('subscription.required')->with('error', 'Managing multiple properties is included from the Business package. Your current plan already has one property.');
                }
                if ($routeName === 'property.properties.register_import.store' && $request->hasFile('register_file')) {
                    try {
                        $path = $request->file('register_file')->getRealPath();
                        if (is_string($path) && $path !== '') {
                            $dryRun = app(PropertyRegisterImportService::class)->importFromPath($path, (int) $user->id, true);
                            $request->attributes->set('property_register_import_dry_run', $dryRun);
                            if ($existingProperties + (int) ($dryRun['properties_created'] ?? 0) > 1) {
                                return redirect()->route('subscription.required')->with('error', 'Managing multiple properties is included from the Business package. Choose a Business plan to import this portfolio.');
                            }
                        }
                    } catch (\Throwable) {
                        // The import controller reports malformed or unreadable files.
                    }
                }
            }
        }

        return $next($request);
    }
}
