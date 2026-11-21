<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforcePropertyFinanceMfa
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || (string) ($user->property_portal_role ?? '') !== 'agent') {
            return $next($request);
        }

        if ($request->routeIs('security.mfa.*', 'logout', 'password.confirm', 'password.update')) {
            return $next($request);
        }

        $routeName = (string) ($request->route()?->getName() ?? '');
        if (! $this->isHighRiskRoute($routeName)) {
            return $next($request);
        }

        if (! $user->mfa_enabled_at) {
            return redirect()->route('security.mfa.setup');
        }
        if ((int) $request->session()->get('mfa_verified_user_id') !== (int) $user->id) {
            return redirect()->route('security.mfa.reauthenticate');
        }

        $verifiedAt = (int) $request->session()->get('mfa_verified_at', 0);
        if ($verifiedAt < now()->subHours(4)->timestamp) {
            return redirect()->route('security.mfa.reauthenticate');
        }

        return $next($request);
    }

    private function isHighRiskRoute(string $routeName): bool
    {
        foreach ([
            'property.accounting.',
            'property.financials.',
            'property.revenue.',
            'property.invoices.',
            'property.reports.',
            'property.exports.',
            'property.reports.export.',
            'property.payments.',
            'property.revenue.payments.',
            'property.revenue.payments.reversal.',
            'property.revenue.invoices.credit_note',
            'property.revenue.rent_penalties.reverse',
            'property.landlords.update',
            'property.landlords.show',
            'property.landlords.index',
            'property.landlords.documents.',
            'property.landlords.statement',
        ] as $prefix) {
            if (str_starts_with($routeName, $prefix)) {
                return true;
            }
        }

        return str_contains($routeName, 'export')
            && str_starts_with($routeName, 'property.');
    }
}
