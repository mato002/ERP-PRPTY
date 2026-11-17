@props(['active' => null])

@php
    use App\Support\Property\PropertyWorkspaceTabs;

    $tabs = [];
    $subTabGroup = null;
    if (! PropertyWorkspaceTabs::settingsPageNavIsRedundant()) {
        $tabs = PropertyWorkspaceTabs::tabsFor('settings');
        $activeRoute = $active ?? request()->route()?->getName();
        $subTabGroup = PropertyWorkspaceTabs::resolveActiveSubTabGroup($activeRoute);
    }
@endphp

@if ($tabs !== [])
    <nav {{ $attributes->merge(['class' => 'mb-4 flex w-full flex-nowrap items-center gap-1 overflow-x-auto rounded-lg border border-slate-200 bg-white p-1 shadow-sm dark:border-slate-700 dark:bg-slate-900/60']) }} aria-label="Settings sections">
        @foreach ($tabs as $tab)
            @php
                $isActive = PropertyWorkspaceTabs::tabIsActive($tab, $activeRoute);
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

@if (! PropertyWorkspaceTabs::settingsPageNavIsRedundant() && is_array($subTabGroup) && ! empty($subTabGroup['tabs']))
    <nav class="-mt-3 mb-4 flex w-full flex-nowrap items-center gap-1 overflow-x-auto rounded-b-lg border border-t-0 border-slate-200 bg-slate-50 px-2 py-1.5 dark:border-slate-700 dark:bg-slate-900/30" aria-label="{{ $subTabGroup['label'] }} settings">
        <span class="mr-1 shrink-0 px-2 text-[10px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $subTabGroup['label'] }}</span>
        @foreach ($subTabGroup['tabs'] as $tab)
            @php($isActive = PropertyWorkspaceTabs::tabIsActive($tab, $activeRoute))
            <a href="{{ PropertyWorkspaceTabs::tabUrl($tab) }}" data-turbo-frame="property-main" @if($isActive) aria-current="page" @endif @class(['shrink-0 rounded-md px-2.5 py-1.5 text-xs font-semibold whitespace-nowrap', 'bg-blue-600 text-white' => $isActive, 'text-slate-700 hover:bg-white dark:text-slate-200 dark:hover:bg-slate-800' => ! $isActive])>{{ $tab['label'] }}</a>
        @endforeach
    </nav>
@endif
