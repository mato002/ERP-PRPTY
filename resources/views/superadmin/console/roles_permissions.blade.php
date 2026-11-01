@php($title = 'Roles & Permissions — Super Admin')
@extends('layouts.superadmin', ['title' => $title])

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-black tracking-tight text-slate-900">Roles & permissions</h1>
        <p class="mt-1 text-sm text-slate-600">Review and control property role access. The platform administrator role is protected.</p>
    </div>

    @if (! $tablesReady)
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-amber-800">RBAC tables are not ready (`pm_roles`, `pm_permissions`).</div>
    @else
        <div class="space-y-6">
            @if (session('success'))<div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-emerald-800">{{ session('success') }}</div>@endif
            @if ($errors->any())<div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-rose-800">{{ $errors->first() }}</div>@endif
            <div class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden min-w-0">
                <div class="px-5 py-4 border-b border-slate-200">
                    <h2 class="text-sm font-black text-slate-900">Roles</h2>
                </div>
                <div class="overflow-x-auto overscroll-x-contain">
                <table class="min-w-[480px] w-full text-sm">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-5 py-3 text-left font-bold">Role</th>
                            <th class="px-5 py-3 text-left font-bold">Scope</th>
                            <th class="px-5 py-3 text-right font-bold">Permissions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($roles as $role)
                            <tr>
                                <td class="px-5 py-3">
                                    <div class="font-semibold text-slate-900">{{ $role->name }}</div>
                                    <div class="text-xs text-slate-500">{{ $role->slug }}</div>
                                </td>
                                <td class="px-5 py-3">{{ ucfirst((string) $role->portal_scope) }}</td>
                                <td class="px-5 py-3 text-right">{{ (int) $role->permissions_count }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-5 py-8 text-center text-slate-500">No roles found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
            </div>

            <div class="space-y-4">
                @foreach ($roles as $role)
                    @php($protectedRole = $role->portal_scope === 'super_admin' || in_array($role->slug, ['super_admin', 'super-administrator'], true))
                    <form method="POST" action="{{ route('superadmin.roles_permissions.update', $role) }}" class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
                        @csrf @method('PUT')
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                            <div><h2 class="font-bold text-slate-900">{{ $role->name }} <span class="font-normal text-slate-500">· {{ ucfirst((string) $role->portal_scope) }}</span></h2><p class="text-xs text-slate-500">{{ $role->description ?: $role->slug }}</p></div>
                            @if ($protectedRole)<span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">Protected</span>@else<button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-800">Save permissions</button>@endif
                        </div>
                        @if ($protectedRole)<p class="px-5 py-4 text-sm text-slate-500">Super-admin access is managed by platform policy and cannot be edited here.</p>
                        @else
                            <div class="grid gap-4 p-5 md:grid-cols-2 xl:grid-cols-3">
                                @foreach ($permissionsByGroup as $group => $permissions)
                                    @php($rolePermissionIds = $role->permissions->pluck('id')->map(fn ($id) => (int) $id)->all())
                                    <fieldset class="rounded-xl border border-slate-200 p-4">
                                        <legend class="px-1 text-xs font-bold uppercase tracking-wide text-slate-500">{{ $group }}</legend>
                                        <div class="space-y-2">
                                            @foreach ($permissions as $permission)
                                                @if (! str_starts_with((string) $permission->key, 'super_admin.'))
                                                    <label class="flex items-start gap-2 text-sm text-slate-700"><input type="checkbox" name="permission_ids[]" value="{{ $permission->id }}" @checked(in_array((int) $permission->id, $rolePermissionIds, true)) class="mt-0.5 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600"><span><span class="font-medium">{{ $permission->name }}</span><span class="block text-xs text-slate-500">{{ $permission->key }}</span></span></label>
                                                @endif
                                            @endforeach
                                        </div>
                                    </fieldset>
                                @endforeach
                            </div>
                            <div class="flex justify-end border-t border-slate-100 px-5 py-3"><button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-800">Save permissions</button></div>
                        @endif
                    </form>
                @endforeach
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden min-w-0">
                <div class="px-5 py-4 border-b border-slate-200">
                    <h2 class="text-sm font-black text-slate-900">Permissions by group</h2>
                </div>
                <div class="p-5 space-y-4">
                    @forelse ($permissionsByGroup as $group => $permissions)
                        <div class="rounded-xl border border-slate-200 p-3">
                            <div class="text-xs font-bold uppercase text-slate-500">{{ $group }}</div>
                            <div class="mt-2 text-sm text-slate-700">{{ $permissions->count() }} permission(s)</div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-500">No permissions found.</p>
                    @endforelse
                </div>
            </div>
        </div>
    @endif
@endsection

