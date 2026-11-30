@php
    $scopeLabels = ['agent' => 'Agent', 'landlord' => 'Landlord', 'tenant' => 'Tenant', 'any' => 'Any'];
    $customRoles = $customRoles ?? collect();
@endphp

<div id="create-role" x-data="{ createRoleOpen: @js($errors->any() && old('_form_context') === 'create_role'), name: @js(old('name', '')), slug: @js(old('slug', '')), slugTouched: @js(old('slug') !== null), syncSlug() { if (this.slugTouched) return; this.slug = this.name.toLowerCase().trim().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, ''); } }" class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 shadow-sm space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-base font-semibold text-slate-900 dark:text-white">Custom roles</h2>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Create a role here, then set what it can do.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <button type="button" @click="createRoleOpen = true" class="inline-flex items-center justify-center rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Create role</button>
            <a href="{{ route('property.settings.system_setup.access') }}" data-turbo-frame="property-main" class="text-sm font-medium text-indigo-600 hover:text-indigo-700">Permission matrix</a>
        </div>
    </div>

    <x-property.modal show="createRoleOpen" close="createRoleOpen = false" name="create-custom-role" title="Create custom role" max-width="xl" :close-on-escape="true">
        <x-slot name="header"><h2 id="create-custom-role-title" class="text-base font-semibold text-slate-900 dark:text-white">Create custom role</h2></x-slot>
        <form method="post" action="{{ route('property.settings.system_setup.access.roles.store') }}" class="space-y-4 p-5" data-turbo="false">
            @csrf
            <input type="hidden" name="_form_context" value="create_role">
            @if ($errors->any() && old('_form_context') === 'create_role')
                <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800">{{ $errors->first() }}</div>
            @endif
            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Role name
                <input type="text" name="name" x-model="name" @input="syncSlug()" required maxlength="100" placeholder="Accountant" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
            </label>
            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Slug
                <input type="text" name="slug" x-model="slug" @input="slugTouched = true" required maxlength="100" placeholder="accountant" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
            </label>
            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Who can hold it
                <select name="portal_scope" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    @foreach ($scopeLabels as $scopeKey => $scopeLabel)
                        <option value="{{ $scopeKey }}" @selected(old('portal_scope', 'agent') === $scopeKey)>{{ $scopeLabel }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Description <span class="font-normal text-slate-500">(optional)</span>
                <input type="text" name="description" value="{{ old('_form_context') === 'create_role' ? old('description') : '' }}" maxlength="500" placeholder="Optional" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
            </label>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="createRoleOpen = false" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-600 dark:text-slate-200">Cancel</button>
                <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Create role</button>
            </div>
        </form>
    </x-property.modal>

    @if ($customRoles->isEmpty())
        <p class="text-sm text-slate-500">No custom roles yet. Use Create role to add the first one.</p>
    @else
        <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-600">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-900/60 dark:text-slate-400">
                    <tr>
                        <th class="px-3 py-2 font-semibold">Role</th>
                        <th class="px-3 py-2 font-semibold">Slug</th>
                        <th class="px-3 py-2 font-semibold">Scope</th>
                        <th class="px-3 py-2 font-semibold">Permissions</th>
                        <th class="px-3 py-2 font-semibold">Users</th>
                        <th class="px-3 py-2 font-semibold"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @foreach ($customRoles as $role)
                        <tr x-data="{ editRoleOpen: @js($errors->any() && old('_form_context') === 'edit_role_'.$role->id) }">
                            <td class="px-3 py-2 font-medium text-slate-900 dark:text-slate-100">{{ $role->name }}</td>
                            <td class="px-3 py-2 text-slate-600 dark:text-slate-300">{{ $role->slug }}</td>
                            <td class="px-3 py-2 text-slate-600 dark:text-slate-300">{{ $scopeLabels[$role->portal_scope] ?? ucfirst((string) $role->portal_scope) }}</td>
                            <td class="px-3 py-2 text-slate-600 dark:text-slate-300">{{ (int) $role->permissions_count }}</td>
                            <td class="px-3 py-2 text-slate-600 dark:text-slate-300">{{ (int) $role->users_count }}</td>
                            <td class="px-3 py-2 text-right">
                                <button type="button" @click="editRoleOpen = true" class="font-medium text-blue-700 hover:text-blue-800">Edit role</button>
                                <x-property.modal show="editRoleOpen" close="editRoleOpen = false" name="edit-custom-role-{{ $role->id }}" title="Edit role: {{ $role->name }}" max-width="xl" :close-on-escape="true">
                                    <form method="post" action="{{ route('property.settings.system_setup.access.roles.update', $role) }}" class="space-y-4" data-turbo="false">
                                        @csrf @method('PUT')
                                        <input type="hidden" name="_form_context" value="edit_role_{{ $role->id }}">
                                        @if ($errors->any() && old('_form_context') === 'edit_role_'.$role->id)
                                            <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800">{{ $errors->first() }}</div>
                                        @endif
                                        <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Role name
                                            <input name="name" value="{{ old('_form_context') === 'edit_role_'.$role->id ? old('name', $role->name) : $role->name }}" required maxlength="100" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:bg-gray-900" autocomplete="off">
                                        </label>
                                        <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Slug
                                            <input name="slug" value="{{ old('_form_context') === 'edit_role_'.$role->id ? old('slug', $role->slug) : $role->slug }}" required maxlength="100" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:bg-gray-900" autocomplete="off">
                                        </label>
                                        <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Who can hold it
                                            <select name="portal_scope" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:bg-gray-900">
                                                @foreach ($scopeLabels as $scopeKey => $scopeLabel)<option value="{{ $scopeKey }}" @selected((old('_form_context') === 'edit_role_'.$role->id ? old('portal_scope', $role->portal_scope) : $role->portal_scope) === $scopeKey)>{{ $scopeLabel }}</option>@endforeach
                                            </select>
                                        </label>
                                        <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Description <span class="font-normal text-slate-500">(optional)</span>
                                            <input name="description" value="{{ old('_form_context') === 'edit_role_'.$role->id ? old('description', $role->description) : $role->description }}" maxlength="500" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm dark:bg-gray-900" autocomplete="off">
                                        </label>
                                        <div class="flex justify-end gap-2 border-t border-slate-200 pt-3 dark:border-slate-700">
                                            <button type="button" @click="editRoleOpen = false" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 dark:border-slate-600 dark:text-slate-200">Cancel</button>
                                            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save role</button>
                                        </div>
                                    </form>
                                </x-property.modal>
                                <a href="{{ route('property.settings.roles.permissions', $role) }}" data-turbo-frame="property-main" class="font-medium text-indigo-600 hover:text-indigo-700">Set permissions</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
