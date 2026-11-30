@if ($showSubTabs && $subTabs !== [])
    <nav
        class="property-workspace-tabs-sub mt-1 flex flex-nowrap items-center gap-1 overflow-x-auto custom-scrollbar border-t border-slate-100 dark:border-slate-800 pt-1"
        aria-label="{{ $workspaceKey === 'settings' ? 'Settings destinations' : $subTabGroupLabel.' sections' }}"
        data-property-workspace-tabs-nav="sub"
    >
        @if ($workspaceKey !== 'settings')
            <span class="property-workspace-subnav-label shrink-0 rounded-md px-2 py-1 text-[10px] font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400 bg-slate-100/90 dark:bg-slate-800/80">
                {{ $subTabGroupLabel }}
            </span>
        @endif
        @foreach ($subTabs as $subTab)
            @php $subActive = $tabIsActive($subTab); @endphp
            <a
                href="{{ \App\Support\Property\PropertyWorkspaceTabs::tabUrl($subTab) }}"
                data-turbo-frame="property-main"
                data-turbo-prefetch="false"
                data-property-nav="{{ implode('|', $subTab['active'] ?? []) }}"
                data-property-workspace-subtab="{{ $subTab['key'] ?? '' }}"
                @if ($subActive) aria-current="page" @endif
                class="property-workspace-subtab shrink-0 inline-flex items-center justify-center rounded-md px-3 py-1.5 text-xs font-semibold transition-colors min-h-[34px] border border-transparent text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 aria-[current=page]:bg-blue-600 aria-[current=page]:border-blue-600 aria-[current=page]:text-white whitespace-nowrap"
            >
                {{ $subTab['label'] }}
            </a>
        @endforeach
    </nav>
@endif
