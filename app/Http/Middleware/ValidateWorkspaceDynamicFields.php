<?php

namespace App\Http\Middleware;

use App\Services\Property\WorkspaceDynamicFields;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class ValidateWorkspaceDynamicFields
{
    public const REQUEST_MODULE_ATTRIBUTE = 'property_dynamic_fields_module';

    /** @var array<string, string> */
    private const ROUTE_MODULES = [
        'property.properties.store' => 'property_onboarding',
        'property.properties.update' => 'property_onboarding',
        'property.units.store' => 'unit',
        'property.units.update' => 'unit',
        'property.properties.amenities.store' => 'amenity',
        'property.properties.amenities.update' => 'amenity',
        'property.landlords.onboard' => 'landlord',
        'property.landlords.update' => 'landlord',
        'property.listings.leads.store' => 'lead',
        'property.listings.applications.store' => 'rental_application',
        'property.tenants.store' => 'tenant',
        'property.tenants.update' => 'tenant',
        'property.leases.store' => 'lease',
        'property.leases.update' => 'lease',
        'property.maintenance.requests.store' => 'maintenance',
        'property.maintenance.requests.update' => 'maintenance',
        'property.maintenance.jobs.store' => 'maintenance',
        'property.maintenance.jobs.update' => 'maintenance',
        'property.vendors.store' => 'vendor',
        'property.vendors.update' => 'vendor',
        'property.invoices.store' => 'invoice',
        'property.revenue.invoices.update' => 'invoice',
        'property.tenants.notices.store' => 'tenant_notice',
        'property.tenants.movements.store' => 'movement',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $routeName = (string) ($request->route()?->getName() ?? '');
        $module = self::ROUTE_MODULES[$routeName] ?? null;
        if ($module !== null) {
            $request->attributes->set(self::REQUEST_MODULE_ATTRIBUTE, $module);
            $rules = app(WorkspaceDynamicFields::class)->validationRules($module);
            if ($rules !== []) {
                Validator::make($request->all(), $rules)->validate();
            }
        }

        return $next($request);
    }
}
