<x-property-layout>
    <x-slot name="header">Settings</x-slot>
    @php
        $sections ??= \App\Support\Property\PropertyWorkspaceTabs::settingsHubSections();
        $selectedSection = (string) request()->query('section', 'overview');
        if ($selectedSection !== 'overview' && ! in_array($selectedSection, array_column($sections, 'key'), true)) $selectedSection = 'overview';
        $visibleSections = $selectedSection === 'overview'
            ? $sections
            : array_values(array_filter($sections, fn (array $section): bool => $section['key'] === $selectedSection));
        if ($visibleSections === []) $visibleSections = $sections;
    @endphp

    <x-property.page
        title="Settings"
        subtitle="{{ $selectedSection === 'overview' ? 'Choose a settings area. Related options are grouped together.' : 'Settings are grouped by task; choose an option below.' }}"
    >
        @include('property.agent.settings.partials.subnav')

        @if ($selectedSection === 'overview')
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($sections as $section)
                    <a href="{{ \App\Support\Property\PropertyWorkspaceTabs::tabUrl(['route' => 'property.settings.index', 'query' => ['section' => $section['key']]]) }}" data-turbo-frame="property-main" class="group rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-blue-300 hover:shadow-md dark:border-slate-700 dark:bg-gray-900/50 dark:hover:border-blue-700">
                        <div class="flex items-start justify-between gap-3"><h2 class="text-base font-bold text-slate-900 group-hover:text-blue-700 dark:text-white dark:group-hover:text-blue-300">{{ $section['title'] }}</h2><span class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ count($section['items']) }}</span></div>
                        <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">{{ $section['description'] }}</p>
                        <span class="mt-4 inline-flex text-sm font-semibold text-blue-700 dark:text-blue-300">Open section <span aria-hidden="true" class="ml-1 transition group-hover:translate-x-1">→</span></span>
                    </a>
                @endforeach
            </div>
        @else
            @foreach ($visibleSections as $section)
                <section aria-labelledby="settings-section-{{ $section['key'] }}" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-gray-900/50 sm:p-5">
                    <div class="mb-4"><h2 id="settings-section-{{ $section['key'] }}" class="text-base font-bold text-slate-900 dark:text-white">{{ $section['title'] }}</h2><p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ $section['description'] }}</p></div>
                    <x-property.hub-grid :items="$section['items']" />
                </section>
            @endforeach
        @endif
    </x-property.page>
</x-property-layout>
