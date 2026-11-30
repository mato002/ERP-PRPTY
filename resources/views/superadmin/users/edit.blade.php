@php($title = 'Manage user — Super Admin')
@extends('layouts.superadmin', ['title' => $title])

@section('content')
    <div class="mb-6 flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black tracking-tight text-slate-900">Manage user</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $user->name }} · {{ $user->email }}</p>
        </div>
        <a href="{{ route('superadmin.users.index') }}" class="w-full lg:w-auto text-center rounded-xl border border-slate-300 bg-white px-5 py-3 text-sm font-bold text-slate-700 hover:bg-slate-50">
            Back to users
        </a>
    </div>

    <section class="mb-6 rounded-2xl border border-indigo-200 bg-indigo-50/70 p-5 shadow-sm" aria-labelledby="account-placement-title">
        <div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h2 id="account-placement-title" class="text-lg font-black text-slate-900">Account placement & access</h2>
                <p class="mt-1 text-sm text-slate-600">Where this login sits in the platform and which agent workspace it is connected to.</p>
            </div>
            <span class="inline-flex w-fit items-center rounded-full border border-indigo-200 bg-white px-3 py-1 text-xs font-bold text-indigo-800">
                {{ $user->directory_label ?? 'Not classified' }}
            </span>
        </div>

        <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border border-white bg-white p-4">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Company / workspace</p>
                <p class="mt-1 font-bold text-slate-900">{{ $user->directory_company ?? '—' }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $user->directory_note ?? 'No placement information available.' }}</p>
            </div>
            <div class="rounded-xl border border-white bg-white p-4">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Portal role</p>
                <p class="mt-1 font-bold text-slate-900">{{ $user->property_portal_role ? ucfirst($user->property_portal_role) : 'Not assigned' }}</p>
                <p class="mt-1 text-xs text-slate-500">Property module: {{ ucfirst($moduleAccess['property'] ?? 'unknown') }}</p>
            </div>
            @if ($user->property_portal_role === 'agent')
                <div class="rounded-xl border border-white bg-white p-4">
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Workspace type</p>
                    <p class="mt-1 font-bold text-slate-900">{{ $user->propertyWorkspaceTypeLabel() }}</p>
                    <p class="mt-1 text-xs text-slate-500">Uses the full property-management workspace under this owner’s account.</p>
                </div>
            @endif
            @if ($employeePlacement)
                <div class="rounded-xl border border-white bg-white p-4">
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Staff profile</p>
                    <p class="mt-1 font-bold text-slate-900">{{ $employeePlacement->job_title ?: 'Job title not set' }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ $employeePlacement->department ?: 'Department not set' }} · {{ $employeePlacement->employee_number ?: 'No staff number' }}</p>
                </div>
            @elseif ($tenantPlacement)
                <div class="rounded-xl border border-white bg-white p-4">
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Tenant profile</p>
                    <p class="mt-1 font-bold text-slate-900">{{ $tenantPlacement->name ?: $user->name }}</p>
                    <p class="mt-1 text-xs text-slate-500">Account {{ $tenantPlacement->account_number ?: 'number not set' }}</p>
                </div>
            @elseif ($user->property_portal_role === 'landlord')
                <div class="rounded-xl border border-white bg-white p-4">
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Landlord properties</p>
                    <p class="mt-1 font-bold text-slate-900">{{ number_format($landlordPropertyCount) }} linked</p>
                    <p class="mt-1 text-xs text-slate-500">Property ownership records connected to this login.</p>
                </div>
            @else
                <div class="rounded-xl border border-white bg-white p-4">
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Platform access</p>
                    <p class="mt-1 font-bold text-slate-900">{{ $user->is_super_admin ? 'Super admin' : 'Standard account' }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ $user->is_super_admin ? 'Platform-level access; not assigned to an agent.' : 'No staff or portal profile is linked.' }}</p>
                </div>
            @endif
        </div>

        <div class="mt-4 rounded-xl border border-indigo-100 bg-white p-4">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 class="text-sm font-black text-slate-800">Agent relationship</h3>
                    @if ($agentLinks->isEmpty())
                        <p class="mt-1 text-sm text-slate-600">No agent workspace is linked to this account yet.</p>
                    @else
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach ($agentLinks as $agentLink)
                                <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm">
                                    <p class="font-bold text-slate-900">{{ $agentLink['company'] }}</p>
                                    <p class="text-xs text-slate-600">{{ $agentLink['is_self'] ? 'Workspace owner' : 'Agent account' }}: {{ $agentLink['name'] }} · {{ $agentLink['email'] ?: 'email unavailable' }}</p>
                                    @if ($agentLink['property_count'] > 0)
                                        <p class="mt-1 text-xs text-slate-500">{{ number_format($agentLink['property_count']) }} linked property/properties</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
                @if ($agentLinks->contains(fn ($link) => $link['is_self']))
                    <a href="{{ route('superadmin.agent_workspaces.show', $user) }}" data-turbo-frame="superadmin-main" class="inline-flex w-fit items-center rounded-lg border border-indigo-200 px-3 py-2 text-xs font-bold text-indigo-800 hover:bg-indigo-50">Open agent workspace</a>
                @elseif ($agentLinks->isNotEmpty())
                    <a href="{{ route('superadmin.agent_workspaces.show', $agentLinks->first()['id']) }}" data-turbo-frame="superadmin-main" class="inline-flex w-fit items-center rounded-lg border border-indigo-200 px-3 py-2 text-xs font-bold text-indigo-800 hover:bg-indigo-50">Open linked workspace</a>
                @endif
            </div>
        </div>
    </section>

    <form method="post" action="{{ route('superadmin.users.update', $user) }}" class="space-y-8">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 min-w-0">
            <div class="lg:col-span-2 space-y-6">
                <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-5">
                    <h2 class="text-lg font-black text-slate-900">Account</h2>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-bold text-slate-700 mb-2">Name</label>
                            <input name="name" value="{{ old('name', $user->name) }}" class="w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" required />
                            @error('name')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="block text-sm font-bold text-slate-700 mb-2">Email</label>
                            <input type="email" name="email" value="{{ old('email', $user->email) }}" class="w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" required />
                            @error('email')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-bold text-slate-700 mb-2">New password (optional)</label>
                            <input type="password" name="password" class="w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" />
                            @error('password')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="block text-sm font-bold text-slate-700 mb-2">Property portal role</label>
                            <select name="property_portal_role" class="w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <option value="">None</option>
                                @foreach (['agent' => 'Agent', 'landlord' => 'Landlord', 'tenant' => 'Tenant'] as $k => $lbl)
                                    <option value="{{ $k }}" @selected(old('property_portal_role', $user->property_portal_role) === $k)>{{ $lbl }}</option>
                                @endforeach
                            </select>
                            @error('property_portal_role')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="block text-sm font-bold text-slate-700 mb-2">Workspace type</label>
                            <select name="property_workspace_type" class="w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <option value="agency" @selected(old('property_workspace_type', $user->property_workspace_type ?? 'agency') === 'agency')>Agency / property manager</option>
                                <option value="self_managed_landlord" @selected(old('property_workspace_type', $user->property_workspace_type ?? 'agency') === 'self_managed_landlord')>Self-managing landlord</option>
                            </select>
                            <p class="mt-1 text-xs text-slate-500">Applies when the portal role is Agent, which gives the owner the full management tools.</p>
                            @error('property_workspace_type')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    <label class="inline-flex items-center gap-2 text-sm font-bold text-slate-700">
                        <input type="checkbox" name="is_super_admin" value="1" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" @checked(old('is_super_admin', $user->is_super_admin) ? true : false) />
                        Super admin (full access)
                    </label>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-5">
                    <h2 class="text-lg font-black text-slate-900">Module approvals</h2>
                    <p class="text-sm text-slate-600">Set this user’s Property module access. A revoked status always blocks access.</p>

                    @php($statuses = ['approved' => 'Approved', 'pending' => 'Pending', 'revoked' => 'Revoked'])
                    <div class="grid grid-cols-1 gap-4">
                        <div>
                            <label class="block text-sm font-bold text-slate-700 mb-2">Property module</label>
                            <select name="module_property" class="w-full rounded-xl border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                @foreach ($statuses as $k => $lbl)
                                    <option value="{{ $k }}" @selected(old('module_property', $moduleAccess['property']) === $k)>{{ $lbl }}</option>
                                @endforeach
                            </select>
                            @error('module_property')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-5">
                    <h2 class="text-lg font-black text-slate-900">Property RBAC</h2>
                    <p class="text-sm text-slate-600">Assign Property module roles and/or direct permissions. When <span class="font-semibold text-slate-800">Property module</span> is Approved and this user has no roles saved yet, common roles for their <span class="font-semibold text-slate-800">Property portal role</span> are pre-selected (agents: Property Manager, Leasing Officer, Finance Clerk; landlords/tenants: their portal role).</p>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        <div>
                            <h3 class="text-sm font-black text-slate-800 mb-3">Roles</h3>
                            @if ($pmRoles->isEmpty())
                                <p class="text-sm text-slate-500">No roles are configured yet.</p>
                            @else
                                <div class="space-y-2 max-h-72 overflow-auto rounded-xl border border-slate-200 p-4">
                                    @foreach ($pmRoles as $role)
                                        <label class="flex items-start gap-3 text-sm">
                                            <input
                                                type="checkbox"
                                                name="pm_role_ids[]"
                                                value="{{ $role->id }}"
                                                class="mt-1 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                                @checked(in_array($role->id, old('pm_role_ids', $propertyPmRoleCheckboxDefaults ?? $selectedRoleIds)))
                                                data-permission-ids="{{ $role->permissions->pluck('id')->implode(',') }}"
                                            />
                                            <span>
                                                <span class="font-bold text-slate-900">{{ $role->name }}</span>
                                                @if($role->description)
                                                    <span class="block text-xs text-slate-500">{{ $role->description }}</span>
                                                @endif
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div>
                            <h3 class="text-sm font-black text-slate-800 mb-1">Permissions</h3>
                            <p class="text-xs text-slate-500 mb-3">Permissions granted by selected roles are checked automatically. You can also assign extra permissions directly.</p>
                            @if ($pmPermissions->isEmpty())
                                <p class="text-sm text-slate-500">No permissions found.</p>
                            @else
                                <div class="space-y-2 max-h-72 overflow-auto rounded-xl border border-slate-200 p-4">
                                    @foreach ($pmPermissions as $perm)
                                        <label class="flex items-start gap-3 text-sm">
                                            <input
                                                type="checkbox"
                                                name="pm_permission_ids[]"
                                                value="{{ $perm->id }}"
                                                class="mt-1 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                                data-permission-id="{{ $perm->id }}"
                                                data-direct="{{ in_array($perm->id, old('pm_permission_ids', $selectedPermissionIds)) ? '1' : '0' }}"
                                                @checked(in_array($perm->id, old('pm_permission_ids', $selectedPermissionIds)))
                                            />
                                            <span>
                                                <span class="font-bold text-slate-900">{{ $perm->name }}</span>
                                                <span class="block text-xs text-slate-500">{{ $perm->group }} · {{ $perm->key }}</span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="space-y-6">
                <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-black text-slate-900">Save</h2>
                    <p class="text-sm text-slate-600 mt-1">Apply approvals, roles and permissions.</p>
                    <button class="mt-4 w-full rounded-xl bg-indigo-600 px-6 py-3 text-sm font-bold text-white hover:bg-indigo-700">Save changes</button>
                </div>
            </div>
        </div>
    </form>
    <script>
        (() => {
            const roleInputs = [...document.querySelectorAll('input[name="pm_role_ids[]"]')];
            const permissionInputs = [...document.querySelectorAll('input[name="pm_permission_ids[]"]')];
            const syncRolePermissions = () => {
                const inherited = new Set();
                roleInputs.filter(input => input.checked).forEach(input => {
                    (input.dataset.permissionIds || '').split(',').filter(Boolean).forEach(id => inherited.add(id));
                });
                permissionInputs.forEach(input => {
                    const roleGranted = inherited.has(input.dataset.permissionId);
                    const direct = input.dataset.direct === '1';
                    input.checked = direct || roleGranted;
                    input.disabled = roleGranted && !direct;
                    input.title = roleGranted && !direct ? 'Granted by a selected role' : '';
                });
            };
            roleInputs.forEach(input => input.addEventListener('change', syncRolePermissions));
            syncRolePermissions();
        })();
    </script>
@endsection

