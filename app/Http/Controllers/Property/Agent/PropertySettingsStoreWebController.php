<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\DepositDefinition;
use App\Models\AccountingChartAccount;
use App\Models\ExpenseDefinition;
use App\Models\PmPermission;
use App\Models\PmRole;
use App\Models\PmForwarderToken;
use App\Models\Property;
use App\Models\PropertyPortalSetting;
use App\Models\PropertyUnit;
use App\Models\User;
use App\Support\Property\BankIntegrationConfig;
use App\Support\Property\BankIntegrationRegistry;
use App\Support\Property\PropertyBrandPalette;
use App\Support\Property\PropertyNavMode;
use App\Support\Property\PropertyNavPlacement;
use App\Support\Property\PropertyPortalTheme;
use App\Support\Property\PropertyWorkspaceBranding;
use App\Services\EquityBankService;
use App\Services\Property\PropertyActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PropertySettingsStoreWebController extends Controller
{
    public function systemSetup(): View
    {
        $fieldModules = $this->systemSetupFieldModules();
        $moduleSettingKeys = array_map(
            fn (array $module): string => $this->systemSetupModuleSettingKey((string) $module['key']),
            $fieldModules,
        );
        $settingKeys = array_merge($moduleSettingKeys, [
            'system_setup_forms_count',
            'system_setup_workflows_count',
            'system_setup_templates_count',
        ]);
        $settings = collect($settingKeys)->mapWithKeys(fn (string $key) => [
            $key => in_array($key, ['system_setup_workflows_count', 'system_setup_templates_count'], true)
                ? PropertyPortalSetting::getGlobalValue($key, '0')
                : PropertyPortalSetting::getWorkspaceValue($key, '0'),
        ])->all();
        $fieldCounts = [];
        $configuredModuleKeys = collect($fieldModules)
            ->pluck('key')
            ->filter(function (string $module) use ($settings, &$fieldCounts): bool {
                $raw = $settings[$this->systemSetupModuleSettingKey($module)] ?? '';
                $fieldCounts[$module] = count($this->configuredFieldsFromRaw($module, $raw));

                return $this->isSystemSetupModuleConfigured($module, $raw);
            })
            ->values()
            ->all();

        return property_view('property.agent.settings.system_setup.index', [
            'formsCount' => (int) ($settings['system_setup_forms_count'] ?? '0'),
            'propertyOnboardingFieldsCount' => $fieldCounts['property_onboarding'] ?? 0,
            'unitFieldsCount' => $fieldCounts['unit'] ?? 0,
            'amenityFieldsCount' => $fieldCounts['amenity'] ?? 0,
            'landlordFieldsCount' => $fieldCounts['landlord'] ?? 0,
            'leadFieldsCount' => $fieldCounts['lead'] ?? 0,
            'rentalApplicationFieldsCount' => $fieldCounts['rental_application'] ?? 0,
            'tenantFieldsCount' => $fieldCounts['tenant'] ?? 0,
            'leaseFieldsCount' => $fieldCounts['lease'] ?? 0,
            'maintenanceFieldsCount' => $fieldCounts['maintenance'] ?? 0,
            'vendorFieldsCount' => $fieldCounts['vendor'] ?? 0,
            'invoiceFieldsCount' => $fieldCounts['invoice'] ?? 0,
            'tenantNoticeFieldsCount' => $fieldCounts['tenant_notice'] ?? 0,
            'movementFieldsCount' => $fieldCounts['movement'] ?? 0,
            'workflowsCount' => (int) ($settings['system_setup_workflows_count'] ?? '0'),
            'templatesCount' => (int) ($settings['system_setup_templates_count'] ?? '0'),
            'accessCount' => Schema::hasTable('pm_roles') ? (int) PmRole::query()->count() : 0,
            'fieldModuleCompletion' => [
                'total' => count($fieldModules),
                'configured' => count($configuredModuleKeys),
                'pending' => max(0, count($fieldModules) - count($configuredModuleKeys)),
                'configured_keys' => $configuredModuleKeys,
                'items' => $fieldModules,
            ],
        ]);
    }

    public function systemSetupApplication(): View
    {
        return property_view('property.agent.settings.system_setup.application', [
            'navigationMode' => PropertyNavMode::current(request()->user()),
            'navigationPlacement' => PropertyNavPlacement::current(),
            'openTasksEnabled' => PropertyPortalSetting::getGlobalValue('property_open_tasks_enabled', '1'),
            'uiV2Enabled' => PropertyPortalSetting::getGlobalValue('property_ui_v2')
                ?? (config('property.ui_v2', false) ? '1' : '0'),
        ]);
    }

    public function storeSystemSetupApplication(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'property_nav_mode' => ['required', Rule::in(['classic', 'workspace', 'hybrid'])],
            'property_nav_placement' => ['required', Rule::in(['sidebar', 'header', 'both'])],
            'property_open_tasks_enabled' => ['required', Rule::in(['0', '1'])],
            'property_ui_v2' => ['required', Rule::in(['0', '1'])],
        ]);

        if (PropertyWorkspaceBranding::resolveViewerAgentUserId($request->user()) !== null) {
            PropertyPortalSetting::setWorkspaceValue('property_nav_mode', $data['property_nav_mode']);
            PropertyPortalSetting::setWorkspaceValue('property_nav_placement', $data['property_nav_placement']);
        } else {
            PropertyPortalSetting::setGlobalValue('property_nav_mode', $data['property_nav_mode']);
            PropertyPortalSetting::setGlobalValue('property_nav_placement', $data['property_nav_placement']);
        }
        PropertyPortalSetting::setGlobalValue('property_open_tasks_enabled', $data['property_open_tasks_enabled']);
        PropertyPortalSetting::setGlobalValue('property_ui_v2', $data['property_ui_v2']);

        return back()->with('success', __('Application settings saved.'));
    }

    public function systemSetupForms(): View
    {
        return property_view('property.agent.settings.system_setup.forms', [
            'tenantMoveInEnabled' => PropertyPortalSetting::getWorkspaceValue('form_tenant_move_in_enabled', '1') === '1',
            'maintenanceEnabled' => PropertyPortalSetting::getWorkspaceValue('form_maintenance_enabled', '1') === '1',
        ]);
    }

    public function storeSystemSetupForms(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tenant_move_in_enabled' => ['nullable', 'in:0,1'],
            'maintenance_enabled' => ['nullable', 'in:0,1'],
        ]);

        PropertyPortalSetting::setWorkspaceValue('form_tenant_move_in_enabled', (string) ($data['tenant_move_in_enabled'] ?? '0'));
        PropertyPortalSetting::setWorkspaceValue('form_maintenance_enabled', (string) ($data['maintenance_enabled'] ?? '0'));
        PropertyPortalSetting::setWorkspaceValue('system_setup_forms_count', '2');

        return back()->with('success', __('Form setup saved.'));
    }

    public function systemSetupPropertyOnboardingFields(): View
    {
        return property_view('property.agent.settings.system_setup.property_onboarding_fields', [
            'fields' => $this->configuredFields('property_onboarding'),
        ]);
    }

    public function storeSystemSetupPropertyOnboardingFields(Request $request): RedirectResponse
    {
        $fields = $this->validateDynamicFields($request);

        PropertyPortalSetting::setWorkspaceValue(
            'system_setup_property_onboarding_fields_json',
            json_encode($fields, JSON_UNESCAPED_UNICODE)
        );
        PropertyPortalSetting::setWorkspaceValue('system_setup_forms_count', (string) max(2, count($fields)));

        return back()->with('success', __('Property onboarding fields updated.'));
    }

    public function systemSetupUnitFields(): View
    {
        return property_view('property.agent.settings.system_setup.unit_fields', [
            'fields' => $this->configuredFields('unit'),
        ]);
    }

    public function storeSystemSetupUnitFields(Request $request): RedirectResponse
    {
        $fields = $this->validateDynamicFields($request);

        PropertyPortalSetting::setWorkspaceValue(
            'system_setup_unit_fields_json',
            json_encode($fields, JSON_UNESCAPED_UNICODE)
        );
        PropertyPortalSetting::setWorkspaceValue('system_setup_forms_count', (string) max(2, count($fields)));

        return back()->with('success', __('Unit fields updated.'));
    }

    public function systemSetupAmenityFields(): View
    {
        return $this->renderModuleFieldSetup('amenity', 'Amenity fields', 'Configure amenity form fields used when creating/updating amenities.');
    }

    public function storeSystemSetupAmenityFields(Request $request): RedirectResponse
    {
        return $this->storeModuleFieldSetup($request, 'amenity', 'Amenity fields updated.');
    }

    public function systemSetupLandlordFields(): View
    {
        return $this->renderModuleFieldSetup('landlord', 'Landlord fields', 'Configure landlord onboarding/profile form fields.');
    }

    public function storeSystemSetupLandlordFields(Request $request): RedirectResponse
    {
        return $this->storeModuleFieldSetup($request, 'landlord', 'Landlord fields updated.');
    }

    public function systemSetupLeadFields(): View
    {
        return $this->renderModuleFieldSetup('lead', 'Lead fields', 'Configure listing lead capture and qualification fields.');
    }

    public function storeSystemSetupLeadFields(Request $request): RedirectResponse
    {
        return $this->storeModuleFieldSetup($request, 'lead', 'Lead fields updated.');
    }

    public function systemSetupRentalApplicationFields(): View
    {
        return $this->renderModuleFieldSetup('rental_application', 'Rental application fields', 'Configure rental application form fields and checks.');
    }

    public function storeSystemSetupRentalApplicationFields(Request $request): RedirectResponse
    {
        return $this->storeModuleFieldSetup($request, 'rental_application', 'Rental application fields updated.');
    }

    public function systemSetupTenantFields(): View
    {
        return $this->renderModuleFieldSetup('tenant', 'Tenant fields', 'Configure tenant onboarding/profile form fields.');
    }

    public function storeSystemSetupTenantFields(Request $request): RedirectResponse
    {
        return $this->storeModuleFieldSetup($request, 'tenant', 'Tenant fields updated.');
    }

    public function systemSetupLeaseFields(): View
    {
        return $this->renderModuleFieldSetup('lease', 'Lease fields', 'Configure lease creation and update form fields.');
    }

    public function storeSystemSetupLeaseFields(Request $request): RedirectResponse
    {
        return $this->storeModuleFieldSetup($request, 'lease', 'Lease fields updated.');
    }

    public function systemSetupMaintenanceFields(): View
    {
        return $this->renderModuleFieldSetup('maintenance', 'Maintenance fields', 'Configure maintenance request and work-order form fields.');
    }

    public function storeSystemSetupMaintenanceFields(Request $request): RedirectResponse
    {
        return $this->storeModuleFieldSetup($request, 'maintenance', 'Maintenance fields updated.');
    }

    public function systemSetupVendorFields(): View
    {
        return $this->renderModuleFieldSetup('vendor', 'Vendor fields', 'Configure vendor onboarding and profile fields.');
    }

    public function storeSystemSetupVendorFields(Request $request): RedirectResponse
    {
        return $this->storeModuleFieldSetup($request, 'vendor', 'Vendor fields updated.');
    }

    public function systemSetupInvoiceFields(): View
    {
        return $this->renderModuleFieldSetup('invoice', 'Invoice & payment fields', 'Configure invoice issue, payment capture, and settlement form fields.');
    }

    public function storeSystemSetupInvoiceFields(Request $request): RedirectResponse
    {
        return $this->storeModuleFieldSetup($request, 'invoice', 'Invoice & payment fields updated.');
    }

    public function systemSetupTenantNoticeFields(): View
    {
        return $this->renderModuleFieldSetup('tenant_notice', 'Tenant notice fields', 'Configure tenant notice/vacate form fields.');
    }

    public function storeSystemSetupTenantNoticeFields(Request $request): RedirectResponse
    {
        return $this->storeModuleFieldSetup($request, 'tenant_notice', 'Tenant notice fields updated.');
    }

    public function systemSetupMovementFields(): View
    {
        return $this->renderModuleFieldSetup('movement', 'Move-in / move-out fields', 'Configure move scheduling and movement tracking form fields.');
    }

    public function storeSystemSetupMovementFields(Request $request): RedirectResponse
    {
        return $this->storeModuleFieldSetup($request, 'movement', 'Move-in / move-out fields updated.');
    }

    public function systemSetupWorkflows(): View
    {
        $envOverride = config('property.workflow_automation_enabled');
        $workflowAutomationEnvIsSet = $envOverride !== null && $envOverride !== '';

        return property_view('property.agent.settings.system_setup.workflows', [
            'autoAssignTickets' => PropertyPortalSetting::getValue('workflow_auto_assign_tickets', '0') === '1',
            'autoReminders' => PropertyPortalSetting::getValue('workflow_auto_reminders', '0') === '1',
            'workflowAutomationEffective' => PropertyPortalSetting::isAnyScheduledPropertyAutomationOn(),
            'workflowAutomationEnvIsSet' => $workflowAutomationEnvIsSet,
            'rentInvoicesAuto' => PropertyPortalSetting::isRentInvoiceAutomationEnabled(),
            'waterInvoicesAuto' => PropertyPortalSetting::isWaterInvoiceAutomationEnabled(),
            'rentRemindersAuto' => PropertyPortalSetting::isRentReminderAutomationEnabled(),
            'waterPenaltiesAuto' => PropertyPortalSetting::isWaterPenaltyAutomationEnabled(),
            'rentPenaltiesAuto' => PropertyPortalSetting::isRentPenaltyAutomationEnabled(),
            'attachedUtilityChargesAuto' => PropertyPortalSetting::isAttachedUtilityChargeAutomationEnabled(),
            'invoiceDeliveryAuto' => PropertyPortalSetting::isInvoiceDeliveryAutomationEnabled(),
            'reminderLeadDays' => PropertyPortalSetting::getValue('workflow_reminder_lead_days', '3'),
            'maintenanceApprovalThreshold' => PropertyPortalSetting::getValue('workflow_maintenance_approval_threshold', '5000'),
            'rentDueDayDefault' => app(\App\Services\Property\RentDueDayResolver::class)->systemDefaultDueDay(),
            'rentDueDayEnvDefault' => (int) config('property.rent_due_day_default', 5),
            'notes' => PropertyPortalSetting::getValue('workflow_notes', ''),
        ]);
    }

    public function storeSystemSetupWorkflows(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'workflow_auto_assign_tickets' => ['nullable', 'in:0,1'],
            'workflow_auto_reminders' => ['nullable', 'in:0,1'],
            'workflow_auto_rent_invoices' => ['nullable', 'in:0,1'],
            'workflow_auto_water_invoices' => ['nullable', 'in:0,1'],
            'workflow_auto_rent_reminders' => ['nullable', 'in:0,1'],
            'workflow_auto_water_penalties' => ['nullable', 'in:0,1'],
            'workflow_auto_rent_penalties' => ['nullable', 'in:0,1'],
            'workflow_auto_attached_utility_charges' => ['nullable', 'in:0,1'],
            'workflow_auto_invoice_delivery' => ['nullable', 'in:0,1'],
            'workflow_reminder_lead_days' => ['nullable', 'integer', 'min:0', 'max:60'],
            'property_rent_due_day_default' => ['nullable', 'integer', 'min:1', 'max:31'],
            'workflow_maintenance_approval_threshold' => ['nullable', 'numeric', 'min:0'],
            'workflow_notes' => ['nullable', 'string', 'max:3000'],
        ]);

        PropertyPortalSetting::setValue('workflow_auto_assign_tickets', (string) ($data['workflow_auto_assign_tickets'] ?? '0'));
        PropertyPortalSetting::setValue('workflow_auto_reminders', (string) ($data['workflow_auto_reminders'] ?? '0'));
        PropertyPortalSetting::setValue('workflow_auto_rent_invoices', (string) ($data['workflow_auto_rent_invoices'] ?? '0'));
        PropertyPortalSetting::setValue('workflow_auto_water_invoices', (string) ($data['workflow_auto_water_invoices'] ?? '0'));
        PropertyPortalSetting::setValue('workflow_auto_rent_reminders', (string) ($data['workflow_auto_rent_reminders'] ?? '0'));
        PropertyPortalSetting::setValue('workflow_auto_water_penalties', (string) ($data['workflow_auto_water_penalties'] ?? '0'));
        PropertyPortalSetting::setValue('workflow_auto_rent_penalties', (string) ($data['workflow_auto_rent_penalties'] ?? '0'));
        PropertyPortalSetting::setValue('workflow_auto_attached_utility_charges', (string) ($data['workflow_auto_attached_utility_charges'] ?? '0'));
        PropertyPortalSetting::setValue('workflow_auto_invoice_delivery', (string) ($data['workflow_auto_invoice_delivery'] ?? '0'));
        PropertyPortalSetting::setValue('workflow_reminder_lead_days', (string) ($data['workflow_reminder_lead_days'] ?? 3));
        $rentDueDefault = $data['property_rent_due_day_default'] ?? null;
        if ($rentDueDefault === null || $rentDueDefault === '') {
            PropertyPortalSetting::setValue('property_rent_due_day_default', null);
        } else {
            PropertyPortalSetting::setValue(
                'property_rent_due_day_default',
                (string) \App\Services\Property\RentDueDayResolver::normalizeDueDay((int) $rentDueDefault)
            );
        }
        PropertyPortalSetting::setValue('workflow_notes', $data['workflow_notes'] ?? '');
        if ($request->exists('workflow_maintenance_approval_threshold')) {
            PropertyPortalSetting::setValue(
                'workflow_maintenance_approval_threshold',
                (string) ($data['workflow_maintenance_approval_threshold'] ?? '5000')
            );
        }
        PropertyPortalSetting::setValue('system_setup_workflows_count', '9');

        $this->logSettingsActivity('workflows', 'Workflow setup updated');

        return back()->with('success', __('Workflow setup saved.'));
    }

    public function systemSetupTemplates(): View
    {
        return property_view('property.agent.settings.system_setup.templates', [
            'leaseTemplate' => PropertyPortalSetting::getWorkspaceValue('template_lease_text', ''),
            'noticeTemplate' => PropertyPortalSetting::getWorkspaceValue('template_notice_text', ''),
        ]);
    }

    public function storeSystemSetupTemplates(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'template_lease_text' => ['nullable', 'string', 'max:10000'],
            'template_notice_text' => ['nullable', 'string', 'max:10000'],
        ]);

        PropertyPortalSetting::setWorkspaceValue('template_lease_text', $data['template_lease_text'] ?? '');
        PropertyPortalSetting::setWorkspaceValue('template_notice_text', $data['template_notice_text'] ?? '');
        PropertyPortalSetting::setValue('system_setup_templates_count', '2');

        $this->logSettingsActivity('templates', 'Template setup updated');

        return back()->with('success', __('Template setup saved.'));
    }

    public function rolePermissions(PmRole $pmRole): View
    {
        $this->ensureAccessControlDefaults();
        $pmRole->load('permissions:id');
        $permissionsByGroup = PmPermission::query()
            ->orderBy('group')
            ->orderBy('name')
            ->get(['id', 'key', 'name', 'group', 'description'])
            ->groupBy('group');

        return property_view('property.agent.settings.role_permissions', [
            'role' => $pmRole,
            'permissionsByGroup' => $permissionsByGroup,
            'selectedIds' => $pmRole->permissions->pluck('id')->map(static fn ($id) => (int) $id)->all(),
        ]);
    }

    public function systemSetupAccess(): View
    {
        if (! Schema::hasTable('pm_roles') || ! Schema::hasTable('pm_permissions')) {
            return property_view('property.agent.settings.system_setup.access', [
                'roles' => collect(),
                'permissionsByGroup' => collect(),
                'portalUsers' => collect(),
                'portalUserRbacSummaries' => [],
                'tablesReady' => false,
            ]);
        }

        $this->ensureAccessControlDefaults();

        $roles = PmRole::query()->with(['permissions:id,key,name,group'])->orderBy('portal_scope')->orderBy('name')->get();
        $permissionsByGroup = PmPermission::query()->orderBy('group')->orderBy('name')->get(['id', 'key', 'name', 'group'])->groupBy('group');

        $portalUsers = User::query()
            ->whereNotNull('property_portal_role')
            ->with([
                'pmRoles.permissions:id,key',
                'pmPermissions:id,key',
            ])
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'name', 'email', 'property_portal_role']);

        $portalUserRbacSummaries = [];
        foreach ($portalUsers as $user) {
            $rolePermIds = $user->pmRoles->flatMap(static fn (PmRole $r) => $r->permissions->pluck('id'))->unique()->values();
            $directIds = $user->pmPermissions->pluck('id');
            $effectiveIds = $rolePermIds->merge($directIds)->unique()->values();
            $portalUserRbacSummaries[$user->id] = [
                'from_roles_count' => $rolePermIds->count(),
                'direct_count' => $directIds->count(),
                'effective_count' => $effectiveIds->count(),
            ];
        }

        return property_view('property.agent.settings.system_setup.access', [
            'roles' => $roles,
            'permissionsByGroup' => $permissionsByGroup,
            'portalUsers' => $portalUsers,
            'portalUserRbacSummaries' => $portalUserRbacSummaries,
            'tablesReady' => true,
        ]);
    }

    public function storeSystemSetupRole(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:100', 'alpha_dash', 'unique:pm_roles,slug'],
            'portal_scope' => ['required', 'in:agent,landlord,tenant,any'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        PmRole::query()->create($data);
        PropertyPortalSetting::setValue('system_setup_access_count', (string) PmRole::query()->count());

        return back()->with('success', __('Role created.'));
    }

    public function updateSystemSetupRole(Request $request, PmRole $pmRole): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:100', 'alpha_dash', 'unique:pm_roles,slug,'.$pmRole->id],
            'portal_scope' => ['required', 'in:agent,landlord,tenant,any'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
        $pmRole->update($data);

        return back()->with('success', __('Role updated.'));
    }

    public function storeSystemSetupRoleClone(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'source_role_id' => ['required', 'integer', 'exists:pm_roles,id'],
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:100', 'alpha_dash', 'unique:pm_roles,slug'],
            'portal_scope' => ['required', 'in:agent,landlord,tenant,any'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $sourceRole = PmRole::query()->with('permissions:id')->findOrFail((int) $data['source_role_id']);
        $newRole = PmRole::query()->create([
            'name' => $data['name'],
            'slug' => $data['slug'],
            'portal_scope' => $data['portal_scope'],
            'description' => $data['description'] ?? '',
        ]);
        $newRole->permissions()->sync($sourceRole->permissions->pluck('id')->all());

        PropertyPortalSetting::setValue('system_setup_access_count', (string) PmRole::query()->count());

        return back()->with('success', __('Role cloned with permissions.'));
    }

    public function storeSystemSetupPermission(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'key' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9._-]+$/', 'unique:pm_permissions,key'],
            'group' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        PmPermission::query()->create([
            ...$data,
            'group' => $data['group'] !== '' ? $data['group'] : 'general',
        ]);

        return back()->with('success', __('Permission created.'));
    }

    public function updateSystemSetupPermission(Request $request, PmPermission $pmPermission): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'key' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9._-]+$/', 'unique:pm_permissions,key,'.$pmPermission->id],
            'group' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $pmPermission->update([
            ...$data,
            'group' => $data['group'] !== '' ? $data['group'] : 'general',
        ]);

        return back()->with('success', __('Permission updated.'));
    }

    public function destroySystemSetupPermission(PmPermission $pmPermission): RedirectResponse
    {
        $pmPermission->delete();

        return back()->with('success', __('Permission deleted.'));
    }

    public function storeSystemSetupRolePermissions(Request $request, PmRole $pmRole): RedirectResponse
    {
        $data = $request->validate([
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'exists:pm_permissions,id'],
        ]);

        $pmRole->permissions()->sync($data['permission_ids'] ?? []);

        return back()->with('success', __('Role permissions updated.'));
    }

    public function storeSystemSetupAccessMatrix(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'matrix_role_ids' => ['required', 'array', 'min:1'],
            'matrix_role_ids.*' => ['integer', 'exists:pm_roles,id'],
            'matrix' => ['nullable', 'array'],
            'matrix.*' => ['array'],
            'matrix.*.*' => ['integer', 'exists:pm_permissions,id'],
        ]);

        foreach ($data['matrix_role_ids'] as $roleId) {
            $roleId = (int) $roleId;
            $permIds = array_values(array_unique(array_map('intval', (array) $request->input('matrix.'.$roleId, []))));
            $role = PmRole::query()->find($roleId);
            if ($role) {
                $role->permissions()->sync($permIds);
            }
        }

        return back()->with('success', __('Role permission matrix saved.'));
    }

    public function storeSystemSetupUserRoles(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => ['integer', 'exists:pm_roles,id'],
        ]);

        $user->pmRoles()->sync($data['role_ids'] ?? []);

        return back()->with('success', __('User role assignments updated.'));
    }

    public function storeSystemSetupUserPermissions(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'exists:pm_permissions,id'],
        ]);

        $user->pmPermissions()->sync($data['permission_ids'] ?? []);

        return back()->with('success', __('User direct permissions updated.'));
    }

    private function configuredFields(string $module): array
    {
        $raw = PropertyPortalSetting::getWorkspaceValue($this->systemSetupModuleSettingKey($module), '');

        return $this->configuredFieldsFromRaw($module, $raw);
    }

    private function configuredFieldsFromRaw(string $module, ?string $raw): array
    {
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $normalized = collect($decoded)
                    ->filter(fn ($row) => is_array($row))
                    ->map(function (array $row) {
                        return [
                            'key' => trim((string) ($row['key'] ?? '')),
                            'label' => trim((string) ($row['label'] ?? '')),
                            'type' => trim((string) ($row['type'] ?? 'text')),
                            'required' => (bool) ($row['required'] ?? false),
                            'enabled' => ! array_key_exists('enabled', $row) || (bool) $row['enabled'],
                            'help_text' => trim((string) ($row['help_text'] ?? '')),
                            'options' => trim((string) ($row['options'] ?? '')),
                            'custom' => (bool) ($row['custom'] ?? false),
                        ];
                    })
                    ->filter(fn (array $row) => $row['key'] !== '' && $row['label'] !== '')
                    ->values()
                    ->all();

                if (! empty($normalized)) {
                    return $normalized;
                }
            }
        }

        return match ($module) {
            'unit' => $this->defaultUnitFields(),
            'amenity' => $this->defaultAmenityFields(),
            'landlord' => $this->defaultLandlordFields(),
            'lead' => $this->defaultLeadFields(),
            'rental_application' => $this->defaultRentalApplicationFields(),
            'tenant' => $this->defaultTenantFields(),
            'lease' => $this->defaultLeaseFields(),
            'maintenance' => $this->defaultMaintenanceFields(),
            'vendor' => $this->defaultVendorFields(),
            'invoice' => $this->defaultInvoiceFields(),
            'tenant_notice' => $this->defaultTenantNoticeFields(),
            'movement' => $this->defaultMovementFields(),
            default => $this->defaultPropertyOnboardingFields(),
        };
    }

    private function systemSetupFieldModules(): array
    {
        return [
            ['key' => 'property_onboarding', 'label' => 'Property onboarding fields'],
            ['key' => 'unit', 'label' => 'Unit fields'],
            ['key' => 'amenity', 'label' => 'Amenity fields'],
            ['key' => 'landlord', 'label' => 'Landlord fields'],
            ['key' => 'lead', 'label' => 'Lead fields'],
            ['key' => 'rental_application', 'label' => 'Rental application fields'],
            ['key' => 'tenant', 'label' => 'Tenant fields'],
            ['key' => 'lease', 'label' => 'Lease fields'],
            ['key' => 'maintenance', 'label' => 'Maintenance fields'],
            ['key' => 'vendor', 'label' => 'Vendor fields'],
            ['key' => 'invoice', 'label' => 'Invoice & payment fields'],
            ['key' => 'tenant_notice', 'label' => 'Tenant notice fields'],
            ['key' => 'movement', 'label' => 'Move-in / move-out fields'],
        ];
    }

    private function isSystemSetupModuleConfigured(string $module, ?string $raw = null): bool
    {
        $raw ??= PropertyPortalSetting::getValue($this->systemSetupModuleSettingKey($module), '');
        if (! is_string($raw) || trim($raw) === '') {
            return false;
        }
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return false;
        }

        return collect($decoded)
            ->filter(fn ($row) => is_array($row))
            ->contains(function (array $row): bool {
                return trim((string) ($row['key'] ?? '')) !== ''
                    && trim((string) ($row['label'] ?? '')) !== '';
            });
    }

    private function systemSetupModuleSettingKey(string $module): string
    {
        return match ($module) {
            'unit' => 'system_setup_unit_fields_json',
            'amenity' => 'system_setup_amenity_fields_json',
            'landlord' => 'system_setup_landlord_fields_json',
            'lead' => 'system_setup_lead_fields_json',
            'rental_application' => 'system_setup_rental_application_fields_json',
            'tenant' => 'system_setup_tenant_fields_json',
            'lease' => 'system_setup_lease_fields_json',
            'maintenance' => 'system_setup_maintenance_fields_json',
            'vendor' => 'system_setup_vendor_fields_json',
            'invoice' => 'system_setup_invoice_fields_json',
            'tenant_notice' => 'system_setup_tenant_notice_fields_json',
            'movement' => 'system_setup_movement_fields_json',
            default => 'system_setup_property_onboarding_fields_json',
        };
    }

    private function validateDynamicFields(Request $request): array
    {
        $data = $request->validate([
            'fields' => ['nullable', 'array', 'max:60'],
            'fields.*.key' => ['nullable', 'string', 'max:100'],
            'fields.*.label' => ['nullable', 'string', 'max:120'],
            'fields.*.type' => ['nullable', 'in:text,textarea,number,select,date,checkbox'],
            'fields.*.required' => ['nullable', 'in:0,1'],
            'fields.*.enabled' => ['nullable', 'in:0,1'],
            'fields.*.help_text' => ['nullable', 'string', 'max:300'],
            'fields.*.options' => ['nullable', 'string', 'max:1000'],
            'fields.*.custom' => ['nullable', 'in:0,1'],
        ]);

        $rows = [];
        $usedKeys = [];
        foreach (($data['fields'] ?? []) as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            $keyInput = trim((string) ($row['key'] ?? ''));
            $key = $keyInput !== '' ? Str::snake($keyInput) : Str::snake($label);
            $key = preg_replace('/[^a-z0-9_]/', '', (string) $key) ?? '';
            $type = trim((string) ($row['type'] ?? 'text'));
            $isCustom = (string) ($row['custom'] ?? '0') === '1';
            if ($isCustom && ! str_starts_with($key, 'custom_')) {
                $key = 'custom_'.$key;
            }

            if ($label === '' || $key === '') {
                continue;
            }

            $baseKey = $key;
            $suffix = 2;
            while (isset($usedKeys[$key])) {
                $key = $baseKey.'_'.$suffix++;
            }
            $usedKeys[$key] = true;

            $rows[] = [
                'key' => $key,
                'label' => $label,
                'type' => in_array($type, ['text', 'textarea', 'number', 'select', 'date', 'checkbox'], true) ? $type : 'text',
                'required' => (string) ($row['required'] ?? '0') === '1',
                'enabled' => (string) ($row['enabled'] ?? '1') === '1',
                'help_text' => trim((string) ($row['help_text'] ?? '')),
                'options' => trim((string) ($row['options'] ?? '')),
                'custom' => $isCustom,
            ];
        }

        $uniqueByKey = [];
        foreach ($rows as $row) {
            $uniqueByKey[$row['key']] = $row;
        }

        return array_values($uniqueByKey);
    }

    private function defaultPropertyOnboardingFields(): array
    {
        return [
            ['key' => 'name', 'label' => 'Property name', 'type' => 'text', 'required' => true, 'enabled' => true, 'help_text' => 'Official property name.', 'options' => ''],
            ['key' => 'code', 'label' => 'Property code', 'type' => 'text', 'required' => false, 'enabled' => true, 'help_text' => 'Auto-generated when blank.', 'options' => ''],
            ['key' => 'city', 'label' => 'City', 'type' => 'select', 'required' => false, 'enabled' => true, 'help_text' => 'Town/city where property is located.', 'options' => 'Nairobi, Nakuru, Mombasa, Kisumu'],
            ['key' => 'address_line', 'label' => 'Address line', 'type' => 'textarea', 'required' => false, 'enabled' => true, 'help_text' => 'Street/building description.', 'options' => ''],
            ['key' => 'commission_percent', 'label' => 'Commission %', 'type' => 'number', 'required' => false, 'enabled' => true, 'help_text' => 'Override commission for this property.', 'options' => ''],
            ['key' => 'rent_due_day', 'label' => 'Rent due day', 'type' => 'number', 'required' => false, 'enabled' => true, 'help_text' => 'Day of month rent is due (1–31).', 'options' => ''],
            ['key' => 'field_officer_id', 'label' => 'Field officer', 'type' => 'select', 'required' => false, 'enabled' => true, 'help_text' => 'Assigned portfolio manager.', 'options' => ''],
        ];
    }

    private function defaultUnitFields(): array
    {
        return [
            ['key' => 'property_id', 'label' => 'Property', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Parent property/building.', 'options' => ''],
            ['key' => 'label', 'label' => 'Unit label', 'type' => 'text', 'required' => true, 'enabled' => true, 'help_text' => 'Door/unit identifier.', 'options' => ''],
            ['key' => 'unit_type', 'label' => 'Unit type', 'type' => 'select', 'required' => false, 'enabled' => true, 'help_text' => 'Bedsitter, 1BR, shop, office, etc.', 'options' => 'Bedsitter, 1BR, 2BR, 3BR, Shop, Office'],
            ['key' => 'bedrooms', 'label' => 'Bedrooms', 'type' => 'number', 'required' => false, 'enabled' => true, 'help_text' => 'No. of bedrooms where applicable.', 'options' => ''],
            ['key' => 'rent_amount', 'label' => 'Rent amount', 'type' => 'number', 'required' => true, 'enabled' => true, 'help_text' => 'Monthly rent amount.', 'options' => ''],
            ['key' => 'status', 'label' => 'Status', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Current occupancy status.', 'options' => 'vacant, occupied, notice, owner_occupied'],
            ['key' => 'market_rent', 'label' => 'Market rent', 'type' => 'number', 'required' => false, 'enabled' => true, 'help_text' => 'Listing / target rent amount.', 'options' => ''],
            ['key' => 'legacy_area', 'label' => 'Legacy area (sq ft)', 'type' => 'number', 'required' => false, 'enabled' => true, 'help_text' => 'Imported floor area.', 'options' => ''],
            ['key' => 'floor', 'label' => 'Floor', 'type' => 'text', 'required' => false, 'enabled' => true, 'help_text' => 'Floor level or block.', 'options' => ''],
            ['key' => 'furnished', 'label' => 'Furnished', 'type' => 'checkbox', 'required' => false, 'enabled' => true, 'help_text' => 'Unit includes furniture.', 'options' => ''],
            ['key' => 'available_from', 'label' => 'Available from', 'type' => 'date', 'required' => false, 'enabled' => true, 'help_text' => 'When the unit becomes available.', 'options' => ''],
        ];
    }

    private function defaultAmenityFields(): array
    {
        return [
            ['key' => 'name', 'label' => 'Amenity name', 'type' => 'text', 'required' => true, 'enabled' => true, 'help_text' => 'Display name of the amenity.', 'options' => ''],
            ['key' => 'property_id', 'label' => 'Property', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Property this amenity belongs to.', 'options' => ''],
            ['key' => 'is_shared', 'label' => 'Shared amenity', 'type' => 'checkbox', 'required' => false, 'enabled' => true, 'help_text' => 'Whether all units can use it.', 'options' => ''],
            ['key' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'required' => false, 'enabled' => true, 'help_text' => 'Usage restrictions or details.', 'options' => ''],
        ];
    }

    private function defaultLandlordFields(): array
    {
        return [
            ['key' => 'name', 'label' => 'Full name', 'type' => 'text', 'required' => true, 'enabled' => true, 'help_text' => 'Landlord legal/display name.', 'options' => ''],
            ['key' => 'email', 'label' => 'Email', 'type' => 'text', 'required' => true, 'enabled' => true, 'help_text' => 'Primary email address.', 'options' => ''],
            ['key' => 'phone', 'label' => 'Phone', 'type' => 'text', 'required' => false, 'enabled' => true, 'help_text' => 'Primary contact number.', 'options' => ''],
            ['key' => 'id_number', 'label' => 'ID / registration', 'type' => 'text', 'required' => false, 'enabled' => true, 'help_text' => 'National ID or company registration.', 'options' => ''],
            ['key' => 'legacy_landlord_code', 'label' => 'Legacy landlord code', 'type' => 'text', 'required' => false, 'enabled' => true, 'help_text' => 'Import reference code.', 'options' => ''],
            ['key' => 'kra_pin', 'label' => 'KRA PIN', 'type' => 'text', 'required' => false, 'enabled' => true, 'help_text' => 'Tax PIN for settlements.', 'options' => ''],
            ['key' => 'address_line', 'label' => 'Postal / physical address', 'type' => 'text', 'required' => false, 'enabled' => true, 'help_text' => 'Landlord mailing address.', 'options' => ''],
        ];
    }

    private function defaultLeadFields(): array
    {
        return [
            ['key' => 'full_name', 'label' => 'Lead name', 'type' => 'text', 'required' => true, 'enabled' => true, 'help_text' => 'Prospect full name.', 'options' => ''],
            ['key' => 'phone', 'label' => 'Phone', 'type' => 'text', 'required' => true, 'enabled' => true, 'help_text' => 'Reachable phone number.', 'options' => ''],
            ['key' => 'email', 'label' => 'Email', 'type' => 'text', 'required' => false, 'enabled' => true, 'help_text' => 'Prospect email address.', 'options' => ''],
            ['key' => 'preferred_unit_type', 'label' => 'Preferred unit type', 'type' => 'select', 'required' => false, 'enabled' => true, 'help_text' => 'Preferred unit style.', 'options' => 'Bedsitter, 1BR, 2BR, 3BR, Shop, Office'],
            ['key' => 'budget', 'label' => 'Budget', 'type' => 'number', 'required' => false, 'enabled' => true, 'help_text' => 'Lead budget range.', 'options' => ''],
        ];
    }

    private function defaultRentalApplicationFields(): array
    {
        return [
            ['key' => 'applicant_name', 'label' => 'Applicant name', 'type' => 'text', 'required' => true, 'enabled' => true, 'help_text' => 'Main applicant full name.', 'options' => ''],
            ['key' => 'unit_id', 'label' => 'Applied unit', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Unit being applied for.', 'options' => ''],
            ['key' => 'monthly_income', 'label' => 'Monthly income', 'type' => 'number', 'required' => false, 'enabled' => true, 'help_text' => 'Stated applicant income.', 'options' => ''],
            ['key' => 'employment_status', 'label' => 'Employment status', 'type' => 'select', 'required' => false, 'enabled' => true, 'help_text' => 'Current employment state.', 'options' => 'Employed, Self-employed, Student, Unemployed'],
            ['key' => 'references', 'label' => 'References', 'type' => 'textarea', 'required' => false, 'enabled' => true, 'help_text' => 'Referees and contacts.', 'options' => ''],
        ];
    }

    private function defaultTenantFields(): array
    {
        return [
            ['key' => 'name', 'label' => 'Tenant name', 'type' => 'text', 'required' => true, 'enabled' => true, 'help_text' => 'Tenant full legal name.', 'options' => ''],
            ['key' => 'email', 'label' => 'Email', 'type' => 'text', 'required' => false, 'enabled' => true, 'help_text' => 'Primary email address.', 'options' => ''],
            ['key' => 'phone', 'label' => 'Phone', 'type' => 'text', 'required' => true, 'enabled' => true, 'help_text' => 'Primary mobile number.', 'options' => ''],
            ['key' => 'id_number', 'label' => 'ID number', 'type' => 'text', 'required' => false, 'enabled' => true, 'help_text' => 'National ID / passport.', 'options' => ''],
            ['key' => 'emergency_contact', 'label' => 'Emergency contact', 'type' => 'text', 'required' => false, 'enabled' => true, 'help_text' => 'Next of kin details.', 'options' => ''],
            ['key' => 'account_number', 'label' => 'Account number', 'type' => 'text', 'required' => false, 'enabled' => true, 'help_text' => 'Tenant payment reference (auto-generated if blank).', 'options' => ''],
        ];
    }

    private function defaultLeaseFields(): array
    {
        return [
            ['key' => 'tenant_id', 'label' => 'Tenant', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Tenant to be leased.', 'options' => ''],
            ['key' => 'property_unit_id', 'label' => 'Unit', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Unit under lease.', 'options' => ''],
            ['key' => 'start_date', 'label' => 'Start date', 'type' => 'date', 'required' => true, 'enabled' => true, 'help_text' => 'Lease commencement date.', 'options' => ''],
            ['key' => 'end_date', 'label' => 'End date', 'type' => 'date', 'required' => false, 'enabled' => true, 'help_text' => 'Lease end or renewal date.', 'options' => ''],
            ['key' => 'rent_amount', 'label' => 'Rent amount', 'type' => 'number', 'required' => true, 'enabled' => true, 'help_text' => 'Contract rent amount.', 'options' => ''],
            ['key' => 'deposit_amount', 'label' => 'Deposit amount', 'type' => 'number', 'required' => false, 'enabled' => true, 'help_text' => 'Security deposit collected.', 'options' => ''],
        ];
    }

    private function defaultMaintenanceFields(): array
    {
        return [
            ['key' => 'property_unit_id', 'label' => 'Unit', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Unit with issue/request.', 'options' => ''],
            ['key' => 'category', 'label' => 'Issue category', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Plumbing, electrical, cleaning, etc.', 'options' => 'Plumbing, Electrical, Cleaning, Structural, Other'],
            ['key' => 'priority', 'label' => 'Priority', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Operational urgency level.', 'options' => 'low, medium, high, critical'],
            ['key' => 'description', 'label' => 'Issue description', 'type' => 'textarea', 'required' => true, 'enabled' => true, 'help_text' => 'Detailed maintenance notes.', 'options' => ''],
            ['key' => 'target_date', 'label' => 'Target completion date', 'type' => 'date', 'required' => false, 'enabled' => true, 'help_text' => 'Expected close date.', 'options' => ''],
        ];
    }

    private function defaultVendorFields(): array
    {
        return [
            ['key' => 'name', 'label' => 'Vendor name', 'type' => 'text', 'required' => true, 'enabled' => true, 'help_text' => 'Supplier/company name.', 'options' => ''],
            ['key' => 'service_category', 'label' => 'Service category', 'type' => 'select', 'required' => false, 'enabled' => true, 'help_text' => 'Work domain offered by vendor.', 'options' => 'Plumbing, Electrical, Security, Cleaning, General repairs'],
            ['key' => 'contact_phone', 'label' => 'Phone', 'type' => 'text', 'required' => true, 'enabled' => true, 'help_text' => 'Primary phone contact.', 'options' => ''],
            ['key' => 'email', 'label' => 'Email', 'type' => 'text', 'required' => false, 'enabled' => true, 'help_text' => 'Primary email address.', 'options' => ''],
            ['key' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'required' => false, 'enabled' => true, 'help_text' => 'Rates, SLA, or compliance notes.', 'options' => ''],
        ];
    }

    private function defaultInvoiceFields(): array
    {
        return [
            ['key' => 'pm_tenant_id', 'label' => 'Tenant', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Tenant being billed.', 'options' => ''],
            ['key' => 'property_unit_id', 'label' => 'Unit', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Billed unit.', 'options' => ''],
            ['key' => 'invoice_type', 'label' => 'Invoice type', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Charge source/classification.', 'options' => 'rent, water, service, penalty, other'],
            ['key' => 'amount', 'label' => 'Amount', 'type' => 'number', 'required' => true, 'enabled' => true, 'help_text' => 'Invoice amount.', 'options' => ''],
            ['key' => 'due_date', 'label' => 'Due date', 'type' => 'date', 'required' => true, 'enabled' => true, 'help_text' => 'Payment due date.', 'options' => ''],
        ];
    }

    private function defaultTenantNoticeFields(): array
    {
        return [
            ['key' => 'pm_tenant_id', 'label' => 'Tenant', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Notice recipient.', 'options' => ''],
            ['key' => 'property_unit_id', 'label' => 'Unit', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Unit reference for notice.', 'options' => ''],
            ['key' => 'notice_type', 'label' => 'Notice type', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Reason/category of notice.', 'options' => 'vacate, renewal, warning, other'],
            ['key' => 'notice_date', 'label' => 'Notice date', 'type' => 'date', 'required' => true, 'enabled' => true, 'help_text' => 'Date served.', 'options' => ''],
            ['key' => 'details', 'label' => 'Notice details', 'type' => 'textarea', 'required' => false, 'enabled' => true, 'help_text' => 'Context and instructions.', 'options' => ''],
        ];
    }

    private function defaultMovementFields(): array
    {
        return [
            ['key' => 'property_unit_id', 'label' => 'Unit', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Unit for move event.', 'options' => ''],
            ['key' => 'movement_type', 'label' => 'Movement type', 'type' => 'select', 'required' => true, 'enabled' => true, 'help_text' => 'Move-in or move-out.', 'options' => 'move_in, move_out'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'select', 'selected' => true, 'enabled' => true, 'help_text' => 'Planning/execution state.', 'options' => 'planned, in_progress, done, cancelled'],
        ];
    }

    public function smsSettings(): View
    {
        $bulkSms = app(\App\Services\BulkSmsService::class);
        $topupConfig = $bulkSms->topupUiConfig();
        $canTopup = ($topupConfig['enabled'] ?? false) && (auth()->user()?->hasPmPermission('communications.manage') ?? false);
        $currentDriver = PropertyPortalSetting::getWorkspaceValue('bulksms_driver');
        $envDriver = config('bulksms.driver', 'pradytec');
        $usingDatabaseSetting = $currentDriver !== null && trim($currentDriver) !== '';
        $effectiveDriver = $usingDatabaseSetting ? $currentDriver : $envDriver;
        $effectiveDriverLabel = match ($effectiveDriver) {
            'africastalking' => "Africa's Talking",
            'twilio' => 'Twilio',
            'infobip' => 'Infobip',
            'vonage' => 'Vonage',
            'advanta' => 'Advanta',
            'celcom' => 'Celcom Africa',
            default => 'Default SMS gateway',
        };
        $credentials = [];
        $storedCredentials = PropertyPortalSetting::getWorkspaceValue('sms_provider_credentials');
        if ($storedCredentials) {
            try {
                $credentials = json_decode(decrypt($storedCredentials), true, flags: JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                $credentials = [];
            }
        }
        $whatsappCredentials = [];
        $storedWhatsappCredentials = PropertyPortalSetting::getWorkspaceValue('whatsapp_provider_credentials');
        if ($storedWhatsappCredentials) {
            try { $whatsappCredentials = (array) json_decode(decrypt($storedWhatsappCredentials), true, flags: JSON_THROW_ON_ERROR); } catch (\Throwable) { $whatsappCredentials = []; }
        }

        return property_view('property.agent.settings.sms', [
            'currentDriver' => $currentDriver,
            'envDriver' => $envDriver,
            'usingDatabaseSetting' => $usingDatabaseSetting,
            'effectiveDriver' => $effectiveDriver,
            'effectiveDriverLabel' => $effectiveDriverLabel,
            'senderId' => $credentials['sender_id'] ?? PropertyPortalSetting::getGlobalValue('bulksms_sender_id', (string) config('bulksms.provider.sender_id', '')),
            'africaTalkingUsername' => $credentials['africastalking_username'] ?? PropertyPortalSetting::getGlobalValue('bulksms_africastalking_username', (string) config('bulksms.africastalking.username', '')),
            'providerCredentials' => $credentials,
            'whatsappCredentials' => $whatsappCredentials,
            'hasAfricaTalkKey' => filled($credentials['africastalking_api_key'] ?? null) || PropertyPortalSetting::getGlobalValue('bulksms_africastalking_api_key') !== null || filled(config('bulksms.africastalking.api_key')),
            'hasWebhookSecret' => PropertyPortalSetting::getGlobalValue('bulksms_webhook_secret') !== null || filled(config('bulksms.webhook_secret')),
            'lowBalanceAmount' => PropertyPortalSetting::getWorkspaceValue('sms_low_balance_threshold_amount', '500'),
            'logDeliveryReports' => PropertyPortalSetting::getWorkspaceValue('sms_log_delivery_reports', '1') === '1',
            'fallbackEmailOnSmsFailure' => PropertyPortalSetting::getWorkspaceValue('sms_fallback_email_on_failure', '0') === '1',
            'smsWallet' => $bulkSms->walletStatusForUi(),
            'smsTopup' => [
                'config' => $topupConfig,
                'can_topup' => $canTopup,
                'default_phone' => (string) auth()->user()?->phone,
            ],
            'canTopupSms' => $canTopup,
            'smsDeliveryWebhookUrl' => url('/webhooks/property/communications/sms-delivery').'?provider='.($effectiveDriver === 'pradytec' ? 'bulksms' : $effectiveDriver),
        ]);
    }

    public function storeSmsSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bulksms_driver' => ['required', 'in:pradytec,africastalking,twilio,infobip,vonage,advanta,celcom'],
            'bulksms_sender_id' => ['nullable', 'string', 'max:100'],
            'bulksms_africastalking_username' => ['nullable', 'string', 'max:120'],
            'bulksms_africastalking_api_key' => ['nullable', 'string', 'max:500'],
            'sms_twilio_account_sid' => ['nullable', 'string', 'max:120'],
            'sms_twilio_auth_token' => ['nullable', 'string', 'max:500'],
            'sms_infobip_base_url' => ['nullable', 'url', 'max:255'],
            'sms_infobip_api_key' => ['nullable', 'string', 'max:500'],
            'sms_vonage_api_key' => ['nullable', 'string', 'max:120'],
            'sms_vonage_api_secret' => ['nullable', 'string', 'max:500'],
            'sms_advanta_partner_id' => ['nullable', 'string', 'max:120'],
            'sms_advanta_api_key' => ['nullable', 'string', 'max:500'],
            'sms_celcom_partner_id' => ['nullable', 'string', 'max:120'],
            'sms_celcom_api_key' => ['nullable', 'string', 'max:500'],
            'bulksms_webhook_secret' => ['nullable', 'string', 'max:500'],
            'sms_low_balance_threshold_amount' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'sms_log_delivery_reports' => ['nullable', 'boolean'],
            'sms_fallback_email_on_failure' => ['nullable', 'boolean'],
            'whatsapp_cloud_api_token' => ['nullable', 'string', 'max:1000'],
            'whatsapp_phone_number_id' => ['nullable', 'string', 'max:100'],
            'whatsapp_graph_api_version' => ['nullable', 'string', 'max:100'],
        ]);

        $storedCredentials = [];
        try {
            $stored = PropertyPortalSetting::getWorkspaceValue('sms_provider_credentials');
            $storedCredentials = $stored ? (array) json_decode(decrypt($stored), true, flags: JSON_THROW_ON_ERROR) : [];
        } catch (\Throwable) {
            $storedCredentials = [];
        }

        // Preserve gateways configured before credentials became workspace scoped.
        foreach ([
            'sender_id' => ['bulksms_sender_id', 'bulksms.provider.sender_id'],
            'africastalking_username' => ['bulksms_africastalking_username', 'bulksms.africastalking.username'],
        ] as $key => [$settingKey, $configKey]) {
            if (! filled($storedCredentials[$key] ?? null)) {
                $storedCredentials[$key] = PropertyPortalSetting::getGlobalValue($settingKey)
                    ?: (string) config($configKey, '');
            }
        }
        if (! filled($storedCredentials['africastalking_api_key'] ?? null)) {
            $legacyKey = PropertyPortalSetting::getGlobalValue('bulksms_africastalking_api_key');
            if ($legacyKey) {
                try { $legacyKey = decrypt($legacyKey); } catch (\Throwable) { /* legacy plaintext */ }
                $storedCredentials['africastalking_api_key'] = (string) $legacyKey;
            } else {
                $storedCredentials['africastalking_api_key'] = (string) config('bulksms.africastalking.api_key', '');
            }
        }

        $credentials = array_merge($storedCredentials, array_filter([
            'sender_id' => trim((string) ($data['bulksms_sender_id'] ?? '')),
            'africastalking_username' => trim((string) ($data['bulksms_africastalking_username'] ?? '')),
            'twilio_account_sid' => trim((string) ($data['sms_twilio_account_sid'] ?? '')),
            'infobip_base_url' => rtrim(trim((string) ($data['sms_infobip_base_url'] ?? '')), '/'),
            'vonage_api_key' => trim((string) ($data['sms_vonage_api_key'] ?? '')),
            'advanta_partner_id' => trim((string) ($data['sms_advanta_partner_id'] ?? '')),
            'celcom_partner_id' => trim((string) ($data['sms_celcom_partner_id'] ?? '')),
        ], fn ($value) => $value !== ''));
        foreach ([
            'africastalking_api_key' => 'bulksms_africastalking_api_key',
            'twilio_auth_token' => 'sms_twilio_auth_token',
            'infobip_api_key' => 'sms_infobip_api_key',
            'vonage_api_secret' => 'sms_vonage_api_secret',
            'advanta_api_key' => 'sms_advanta_api_key',
            'celcom_api_key' => 'sms_celcom_api_key',
        ] as $credentialKey => $inputKey) {
            if (filled($data[$inputKey] ?? null)) {
                $credentials[$credentialKey] = (string) $data[$inputKey];
            }
        }
        $requiredCredentials = match ($data['bulksms_driver']) {
            'africastalking' => ['africastalking_username', 'africastalking_api_key', 'sender_id'],
            'twilio' => ['twilio_account_sid', 'twilio_auth_token', 'sender_id'],
            'infobip' => ['infobip_base_url', 'infobip_api_key', 'sender_id'],
            'vonage' => ['vonage_api_key', 'vonage_api_secret', 'sender_id'],
            'advanta' => ['advanta_partner_id', 'advanta_api_key', 'sender_id'],
            'celcom' => ['celcom_partner_id', 'celcom_api_key', 'sender_id'],
            default => [],
        };
        foreach ($requiredCredentials as $requiredCredential) {
            if (! filled($credentials[$requiredCredential] ?? null)) {
                $field = match ($requiredCredential) {
                    'sender_id' => 'bulksms_sender_id',
                    'africastalking_username' => 'bulksms_africastalking_username',
                    'africastalking_api_key' => 'bulksms_africastalking_api_key',
                    'twilio_account_sid' => 'sms_twilio_account_sid',
                    'twilio_auth_token' => 'sms_twilio_auth_token',
                    'infobip_base_url' => 'sms_infobip_base_url',
                    'infobip_api_key' => 'sms_infobip_api_key',
                    'vonage_api_key' => 'sms_vonage_api_key',
                    'advanta_partner_id' => 'sms_advanta_partner_id',
                    'advanta_api_key' => 'sms_advanta_api_key',
                    'celcom_partner_id' => 'sms_celcom_partner_id',
                    'celcom_api_key' => 'sms_celcom_api_key',
                    default => 'sms_vonage_api_secret',
                };
                return back()->withErrors([$field => 'Enter the required credential for the selected SMS provider.'])->withInput();
            }
        }

        PropertyPortalSetting::setWorkspaceValue('bulksms_driver', $data['bulksms_driver']);
        PropertyPortalSetting::setWorkspaceValue('sms_provider_credentials', encrypt(json_encode($credentials, JSON_THROW_ON_ERROR)));
        PropertyPortalSetting::setWorkspaceValue('sms_low_balance_threshold_amount', (string) $data['sms_low_balance_threshold_amount']);
        PropertyPortalSetting::setWorkspaceValue('sms_log_delivery_reports', $request->boolean('sms_log_delivery_reports') ? '1' : '0');
        PropertyPortalSetting::setWorkspaceValue('sms_fallback_email_on_failure', $request->boolean('sms_fallback_email_on_failure') ? '1' : '0');
        $whatsappStored = [];
        try {
            $storedWhatsapp = PropertyPortalSetting::getWorkspaceValue('whatsapp_provider_credentials');
            $whatsappStored = $storedWhatsapp ? (array) json_decode(decrypt($storedWhatsapp), true, flags: JSON_THROW_ON_ERROR) : [];
        } catch (\Throwable) { $whatsappStored = []; }
        $whatsappCredentials = array_merge($whatsappStored, array_filter([
            'cloud_api_token' => trim((string) ($data['whatsapp_cloud_api_token'] ?? '')),
            'phone_number_id' => trim((string) ($data['whatsapp_phone_number_id'] ?? '')),
            'graph_api_version' => trim((string) ($data['whatsapp_graph_api_version'] ?? '')),
        ], static fn ($value) => $value !== ''));
        if (array_filter($whatsappCredentials, static fn ($value) => filled($value)) !== []) {
            PropertyPortalSetting::setWorkspaceValue('whatsapp_provider_credentials', encrypt(json_encode($whatsappCredentials, JSON_THROW_ON_ERROR)));
        }
        if (filled($data['bulksms_webhook_secret'] ?? null)) {
            PropertyPortalSetting::setGlobalValue('bulksms_webhook_secret', encrypt((string) $data['bulksms_webhook_secret']));
        }

        app(\App\Services\BulkSmsService::class)->clearProviderBalanceCache();

        return back()->with('success', __('SMS provider settings saved.'));
    }

    public function testSmsGateway(Request $request): RedirectResponse
    {
        $data = $request->validate(['test_phone' => ['required', 'string', 'max:32', 'regex:/^(?:\\+?254|0)?[17][0-9]{8}$/']]);
        $phone = app(\App\Services\BulkSmsService::class)->normalizeRecipientList($data['test_phone'])[0] ?? '';
        if ($phone === '') return back()->withErrors(['test_phone' => 'Enter a valid Kenyan mobile number, such as 0712345678.'])->withInput();
        $result = app(\App\Services\BulkSmsService::class)->sendNow(
            'Test SMS from '.(PropertyPortalSetting::getWorkspaceValue('company_name', config('app.name')) ?: config('app.name')).'. Your agency SMS gateway is working.',
            [$phone], (int) $request->user()->id, null, 'property'
        );
        if (($result['ok'] ?? false) !== true) return back()->withErrors(['test_phone' => $result['error'] ?? 'SMS test failed. Check provider settings and agency wallet balance.'])->withInput();
        $profile = json_decode((string) PropertyPortalSetting::getWorkspaceValue('agency_onboarding_profile_json', '{}'), true) ?: [];
        $profile['sms_tested_at'] = now()->toIso8601String();
        PropertyPortalSetting::setWorkspaceValue('agency_onboarding_profile_json', json_encode($profile, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return back()->with('success', 'Test SMS submitted. Charged KES '.number_format((float) ($result['charged'] ?? 0), 2).'; check delivery status in the communications log.');
    }

    public function testMpesaGateway(): RedirectResponse
    {
        $result = app(\App\Services\Integrations\MpesaDarajaService::class)->testConnection();
        if (! ($result['ok'] ?? false)) return back()->withErrors(['mpesa_test' => ($result['error'] ?? 'Daraja connection failed.').' Environment: '.($result['environment'] ?? 'unknown')]);
        $profile = json_decode((string) PropertyPortalSetting::getWorkspaceValue('agency_onboarding_profile_json', '{}'), true) ?: [];
        $profile['mpesa_tested_at'] = now()->toIso8601String();
        $profile['mpesa_tested_environment'] = (string) ($result['environment'] ?? app(\App\Services\Integrations\MpesaDarajaService::class)->currentEnv());
        PropertyPortalSetting::setWorkspaceValue('agency_onboarding_profile_json', json_encode($profile, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return back()->with('success', 'Daraja OAuth credentials verified for '.strtoupper((string) ($result['environment'] ?? 'unknown')).'. No STK payment was initiated.');
    }

    private function renderModuleFieldSetup(string $module, string $title, string $subtitle): View
    {
        return property_view('property.agent.settings.system_setup.module_fields', [
            'module' => $module,
            'title' => $title,
            'subtitle' => $subtitle,
            'fields' => $this->configuredFields($module),
        ]);
    }

    private function storeModuleFieldSetup(Request $request, string $module, string $successMessage): RedirectResponse
    {
        $fields = $this->validateDynamicFields($request);
        $settingKey = 'system_setup_'.$module.'_fields_json';
        PropertyPortalSetting::setWorkspaceValue(
            $settingKey,
            json_encode($fields, JSON_UNESCAPED_UNICODE)
        );
        PropertyPortalSetting::setWorkspaceValue('system_setup_forms_count', (string) max((int) PropertyPortalSetting::getWorkspaceValue('system_setup_forms_count', '2'), count($fields)));

        $this->logSettingsActivity('system_setup.'.$module, ucfirst(str_replace('_', ' ', $module)).' fields updated', [
            'module' => $module,
            'field_count' => count($fields),
        ]);

        return back()->with('success', __($successMessage));
    }

    public function ensureAccessControlDefaults(): void
    {
        $defaultPermissions = [
            ['name' => 'Manage properties', 'key' => 'properties.manage', 'group' => 'properties'],
            ['name' => 'Start property offboarding', 'key' => 'property.offboarding.start', 'group' => 'properties'],
            ['name' => 'Complete property offboarding', 'key' => 'property.offboarding.complete', 'group' => 'properties'],
            ['name' => 'View archived properties', 'key' => 'property.archive.view', 'group' => 'properties'],
            ['name' => 'Restore archived properties', 'key' => 'property.archive.restore', 'group' => 'properties'],
            ['name' => 'Override offboarding gates', 'key' => 'property.archive.override', 'group' => 'properties'],
            ['name' => 'Manage tenants', 'key' => 'tenants.manage', 'group' => 'tenants'],
            ['name' => 'Manage leases', 'key' => 'leases.manage', 'group' => 'tenants'],
            ['name' => 'Manage maintenance', 'key' => 'maintenance.manage', 'group' => 'maintenance'],
            ['name' => 'Resolve maintenance', 'key' => 'maintenance.resolve', 'group' => 'maintenance'],
            ['name' => 'Approve high-value maintenance', 'key' => 'maintenance.approve_high_value', 'group' => 'maintenance'],
            ['name' => 'Manage vendors', 'key' => 'vendors.manage', 'group' => 'vendors'],
            ['name' => 'Record payments', 'key' => 'payments.record', 'group' => 'payments'],
            ['name' => 'Settle payments', 'key' => 'payments.settle', 'group' => 'payments'],
            ['name' => 'Manage invoices', 'key' => 'invoices.manage', 'group' => 'revenue'],
            ['name' => 'Manage penalties', 'key' => 'revenue.penalties.manage', 'group' => 'revenue'],
            ['name' => 'Manage utilities', 'key' => 'revenue.utilities.manage', 'group' => 'revenue'],
            ['name' => 'Record meter readings', 'key' => 'utilities.readings.capture', 'group' => 'revenue'],
            ['name' => 'Close utility billing periods', 'key' => 'revenue.utilities.period_close', 'group' => 'revenue'],
            ['name' => 'Approve utility period overrides', 'key' => 'revenue.utilities.period_override_approve', 'group' => 'revenue'],
            ['name' => 'Manage accounting entries', 'key' => 'accounting.entries.manage', 'group' => 'accounting'],
            ['name' => 'Manage payroll', 'key' => 'accounting.payroll.manage', 'group' => 'accounting'],
            ['name' => 'Export workspace reports', 'key' => 'reports.export', 'group' => 'reports'],
            ['name' => 'Change landlord payout details (director only)', 'key' => 'payout.details.manage', 'group' => 'accounting'],
            ['name' => 'Approve payment reversals', 'key' => 'payments.reversal.approve', 'group' => 'payments'],
            ['name' => 'Approve financial adjustments (director only)', 'key' => 'financial.adjustments.manage', 'group' => 'accounting'],
            ['name' => 'Manage communications', 'key' => 'communications.manage', 'group' => 'communications'],
            ['name' => 'Export communications', 'key' => 'communications.export', 'group' => 'communications'],
            ['name' => 'View full message body', 'key' => 'communications.view_message_body', 'group' => 'communications'],
            ['name' => 'Send legal notices', 'key' => 'communications.send_legal_notice', 'group' => 'communications'],
            ['name' => 'Approve legal notices', 'key' => 'communications.approve_notice', 'group' => 'communications'],
            ['name' => 'Manage listings', 'key' => 'listings.manage', 'group' => 'listings'],
            ['name' => 'Manage settings', 'key' => 'settings.manage', 'group' => 'settings'],
            ['name' => 'Manage access control', 'key' => 'settings.access.manage', 'group' => 'settings'],
            ['name' => 'Onboard internal staff', 'key' => 'team.users.manage', 'group' => 'settings'],
        ];

        foreach (\App\Support\Property\PropertyCrudPermissions::definitions() as $crud) {
            $defaultPermissions[] = [
                'name' => $crud['name'],
                'key' => $crud['key'],
                'group' => $crud['group'],
                'description' => $crud['description'],
            ];
        }

        foreach ($defaultPermissions as $perm) {
            PmPermission::query()->firstOrCreate(
                ['key' => $perm['key']],
                [
                    'name' => $perm['name'],
                    'group' => $perm['group'],
                    'description' => $perm['description'] ?? 'Auto-created default permission.',
                ]
            );
        }

        $rolesWithPermissions = [
            'property_manager' => [
                'name' => 'Property Manager',
                'portal_scope' => 'agent',
                'description' => 'Full operational access across property modules.',
                'permissions' => [
                    'properties.manage', 'property.offboarding.start', 'property.offboarding.complete',
                    'property.archive.view', 'property.archive.restore', 'property.archive.override',
                    'tenants.manage', 'leases.manage', 'maintenance.manage', 'maintenance.resolve', 'maintenance.approve_high_value', 'vendors.manage',
                    'invoices.manage', 'payments.record', 'payments.settle', 'revenue.penalties.manage', 'revenue.utilities.manage', 'utilities.readings.capture',
                    'revenue.utilities.period_close', 'revenue.utilities.period_override_approve',
                    'accounting.entries.manage', 'accounting.payroll.manage', 'communications.manage', 'communications.export', 'communications.view_message_body',
                    'reports.export', 'payments.reversal.approve',
                    'communications.send_legal_notice', 'communications.approve_notice',
                    'listings.manage', 'settings.manage', 'settings.access.manage', 'team.users.manage',
                ],
            ],
            'accountant' => [
                'name' => 'Accountant',
                'portal_scope' => 'agent',
                'description' => 'Finance and accounting operations.',
                'permissions' => [
                    'invoices.manage', 'payments.record', 'payments.settle', 'revenue.penalties.manage', 'revenue.utilities.manage',
                    'revenue.utilities.period_close', 'revenue.utilities.period_override_approve',
                    'accounting.entries.manage', 'accounting.payroll.manage',
                    'reports.export', 'payments.reversal.approve',
                ],
            ],
            'leasing_officer' => [
                'name' => 'Leasing Officer',
                'portal_scope' => 'agent',
                'description' => 'Tenant onboarding, leases, and listings.',
                'permissions' => [
                    'tenants.manage', 'leases.manage', 'listings.manage', 'communications.manage', 'communications.export',
                    'communications.send_legal_notice',
                ],
            ],
            'maintenance_officer' => [
                'name' => 'Maintenance Officer',
                'portal_scope' => 'agent',
                'description' => 'Maintenance requests, jobs, and vendors.',
                'permissions' => [
                    'maintenance.manage', 'maintenance.resolve', 'utilities.readings.capture', 'vendors.manage', 'communications.manage', 'communications.export',
                ],
            ],
            'finance_clerk' => [
                'name' => 'Finance Clerk',
                'portal_scope' => 'agent',
                'description' => 'Record collections without settlement/admin scope.',
                'permissions' => [
                    'payments.record',
                ],
            ],
            'field_officer' => [
                'name' => 'Field Officer',
                'portal_scope' => 'agent',
                'description' => 'Portfolio officer. Assign properties from the employee profile. Adjust these permissions in access control.',
                'permissions' => [
                    'maintenance.manage',
                    'maintenance.resolve',
                    'utilities.readings.capture',
                ],
            ],
            'settings_admin' => [
                'name' => 'Settings Admin',
                'portal_scope' => 'agent',
                'description' => 'Configuration and access-control management.',
                'permissions' => [
                    'settings.manage', 'settings.access.manage', 'team.users.manage',
                ],
            ],
            'landlord_portal_user' => [
                'name' => 'Landlord Portal User',
                'portal_scope' => 'landlord',
                'description' => 'Base landlord portal role mapping.',
                'permissions' => [],
            ],
            'tenant_portal_user' => [
                'name' => 'Tenant Portal User',
                'portal_scope' => 'tenant',
                'description' => 'Base tenant portal role mapping.',
                'permissions' => [],
            ],
        ];

        foreach ($rolesWithPermissions as $slug => $roleDef) {
            $role = PmRole::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $roleDef['name'],
                    'portal_scope' => $roleDef['portal_scope'],
                    'description' => $roleDef['description'],
                ]
            );

            if ($role->permissions()->count() === 0 && ! empty($roleDef['permissions'])) {
                $permIds = PmPermission::query()->whereIn('key', $roleDef['permissions'])->pluck('id')->all();
                $role->permissions()->sync($permIds);
            }

            if (! empty($roleDef['permissions'])) {
                $permIds = PmPermission::query()->whereIn('key', $roleDef['permissions'])->pluck('id')->all();
                $existingIds = $role->permissions()->pluck('pm_permissions.id')->all();
                $missing = array_values(array_diff($permIds, $existingIds));
                if ($missing !== []) {
                    $role->permissions()->attach($missing);
                }
            }
        }

        $teamPerm = PmPermission::query()->where('key', 'team.users.manage')->first();
        if ($teamPerm) {
            foreach (['property_manager', 'settings_admin'] as $slug) {
                $r = PmRole::query()->where('slug', $slug)->first();
                if ($r && ! $r->permissions()->where('pm_permissions.id', $teamPerm->id)->exists()) {
                    $r->permissions()->attach($teamPerm->id);
                }
            }
        }
    }

    public function commission(): View
    {
        $rawOverrides = PropertyPortalSetting::getWorkspaceValue('commission_property_overrides_json', '[]');
        $overrides = [];
        if (is_string($rawOverrides) && $rawOverrides !== '') {
            $decoded = json_decode($rawOverrides, true);
            if (is_array($decoded)) {
                foreach ($decoded as $propertyId => $percent) {
                    $overrides[(string) $propertyId] = is_scalar($percent) ? (string) $percent : '';
                }
            }
        }

        return property_view('property.agent.settings.commission', [
            'defaultPercent' => PropertyPortalSetting::getWorkspaceValue('commission_default_percent', ''),
            'vatPercent' => PropertyPortalSetting::getWorkspaceValue('commission_vat_percent', PropertyPortalSetting::getWorkspaceValue('agency_vat_registered', '0') === '1' ? '16' : '0'),
            'notes' => PropertyPortalSetting::getWorkspaceValue('commission_notes', ''),
            'vatRegistered' => PropertyPortalSetting::getWorkspaceValue('agency_vat_registered', '0'),
            'mriAgent' => PropertyPortalSetting::getWorkspaceValue('agency_mri_withholding_agent', '0'),
            'commissionBasis' => PropertyPortalSetting::getWorkspaceValue('commission_default_basis', 'rent_only'),
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
            'propertyCommissionOverrides' => $overrides,
        ]);
    }

    public function storeCommission(Request $request): RedirectResponse
    {
        if ($request->user()?->isSelfManagedLandlordWorkspace()) {
            PropertyPortalSetting::setWorkspaceValue('commission_default_percent', '0');
            PropertyPortalSetting::setWorkspaceValue('commission_property_overrides_json', '{}');

            return back()->with('success', __('Self-managed workspaces do not have agent commission settings.'));
        }

        $data = $request->validate([
            'commission_default_percent' => ['sometimes', 'nullable', 'string', 'max:32'],
            'commission_vat_percent' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'commission_notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'agency_vat_registered' => ['sometimes', 'boolean'],
            'agency_mri_withholding_agent' => ['sometimes', 'boolean'],
            'commission_default_basis' => ['sometimes', 'in:rent_only,all_collected'],
        ]);

        if (array_key_exists('commission_default_percent', $data)) {
            PropertyPortalSetting::setWorkspaceValue('commission_default_percent', $data['commission_default_percent'] ?? '');
        }
        if (array_key_exists('agency_vat_registered', $data)) {
            PropertyPortalSetting::setWorkspaceValue('agency_vat_registered', (string) (int) $data['agency_vat_registered']);
            if (! $data['agency_vat_registered']) {
                PropertyPortalSetting::setWorkspaceValue('commission_vat_percent', '0');
            } elseif (! array_key_exists('commission_vat_percent', $data)) {
                PropertyPortalSetting::setWorkspaceValue('commission_vat_percent', '16');
            }
        }
        if (array_key_exists('commission_vat_percent', $data)) {
            $vatRegistered = $data['agency_vat_registered'] ?? PropertyPortalSetting::getWorkspaceValue('agency_vat_registered', '0') === '1';
            PropertyPortalSetting::setWorkspaceValue('commission_vat_percent', (string) ($vatRegistered ? ($data['commission_vat_percent'] ?? 0) : 0));
        }
        if (array_key_exists('commission_notes', $data)) {
            PropertyPortalSetting::setWorkspaceValue('commission_notes', $data['commission_notes'] ?? '');
        }
        if (array_key_exists('agency_mri_withholding_agent', $data)) {
            PropertyPortalSetting::setWorkspaceValue('agency_mri_withholding_agent', (string) (int) $data['agency_mri_withholding_agent']);
        }
        if (array_key_exists('commission_default_basis', $data)) {
            PropertyPortalSetting::setWorkspaceValue('commission_default_basis', $data['commission_default_basis']);
        }

        $this->logSettingsActivity('commission', 'Commission settings updated', [
            'updated_fields' => array_keys($data),
        ]);

        return back()->with('success', __('Commission settings saved.'));
    }

    public function storePropertyCommission(Request $request, int $property): RedirectResponse
    {
        if ($request->user()?->isSelfManagedLandlordWorkspace()) {
            return back()->with('success', __('Self-managed properties do not have agent commission.'));
        }

        Property::query()->findOrFail($property);
        $data = $request->validate([
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $raw = PropertyPortalSetting::getWorkspaceValue('commission_property_overrides_json', '[]');
        $overrides = is_string($raw) ? json_decode($raw, true) : [];
        $overrides = is_array($overrides) ? $overrides : [];
        $key = (string) $property;
        $value = trim((string) ($data['commission_percent'] ?? ''));

        if ($value === '') {
            unset($overrides[$key]);
        } else {
            $overrides[$key] = (float) $value;
        }

        PropertyPortalSetting::setWorkspaceValue(
            'commission_property_overrides_json',
            json_encode($overrides, JSON_UNESCAPED_UNICODE)
        );

        $this->logSettingsActivity('commission', 'Property commission override updated', [
            'property_id' => $property,
            'commission_percent' => $value,
        ]);

        return back()->with('success', __('Property commission saved.'));
    }

    public function payments(): View
    {
        $rawCustomMethods = PropertyPortalSetting::getWorkspaceValue('custom_payment_methods_json', '[]');
        $customPaymentMethods = [];
        if (is_string($rawCustomMethods) && $rawCustomMethods !== '') {
            $decoded = json_decode($rawCustomMethods, true);
            if (is_array($decoded)) {
                $customPaymentMethods = array_values(array_filter($decoded, fn ($row) => is_array($row)));
            }
        }

        return property_view('property.agent.settings.payments', [
            'shortcode' => PropertyPortalSetting::getWorkspaceValue('mpesa_shortcode', ''),
            'consumerKey' => PropertyPortalSetting::getWorkspaceValue('mpesa_consumer_key', ''),
            'callbackUrl' => PropertyPortalSetting::getWorkspaceValue('mpesa_callback_url', '') ?: url('/webhooks/mpesa/stk-callback'),
            'notes' => PropertyPortalSetting::getWorkspaceValue('payments_notes', ''),
            'trustAccountLabel' => PropertyPortalSetting::getWorkspaceValue('trust_account_label', ''),
            'trustAccountNumber' => PropertyPortalSetting::getWorkspaceValue('trust_account_number', ''),
            'trustBankName' => PropertyPortalSetting::getWorkspaceValue('trust_bank_name', ''),
            'hasConsumerSecret' => (bool) strlen((string) PropertyPortalSetting::getWorkspaceValue('mpesa_consumer_secret', '')),
            'hasPasskey' => (bool) strlen((string) PropertyPortalSetting::getWorkspaceValue('mpesa_passkey', '')),
            'customPaymentMethods' => $customPaymentMethods,
            'b2cShortcode' => PropertyPortalSetting::getWorkspaceValue('mpesa_b2c_shortcode', ''),
            'b2cInitiatorName' => PropertyPortalSetting::getWorkspaceValue('mpesa_b2c_initiator_name', ''),
            'b2cResultUrl' => PropertyPortalSetting::getWorkspaceValue('mpesa_b2c_result_url', '') ?: url('/webhooks/mpesa/b2c-result'),
            'b2cTimeoutUrl' => PropertyPortalSetting::getWorkspaceValue('mpesa_b2c_timeout_url', '') ?: url('/webhooks/mpesa/b2c-result'),
            'hasB2cSecurityCredential' => (bool) strlen((string) PropertyPortalSetting::getWorkspaceValue('mpesa_b2c_security_credential', '')),
            'b2cConfigured' => app(\App\Services\Integrations\MpesaDarajaService::class)->isB2cConfigured(),
            'stkConfigured' => app(\App\Services\Integrations\MpesaDarajaService::class)->isConfigured(),
            'bankProviders' => array_map(static function (array $bank): array {
                $bank['configured'] = BankIntegrationConfig::isConfigured($bank['id']);
                $bank['selected'] = BankIntegrationConfig::selectedProvider() === $bank['id'];
                return $bank;
            }, BankIntegrationRegistry::optionsForUi()),
            'autoReceiptEnabled' => PropertyPortalSetting::getWorkspaceValue('payment_auto_receipt_enabled', '1') === '1',
            'autoReceiptChannel' => PropertyPortalSetting::getWorkspaceValue('payment_auto_receipt_channel', 'sms') ?: 'sms',
            'bouncedChequeFee' => PropertyPortalSetting::getWorkspaceValue('bounced_cheque_fee', '0') ?: '0',
        ]);
    }

    public function storePayments(Request $request): RedirectResponse
    {
        if ($request->boolean('save_trust_account')) {
            $data = $request->validate([
                'trust_account_label' => ['nullable', 'string', 'max:128'],
                'trust_account_number' => ['nullable', 'string', 'max:64'],
                'trust_bank_name' => ['nullable', 'string', 'max:128'],
            ]);

            PropertyPortalSetting::setWorkspaceValue('trust_account_label', $data['trust_account_label'] ?? '');
            PropertyPortalSetting::setWorkspaceValue('trust_account_number', $data['trust_account_number'] ?? '');
            PropertyPortalSetting::setWorkspaceValue('trust_bank_name', $data['trust_bank_name'] ?? '');

            return back()->with('success', __('Trust account details saved.'));
        }

        if ($request->boolean('save_custom_methods')) {
            $data = $request->validate([
                'custom_methods' => ['nullable', 'array', 'max:10'],
                'custom_methods.*.name' => ['nullable', 'string', 'max:80'],
                'custom_methods.*.provider' => ['nullable', 'string', 'max:120'],
                'custom_methods.*.provider_other' => ['nullable', 'string', 'max:120'],
                'custom_methods.*.account' => ['nullable', 'string', 'max:120'],
                'custom_methods.*.instructions' => ['nullable', 'string', 'max:400'],
            ]);

            $methods = collect($data['custom_methods'] ?? [])
                ->map(function ($row) {
                    $name = trim((string) ($row['name'] ?? ''));
                    $provider = trim((string) ($row['provider'] ?? ''));
                    $providerOther = trim((string) ($row['provider_other'] ?? ''));
                    $account = trim((string) ($row['account'] ?? ''));
                    $instructions = trim((string) ($row['instructions'] ?? ''));

                    if (strcasecmp($provider, 'Other') === 0 && $providerOther !== '') {
                        $provider = $providerOther;
                    }

                    if ($name === '' && $provider === '' && $account === '' && $instructions === '') {
                        return null;
                    }

                    return [
                        'name' => $name,
                        'provider' => $provider,
                        'account' => $account,
                        'instructions' => $instructions,
                    ];
                })
                ->filter()
                ->values()
                ->all();

            PropertyPortalSetting::setWorkspaceValue('custom_payment_methods_json', json_encode($methods, JSON_UNESCAPED_UNICODE));

            return back()->with('success', __('Custom payment methods saved.'));
        }

        if ($request->boolean('save_b2c')) {
            $data = $request->validate([
                'mpesa_b2c_shortcode' => ['nullable', 'string', 'max:64'],
                'mpesa_b2c_initiator_name' => ['nullable', 'string', 'max:128'],
                'mpesa_b2c_security_credential' => ['nullable', 'string', 'max:2000'],
                'mpesa_b2c_result_url' => ['nullable', 'string', 'max:500'],
                'mpesa_b2c_timeout_url' => ['nullable', 'string', 'max:500'],
            ]);

            foreach (['mpesa_b2c_shortcode', 'mpesa_b2c_initiator_name', 'mpesa_b2c_result_url', 'mpesa_b2c_timeout_url'] as $key) {
                PropertyPortalSetting::setWorkspaceValue($key, $data[$key] ?? '');
            }
            if ($request->filled('mpesa_b2c_security_credential')) {
                PropertyPortalSetting::setWorkspaceValue('mpesa_b2c_security_credential', encrypt((string) $data['mpesa_b2c_security_credential']));
            }

            \App\Support\Property\MpesaIntegrationConfig::forget();
            $this->logSettingsActivity('payments', 'M-Pesa B2C payout settings updated');

            return back()->with('success', __('B2C payout settings saved. Landlord and payroll M-Pesa payouts will use these credentials.'));
        }

        if ($request->boolean('save_auto_receipt')) {
            PropertyPortalSetting::setWorkspaceValue(
                'payment_auto_receipt_enabled',
                $request->boolean('payment_auto_receipt_enabled') ? '1' : '0'
            );
            $channel = strtolower(trim((string) $request->input('payment_auto_receipt_channel', 'sms')));
            if (! in_array($channel, ['sms', 'email', 'both'], true)) {
                $channel = 'sms';
            }
            PropertyPortalSetting::setWorkspaceValue('payment_auto_receipt_channel', $channel);
            \App\Support\Property\MpesaIntegrationConfig::forget();

            return back()->with('success', __('Automatic payment receipt settings saved.'));
        }

        if ($request->boolean('save_bounced_cheque_fee')) {
            $data = $request->validate(['bounced_cheque_fee' => ['required', 'numeric', 'min:0', 'max:1000000']]);
            PropertyPortalSetting::setWorkspaceValue('bounced_cheque_fee', number_format((float) $data['bounced_cheque_fee'], 2, '.', ''));
            $this->logSettingsActivity('payments', 'Bounced cheque fee updated', ['amount' => (float) $data['bounced_cheque_fee']]);
            return back()->with('success', __('Bounced cheque fee saved.'));
        }

        $data = $request->validate([
            'mpesa_shortcode' => ['nullable', 'string', 'max:64'],
            'mpesa_consumer_key' => ['nullable', 'string', 'max:255'],
            'mpesa_consumer_secret' => ['nullable', 'string', 'max:255'],
            'mpesa_passkey' => ['nullable', 'string', 'max:255'],
            'mpesa_callback_url' => ['nullable', 'string', 'max:500'],
            'payments_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $secretKeys = ['mpesa_consumer_secret', 'mpesa_passkey'];

        foreach ($data as $key => $value) {
            if (in_array($key, $secretKeys, true)) {
                if ($request->filled($key)) {
                    PropertyPortalSetting::setWorkspaceValue($key, encrypt((string) $value));
                }

                continue;
            }

            PropertyPortalSetting::setWorkspaceValue($key, $value ?? '');
        }

        \App\Support\Property\MpesaIntegrationConfig::forget();
        $this->logSettingsActivity('payments', 'Payment settings updated');

        return back()->with('success', __('Workspace payment settings saved. M-Pesa secrets are encrypted at rest.'));
    }

    public function bank(Request $request): View
    {
        $provider = trim((string) $request->query('provider', BankIntegrationConfig::selectedProvider()));
        if (! BankIntegrationRegistry::isValidProvider($provider)) {
            $provider = BankIntegrationConfig::selectedProvider();
        }

        $config = BankIntegrationConfig::resolve($provider);
        $meta = BankIntegrationRegistry::provider($provider) ?? [];

        return property_view('property.agent.settings.bank', [
            'banks' => BankIntegrationRegistry::optionsForUi(),
            'provider' => $provider,
            'providerLabel' => BankIntegrationRegistry::label($provider),
            'authType' => (string) ($meta['auth_type'] ?? 'api_key'),
            'hasAutoSync' => BankIntegrationRegistry::syncDriver($provider) !== null,
            'supportsWebhook' => BankIntegrationRegistry::supportsWebhook($provider),
            'baseUrl' => $config['base_url'] ?? '',
            'username' => $config['username'] ?? '',
            'apiKey' => $config['api_key'] ?? '',
            'merchantCode' => $config['merchant_code'] ?? '',
            'clientId' => $config['client_id'] ?? '',
            'environment' => $config['environment'] ?? 'sandbox',
            'authEndpoint' => $config['auth_endpoint'] ?? '',
            'transactionsEndpoint' => $config['transactions_endpoint'] ?? '',
            'balanceEndpoint' => $config['balance_endpoint'] ?? '',
            'paybillNumber' => $config['paybill_number'] ?? '',
            'syncEnabled' => (bool) ($config['sync_enabled'] ?? false),
            'syncIntervalMinutes' => (string) ($config['sync_interval_minutes'] ?? 5),
            'notes' => $config['notes'] ?? '',
            'hasPassword' => BankIntegrationConfig::hasStoredSecret($provider, 'password'),
            'hasApiSecret' => BankIntegrationConfig::hasStoredSecret($provider, 'api_secret'),
            'hasClientSecret' => BankIntegrationConfig::hasStoredSecret($provider, 'client_secret'),
            'hasWebhookSecret' => BankIntegrationConfig::hasStoredSecret($provider, 'webhook_secret'),
            'isConfigured' => BankIntegrationConfig::isConfigured($provider),
            'isActiveProvider' => BankIntegrationConfig::selectedProvider() === $provider,
            'configSource' => $config['source'] ?? 'none',
            'webhookUrl' => BankIntegrationConfig::webhookUrl($provider),
            'paybillMappings' => $config['paybill_mappings'] ?? [],
            'webhookAllowedIps' => implode("\n", (array) ($config['webhook_allowed_ips'] ?? [])),
            'propertiesForBankMapping' => Property::query()->orderBy('name')->get(['id', 'name']),
            'bankAccountsForMapping' => $this->bankCashAccounts(),
            'forwarderDevices' => $this->bankForwarderDevices(),
            'matchMode' => (string) (($meta['match_mode'] ?? '') ?: 'legacy'),
            'providerGuide' => (string) ($meta['notes'] ?? ''),
        ]);
    }

    public function equity(Request $request): RedirectResponse
    {
        return redirect()->route('property.settings.bank', ['provider' => 'equity']);
    }

    private function bankForwarderDevices(): \Illuminate\Support\Collection
    {
        if (! Schema::hasTable('pm_forwarder_tokens')) {
            return collect();
        }
        $columns = ['id', 'user_id', 'label', 'last_used_at', 'last_used_ip', 'revoked_at'];
        foreach (['last_ping_at', 'last_battery_percent', 'device_name'] as $column) {
            if (Schema::hasColumn('pm_forwarder_tokens', $column)) {
                $columns[] = $column;
            }
        }

        return PmForwarderToken::query()->with('user:id,name')->active()
            ->orderByDesc(Schema::hasColumn('pm_forwarder_tokens', 'last_ping_at') ? 'last_ping_at' : 'last_used_at')
            ->limit(20)->get($columns);
    }

    private function bankCashAccounts(): \Illuminate\Support\Collection
    {
        if (! Schema::hasTable('accounting_chart_accounts') || ! Schema::hasColumn('accounting_chart_accounts', 'is_cash_account')) {
            return collect();
        }
        $query = AccountingChartAccount::query()->where('is_cash_account', true)->orderBy('name');
        if (Schema::hasColumn('accounting_chart_accounts', 'is_active')) {
            $query->where(fn ($inner) => $inner->where('is_active', true)->orWhereNull('is_active'));
        }

        return $query->get(['id', 'code', 'name']);
    }

    public function storeBank(Request $request, EquityBankService $equityBankService): RedirectResponse
    {
        $provider = trim((string) $request->input('collection_bank_provider', BankIntegrationConfig::selectedProvider()));
        if (! BankIntegrationRegistry::isValidProvider($provider)) {
            return back()->with('error', __('Unknown bank provider.'));
        }

        if ($request->boolean('test_connection')) {
            return $this->testBankConnection($request, $equityBankService, $provider);
        }

        $authType = BankIntegrationRegistry::authType($provider);
        $rules = [
            'collection_bank_provider' => ['required', 'string', Rule::in(array_keys(BankIntegrationRegistry::providers()))],
            'bank_base_url' => ['nullable', 'string', 'max:500'],
            'bank_api_key' => ['nullable', 'string', 'max:255'],
            'bank_api_secret' => ['nullable', 'string', 'max:255'],
            'bank_merchant_code' => ['nullable', 'string', 'max:128'],
            'bank_client_id' => ['nullable', 'string', 'max:255'],
            'bank_client_secret' => ['nullable', 'string', 'max:255'],
            'bank_environment' => ['nullable', 'string', 'in:sandbox,production'],
            'bank_paybill_number' => ['nullable', 'string', 'max:64'],
            'bank_paybill_mappings' => ['nullable', 'array', 'max:20'],
            'bank_paybill_mappings.*.number' => ['nullable', 'string', 'max:64', 'distinct:ignore_case'],
            'bank_paybill_mappings.*.property_id' => ['nullable', 'integer', 'exists:properties,id'],
            'bank_paybill_mappings.*.bank_account_id' => ['nullable', 'integer', 'exists:accounting_chart_accounts,id'],
            'bank_webhook_secret' => ['nullable', 'string', 'max:255'],
            'bank_webhook_allowed_ips' => ['nullable', 'string', 'max:4000'],
            'bank_sync_interval_minutes' => ['nullable', 'integer', 'min:1', 'max:60'],
            'bank_notes' => ['nullable', 'string', 'max:2000'],
        ];
        if ($authType === 'oauth') {
            $rules['bank_username'] = ['nullable', 'string', 'max:255'];
            $rules['bank_password'] = ['nullable', 'string', 'max:255'];
            $rules['bank_auth_endpoint'] = ['nullable', 'string', 'max:255'];
            $rules['bank_transactions_endpoint'] = ['nullable', 'string', 'max:255'];
            $rules['bank_balance_endpoint'] = ['nullable', 'string', 'max:255'];
        }

        $data = $request->validate($rules);

        foreach ((array) ($data['bank_paybill_mappings'] ?? []) as $index => $mapping) {
            $accountId = (int) ($mapping['bank_account_id'] ?? 0);
            if ($accountId <= 0) {
                continue;
            }
            $accountQuery = AccountingChartAccount::query()->whereKey($accountId)->where('is_cash_account', true);
            if (Schema::hasColumn('accounting_chart_accounts', 'is_active')) {
                $accountQuery->where(function ($query): void {
                    $query->where('is_active', true)->orWhereNull('is_active');
                });
            }
            if (! $accountQuery->exists()) {
                return back()->withErrors(["bank_paybill_mappings.{$index}.bank_account_id" => 'Choose an active bank or cash ledger account.'])->withInput();
            }
        }

        foreach (preg_split('/[\r\n,]+/', (string) ($data['bank_webhook_allowed_ips'] ?? '')) ?: [] as $ipRule) {
            $ipRule = trim((string) $ipRule);
            if ($ipRule === '') {
                continue;
            }
            $parts = explode('/', $ipRule, 2);
            $validIp = filter_var($parts[0], FILTER_VALIDATE_IP) !== false;
            $prefixValid = count($parts) === 1 || (ctype_digit($parts[1])
                && (int) $parts[1] >= 0
                && (int) $parts[1] <= (str_contains($parts[0], ':') ? 128 : 32));
            if (! $validIp || ! $prefixValid) {
                return back()->withErrors(['bank_webhook_allowed_ips' => 'Enter valid IP addresses or CIDR ranges, one per line.'])->withInput();
            }
        }

        BankIntegrationConfig::setSelectedProvider($provider);

        $fieldMap = [
            'bank_base_url' => 'base_url',
            'bank_username' => 'username',
            'bank_password' => 'password',
            'bank_api_key' => 'api_key',
            'bank_api_secret' => 'api_secret',
            'bank_client_id' => 'client_id',
            'bank_client_secret' => 'client_secret',
            'bank_environment' => 'environment',
            'bank_merchant_code' => 'merchant_code',
            'bank_auth_endpoint' => 'auth_endpoint',
            'bank_transactions_endpoint' => 'transactions_endpoint',
            'bank_balance_endpoint' => 'balance_endpoint',
            'bank_paybill_number' => 'paybill_number',
            'bank_webhook_secret' => 'webhook_secret',
            'bank_notes' => 'notes',
        ];
        $secretFields = ['password', 'api_secret', 'client_secret', 'webhook_secret'];

        foreach ($fieldMap as $input => $field) {
            if (! array_key_exists($input, $data)) {
                continue;
            }
            $portalKey = BankIntegrationConfig::providerKey($provider, $field);
            if (in_array($field, $secretFields, true)) {
                if ($request->filled($input)) {
                    PropertyPortalSetting::setValue($portalKey, (string) $data[$input]);
                }
                continue;
            }
            PropertyPortalSetting::setValue($portalKey, $data[$input] ?? '');
        }

        $mappings = collect($data['bank_paybill_mappings'] ?? [])->filter(fn ($row) => trim((string) ($row['number'] ?? '')) !== '')
            ->map(fn ($row) => [
                'number' => trim((string) $row['number']),
                'property_id' => filled($row['property_id'] ?? null) ? (int) $row['property_id'] : null,
                'bank_account_id' => filled($row['bank_account_id'] ?? null) ? (int) $row['bank_account_id'] : null,
            ])->values()->all();
        PropertyPortalSetting::setValue(BankIntegrationConfig::providerKey($provider, 'paybill_mappings'), json_encode($mappings, JSON_UNESCAPED_SLASHES));
        $ipRules = collect(preg_split('/[\r\n,]+/', (string) ($data['bank_webhook_allowed_ips'] ?? '')) ?: [])
            ->map(fn ($ip) => trim((string) $ip))->filter()->unique()->values()->implode("\n");
        PropertyPortalSetting::setValue(BankIntegrationConfig::providerKey($provider, 'webhook_allowed_ips'), $ipRules);

        PropertyPortalSetting::setValue(BankIntegrationConfig::SYNC_ENABLED_KEY, $request->boolean('bank_sync_enabled') ? '1' : '0');
        if ($request->filled('bank_sync_interval_minutes')) {
            PropertyPortalSetting::setValue(BankIntegrationConfig::SYNC_INTERVAL_KEY, (string) $data['bank_sync_interval_minutes']);
        }

        BankIntegrationConfig::forgetCachedToken($provider);

        $this->logSettingsActivity('bank', BankIntegrationRegistry::label($provider).' collection bank settings updated', ['provider' => $provider]);

        return redirect()
            ->route('property.settings.bank', ['provider' => $provider])
            ->with('success', __(':bank settings saved.', ['bank' => BankIntegrationRegistry::label($provider)]));
    }

    public function storeEquity(Request $request, EquityBankService $equityBankService): RedirectResponse
    {
        return redirect()->route('property.settings.bank', ['provider' => 'equity']);
    }

    public function testBankConnection(Request $request, EquityBankService $equityBankService, ?string $provider = null): RedirectResponse
    {
        $provider = $provider ?? trim((string) $request->input('collection_bank_provider', BankIntegrationConfig::selectedProvider()));
        if (! BankIntegrationRegistry::isValidProvider($provider)) {
            return back()->with('error', __('Unknown bank provider.'));
        }

        if (BankIntegrationRegistry::syncDriver($provider) !== 'equity') {
            return back()->with('error', __('Live connection test is not available for :bank yet. Save credentials and register the webhook URL with your bank.', [
                'bank' => BankIntegrationRegistry::label($provider),
            ]));
        }

        $data = $request->validate([
            'bank_base_url' => ['nullable', 'string', 'max:500'],
            'bank_username' => ['nullable', 'string', 'max:255'],
            'bank_password' => ['nullable', 'string', 'max:255'],
            'bank_api_key' => ['nullable', 'string', 'max:255'],
            'bank_api_secret' => ['nullable', 'string', 'max:255'],
            'bank_auth_endpoint' => ['nullable', 'string', 'max:255'],
        ]);

        $config = BankIntegrationConfig::mergeForTest($provider, [
            'base_url' => $data['bank_base_url'] ?? '',
            'username' => $data['bank_username'] ?? '',
            'password' => $request->filled('bank_password')
                ? (string) $data['bank_password']
                : (string) BankIntegrationConfig::resolve($provider)['password'],
            'api_key' => $data['bank_api_key'] ?? '',
            'api_secret' => $request->filled('bank_api_secret')
                ? (string) $data['bank_api_secret']
                : (string) BankIntegrationConfig::resolve($provider)['api_secret'],
            'auth_endpoint' => $data['bank_auth_endpoint'] ?? '',
        ]);

        $result = $equityBankService->testConnection($config);

        return back()->with(
            $result['ok'] ? 'success' : 'error',
            (string) ($result['message'] ?? ($result['ok'] ? 'Connection OK' : 'Connection failed'))
        );
    }

    public function rules(): View
    {
        return property_view('property.agent.settings.rules', [
            'graceDays' => PropertyPortalSetting::getValue('rules_grace_days', '3'),
            'lateFeePercent' => PropertyPortalSetting::getValue('rules_late_fee_percent', '0'),
            'notes' => PropertyPortalSetting::getValue('rules_notes', ''),
        ]);
    }

    public function storeRules(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rules_grace_days' => ['nullable', 'string', 'max:16'],
            'rules_late_fee_percent' => ['nullable', 'string', 'max:32'],
            'rules_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        PropertyPortalSetting::setValue('rules_grace_days', $data['rules_grace_days'] ?? '');
        PropertyPortalSetting::setValue('rules_late_fee_percent', $data['rules_late_fee_percent'] ?? '');
        PropertyPortalSetting::setValue('rules_notes', $data['rules_notes'] ?? '');

        $this->logSettingsActivity('rules', 'System rules updated');

        return back()->with('success', __('Rules saved — wire these values into invoice generation when you automate penalties.'));
    }

    public function deposits(): View
    {
        return property_view('property.agent.settings.deposits', [
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
            'units' => PropertyUnit::query()->with('property:id,name')->orderBy('property_id')->orderBy('label')->get(['id', 'property_id', 'label']),
            'definitions' => Schema::hasTable('deposit_definitions')
                ? DepositDefinition::query()->orderBy('property_id')->orderByRaw('case when property_unit_id is null then 0 else 1 end')->orderBy('sort_order')->get()
                : collect(),
        ]);
    }

    public function storeDeposits(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('deposit_definitions')) {
            return back()->with('error', __('Deposit definitions table is missing. Run migrations first.'));
        }

        $data = $request->validate([
            'property_id' => ['nullable', 'integer', 'exists:properties,id'],
            'definitions' => ['nullable', 'array', 'max:200'],
            'definitions.*.property_id' => ['required', 'integer', 'exists:properties,id'],
            'definitions.*.property_unit_id' => ['nullable', 'integer', 'exists:property_units,id'],
            'definitions.*.deposit_key' => ['nullable', 'string', 'max:64'],
            'definitions.*.label' => ['required', 'string', 'max:120'],
            'definitions.*.is_required' => ['nullable', 'in:0,1'],
            'definitions.*.amount_mode' => ['required', Rule::in([DepositDefinition::MODE_FIXED, DepositDefinition::MODE_PERCENT_RENT])],
            'definitions.*.amount_value' => ['nullable', 'numeric', 'min:0'],
            'definitions.*.is_refundable' => ['nullable', 'in:0,1'],
            'definitions.*.ledger_account' => ['nullable', 'string', 'max:120'],
            'definitions.*.sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'definitions.*.is_active' => ['nullable', 'in:0,1'],
        ]);

        $scopedPropertyId = $request->input('property_id');

        $usedDepositKeys = [];
        $rows = collect($data['definitions'] ?? [])
            ->map(function (array $row) use (&$usedDepositKeys): array {
                $label = trim((string) ($row['label'] ?? ''));
                $propertyId = (int) ($row['property_id'] ?? 0);
                $unitId = isset($row['property_unit_id']) && $row['property_unit_id'] !== '' ? (int) $row['property_unit_id'] : 0;
                $scope = $propertyId.':'.$unitId;
                $baseKey = (string) Str::of((string) ($row['deposit_key'] ?? $label))->lower()->replaceMatches('/[^a-z0-9_]+/i', '_')->trim('_');
                $baseKey = Str::limit($baseKey !== '' ? $baseKey : 'deposit', 64, '');
                $depositKey = $baseKey;
                $suffix = 2;
                while (isset($usedDepositKeys[$scope][$depositKey])) {
                    $tail = '_'.$suffix++;
                    $depositKey = Str::limit($baseKey, 64 - strlen($tail), '').$tail;
                }
                $usedDepositKeys[$scope][$depositKey] = true;

                return [
                    'property_id' => $propertyId,
                    'property_unit_id' => $unitId > 0 ? $unitId : null,
                    'deposit_key' => $depositKey,
                    'label' => $label,
                    'is_required' => (string) ($row['is_required'] ?? '0') === '1',
                    'amount_mode' => (string) ($row['amount_mode'] ?? DepositDefinition::MODE_FIXED),
                    'amount_value' => (float) ($row['amount_value'] ?? 0),
                    'is_refundable' => (string) ($row['is_refundable'] ?? '1') === '1',
                    'ledger_account' => trim((string) ($row['ledger_account'] ?? '')) ?: null,
                    'sort_order' => (int) ($row['sort_order'] ?? 0),
                    'is_active' => (string) ($row['is_active'] ?? '1') === '1',
                ];
            })
            ->filter(fn (array $row): bool => $row['property_id'] > 0 && $row['deposit_key'] !== '' && $row['label'] !== '')
            ->values();

        \Log::info('Deposit rules save attempt', ['count' => $rows->count(), 'rows' => $rows->toArray()]);

        DB::transaction(function () use ($rows, $scopedPropertyId): void {
            if ($scopedPropertyId) {
                // Delete ONLY definitions for this specific property
                DepositDefinition::query()->where('property_id', $scopedPropertyId)->delete();
            } else {
                // Global settings page delete
                DepositDefinition::query()->delete();
            }

            foreach ($rows as $row) {
                DepositDefinition::query()->create($row);
            }
        });

        \Log::info('Deposit rules saved successfully', ['count' => $rows->count()]);

        $this->logSettingsActivity('deposits', 'Deposit rules updated');

        return back()->with('success', __('Deposit rules saved successfully.'))
                     ->with('swal_success', __('Deposit rules saved successfully.'));
    }

    public function expenses(): View
    {
        return property_view('property.agent.settings.expenses', [
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
            'units' => PropertyUnit::query()->with('property:id,name')->orderBy('property_id')->orderBy('label')->get(['id', 'property_id', 'label']),
            'definitions' => Schema::hasTable('expense_definitions')
                ? ExpenseDefinition::query()->orderBy('property_id')->orderByRaw('case when property_unit_id is null then 0 else 1 end')->orderBy('sort_order')->get()
                : collect(),
        ]);
    }

    public function storeExpenses(Request $request): RedirectResponse
    {
        if (! Schema::hasTable('expense_definitions')) {
            return back()->with('error', __('Expense definitions table is missing. Run migrations first.'));
        }

        $data = $request->validate([
            'definitions' => ['nullable', 'array', 'max:200'],
            'definitions.*.property_id' => ['required', 'integer', 'exists:properties,id'],
            'definitions.*.property_unit_id' => ['nullable', 'integer', 'exists:property_units,id'],
            'definitions.*.charge_key' => ['required', 'string', 'max:64'],
            'definitions.*.label' => ['required', 'string', 'max:120'],
            'definitions.*.is_required' => ['nullable', 'in:0,1'],
            'definitions.*.amount_mode' => ['required', Rule::in([ExpenseDefinition::MODE_FLAT_CHARGE, ExpenseDefinition::MODE_RATE_PER_UNIT, ExpenseDefinition::MODE_SPLIT_TOTAL_PER_OCCUPIED_UNIT, ExpenseDefinition::MODE_SPLIT_TOTAL_BY_OCCUPANTS])],
            'definitions.*.tax_type' => ['nullable', Rule::in(['vat_16', 'exempt', 'zero_rated', 'pass_through'])],
            'definitions.*.amount_value' => ['nullable', 'numeric', 'min:0'],
            'definitions.*.ledger_account' => ['nullable', 'string', 'max:120'],
            'definitions.*.sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'definitions.*.is_active' => ['nullable', 'in:0,1'],
        ]);

        $rows = collect($data['definitions'] ?? [])
            ->map(function (array $row): array {
                return [
                    'property_id' => (int) $row['property_id'],
                    'property_unit_id' => isset($row['property_unit_id']) && $row['property_unit_id'] !== '' ? (int) $row['property_unit_id'] : null,
                    'charge_key' => Str::of((string) ($row['charge_key'] ?? ''))->lower()->replaceMatches('/[^a-z0-9_]+/i', '_')->trim('_')->toString(),
                    'label' => trim((string) ($row['label'] ?? '')),
                    'is_required' => (string) ($row['is_required'] ?? '0') === '1',
                    'amount_mode' => (string) ($row['amount_mode'] ?? ExpenseDefinition::MODE_FLAT_CHARGE),
                    'tax_type' => (string) ($row['tax_type'] ?? 'pass_through'),
                    'amount_value' => (float) ($row['amount_value'] ?? 0),
                    'ledger_account' => trim((string) ($row['ledger_account'] ?? '')) ?: null,
                    'sort_order' => (int) ($row['sort_order'] ?? 0),
                    'is_active' => (string) ($row['is_active'] ?? '1') === '1',
                ];
            })
            ->filter(fn (array $row): bool => $row['property_id'] > 0 && $row['charge_key'] !== '' && $row['label'] !== '')
            ->values();

        DB::transaction(function () use ($rows): void {
            ExpenseDefinition::query()->delete();
            foreach ($rows as $row) {
                ExpenseDefinition::query()->create($row);
            }

            $this->syncUtilityTemplatesFromExpenseRules($rows->all());
        });

        $this->logSettingsActivity('expenses', 'Expense charge rules updated');

        return back()->with('success', __('Expense charge rules saved.'));
    }

    private function syncUtilityTemplatesFromExpenseRules(array $rows): void
    {
        $groupedByProperty = collect($rows)
            ->filter(fn (array $row): bool => ((int) ($row['property_id'] ?? 0)) > 0)
            ->filter(fn (array $row): bool => (bool) ($row['is_active'] ?? true))
            ->groupBy(fn (array $row): string => (string) ((int) $row['property_id']))
            ->map(function ($propertyRows): array {
                return collect($propertyRows)
                    ->sortBy([
                        fn (array $row) => (int) ($row['sort_order'] ?? 0),
                        fn (array $row) => (string) ($row['charge_key'] ?? ''),
                    ])
                    ->map(function (array $row): array {
                        $mode = (string) ($row['amount_mode'] ?? ExpenseDefinition::MODE_FLAT_CHARGE);
                        $amount = is_numeric($row['amount_value'] ?? null) ? max(0.0, (float) $row['amount_value']) : 0.0;

                        return [
                            'property_unit_id' => isset($row['property_unit_id']) && $row['property_unit_id'] !== '' ? (int) $row['property_unit_id'] : null,
                            'charge_type' => (string) ($row['charge_key'] ?? ''),
                            'label' => (string) ($row['label'] ?? ''),
                            'rate_per_unit' => $mode === ExpenseDefinition::MODE_RATE_PER_UNIT ? round($amount, 2) : 0.0,
                            'fixed_charge' => $mode === ExpenseDefinition::MODE_RATE_PER_UNIT ? 0.0 : round($amount, 2),
                            'amount_mode' => $mode,
                            'tax_type' => (string) ($row['tax_type'] ?? 'pass_through'),
                            'notes' => '',
                        ];
                    })
                    ->filter(fn (array $template): bool => $template['charge_type'] !== '')
                    ->values()
                    ->all();
            })
            ->all();

        PropertyPortalSetting::setValue(
            'utility_property_charge_templates_json',
            json_encode($groupedByProperty, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
    }

    public function branding(): View
    {
        $brandingAgents = collect();
        if ((auth()->user()->is_super_admin ?? false) === true) {
            $staffIds = \App\Models\Concerns\AgentWorkspaceScope::staffUserIds();
            $brandingAgents = User::query()
                ->where('property_portal_role', 'agent')
                ->when($staffIds !== [], fn ($query) => $query->whereNotIn('id', $staffIds))
                ->orderBy('name')
                ->get(['id', 'name', 'email']);
        }

        $brandingEditorId = PropertyWorkspaceBranding::settingsEditorAgentUserId();
        $brandingAgent = $brandingEditorId ? User::query()->find($brandingEditorId) : null;
        $publicWorkspaceSlug = PropertyWorkspaceBranding::getForSettings('public_workspace_slug', '');
        if (trim((string) $publicWorkspaceSlug) === '') {
            $publicWorkspaceSlug = Str::slug((string) PropertyWorkspaceBranding::getForSettings('company_name', ''));
            if ($publicWorkspaceSlug === '' && $brandingEditorId) {
                $publicWorkspaceSlug = 'agency-'.$brandingEditorId;
            }
        }

        return property_view('property.agent.settings.branding', [
            'companyName' => PropertyWorkspaceBranding::getForSettings('company_name', ''),
            'companyTagline' => PropertyWorkspaceBranding::getForSettings('company_tagline', ''),
            'documentHeaderNote' => PropertyWorkspaceBranding::getForSettings('document_header_note', ''),
            'companyLogoUrl' => PropertyWorkspaceBranding::getForSettings('company_logo_url', ''),
            'officialStampUrl' => PropertyWorkspaceBranding::getForSettings('official_stamp_url', ''),
            'footerNote' => PropertyWorkspaceBranding::getForSettings('footer_note', ''),
            'siteFaviconUrl' => PropertyWorkspaceBranding::getForSettings('site_favicon_url', ''),
            'contactEmailPrimary' => PropertyWorkspaceBranding::getForSettings('contact_email_primary', ''),
            'contactEmailSupport' => PropertyWorkspaceBranding::getForSettings('contact_email_support', ''),
            'contactPhone' => PropertyWorkspaceBranding::getForSettings('contact_phone', ''),
            'contactWhatsapp' => PropertyWorkspaceBranding::getForSettings('contact_whatsapp', ''),
            'contactAddress' => PropertyWorkspaceBranding::getForSettings('contact_address', ''),
            'contactRegNo' => PropertyWorkspaceBranding::getForSettings('contact_reg_no', ''),
            'contactKraPin' => PropertyWorkspaceBranding::getForSettings('contact_kra_pin', ''),
            'contactEarbNo' => PropertyWorkspaceBranding::getForSettings('contact_earb_no', ''),
            'contactBoraqsNo' => PropertyWorkspaceBranding::getForSettings('contact_boraqs_no', ''),
            'contactMapEmbedUrl' => PropertyWorkspaceBranding::getForSettings('contact_map_embed_url', ''),
            'socialFacebook' => PropertyWorkspaceBranding::getForSettings('social_facebook', ''),
            'socialInstagram' => PropertyWorkspaceBranding::getForSettings('social_instagram', ''),
            'socialLinkedin' => PropertyWorkspaceBranding::getForSettings('social_linkedin', ''),
            'socialX' => PropertyWorkspaceBranding::getForSettings('social_x', ''),
            'socialTiktok' => PropertyWorkspaceBranding::getForSettings('social_tiktok', ''),
            'publicWebsiteDomain' => PropertyWorkspaceBranding::getForSettings('public_website_domain', ''),
            'publicWorkspaceSlug' => $publicWorkspaceSlug,
            'customDomainVerificationToken' => PropertyWorkspaceBranding::getForSettings('custom_domain_verification_token', ''),
            'customDomainVerifiedAt' => PropertyWorkspaceBranding::getForSettings('custom_domain_verified_at', ''),
            'publicBaseDomain' => PropertyWorkspaceBranding::normalizePublicHost((string) config('property.public_base_domain', '')),
            'customDomainCnameTarget' => PropertyWorkspaceBranding::normalizePublicHost((string) config('property.custom_domain_cname_target', '')),
            'customDomainPlanEligible' => $this->customDomainPlanEligible($brandingAgent),
            'customDomainAddonEnabled' => PropertyWorkspaceBranding::getForSettings('custom_domain_addon_enabled', '0') === '1',
            'customDomainEligible' => $this->customDomainEligible($brandingAgent),
            'portalColorTheme' => PropertyPortalTheme::normalize(PropertyWorkspaceBranding::getForSettings('portal_color_theme', PropertyPortalTheme::LIGHT)),
            'brandPalette' => PropertyBrandPalette::normalize(PropertyWorkspaceBranding::getForSettings('brand_palette', PropertyBrandPalette::DEFAULT)),
            'brandingEditorAgentUserId' => PropertyWorkspaceBranding::settingsEditorAgentUserId(),
            'brandingAgents' => $brandingAgents,
        ]);
    }

    public function storeBranding(Request $request): RedirectResponse
    {
        if (! PropertyWorkspaceBranding::canEditSettingsBranding($request->user())) {
            return back()->withErrors([
                'company_name' => __('You do not have permission to save workspace branding.'),
            ]);
        }

        $data = $request->validate([
            'company_name' => ['nullable', 'string', 'max:255'],
            'company_logo_url' => ['nullable', 'string', 'max:2048'],
            'company_logo' => ['nullable', 'image', 'max:5120'],
            'official_stamp' => ['nullable', 'image', 'mimes:png', 'max:2048'],
            'site_favicon_url' => ['nullable', 'string', 'max:2048'],
            'site_favicon' => ['nullable', 'image', 'max:512'],
            'company_tagline' => ['nullable', 'string', 'max:180'],
            'document_header_note' => ['nullable', 'string', 'max:500'],
            'footer_note' => ['nullable', 'string', 'max:1000'],
            'social_facebook' => ['nullable', 'url', 'max:2048'],
            'social_instagram' => ['nullable', 'url', 'max:2048'],
            'social_linkedin' => ['nullable', 'url', 'max:2048'],
            'social_x' => ['nullable', 'url', 'max:2048'],
            'social_tiktok' => ['nullable', 'url', 'max:2048'],
            'contact_email_primary' => ['nullable', 'email', 'max:255'],
            'contact_email_support' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:64'],
            'contact_whatsapp' => ['nullable', 'string', 'max:64'],
            'contact_address' => ['nullable', 'string', 'max:500'],
            'contact_reg_no' => ['nullable', 'string', 'max:128'],
            'contact_kra_pin' => ['nullable', 'string', 'max:32'],
            'contact_earb_no' => ['nullable', 'string', 'max:64'],
            'contact_boraqs_no' => ['nullable', 'string', 'max:64'],
            'contact_map_embed_url' => ['nullable', 'url', 'max:2048'],
            'public_website_domain' => ['nullable', 'string', 'max:253', 'regex:/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i'],
            'public_workspace_slug' => ['nullable', 'string', 'max:48', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/i'],
            'portal_color_theme' => ['nullable', Rule::in(PropertyPortalTheme::OPTIONS)],
            'brand_palette' => ['nullable', Rule::in(PropertyBrandPalette::OPTIONS)],
            'remove_logo' => ['nullable', 'in:0,1'],
            'remove_favicon' => ['nullable', 'in:0,1'],
            'remove_stamp' => ['nullable', 'in:0,1'],
        ]);

        $editorId = PropertyWorkspaceBranding::settingsEditorAgentUserId($request->user());
        $domainOwner = $editorId ? User::query()->find($editorId) : null;
        $domain = $this->normalizeCustomDomain((string) ($data['public_website_domain'] ?? ''));
        $currentDomain = $this->normalizeCustomDomain((string) PropertyWorkspaceBranding::getForSettings('public_website_domain', ''));
        if ($domain !== '' && $domain !== $currentDomain) {
        if (! $this->customDomainEligible($domainOwner)) {
                return back()->withInput()->withErrors([
                    'public_website_domain' => __('Custom domains require an active Professional or Enterprise plan and platform activation of the paid setup add-on.'),
                ]);
            }

            if (! $this->isClientSubdomain($domain)) {
                return back()->withInput()->withErrors([
                    'public_website_domain' => __('Enter a client subdomain, for example portal.youragency.co.ke. Root domains cannot be connected.'),
                ]);
            }
        }

        $workspaceSlug = strtolower(trim((string) ($data['public_workspace_slug'] ?? '')));
        if ($workspaceSlug === '') {
            $workspaceSlug = Str::slug((string) ($data['company_name'] ?? ''));
            if ($workspaceSlug === '') {
                $workspaceSlug = 'agency-'.($editorId ?: $request->user()->id);
            }
        }
        $slugQuery = PropertyPortalSetting::query()
            ->where('key', 'public_workspace_slug')
            ->where('value', $workspaceSlug);
        if (Schema::hasColumn('property_portal_settings', 'agent_user_id') && $editorId !== null) {
            $slugQuery->where('agent_user_id', '<>', $editorId ?? 0);
        } elseif (Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
            $slugQuery->whereNotNull('agent_user_id');
        }
        if ($slugQuery->exists()) {
            return back()->withInput()->withErrors([
                'public_workspace_slug' => __('That public website address is already in use. Choose a different one.'),
            ]);
        }

        PropertyWorkspaceBranding::setForSettings('company_name', $data['company_name'] ?? '', $request->user());
        PropertyWorkspaceBranding::setForSettings('company_tagline', $data['company_tagline'] ?? '', $request->user());
        PropertyWorkspaceBranding::setForSettings('document_header_note', $data['document_header_note'] ?? '', $request->user());
        PropertyWorkspaceBranding::setForSettings('footer_note', $data['footer_note'] ?? '', $request->user());
        foreach (['facebook', 'instagram', 'linkedin', 'x', 'tiktok'] as $network) {
            PropertyWorkspaceBranding::setForSettings('social_'.$network, $data['social_'.$network] ?? '', $request->user());
        }
        PropertyWorkspaceBranding::setForSettings('contact_email_primary', $data['contact_email_primary'] ?? '', $request->user());
        PropertyWorkspaceBranding::setForSettings('contact_email_support', $data['contact_email_support'] ?? '', $request->user());
        PropertyWorkspaceBranding::setForSettings('contact_phone', $data['contact_phone'] ?? '', $request->user());
        PropertyWorkspaceBranding::setForSettings('contact_whatsapp', $data['contact_whatsapp'] ?? '', $request->user());
        PropertyWorkspaceBranding::setForSettings('contact_address', $data['contact_address'] ?? '', $request->user());
        PropertyWorkspaceBranding::setForSettings('contact_reg_no', $data['contact_reg_no'] ?? '', $request->user());
        PropertyWorkspaceBranding::setForSettings('contact_kra_pin', $data['contact_kra_pin'] ?? '', $request->user());
        PropertyWorkspaceBranding::setForSettings('contact_earb_no', $data['contact_earb_no'] ?? '', $request->user());
        PropertyWorkspaceBranding::setForSettings('contact_boraqs_no', $data['contact_boraqs_no'] ?? '', $request->user());
        PropertyWorkspaceBranding::setForSettings('contact_map_embed_url', $data['contact_map_embed_url'] ?? '', $request->user());
        PropertyWorkspaceBranding::setForSettings('public_workspace_slug', $workspaceSlug, $request->user());
        if ($domain !== $currentDomain) {
            PropertyWorkspaceBranding::setForSettings('public_website_domain', $domain, $request->user());
            PropertyWorkspaceBranding::setForSettings('custom_domain_verification_token', $domain !== '' ? Str::random(48) : '', $request->user());
            PropertyWorkspaceBranding::setForSettings('custom_domain_verified_at', '', $request->user());
        }
        PropertyWorkspaceBranding::setForSettings(
            'portal_color_theme',
            PropertyPortalTheme::normalize($data['portal_color_theme'] ?? PropertyPortalTheme::LIGHT),
            $request->user()
        );
        PropertyBrandPalette::persist($data['brand_palette'] ?? PropertyBrandPalette::DEFAULT, null, $request->user());

        if (($data['remove_logo'] ?? '0') === '1') {
            PropertyWorkspaceBranding::setForSettings('company_logo_url', '', $request->user());
        } elseif ($request->hasFile('company_logo')) {
            $path = $request->file('company_logo')->store('property/branding', 'public');
            PropertyWorkspaceBranding::setForSettings('company_logo_url', Storage::url($path), $request->user());
        } elseif (array_key_exists('company_logo_url', $data)) {
            PropertyWorkspaceBranding::setForSettings('company_logo_url', $data['company_logo_url'] ?? '', $request->user());
        }

        if (($data['remove_favicon'] ?? '0') === '1') {
            PropertyWorkspaceBranding::setForSettings('site_favicon_url', '', $request->user());
        } elseif ($request->hasFile('site_favicon')) {
            $path = $request->file('site_favicon')->store('property/branding', 'public');
            PropertyWorkspaceBranding::setForSettings('site_favicon_url', Storage::url($path), $request->user());
        } elseif (array_key_exists('site_favicon_url', $data)) {
            PropertyWorkspaceBranding::setForSettings('site_favicon_url', $data['site_favicon_url'] ?? '', $request->user());
        }

        if (($data['remove_stamp'] ?? '0') === '1') {
            PropertyWorkspaceBranding::setForSettings('official_stamp_url', '', $request->user());
        } elseif ($request->hasFile('official_stamp')) {
            $path = $request->file('official_stamp')->store('property/branding', 'public');
            PropertyWorkspaceBranding::setForSettings('official_stamp_url', Storage::url($path), $request->user());
        }

        $this->logSettingsActivity('branding', 'Branding settings updated', [
            'company_name' => $data['company_name'] ?? '',
        ]);

        return back()->with('success', __('Branding settings saved.'));
    }

    public function verifyCustomDomain(Request $request): RedirectResponse
    {
        if (! PropertyWorkspaceBranding::canEditSettingsBranding($request->user())) {
            return back()->withErrors(['public_website_domain' => __('You do not have permission to verify this workspace domain.')]);
        }

        $editorId = PropertyWorkspaceBranding::settingsEditorAgentUserId($request->user());
        $domainOwner = $editorId ? User::query()->find($editorId) : null;
        if (! $this->customDomainEligible($domainOwner)) {
            return back()->withErrors(['public_website_domain' => __('Custom domains require an active Professional or Enterprise plan and platform activation of the paid setup add-on.')]);
        }

        $domain = $this->normalizeCustomDomain((string) PropertyWorkspaceBranding::getForSettings('public_website_domain', ''));
        $token = trim((string) PropertyWorkspaceBranding::getForSettings('custom_domain_verification_token', ''));
        if ($domain === '' || $token === '' || ! $this->isClientSubdomain($domain)) {
            return back()->withErrors(['public_website_domain' => __('Save a valid client subdomain before verifying it.')]);
        }

        $verificationHost = '_property-verification.'.$domain;
        $cnameTarget = rtrim(strtolower((string) config('property.custom_domain_cname_target', '')), '.');
        try {
            $txtRecords = @dns_get_record($verificationHost, DNS_TXT) ?: [];
            $tokenFound = collect($txtRecords)->contains(function (array $record) use ($token): bool {
                $text = (string) ($record['txt'] ?? implode('', (array) ($record['entries'] ?? [])));

                return hash_equals($token, trim($text, " \t\n\r\0\x0B\""));
            });

            if (! $tokenFound) {
                return back()->withErrors(['public_website_domain' => __('The ownership TXT record was not found yet. DNS changes can take time to propagate.')]);
            }

            if ($cnameTarget !== '') {
                $cnameRecords = @dns_get_record($domain, DNS_CNAME) ?: [];
                $cnameFound = collect($cnameRecords)->contains(fn (array $record): bool =>
                    rtrim(strtolower((string) ($record['target'] ?? '')), '.') === $cnameTarget
                );
                if (! $cnameFound) {
                    return back()->withErrors(['public_website_domain' => __('The CNAME record does not point to the configured platform target yet.')]);
                }
            }
        } catch (\Throwable) {
            return back()->withErrors(['public_website_domain' => __('DNS could not be checked right now. Try again after the records have propagated.')]);
        }

        PropertyWorkspaceBranding::setForSettings('custom_domain_verified_at', now()->toIso8601String(), $request->user());

        return back()->with('success', __('Custom domain verified. It will serve this workspace once the hosting edge has issued HTTPS for it.'));
    }

    private function customDomainPlanEligible(?User $user): bool
    {
        if (! $user || (string) ($user->property_portal_role ?? '') !== 'agent') {
            return false;
        }

        $subscription = $user->agentSubscription();
        $package = $subscription?->subscriptionPackage;

        return $subscription?->isActive() === true && (int) ($package?->min_units ?? 0) >= 151;
    }

    private function customDomainEligible(?User $user): bool
    {
        return $this->customDomainPlanEligible($user)
            && $user !== null
            && PropertyWorkspaceBranding::getForAgent('custom_domain_addon_enabled', (int) $user->id, '0') === '1';
    }

    private function normalizeCustomDomain(string $domain): string
    {
        return rtrim(strtolower(trim($domain)), '.');
    }

    private function isClientSubdomain(string $domain): bool
    {
        if ($domain === '' || filter_var($domain, FILTER_VALIDATE_IP)) {
            return false;
        }

        $baseDomain = PropertyWorkspaceBranding::normalizePublicHost((string) config('property.public_base_domain', ''));
        if ($baseDomain !== '' && ($domain === $baseDomain || str_ends_with($domain, '.'.$baseDomain))) {
            return false;
        }

        $labels = explode('.', $domain);
        $compoundSuffixes = [
            'co.ke', 'or.ke', 'ac.ke', 'go.ke', 'sc.ke', 'me.ke', 'ne.ke', 'mobi.ke', 'info.ke',
            'co.uk', 'org.uk', 'ac.uk', 'gov.uk', 'com.au', 'net.au', 'org.au', 'co.nz',
            'com.sg', 'com.my', 'co.za', 'com.ng', 'org.ng', 'com.gh', 'com.pk', 'com.bd',
        ];
        $suffix = implode('.', array_slice($labels, -2));
        $suffixLength = in_array($suffix, $compoundSuffixes, true) ? 2 : 1;

        return count($labels) > $suffixLength + 1;
    }

    private function logSettingsActivity(string $section, string $summary, array $payload = []): void
    {
        PropertyActivityLogger::settingsChanged($section, $summary, $payload);
    }
}
