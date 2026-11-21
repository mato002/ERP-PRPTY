<?php

use App\Http\Middleware\ConfigureViteHotRequests;
use App\Http\Middleware\EnsureActivePropertySystem;
use App\Http\Middleware\EnsureAnyPropertyPermission;
use App\Http\Middleware\EnsureHrManagementAccess;
use App\Http\Middleware\EnsurePropertyModuleAccess;
use App\Http\Middleware\EnsurePropertyPermission;
use App\Http\Middleware\EnsurePropertyPortalRole;
use App\Http\Middleware\EnsureModuleAccess;
use App\Http\Middleware\CheckAgentSubscription;
use App\Http\Middleware\EnsurePropertyUnitCapacity;
use App\Http\Middleware\EnsureSubscriptionPackageFeature;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnforceSuperAdminMfa;
use App\Http\Middleware\EnforcePropertyFinanceMfa;
use App\Http\Middleware\AuditPropertyExports;
use App\Http\Middleware\RequireFreshPassword;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('web')
                ->group(base_path('routes/property_portal.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prependToGroup('web', ConfigureViteHotRequests::class);
        $middleware->appendToGroup('web', EnforceSuperAdminMfa::class);
        $middleware->appendToGroup('web', EnforcePropertyFinanceMfa::class);
        $middleware->appendToGroup('web', AuditPropertyExports::class);
        $middleware->alias([
            'property.system' => EnsureActivePropertySystem::class,
            'property.portal' => EnsurePropertyPortalRole::class,
            'property.permission' => EnsurePropertyPermission::class,
            'property.any_permission' => EnsureAnyPropertyPermission::class,
            'property.hr.manage' => EnsureHrManagementAccess::class,
            'property.module' => EnsurePropertyModuleAccess::class,
            'property.subscription' => CheckAgentSubscription::class,
            'property.package_feature' => EnsureSubscriptionPackageFeature::class,
            'property.unit_capacity' => EnsurePropertyUnitCapacity::class,
            'module.access' => EnsureModuleAccess::class,
            'superadmin' => EnsureSuperAdmin::class,
            'password.fresh' => RequireFreshPassword::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, \Illuminate\Http\Request $request) {
            $message = 'That upload is larger than this server accepts. Photos and videos on a maintenance request must stay within 1 GB in total.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 413);
            }

            return redirect()->back()->with('error', $message);
        });
    })->create();
