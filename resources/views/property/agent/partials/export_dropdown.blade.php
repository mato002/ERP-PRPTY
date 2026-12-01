@props([
    'csvUrl' => null,
    'xlsUrl' => null,
    'xlsxUrl' => null,
    'pdfUrl' => null,
    'wordUrl' => null,
    'route' => null,
    'query' => [],
    'routeParams' => [],
    'formats' => null,
    'class' => 'property-export-select w-auto max-w-[9.5rem] rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50',
])

@php
    if (! empty($route)) {
        $generated = \App\Support\TableExportLinks::forRoute(
            $route,
            is_array($query) ? $query : [],
            is_array($formats) ? $formats : \App\Support\TableExportLinks::STANDARD_FORMATS,
            is_array($routeParams) ? $routeParams : [],
        );
        $csvUrl = $csvUrl ?? ($generated['csvUrl'] ?? null);
        $xlsUrl = $xlsUrl ?? ($generated['xlsUrl'] ?? null);
        $xlsxUrl = $xlsxUrl ?? ($generated['xlsxUrl'] ?? null);
        $pdfUrl = $pdfUrl ?? ($generated['pdfUrl'] ?? null);
        $wordUrl = $wordUrl ?? ($generated['wordUrl'] ?? null);
    }

    foreach (['xls' => 'xlsUrl', 'xlsx' => 'xlsxUrl', 'pdf' => 'pdfUrl', 'word' => 'wordUrl'] as $format => $urlKey) {
        if (! empty($$urlKey) || empty($csvUrl)) {
            continue;
        }

        $csv = (string) $csvUrl;

        if (str_contains($csv, 'export=csv')) {
            $$urlKey = preg_replace('/export=csv\b/', 'export='.$format, $csv);
        } elseif (str_contains($csv, 'format=csv')) {
            $$urlKey = preg_replace('/format=csv\b/', 'format='.$format, $csv);
        } elseif (! str_contains($csv, 'export=') && ! str_contains($csv, 'format=')) {
            $$urlKey = $csv.(str_contains($csv, '?') ? '&' : '?').'export='.$format;
        }
    }
@endphp

@php
    $exportOptions = array_filter([
        'CSV' => $csvUrl,
        'XLS' => $xlsUrl,
        'XLSX' => $xlsxUrl,
        'PDF' => $pdfUrl,
        'Word' => $wordUrl,
    ]);
@endphp

@if ($exportOptions !== [])
    <details class="property-export-select relative inline-block shrink-0" data-property-dropdown-root>
        <summary class="{{ $class }} inline-flex min-h-[38px] cursor-pointer list-none items-center gap-2 [&::-webkit-details-marker]:hidden">
            <span>Export</span>
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 7.47a.75.75 0 0 1 1.06 0L10 11.19l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 8.53a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" /></svg>
        </summary>
        <div class="absolute right-0 z-40 mt-2 min-w-36 overflow-hidden rounded-xl border border-slate-200 bg-white p-1 shadow-xl dark:border-slate-700 dark:bg-gray-800" role="menu" aria-label="Export formats">
            @foreach ($exportOptions as $label => $url)
                @php($asyncUrl = str_contains((string) $url, 'async_export=') ? $url : $url.(str_contains((string) $url, '?') ? '&' : '?').'async_export=1')
                <a href="{{ $asyncUrl }}" role="menuitem" data-turbo="false" class="block rounded-lg px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-gray-700">{{ $label }}</a>
            @endforeach
            <div class="my-1 border-t border-slate-200 dark:border-slate-700"></div>
            <a href="{{ route('property.exports.index') }}" role="menuitem" data-turbo-frame="property-main" class="block rounded-lg px-3 py-2 text-sm font-medium text-emerald-700 hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-gray-700">Export Center &amp; history</a>
        </div>
    </details>
@endif
