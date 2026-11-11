<?php

namespace App\Http\Middleware;

use App\Jobs\GenerateRouteReportExport;
use App\Models\ReportExport;
use App\Models\ReportExportAudit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class QueueReportExportRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        $format = strtolower((string) $request->query('export', $request->query('format', '')));
        if (! $request->boolean('async_export') || ! in_array($format, ['csv', 'xls', 'xlsx', 'pdf', 'word'], true)) {
            return $next($request);
        }

        $user = $request->user();
        if (! $user) {
            abort(401);
        }

        // This middleware runs at the portal group level, before route-level
        // permission middleware. Preserve those checks for queued GET exports.
        foreach ($request->route()?->middleware() ?? [] as $routeMiddleware) {
            if (str_starts_with($routeMiddleware, 'property.permission:')) {
                $permission = substr($routeMiddleware, strlen('property.permission:'));
                app(EnsurePropertyPermission::class)->handle($request, static fn () => response(), $permission);
            } elseif (str_starts_with($routeMiddleware, 'property.any_permission:')) {
                $permissions = substr($routeMiddleware, strlen('property.any_permission:'));
                app(EnsureAnyPropertyPermission::class)->handle($request, static fn () => response(), $permissions);
            } elseif ($routeMiddleware === 'property.hr.manage') {
                app(EnsureHrManagementAccess::class)->handle($request, static fn () => response());
            }
        }

        $query = $request->query();
        unset($query['async_export'], $query['_token']);
        $routeName = (string) ($request->route()?->getName() ?? 'report');
        $title = Str::headline(str_replace('.', ' ', $routeName));
        $export = ReportExport::create([
            'user_id' => $user->id,
            'title' => $title,
            'format' => $format === 'xlsx' ? 'xls' : $format,
            'filters' => $query,
            'status' => 'queued',
            'disk' => 'local',
            'expires_at' => now()->addDays(7),
        ]);
        ReportExportAudit::create([
            'report_export_id' => $export->id,
            'user_id' => $user->id,
            'action' => 'requested',
            'ip_address' => $request->ip(),
            'details' => ['route' => $routeName, 'format' => $format, 'filters' => $query],
        ]);

        GenerateRouteReportExport::dispatch($export->id, '/'.ltrim($request->path(), '/'), $query, $user->id);

        return redirect()->route('property.exports.index')->with('success', 'Your report is generating in the background. We will notify you when it is ready.');
    }
}
