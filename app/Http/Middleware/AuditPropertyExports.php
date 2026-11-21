<?php

namespace App\Http\Middleware;

use App\Models\ReportExportAudit;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuditPropertyExports
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = $request->user();
        $routeName = (string) ($request->route()?->getName() ?? '');

        if ($user
            && str_starts_with($routeName, 'property.')
            && str_contains($routeName, 'export')
            && ! str_starts_with($routeName, 'property.exports.')) {
            try {
                ReportExportAudit::query()->create([
                    'report_export_id' => null,
                    'user_id' => (int) $user->id,
                    'action' => 'streamed_export',
                    'ip_address' => $request->ip(),
                    'details' => [
                        'route' => $routeName,
                        'method' => $request->method(),
                        'filters' => $request->query(),
                        'status' => $response->getStatusCode(),
                    ],
                ]);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return $response;
    }
}
