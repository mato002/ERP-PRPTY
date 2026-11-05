@php
    $layout = $layout ?? 'desktop';
    $isMobile = $layout === 'mobile';
    $collapseSecondary = (bool) ($collapseSecondary ?? false);
    $moreLabel = (string) ($moreLabel ?? 'More filters');
    $moreActiveCount = (int) ($moreActiveCount ?? 0);
    $hasPrimary = isset($primary) && ! $primary->isEmpty();
    $hasSecondary = isset($secondary) && ! $secondary->isEmpty();
    $hasDateRange = isset($dateRange) && ! $dateRange->isEmpty();
    $hasExport = isset($export) && ! $export->isEmpty();
    $hasActions = isset($actions) && ! $actions->isEmpty();
    $pageSizeHaystack = strtolower(implode("\n", array_filter([
        isset($primary) ? (string) $primary : '',
        isset($secondary) ? (string) $secondary : '',
        isset($dateRange) ? (string) $dateRange : '',
    ])));
    $injectPageSize = ! str_contains($pageSizeHaystack, 'name="per_page"')
        && ! str_contains($pageSizeHaystack, "name='per_page'")
        && ! str_contains($pageSizeHaystack, 'name=per_page');
    $hasFilterFields = $hasDateRange || $hasPrimary || $hasSecondary || $injectPageSize;
@endphp

@if ($hasFilterFields)
    @if ($isMobile)
        @if ($hasDateRange)
            <div class="min-w-0 w-full space-y-2" data-filter-date-range>
                <p class="w-full text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Date range</p>
                {{ $dateRange }}
            </div>
        @endif

        @if ($hasPrimary)
            <div class="min-w-0 flex flex-col gap-2 w-full" data-filter-primary>
                {{ $primary }}
            </div>
        @endif

        @if ($hasSecondary)
            <div class="w-full min-w-0 space-y-2 pt-2 border-t border-slate-200 dark:border-slate-700" data-filter-secondary>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $moreLabel }}</p>
                <div class="flex flex-col gap-2 w-full">
                    {{ $secondary }}
                </div>
            </div>
        @endif
        @if ($injectPageSize)
            <x-property.filter-field
                type="select"
                name="per_page"
                label="Rows"
                :form="$fieldFormId ?? null"
                :value="(string) ($filters['per_page'] ?? request()->query('per_page', '100'))"
            />
        @endif
    @else
        <div @class([
            'flex min-w-0 flex-1 flex-row items-end gap-2',
            'flex-nowrap' => ! empty($filterSingleRow),
            'flex-wrap' => empty($filterSingleRow),
        ]) data-filter-main-row>
            @if ($hasDateRange)
                <div class="contents" data-filter-date-range>
                    {{ $dateRange }}
                </div>
            @endif

            @if ($hasPrimary)
                <div class="contents" data-filter-primary>
                    {{ $primary }}
                </div>
            @endif

            @if ($hasSecondary)
                @if ($collapseSecondary)
                    <details @if ($moreActiveCount > 0) open @endif class="relative shrink-0" data-filter-secondary-disclosure>
                        <summary class="inline-flex min-h-[38px] cursor-pointer list-none items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-600 dark:bg-gray-800 dark:text-slate-100 dark:hover:bg-gray-700 [&::-webkit-details-marker]:hidden">
                            <span>{{ $moreLabel }}</span>
                            @if ($moreActiveCount > 0)
                                <span class="inline-flex min-w-5 items-center justify-center rounded-full bg-emerald-100 px-1.5 py-0.5 text-xs font-semibold text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200">{{ $moreActiveCount }}</span>
                            @endif
                            <i class="fa-solid fa-chevron-down text-[10px]" aria-hidden="true"></i>
                        </summary>
                        <div class="absolute left-0 top-full z-40 flex w-[min(42rem,95vw)] max-w-[calc(100vw-2rem)] flex-wrap items-end gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-xl dark:border-slate-700 dark:bg-gray-900" data-filter-secondary>
                            {{ $secondary }}
                        </div>
                    </details>
                @else
                    <div class="contents" data-filter-secondary>
                        {{ $secondary }}
                    </div>
                @endif
            @endif
            @if ($injectPageSize)
                <x-property.filter-field
                    type="select"
                    name="per_page"
                    label="Rows"
                    :form="$fieldFormId ?? null"
                    :value="(string) ($filters['per_page'] ?? request()->query('per_page', '100'))"
                />
            @endif
        </div>
    @endif
@endif

@if ($hasExport || $hasActions)
    <div
        @class([
            'flex gap-2 min-w-0',
            'flex-col w-full' => $isMobile,
            'flex-row flex-wrap items-center shrink-0 md:ml-auto' => ! $isMobile,
        ])
        data-filter-actions
    >
        @if ($hasExport)
            <div data-property-export-actions>
                {{ $export }}
            </div>
        @else
            <div data-property-export-actions>
                @include('property.agent.partials.table_export_dropdown', [
                    'current' => true,
                    'formats' => \App\Support\TableExportLinks::STANDARD_FORMATS,
                ])
            </div>
        @endif
        @if ($hasActions)
            {{ $actions }}
        @endif
    </div>
@else
    <div
        @class([
            'flex gap-2 min-w-0',
            'flex-col w-full' => $isMobile,
            'flex-row flex-wrap items-center shrink-0 md:ml-auto' => ! $isMobile,
        ])
        data-filter-actions
        data-property-export-actions
    >
        @include('property.agent.partials.table_export_dropdown', [
            'current' => true,
            'formats' => \App\Support\TableExportLinks::STANDARD_FORMATS,
        ])
    </div>
@endif
