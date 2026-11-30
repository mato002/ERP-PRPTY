<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use App\Models\Employee;
use App\Services\Property\PropertyHrEmployeeService;

/** Restricts agency-only destinations for owners managing their own portfolio. */
class EnsureSelfManagedWorkspaceRouteAccess
{
    /** @var list<string> */
    private const AGENCY_ONLY_ROUTES = [
        'property.hr.*',
        'property.landlords.*',
        'property.properties.landlords.*',
        'property.reports.landlord',
        'property.reports.landlord.*',
        'property.accounting.payables.landlord*',
        'property.accounting.payables.property_commissions',
        'property.accounting.reports.landlord_remittance',
        'property.financials.owner_balances',
        'property.financials.commission',
        'property.accounting.payroll*',
        'property.settings.commission*',
        'property.settings.system_setup.landlord_fields*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $routeName = (string) ($request->route()?->getName() ?? '');

        if ($user?->isSelfManagedLandlordWorkspace() && $routeName !== '') {
            if ($this->isCaretakerRouteAllowed($request, $routeName)) {
                return $next($request);
            }

            foreach (self::AGENCY_ONLY_ROUTES as $pattern) {
                if (Str::is($pattern, $routeName)) {
                    abort(403, 'This page is not available in a self-managed property workspace.');
                }
            }
        }

        return $next($request);
    }

    private function isCaretakerRouteAllowed(Request $request, string $routeName): bool
    {
        $hr = app(PropertyHrEmployeeService::class);

        if (Str::is('property.field_officers.*', $routeName)) {
            return true; // Legacy caretaker URLs redirect to the employee-backed caretaker workspace.
        }

        if ($routeName === 'property.hr.employees.index') {
            return $request->query('role_type') === 'field_officer';
        }

        if ($routeName === 'property.hr.employees.create') {
            return $request->boolean('field_officer') || $hr->isFieldOfficerJobTitle($request->query('job_title'));
        }

        if ($routeName === 'property.hr.employees.store') {
            $roleIds = array_filter((array) $request->input('role_ids', []), static fn ($id): bool => is_numeric($id));
            return $request->boolean('is_field_officer')
                || $hr->isFieldOfficerJobTitle($request->input('job_title'))
                || $hr->rolesIncludeFieldOfficer($roleIds);
        }

        if (! Str::startsWith($routeName, 'property.hr.employees.')) {
            return false;
        }

        $employee = $request->route('employee');
        if (is_numeric($employee)) {
            $employee = Employee::query()->find((int) $employee);
        }
        if (! $employee instanceof Employee || ! $hr->queryForActor($request->user())->whereKey($employee->getKey())->exists()
            || ! $hr->isFieldOfficerEmployee($employee)) {
            return false;
        }

        // Caretaker profiles expose only profile, access and property assignment operations.
        if (in_array($routeName, [
            'property.hr.employees.show',
            'property.hr.employees.edit',
            'property.hr.employees.update',
            'property.hr.employees.send_login',
            'property.hr.employees.revoke_login',
            'property.hr.employees.restore_login',
            'property.hr.employees.permissions.update',
            'property.hr.employees.properties.assign',
            'property.hr.employees.properties.detach',
        ], true)) {
            if ($routeName === 'property.hr.employees.show') {
                return in_array((string) $request->query('tab', 'overview'), ['overview', 'access', 'portfolio'], true);
            }

            return true;
        }

        return false;
    }
}
