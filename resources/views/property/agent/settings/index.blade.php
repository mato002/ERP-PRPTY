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

        @if ($currentSection && count($currentSection['items']) > 0)
            <nav class="mt-2 flex w-full flex-nowrap items-center gap-1 overflow-x-auto rounded-b-lg border border-slate-200 bg-slate-50 p-1.5 shadow-sm dark:border-slate-700 dark:bg-slate-900/40" aria-label="{{ $currentSection['title'] }} settings">
                @foreach ($currentSection['items'] as $item)
                    <a href="{{ route($item['route']) }}" data-turbo-frame="property-main"
                       @if (request()->routeIs($item['route'])) aria-current="page" @endif
                       @class([
                           'shrink-0 rounded-md px-3 py-2 text-sm font-semibold whitespace-nowrap transition-colors',
                           'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => request()->routeIs($item['route']),
                           'text-slate-700 hover:bg-white hover:text-slate-950 dark:text-slate-200 dark:hover:bg-slate-800' => ! request()->routeIs($item['route']),
                       ])>
                        {{ $item['title'] }}
                    </a>
                @endforeach
            </nav>
        @endif

        @if ($currentSection)
            <div class="mt-4">
                <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ $currentSection['title'] }}</h2>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ $currentSection['description'] }}</p>
            </div>

            <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($currentSection['items'] as $item)
                    <a href="{{ route($item['route']) }}" data-turbo-frame="property-main"
                       class="group rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-emerald-300 hover:shadow dark:border-slate-700 dark:bg-slate-900 dark:hover:border-emerald-700">
                        <span class="flex items-start justify-between gap-3">
                            <span class="font-semibold text-slate-900 dark:text-white">{{ $item['title'] }}</span>
                            <span aria-hidden="true" class="text-slate-400 transition group-hover:translate-x-0.5 group-hover:text-emerald-700">→</span>
                        </span>
                        @if ($item['description'] !== '')
                            <span class="mt-2 block text-sm leading-5 text-slate-600 dark:text-slate-400">{{ $item['description'] }}</span>
                        @endif
                    </a>
                @endforeach
            </div>

            @if (count($currentSection['items']) === 0)
                <div class="mt-4 rounded-xl border border-dashed border-slate-300 p-5 text-sm text-slate-600 dark:border-slate-700 dark:text-slate-400">
                    No settings are available in this section for your account.
                </div>
            @endif
        @endif
    </x-property.page>
</x-property-layout>
