<x-property-layout>
    <x-slot name="header">Settings</x-slot>
    @php
        $sections ??= \App\Support\Property\PropertyWorkspaceTabs::settingsHubSections();
        $selectedSection = (string) request()->query('section', 'people');
        if (! in_array($selectedSection, array_column($sections, 'key'), true)) {
            $selectedSection = (string) ($sections[0]['key'] ?? 'people');
        }
        $currentSection = collect($sections)->firstWhere('key', $selectedSection);
    @endphp

    <x-property.page
        title="Settings"
        subtitle="Manage workspace settings."
    >
        @include('property.agent.settings.partials.subnav')

        @if ($currentSection)
            <div class="mt-4">
                <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ $currentSection['title'] }}</h2>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ $currentSection['description'] }}</p>
            </div>
        @endif
    </x-property.page>
</x-property-layout>
