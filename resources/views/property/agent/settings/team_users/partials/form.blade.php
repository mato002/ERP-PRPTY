@if (! $rolesReady)
    <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-700/50 dark:bg-amber-900/30 dark:text-amber-200">
        {{ __('Create at least one staff role under Settings → System setup → Access control (portal scope Agent or Any), then return here.') }}
    </div>
@else
    @php($editingTeamUser = isset($teamUser))
    <form method="post" action="{{ $editingTeamUser ? route('property.settings.team_users.update', $teamUser, absolute: false) : route('property.settings.team_users.store', absolute: false) }}" class="space-y-4 {{ $inPropertyFormModal ? '' : 'max-w-xl rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-5 shadow-sm' }}">
        @csrf
        @if ($editingTeamUser) @method('PUT') @endif
        @if ($errors->any())
            <div class="rounded-lg border border-red-200 bg-red-50 dark:border-red-800 dark:bg-red-950/40 px-3 py-2 text-sm text-red-800 dark:text-red-200">
                <ul class="list-inside list-disc space-y-0.5">@foreach ($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
            </div>
        @endif
        <div>
            <label for="name" class="block text-sm font-medium text-slate-700 dark:text-slate-300">{{ __('Full name') }}</label>
            <input id="name" name="name" type="text" value="{{ old('name', $teamUser->name ?? '') }}" required maxlength="255" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900/40 px-4 py-3 text-sm" />
        </div>
        <div>
            <label for="email" class="block text-sm font-medium text-slate-700 dark:text-slate-300">{{ __('Work email (login)') }}</label>
            <input id="email" name="email" type="email" value="{{ old('email', $teamUser->email ?? '') }}" required maxlength="255" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900/40 px-4 py-3 text-sm" />
        </div>
        @if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'phone'))
            <div>
                <label for="phone" class="block text-sm font-medium text-slate-700 dark:text-slate-300">{{ __('Phone (optional)') }}</label>
                <input id="phone" name="phone" type="tel" value="{{ old('phone', $teamUser->phone ?? '') }}" maxlength="32" class="mt-1 w-full rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-900/40 px-4 py-3 text-sm" placeholder="+254…" />
            </div>
        @endif
        <fieldset>
            <legend class="block text-sm font-medium text-slate-700 dark:text-slate-300">{{ __('Property roles') }}</legend>
            <div class="mt-2 max-h-56 space-y-2 overflow-y-auto rounded-lg border border-slate-200 dark:border-slate-600 p-3">
                @foreach ($roles as $role)
                    <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                    <input type="checkbox" name="role_ids[]" value="{{ $role->id }}" @checked(in_array((int) $role->id, array_map('intval', (array) old('role_ids', isset($teamUser) ? $teamUser->pmRoles->pluck('id')->all() : [])), true)) />
                        <span>{{ $role->name }} <span class="text-xs text-slate-400">({{ $role->slug }})</span></span>
                    </label>
                @endforeach
            </div>
        </fieldset>
        <div class="flex flex-col-reverse sm:flex-row justify-end gap-2 pt-2">
            @if ($inPropertyFormModal)
                <button type="button" onclick="window.__propertyFormModalHostApi?.handleClose()" class="rounded-xl border border-slate-200 dark:border-slate-600 px-4 py-2.5 text-sm font-medium text-slate-700 dark:text-slate-200">Cancel</button>
            @else
                <a href="{{ route('property.settings.roles') }}" class="rounded-xl border border-slate-200 dark:border-slate-600 px-4 py-2.5 text-sm font-medium text-slate-700 dark:text-slate-200">Cancel</a>
            @endif
            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-blue-700">{{ $editingTeamUser ? __('Save changes') : __('Create user') }}</button>
        </div>
    </form>
@endif
