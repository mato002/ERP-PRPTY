<?php

namespace App\Providers;

use App\Http\Middleware\EnsureModuleAccess;
use App\Http\Middleware\EnsurePropertyModuleAccess;
use App\Http\Middleware\EnsurePropertyPermission;
use App\Http\Middleware\EnsurePropertyPortalRole;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Models\DepositDefinition;
use App\Models\ExpenseDefinition;
use App\Models\PmInvoice;
use App\Models\PmInvoicePenaltyApplication;
use App\Models\PmLease;
use App\Models\PmPaymentAllocation;
use App\Models\PmMaintenanceJob;
use App\Models\PmMaintenanceRequest;
use App\Models\PmMaintenanceJob;
use App\Models\PmAmenity;
use App\Models\PmListingApplication;
use App\Models\PmListingLead;
use App\Models\PmTenantNotice;
use App\Models\PmUnitMovement;
use App\Models\PmVendor;
use App\Models\PmPayment;
use App\Models\PmTenant;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\User;
use App\Models\UnassignedPayment;
use App\Observers\PropertyDashboardCacheObserver;
use App\Observers\WorkspaceDynamicFieldsObserver;
use App\Support\Property\PropertySessionActivity;
use App\Support\Property\OperatingRegion;
use App\View\Compilers\AppBladeCompiler;
use Illuminate\Auth\Events\Login;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\ServiceProvider;
use RuntimeException;
use Illuminate\View\DynamicComponent;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Fallback container aliases for middleware strings when production caches are stale.
        $this->app->bind('module.access', EnsureModuleAccess::class);
        $this->app->bind('property.portal', EnsurePropertyPortalRole::class);
        $this->app->bind('property.permission', EnsurePropertyPermission::class);
        $this->app->bind('property.module', EnsurePropertyModuleAccess::class);
        $this->app->bind('superadmin', EnsureSuperAdmin::class);

        $this->app->extend('blade.compiler', function ($_compiler, $app) {
            $blade = new AppBladeCompiler(
                $app['files'],
                $app['config']['view.compiled'],
                $app['config']->get('view.relative_hash', false) ? $app->basePath() : '',
                $app['config']->get('view.cache', true),
                $app['config']->get('view.compiled_extension', 'php'),
                $app['config']->get('view.check_cache_timestamps', true),
            );

            $blade->component('dynamic-component', DynamicComponent::class);

            return $blade;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::useHotFile(storage_path('framework/vite.hot'));

        Password::defaults(static fn () => Password::min(12)
            ->mixedCase()
            ->numbers()
            ->symbols()
            ->uncompromised());

        Event::listen(Login::class, static function (Login $event): void {
            if (request()->hasSession()) {
                request()->session()->put(PropertySessionActivity::SESSION_KEY, now()->timestamp);
            }
        });

        if (config('app.env') === 'production') {
            URL::forceScheme('https');
            URL::forceRootUrl(config('app.url'));
        }

        $this->loadGroupedMigrationPaths();
        $this->guardAgainstDestructiveLocalCommands();

        $dashboardCacheObserver = PropertyDashboardCacheObserver::class;
        foreach ([
            PmInvoice::class,
            PmPayment::class,
            PmPaymentAllocation::class,
            PmInvoicePenaltyApplication::class,
            PmLease::class,
            PmTenant::class,
            Property::class,
            PropertyUnit::class,
            PmMaintenanceRequest::class,
            PmMaintenanceJob::class,
            UnassignedPayment::class,
            ExpenseDefinition::class,
            DepositDefinition::class,
        ] as $model) {
            $model::observe($dashboardCacheObserver);
        }

        $customFieldsObserver = WorkspaceDynamicFieldsObserver::class;
        foreach ([
            Property::class,
            PropertyUnit::class,
            PmAmenity::class,
            User::class,
            PmListingLead::class,
            PmListingApplication::class,
            PmTenant::class,
            PmLease::class,
            PmMaintenanceRequest::class,
            PmMaintenanceJob::class,
            PmVendor::class,
            PmInvoice::class,
            PmTenantNotice::class,
            PmUnitMovement::class,
        ] as $model) {
            $model::observe($customFieldsObserver);
        }

        Paginator::defaultView('pagination::tailwind');
        Paginator::defaultSimpleView('pagination::simple-tailwind');

        // Only property sidebars read this flag; avoid Schema/DB work on every view render.
        $allowDestructiveDbCommands = filter_var((string) env('ALLOW_DESTRUCTIVE_DB_COMMANDS', false), FILTER_VALIDATE_BOOLEAN);
        View::composer([
            'layouts.property.*',
            'layouts.property_sidebar_*',
        ], function ($view) use ($allowDestructiveDbCommands) {
            $view->with('allowDestructiveDbCommands', $allowDestructiveDbCommands);
        });
        View::composer('property.*', function ($view): void {
            $region = OperatingRegion::current();
            $view->with('operatingRegion', $region)
                ->with('workspaceCurrency', $region['currency'])
                ->with('workspaceCountryCode', $region['code']);
        });
    }

    private function loadGroupedMigrationPaths(): void
    {
        foreach (['core', 'property', 'shared'] as $group) {
            $path = database_path('migrations/'.$group);
            if (is_dir($path)) {
                $this->loadMigrationsFrom($path);
            }
        }
    }

    private function guardAgainstDestructiveLocalCommands(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $argv = $_SERVER['argv'] ?? [];
        $command = (string) ($argv[1] ?? '');
        if ($command === '') {
            return;
        }

        $blocked = [
            'migrate:fresh',
            'migrate:refresh',
            'db:wipe',
            'db:reset',
            'schema:drop',
        ];

        if (! in_array($command, $blocked, true)) {
            return;
        }

        $this->assertDestructiveDbCommandAllowed($command);
    }

    private function assertDestructiveDbCommandAllowed(string $command): void
    {
        $connection = (string) config('database.default', 'mysql');
        $database = (string) config("database.connections.{$connection}.database", '');

        $allow = filter_var((string) env('ALLOW_DESTRUCTIVE_DB_COMMANDS', false), FILTER_VALIDATE_BOOLEAN);

        if ($database !== '' && ! str_ends_with(strtolower($database), '_test') && ! $allow) {
            throw new RuntimeException(
                'Blocked destructive database command "'.$command.'" on database "'.$database.'". '
                .'Use a dedicated *_test database for PHPUnit (RefreshDatabase runs migrate:fresh), '
                .'or set ALLOW_DESTRUCTIVE_DB_COMMANDS=true only when you intentionally want to wipe this database.'
            );
        }

        if (! $this->app->environment('local')) {
            return;
        }

        if ($allow) {
            return;
        }

        throw new RuntimeException(
            'Blocked destructive database command "'.$command.'" in local environment. '
            .'Set ALLOW_DESTRUCTIVE_DB_COMMANDS=true only when you intentionally want to wipe/reset data.'
        );
    }
}
