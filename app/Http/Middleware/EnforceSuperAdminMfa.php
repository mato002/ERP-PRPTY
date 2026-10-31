<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceSuperAdminMfa
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! ($user->is_super_admin ?? false)) {
            return $next($request);
        }

        if ($request->routeIs('security.mfa.*', 'logout', 'password.confirm', 'password.update')) {
            return $next($request);
        }

        if (! $user->mfa_enabled_at) {
            return redirect()->route('security.mfa.setup');
        }

        if ((int) $request->session()->get('mfa_verified_user_id') !== (int) $user->id) {
            return redirect()->route('security.mfa.reauthenticate');
        }

        $verifiedAt = (int) $request->session()->get('mfa_verified_at', 0);
        if ($verifiedAt < now()->subHours(12)->timestamp) {
            return redirect()->route('security.mfa.reauthenticate');
        }

        return $next($request);
    }
}
