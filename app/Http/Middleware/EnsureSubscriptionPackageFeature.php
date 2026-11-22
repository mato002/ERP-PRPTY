<?php

namespace App\Http\Middleware;

use App\Models\AgentSubscription;
use App\Services\Property\PropertyRegisterImportService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class EnsureSubscriptionPackageFeature
{
    /** Features explicitly listed as tier upgrades in the public packages. */
    private const FEATURES = [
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

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        if (! $user || $user->is_super_admin || $user->property_portal_role !== 'agent') {
            return $next($request);
        }

        $routeName = (string) ($request->route()?->getName() ?? '');
        foreach (self::FEATURES as $feature) {
            if ($routeName !== $feature['prefix'] && ! str_starts_with($routeName, $feature['prefix'].'.')) {
                continue;
            }

            $subscription = AgentSubscription::getActiveSubscriptionForUser($user->subscriptionOwnerId());
            $package = $subscription?->subscriptionPackage;
            if (! $package || (int) ($package->min_units ?? 0) < $feature['minimum_units']) {
                return redirect()->route('subscription.required')->with(
                    'error',
                    $feature['package'].' package or higher is required for this feature. Choose a higher plan; it will take effect when your current subscription period ends.',
                );
            }

            break;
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
            $subscription = AgentSubscription::getActiveSubscriptionForUser($user->subscriptionOwnerId());
            $package = $subscription?->subscriptionPackage;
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
            $subscription = AgentSubscription::getActiveSubscriptionForUser($user->subscriptionOwnerId());
            $package = $subscription?->subscriptionPackage;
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
