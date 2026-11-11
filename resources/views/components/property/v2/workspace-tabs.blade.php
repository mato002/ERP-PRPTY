@if ($tabs !== [])
    <div {{ $attributes->merge(['class' => 'property-workspace-tabs print-hide']) }} data-property-workspace="{{ $workspaceKey }}" data-property-mobile-sticky-tabs>
        <div class="property-workspace-tabs-shell rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900/60 p-1 shadow-sm">
            <nav
                class="property-workspace-tabs-primary flex flex-nowrap items-center gap-1 overflow-x-auto custom-scrollbar"
                aria-label="{{ $workspaceLabel }} workspace sections"
                data-property-workspace-tabs-nav="primary"
            >
                @foreach ($tabs as $tab)
                    @php $active = $tabIsActive($tab); @endphp
                    <a
                        href="{{ \App\Support\Property\PropertyWorkspaceTabs::tabUrl($tab) }}"
                        @if (in_array(($tab['key'] ?? ''), ['templates', 'rent_templates', 'bulk', 'conversations'], true) && ($workspaceKey ?? '') === 'communications') data-turbo="false" @else data-turbo-frame="property-main" @endif
                        data-turbo-prefetch="false"
                        data-property-nav="{{ implode('|', $tab['active'] ?? []) }}"
                        data-property-workspace-tab="{{ $tab['key'] ?? '' }}"
                        @if ($active) aria-current="page" @endif
                        @class([
                            'property-workspace-tab shrink-0 inline-flex items-center justify-center rounded-md px-3 py-2 text-sm font-semibold transition-colors min-h-[40px] border border-transparent text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 aria-[current=page]:bg-blue-600 aria-[current=page]:border-blue-600 aria-[current=page]:text-white whitespace-nowrap',
                            'hidden lg:inline-flex' => ! \App\Support\Property\PropertyMobileNavigationSettings::tabVisibleOnMobile($workspaceKey, (string) ($tab['key'] ?? ''), auth()->user()),
                        ])
                    >
                        {{ $tab['label'] }}
                    </a>
                @endforeach
            </nav>

            @include('components.property.partials.workspace_tabs_subnav')
        </div>
    </div>
@endif
