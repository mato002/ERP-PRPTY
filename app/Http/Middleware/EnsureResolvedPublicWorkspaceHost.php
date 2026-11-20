<?php

namespace App\Http\Middleware;

use App\Support\Property\PropertyWorkspaceBranding;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureResolvedPublicWorkspaceHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (PropertyWorkspaceBranding::isManagedPublicWorkspaceHost($request->getHost())
            && PropertyWorkspaceBranding::resolvePublicSiteAgentUserId($request->getHost()) === null) {
            abort(404);
        }

        return $next($request);
    }
}
