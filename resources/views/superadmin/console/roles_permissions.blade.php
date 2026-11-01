@php($title = 'Roles & Permissions — Super Admin')
@extends('layouts.superadmin', ['title' => $title])

@section('content')
    <div class="mb-5">
        <h1 class="text-2xl font-black tracking-tight text-slate-900">Roles &amp; permissions</h1>
        <p class="mt-1 text-sm text-slate-600">Choose a role to review or update its permissions. The platform administrator role is protected.</p>
    </div>

    @if (! $tablesReady)
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-amber-800">RBAC tables are not ready (`pm_roles`, `pm_permissions`).</div>
    @else
        <div class="space-y-4">
            @if (session('success'))<div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-emerald-800">{{ session('success') }}</div>@endif
            @if ($errors->any())<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-rose-800">{{ $errors->first() }}</div>@endif

            <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <form method="get" action="{{ route('superadmin.roles_permissions') }}" class="flex flex-wrap items-end gap-3">
                    <label for="role_id" class="min-w-[16rem] flex-1 text-sm font-semibold text-slate-700">
                        Select role
                        <select id="role_id" name="role_id" onchange="this.form.submit()" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                            @foreach ($roles as $role)
                                <option value="{{ $role->id }}" @selected($selectedRole && (int) $selectedRole->id === (int) $role->id)>
                                    {{ $role->name }} · {{ ucfirst((string) $role->portal_scope) }} · {{ (int) $role->permissions_count }} permissions
                                </option>
                            @endforeach
                        </select>
                    </label>
                    @if ($selectedRole)
                        <div class="text-sm text-slate-500">{{ (int) $roles->count() }} roles available</div>
                    @endif
                </form>
            </section>

            @if ($selectedRole)
                @php($protectedRole = $selectedRole->portal_scope === 'super_admin' || in_array($selectedRole->slug, ['super_admin', 'super-administrator'], true))
                <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                        <div>
                            <h2 class="font-bold text-slate-900">{{ $selectedRole->name }} <span class="font-normal text-slate-500">· {{ ucfirst((string) $selectedRole->portal_scope) }}</span></h2>
                            <p class="text-xs text-slate-500">{{ $selectedRole->description ?: $selectedRole->slug }}</p>
                        </div>
                        @if ($protectedRole)
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">Protected role</span>
                        @else
                            <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800">{{ (int) $selectedRole->permissions_count }} permissions granted</span>
                        @endif
                    </div>

                    @if ($protectedRole)
                        <p class="px-5 py-6 text-sm text-slate-500">Super-admin access is managed by platform policy and cannot be edited here.</p>
                    @else
                        @php($rolePermissionIds = $selectedRole->permissions->pluck('id')->map(fn ($id) => (int) $id)->all())
                        <form method="POST" action="{{ route('superadmin.roles_permissions.update', ['role' => $selectedRole, 'role_id' => $selectedRole->id]) }}">
                            @csrf @method('PUT')
                            <div class="max-h-[calc(100vh-22rem)] min-h-[18rem] overflow-y-auto p-4 sm:p-5">
                                <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                                    @foreach ($permissionsByGroup as $group => $permissions)
                                        @php($editablePermissions = $permissions->reject(fn ($permission) => str_starts_with((string) $permission->key, 'super_admin.')))
                                        @if ($editablePermissions->isNotEmpty())
                                            <fieldset class="rounded-xl border border-slate-200 p-3">
                                                <legend class="px-1 text-xs font-bold uppercase tracking-wide text-slate-500">{{ $group }}</legend>
                                                <div class="space-y-2">
                                                    @foreach ($editablePermissions as $permission)
                                                        <label class="flex items-start gap-2 rounded-lg px-1 py-1 text-sm text-slate-700 hover:bg-slate-50">
                                                            <input type="checkbox" name="permission_ids[]" value="{{ $permission->id }}" @checked(in_array((int) $permission->id, $rolePermissionIds, true)) class="mt-0.5 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600">
                                                            <span><span class="font-medium">{{ $permission->name }}</span><span class="block break-all text-xs text-slate-500">{{ $permission->key }}</span></span>
                                                        </label>
                                                    @endforeach
                                                </div>
                                            </fieldset>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                            <div class="sticky bottom-0 flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-white/95 px-5 py-3 backdrop-blur">
                                <p class="text-xs text-slate-500">Scroll inside this panel to review permission groups; the page stays on the selected role.</p>
                                <button class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-emerald-800">Save permissions</button>
                            </div>
                        </form>
                    @endif
                </section>
            @else
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-8 text-center text-sm text-slate-500">No roles found.</div>
            @endif
        </div>
    @endif
@endsection
