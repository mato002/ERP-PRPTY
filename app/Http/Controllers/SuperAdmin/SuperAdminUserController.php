<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\PmPermission;
use App\Models\PmRole;
use App\Models\User;
use App\Models\UserModuleAccess;
use App\Support\SuperAdmin\PlatformPeopleDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Illuminate\Support\Facades\DB;
use App\Support\TabularExport;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SuperAdminUserController extends Controller
{
    public function index(Request $request): View|StreamedResponse
    {
        $q = trim((string) $request->string('q'));
        $category = trim((string) $request->query('category', ''));
        if (! array_key_exists($category, PlatformPeopleDirectory::CATEGORIES)) {
            $category = '';
        }
        $companyId = max(0, (int) $request->query('company', 0));
        $perPage = \App\Support\ListPageSize::resolve($request->query('per_page'), 20);
        $directory = app(PlatformPeopleDirectory::class);

        $userQuery = User::query()
            ->select(['id', 'name', 'email', 'is_super_admin', 'property_portal_role', 'property_workspace_type', 'created_at'])
            ->when($q !== '', fn ($query) => $query->where(function ($qq) use ($q) {
                $qq->where('name', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%");
            }));
        $directory->applyFilters($userQuery, $category, $companyId);
        $directory->order($userQuery);

        if (Schema::hasTable('user_module_accesses')) {
            $userQuery->with([
                'moduleAccesses' => fn ($q) => $q->select('id', 'user_id', 'module', 'status'),
            ]);
        }

        $users = $userQuery->paginate($perPage)->withQueryString();
        $directory->decorate($users->getCollection());

        $export = strtolower((string) $request->query('export', ''));
        if (in_array($export, ['csv', 'xls', 'pdf', 'word'], true)) {
            $exportQuery = User::query()
                ->select(['id', 'name', 'email', 'is_super_admin', 'property_portal_role', 'property_workspace_type', 'created_at'])
                ->when($q !== '', fn ($query) => $query->where(function ($qq) use ($q) {
                    $qq->where('name', 'like', "%{$q}%")
                        ->orWhere('email', 'like', "%{$q}%");
                }));
            $directory->applyFilters($exportQuery, $category, $companyId);
            $directory->order($exportQuery);
            $rows = $exportQuery->limit(5000)->get();
            $directory->decorate($rows);

            return TabularExport::stream(
                'superadmin-people-'.now()->format('Ymd_His'),
                ['ID', 'Name', 'Email', 'Place', 'Company', 'Note', 'Property role', 'Created'],
                function () use ($rows) {
                    foreach ($rows as $u) {
                        yield [
                            (string) $u->id,
                            (string) $u->name,
                            (string) $u->email,
                            (string) ($u->directory_label ?? ''),
                            (string) ($u->directory_company ?? ''),
                            (string) ($u->directory_note ?? ''),
                            (string) ($u->property_portal_role ?? '—'),
                            optional($u->created_at)->format('Y-m-d H:i:s') ?? '',
                        ];
                    }
                },
                $export
            );
        }

        return view('superadmin.users.index', [
            'users' => $users,
            'q' => $q,
            'category' => $category,
            'companyId' => $companyId,
            'categories' => PlatformPeopleDirectory::CATEGORIES,
            'companies' => $directory->companyOptions(),
            'counts' => $directory->counts(),
            'perPage' => $perPage,
            'hasModuleAccessTable' => Schema::hasTable('user_module_accesses'),
        ]);
    }

    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bulk_kind' => ['required', Rule::in(['property_role', 'module_property'])],
            'bulk_value' => ['required', 'string', 'max:32'],
            'ids' => ['required', 'array', 'max:300'],
            'ids.*' => ['integer', 'exists:users,id'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $data['ids'])));
        $actorId = $request->user()?->id;

        if ($data['bulk_kind'] === 'property_role') {
            $allowed = ['agent', 'landlord', 'tenant', 'none'];
            if (! in_array($data['bulk_value'], $allowed, true)) {
                return back()->withErrors(['bulk' => 'Invalid property portal role.']);
            }
            $portalRole = $data['bulk_value'] === 'none' ? null : $data['bulk_value'];
            $updated = User::query()->whereIn('id', $ids)->update(['property_portal_role' => $portalRole]);

            return back()->with('success', 'Updated property portal role for '.(int) $updated.' user(s).');
        }

        if (! Schema::hasTable('user_module_accesses')) {
            return back()->withErrors(['bulk' => 'Module access table is not ready.']);
        }

        $module = 'property';
        if (! in_array($data['bulk_value'], [
            UserModuleAccess::STATUS_APPROVED,
            UserModuleAccess::STATUS_PENDING,
            UserModuleAccess::STATUS_REVOKED,
        ], true)) {
            return back()->withErrors(['bulk' => 'Invalid module access status.']);
        }

        $status = $data['bulk_value'];
        $count = 0;

        DB::transaction(function () use ($ids, $module, $status, $actorId, &$count) {
            foreach ($ids as $userId) {
                $this->upsertModuleAccess((int) $userId, $module, $status, $actorId);
                $count++;
            }
        });

        return back()->with('success', 'Updated '.$module.' module access for '.$count.' user(s).');
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('superadmin.users.index', ['create' => 1]);
    }

    public function store(Request $request): RedirectResponse
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', \Illuminate\Validation\Rules\Password::defaults()],
            'is_super_admin' => ['nullable', 'boolean'],
            'property_portal_role' => ['nullable', 'string', Rule::in(['agent', 'landlord', 'tenant'])],
            'property_workspace_type' => ['nullable', 'string', Rule::in(['agency', 'self_managed_landlord'])],
        ];

        if (Schema::hasTable('user_module_accesses')) {
            $rules['module_property'] = ['required', Rule::in([
                UserModuleAccess::STATUS_APPROVED,
                UserModuleAccess::STATUS_PENDING,
                UserModuleAccess::STATUS_REVOKED,
            ])];
        }

        $validated = $request->validate($rules);

        $user = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'is_super_admin' => (bool) ($validated['is_super_admin'] ?? false),
            'property_portal_role' => $validated['property_portal_role'] ?? null,
            'property_workspace_type' => ($validated['property_portal_role'] ?? null) === 'agent'
                ? ($validated['property_workspace_type'] ?? 'agency')
                : 'agency',
            'email_verified_at' => now(),
        ]);

        if (Schema::hasTable('user_module_accesses')) {
            $approverId = $request->user()?->id;
            $this->upsertModuleAccess($user->id, 'property', $validated['module_property'], $approverId);
        }

        $this->applyDefaultPropertyRolesOnCreate($user);

        return redirect()
            ->route('superadmin.users.index')
            ->with('success', 'User created.');
    }

    public function edit(User $user): View
    {
        $moduleAccess = [
            'property' => $user->resolvedModuleAccessStatusForAdmin('property'),
        ];

        $pmRoles = Schema::hasTable('pm_roles')
            ? PmRole::query()->with('permissions:id')->orderBy('name')->get()
            : collect();

        $pmPermissions = Schema::hasTable('pm_permissions')
            ? PmPermission::query()->orderBy('group')->orderBy('name')->get()
            : collect();

        $user->loadMissing(['pmRoles:id', 'pmPermissions:id']);

        $selectedRoleIds = $user->pmRoles->pluck('id')->all();
        $selectedPermissionIds = $user->pmPermissions->pluck('id')->all();

        $suggestedPropertyPmRoleIds = $moduleAccess['property'] === UserModuleAccess::STATUS_APPROVED
            ? $this->defaultPropertyPmRoleIdsForPortalRole($user->property_portal_role)
            : [];
        $propertyPmRoleCheckboxDefaults = $selectedRoleIds !== []
            ? $selectedRoleIds
            : $suggestedPropertyPmRoleIds;

        // Show the account's actual workspace placement from the records that
        // drive access: employee, landlord-property, or tenant workspace links.
        $directory = app(PlatformPeopleDirectory::class);
        $directory->decorate(collect([$user]));
        $agentLinks = collect();
        $employeePlacement = null;
        $tenantPlacement = null;
        $landlordPropertyCount = 0;
        $agentIds = collect();

        if ((bool) $user->is_super_admin) {
            // Platform administrators are intentionally outside agent workspaces.
        } elseif ($user->property_portal_role === 'agent') {
            $agentIds->push((int) $user->id);
        } elseif (Schema::hasTable('employees') && Schema::hasColumn('employees', 'user_id') && Schema::hasColumn('employees', 'agent_user_id')) {
            $employeeColumns = ['agent_user_id'];
            foreach (['employee_number', 'department', 'job_title', 'employment_status'] as $column) {
                if (Schema::hasColumn('employees', $column)) $employeeColumns[] = $column;
            }
            $employeePlacement = DB::table('employees')
                ->where('user_id', $user->id)
                ->orderByDesc('id')
                ->first($employeeColumns);
            if ($employeePlacement && (int) ($employeePlacement->agent_user_id ?? 0) > 0) {
                $agentIds->push((int) $employeePlacement->agent_user_id);
            }
        }

        if (! (bool) $user->is_super_admin && $user->property_portal_role === 'landlord'
            && Schema::hasTable('property_landlord') && Schema::hasTable('properties')
            && Schema::hasColumn('properties', 'agent_user_id')) {
            $propertyLinks = DB::table('property_landlord as pl')
                ->join('properties as p', 'p.id', '=', 'pl.property_id')
                ->where('pl.user_id', $user->id)
                ->whereNotNull('p.agent_user_id')
                ->groupBy('p.agent_user_id')
                ->select('p.agent_user_id', DB::raw('COUNT(DISTINCT p.id) as property_count'))
                ->get();
            $landlordPropertyCount = (int) DB::table('property_landlord')->where('user_id', $user->id)->count();
            foreach ($propertyLinks as $link) {
                $agentIds->push((int) $link->agent_user_id);
            }
        }

        if (! (bool) $user->is_super_admin && $user->property_portal_role === 'tenant'
            && Schema::hasTable('pm_tenants') && Schema::hasColumn('pm_tenants', 'user_id')) {
            $tenantQuery = DB::table('pm_tenants')->where('user_id', $user->id)->orderByDesc('id');
            $tenantColumns = ['agent_user_id'];
            if (Schema::hasColumn('pm_tenants', 'account_number')) $tenantColumns[] = 'account_number';
            if (Schema::hasColumn('pm_tenants', 'name')) $tenantColumns[] = 'name';
            $tenantPlacement = $tenantQuery->first($tenantColumns);
            if ($tenantPlacement && (int) ($tenantPlacement->agent_user_id ?? 0) > 0) {
                $agentIds->push((int) $tenantPlacement->agent_user_id);
            }
        }

        $agentIds = $agentIds->filter(fn (int $id) => $id > 0)->unique()->values();
        if ($agentIds->isNotEmpty()) {
            $agents = User::query()->whereIn('id', $agentIds)->get(['id', 'name', 'email'])->keyBy('id');
            $companyNames = [];
            if (Schema::hasTable('property_portal_settings') && Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
                $companyNames = DB::table('property_portal_settings')
                    ->where('key', 'company_name')
                    ->whereIn('agent_user_id', $agentIds)
                    ->pluck('value', 'agent_user_id')
                    ->all();
            }
            $propertyCounts = [];
            if (Schema::hasTable('property_landlord') && Schema::hasTable('properties') && Schema::hasColumn('properties', 'agent_user_id')) {
                $propertyCounts = DB::table('property_landlord as pl')
                    ->join('properties as p', 'p.id', '=', 'pl.property_id')
                    ->where('pl.user_id', $user->id)
                    ->whereIn('p.agent_user_id', $agentIds)
                    ->groupBy('p.agent_user_id')
                    ->select('p.agent_user_id', DB::raw('COUNT(DISTINCT p.id) as total'))
                    ->pluck('total', 'agent_user_id')
                    ->all();
            }
            $agentLinks = $agentIds->map(function (int $agentId) use ($agents, $companyNames, $propertyCounts, $user) {
                $agent = $agents->get($agentId);
                return [
                    'id' => $agentId,
                    'name' => $agent?->name ?? 'Agent #'.$agentId,
                    'email' => $agent?->email,
                    'company' => trim((string) ($companyNames[$agentId] ?? '')) ?: ($agent?->name ?? 'Agent #'.$agentId),
                    'property_count' => (int) ($propertyCounts[$agentId] ?? 0),
                    'is_self' => (int) $user->id === $agentId,
                ];
            });
        }

        return view('superadmin.users.edit', compact(
            'user',
            'moduleAccess',
            'pmRoles',
            'pmPermissions',
            'selectedRoleIds',
            'selectedPermissionIds',
            'propertyPmRoleCheckboxDefaults',
            'agentLinks',
            'employeePlacement',
            'tenantPlacement',
            'landlordPropertyCount',
        ));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', \Illuminate\Validation\Rules\Password::defaults()],
            'is_super_admin' => ['nullable', 'boolean'],
            'property_portal_role' => ['nullable', 'string', Rule::in(['agent', 'landlord', 'tenant'])],
            'property_workspace_type' => ['nullable', 'string', Rule::in(['agency', 'self_managed_landlord'])],
            'module_property' => ['required', Rule::in([UserModuleAccess::STATUS_APPROVED, UserModuleAccess::STATUS_PENDING, UserModuleAccess::STATUS_REVOKED])],

            'pm_role_ids' => ['array'],
            'pm_role_ids.*' => ['integer'],
            'pm_permission_ids' => ['array'],
            'pm_permission_ids.*' => ['integer'],
        ]);

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'is_super_admin' => (bool) ($validated['is_super_admin'] ?? false),
            'property_portal_role' => $validated['property_portal_role'] ?? null,
            'property_workspace_type' => ($validated['property_portal_role'] ?? null) === 'agent'
                ? ($validated['property_workspace_type'] ?? 'agency')
                : 'agency',
        ]);

        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        $user->save();

        if (Schema::hasTable('user_module_accesses')) {
            $this->upsertModuleAccess($user->id, 'property', $validated['module_property'], $request->user()?->id);
        }

        if (Schema::hasTable('pm_roles') && Schema::hasTable('pm_user_role')) {
            $roleIds = array_values(array_unique(array_map('intval', $validated['pm_role_ids'] ?? [])));
            if ($validated['module_property'] === UserModuleAccess::STATUS_APPROVED && $roleIds === []) {
                $roleIds = $this->defaultPropertyPmRoleIdsForPortalRole($validated['property_portal_role'] ?? null);
            }
            $user->pmRoles()->sync($roleIds);
        }

        if (Schema::hasTable('pm_permissions') && Schema::hasTable('pm_user_permission')) {
            $permIds = array_values(array_unique(array_map('intval', $validated['pm_permission_ids'] ?? [])));
            $user->pmPermissions()->sync($permIds);
        }

        return back()->with('success', 'User updated.');
    }

    private function upsertModuleAccess(int $userId, string $module, string $status, ?int $approvedBy): void
    {
        $payload = [
            'status' => $status,
        ];

        if ($status === UserModuleAccess::STATUS_APPROVED) {
            $payload['approved_by'] = $approvedBy;
            $payload['approved_at'] = now();
        }

        UserModuleAccess::query()->updateOrCreate(
            ['user_id' => $userId, 'module' => $module],
            $payload,
        );
    }

    /**
     * Default Property RBAC role slugs per portal role (common operational bundle for agents).
     *
     * @return list<string>
     */
    private function defaultPropertyPmRoleSlugsForPortalRole(?string $portalRole): array
    {
        $portalRole = $portalRole !== null ? strtolower(trim($portalRole)) : '';

        return match ($portalRole) {
            'agent' => ['property_manager', 'leasing_officer', 'finance_clerk'],
            'landlord' => ['landlord_portal_user'],
            'tenant' => ['tenant_portal_user'],
            default => [],
        };
    }

    /**
     * @return list<int>
     */
    private function defaultPropertyPmRoleIdsForPortalRole(?string $portalRole): array
    {
        if (! Schema::hasTable('pm_roles')) {
            return [];
        }

        $slugs = $this->defaultPropertyPmRoleSlugsForPortalRole($portalRole);
        if ($slugs === []) {
            return [];
        }

        $ids = PmRole::query()->whereIn('slug', $slugs)->pluck('id')->all();

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * Assign default Property RBAC roles when a portal role is set. Module approval is set only via the form.
     */
    private function applyDefaultPropertyRolesOnCreate(User $user): void
    {
        if (! Schema::hasTable('pm_roles') || ! Schema::hasTable('pm_user_role')) {
            return;
        }

        $ids = $this->defaultPropertyPmRoleIdsForPortalRole($user->property_portal_role);
        if ($ids !== []) {
            $user->pmRoles()->syncWithoutDetaching($ids);
        }
    }
}

