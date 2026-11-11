@props(['active' => null])

@php
    use App\Support\Property\PropertyWorkspaceTabs;

    $tabs = [];
    if (! PropertyWorkspaceTabs::settingsPageNavIsRedundant()) {
        $tabs = PropertyWorkspaceTabs::tabsFor('settings');
        $activeRoute = $active ?? request()->route()?->getName();
    }
@endphp

@if ($tabs !== [])
    <nav {{ $attributes->merge(['class' => 'mb-4 flex w-full flex-nowrap items-center gap-1 overflow-x-auto rounded-lg border border-slate-200 bg-white p-1 shadow-sm dark:border-slate-700 dark:bg-slate-900/60']) }} aria-label="Settings sections">
        @foreach ($tabs as $tab)
            @php
                $isActive = $activeRoute === ($tab['route'] ?? '')
                    || PropertyWorkspaceTabs::tabIsActive($tab);
            @endphp
            <a
                href="{{ \App\Support\Property\PropertyWorkspaceTabs::tabUrl($tab) }}"
                data-turbo-frame="property-main"
                @class([
                    'shrink-0 rounded-md px-3 py-2 text-sm font-semibold min-h-[40px] transition-colors whitespace-nowrap',
                    $isActive
                        ? 'bg-blue-600 text-white'
                        : 'text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800',
                ])
                @if ($isActive) aria-current="page" @endif
            >{{ $tab['label'] }}</a>
        @endforeach
    </nav>
@endif
