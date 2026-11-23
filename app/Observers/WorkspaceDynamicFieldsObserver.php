<?php

namespace App\Observers;

use App\Http\Middleware\ValidateWorkspaceDynamicFields;
use App\Models\PmAmenity;
use App\Models\PmInvoice;
use App\Models\PmLease;
use App\Models\PmListingApplication;
use App\Models\PmListingLead;
use App\Models\PmMaintenanceJob;
use App\Models\PmMaintenanceRequest;
use App\Models\PmTenant;
use App\Models\PmTenantNotice;
use App\Models\PmUnitMovement;
use App\Models\PmVendor;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\User;
use App\Services\Property\WorkspaceDynamicFields;
use Illuminate\Database\Eloquent\Model;

class WorkspaceDynamicFieldsObserver
{
    /** Persist submitted custom values only against the entity for this form. */
    public function saved(Model $record): void
    {
        if (app()->runningInConsole() || ! request()->attributes->has(ValidateWorkspaceDynamicFields::REQUEST_MODULE_ATTRIBUTE)) {
            return;
        }

        $module = (string) request()->attributes->get(ValidateWorkspaceDynamicFields::REQUEST_MODULE_ATTRIBUTE);
        $modelModules = [
            Property::class => ['property_onboarding'],
            PropertyUnit::class => ['unit'],
            PmAmenity::class => ['amenity'],
            User::class => ['landlord'],
            PmListingLead::class => ['lead'],
            PmListingApplication::class => ['rental_application'],
            PmTenant::class => ['tenant'],
            PmLease::class => ['lease'],
            PmMaintenanceRequest::class => ['maintenance'],
            PmMaintenanceJob::class => ['maintenance'],
            PmVendor::class => ['vendor'],
            PmInvoice::class => ['invoice'],
            PmTenantNotice::class => ['tenant_notice'],
            PmUnitMovement::class => ['movement'],
        ];

        if (! in_array($module, $modelModules[$record::class] ?? [], true)) {
            return;
        }

        app(WorkspaceDynamicFields::class)->save($record, $module, request()->input('custom_fields', []));
    }
}
