@props([
    /** @var array<string, array{title: string, description?: string|null}> $panels */
    'panels' => [],
    /** @var array<string, array{label: string, default: string, panels: list<string>}> $panelGroups */
    'panelGroups' => [],
    'active' => null,
    'activeGroup' => null,
])

@php
    $active = \App\Services\Property\LandlordReportsHubService::resolvePanel($active);
    $panelGroups = $panelGroups !== [] ? $panelGroups : \App\Services\Property\LandlordReportsHubService::panelGroups();
    $activeGroup = $activeGroup ?: \App\Services\Property\LandlordReportsHubService::groupForPanel($active);
    $subPanels = $panelGroups[$activeGroup]['panels'] ?? [];
    $showSubRow = count($subPanels) > 1;
@endphp

<div {{ $attributes->merge(['class' => 'property-workspace-tabs print-hide w-full min-w-0']) }} data-property-workspace="landlord-reports">
    <div class="property-workspace-tabs-shell rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900/60 p-1 shadow-sm">
        <nav
            class="property-workspace-tabs-primary flex flex-nowrap items-center gap-1 overflow-x-auto custom-scrollbar"
            aria-label="Report categories"
            data-property-workspace-tabs-nav="primary"
        >
            @foreach ($panelGroups as $groupKey => $group)
                @php $groupActive = $groupKey === $activeGroup; @endphp
                <a
                    href="{{ route('property.landlord.reports.index', ['panel' => $group['default']], false) }}"
                    data-turbo-frame="property-main"
                    data-turbo-prefetch="false"
                    data-property-nav="property.landlord.reports.index"
                    data-property-workspace-tab="{{ $groupKey }}"
                    @if ($groupActive) aria-current="page" @endif
                    class="property-workspace-tab shrink-0 inline-flex items-center justify-center rounded-md px-3 py-2 text-sm font-semibold transition-colors min-h-[40px] border border-transparent text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 whitespace-nowrap aria-[current=page]:bg-blue-600 aria-[current=page]:border-blue-600 aria-[current=page]:text-white"
                >
                    {{ $group['label'] }}
                </a>
            @endforeach
        </nav>

        @if ($showSubRow)
            <nav
                class="property-workspace-tabs-sub mt-1 flex flex-nowrap items-center gap-1 overflow-x-auto custom-scrollbar border-t border-slate-100 dark:border-slate-800 pt-1"
                aria-label="{{ $panelGroups[$activeGroup]['label'] ?? 'Reports' }} sections"
                data-property-workspace-tabs-nav="sub"
            >
                <span class="property-workspace-subnav-label shrink-0 rounded-md px-2 py-1 text-[10px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400 bg-slate-100/90 dark:bg-slate-800/80">
                    {{ $panelGroups[$activeGroup]['label'] ?? '' }}
                </span>
                @foreach ($subPanels as $panelKey)
                    @php
                        $panel = $panels[$panelKey] ?? ['title' => ucfirst(str_replace('_', ' ', $panelKey))];
                        $isActive = $panelKey === $active;
                    @endphp
                    <a
                        href="{{ route('property.landlord.reports.index', ['panel' => $panelKey], false) }}"
                        data-turbo-frame="property-main"
                        data-turbo-prefetch="false"
                        data-property-nav="property.landlord.reports.index"
                        data-property-workspace-subtab="{{ $panelKey }}"
                        @if ($isActive) aria-current="page" @endif
                        class="property-workspace-subtab shrink-0 inline-flex items-center justify-center rounded-md px-3 py-1.5 text-xs font-semibold transition-colors min-h-[34px] border border-transparent text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 whitespace-nowrap aria-[current=page]:bg-blue-600 aria-[current=page]:border-blue-600 aria-[current=page]:text-white"
                    >
                        {{ $panel['title'] }}
                    </a>
                @endforeach
            </nav>
        @endif
    </div>
</div>
