<x-property-layout>
    <x-slot name="header">Application behavior</x-slot>

    <x-property.page
        title="Application behavior"
        subtitle="Control the property interface without editing environment files. These choices apply across the property portal."
    >
        @include('property.agent.settings.system_setup.partials.hub_nav', ['active' => 'property.settings.system_setup.application'])

        <form method="post" action="{{ route('property.settings.system_setup.application.store') }}" data-turbo="false" class="max-w-3xl space-y-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-gray-800/80">
            @csrf

            <section>
                <label for="property_nav_placement" class="block text-sm font-semibold text-slate-900 dark:text-white">Main module navigation</label>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Choose where agents see the main property modules. On smaller screens, the sidebar remains available as the navigation menu.</p>
                <select id="property_nav_placement" name="property_nav_placement" class="mt-2 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900 dark:text-white">
                    <option value="sidebar" @selected(old('property_nav_placement', $navigationPlacement) === 'sidebar')>Sidebar only</option>
                    <option value="header" @selected(old('property_nav_placement', $navigationPlacement) === 'header')>Header only</option>
                    <option value="both" @selected(old('property_nav_placement', $navigationPlacement) === 'both')>Both sidebar and header</option>
                </select>
                @error('property_nav_placement')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </section>

            <section>
                <label for="property_nav_mode" class="block text-sm font-semibold text-slate-900 dark:text-white">Sidebar style</label>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Choose how property modules appear in the sidebar.</p>
                <select id="property_nav_mode" name="property_nav_mode" class="mt-2 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900 dark:text-white">
                    <option value="classic" @selected(old('property_nav_mode', $navigationMode) === 'classic')>Classic — expanded sections and links</option>
                    <option value="workspace" @selected(old('property_nav_mode', $navigationMode) === 'workspace')>Workspace — main modules with shortcut flyouts</option>
                    <option value="hybrid" @selected(old('property_nav_mode', $navigationMode) === 'hybrid')>Hybrid — compact grouped modules</option>
                </select>
                @error('property_nav_mode')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </section>

            <section>
                <label for="property_open_tasks_enabled" class="block text-sm font-semibold text-slate-900 dark:text-white">Open pages bar</label>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Show or hide the horizontal row of open pages.</p>
                <select id="property_open_tasks_enabled" name="property_open_tasks_enabled" class="mt-2 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900 dark:text-white">
                    <option value="1" @selected(old('property_open_tasks_enabled', $openTasksEnabled) === '1')>Show</option>
                    <option value="0" @selected(old('property_open_tasks_enabled', $openTasksEnabled) === '0')>Hide</option>
                </select>
                @error('property_open_tasks_enabled')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </section>

            <section>
                <label for="property_ui_v2" class="block text-sm font-semibold text-slate-900 dark:text-white">Property interface</label>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Select the current or redesigned property page layouts.</p>
                <select id="property_ui_v2" name="property_ui_v2" class="mt-2 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900 dark:text-white">
                    <option value="0" @selected(old('property_ui_v2', $uiV2Enabled) === '0')>Current interface</option>
                    <option value="1" @selected(old('property_ui_v2', $uiV2Enabled) === '1')>New interface (V2)</option>
                </select>
                @error('property_ui_v2')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </section>

            <div class="border-t border-slate-100 pt-4 dark:border-slate-700">
                <p class="text-xs text-slate-500 dark:text-slate-400">Saved choices take priority over <code>PROPERTY_NAV_MODE</code> and <code>PROPERTY_UI_V2</code> in <code>.env</code>. Other server and credential settings remain in the environment configuration.</p>
                <button type="submit" class="mt-4 rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Save application settings</button>
            </div>
        </form>
    </x-property.page>
</x-property-layout>
