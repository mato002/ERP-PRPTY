<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Prevent broad, read-only routes from bypassing field staff RBAC checks. */
final class EnsureFieldOfficerDataBoundary
{
    private const DENIED_ROUTE_PREFIXES = [
        'property.accounting.',
        'property.revenue.',
        'property.tenants.',
        'property.leases.',
        'property.landlords.',
        'property.exports.',
        'property.reports.',
        'property.vendors.',
        'property.properties.',
        'property.units.',
        'property.settings.',
        'property.performance.',
        'property.search.',
        'property.communications.',
        'property.hr.employees.',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->isFieldOfficerOrCaretakerStaff()) {
            return $next($request);
        }

        $routeName = (string) ($request->route()?->getName() ?? '');
        // Caretakers receive a deliberately fixed, property-scoped report hub.
        // The custom builder and all other report routes remain restricted.
        if ($routeName === 'property.reports.center' || str_starts_with($routeName, 'property.reports.field.')) {
            return $next($request);
        }
        foreach (self::DENIED_ROUTE_PREFIXES as $prefix) {
            if (str_starts_with($routeName, $prefix)) {
                abort(403, 'This workspace section is restricted to authorized office staff.');
            }
        }

        return $next($request);
    }
}
