<?php

namespace App\Http\Middleware;

use App\Support\Property\PropertyHrAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureHrManagementAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(PropertyHrAccess::canManageRequest($request), 403, 'You do not have permission to manage HR in this workspace.');

        return $next($request);
    }
}
