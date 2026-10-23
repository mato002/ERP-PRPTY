@props([
    'routeName',
    'query' => null,
    'label' => 'Export',
    'formats' => ['csv' => 'CSV', 'xls' => 'Excel', 'pdf' => 'PDF'],
])

@php($exportQuery = is_array($query) ? $query : request()->query())

<details class="relative inline-block shrink-0">
    <summary class="inline-flex min-h-[42px] cursor-pointer list-none items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 [&::-webkit-details-marker]:hidden">
        <span>{{ $label }}</span>
        <svg class="h-4 w-4 text-slate-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 7.47a.75.75 0 0 1 1.06 0L10 11.19l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 8.53a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" /></svg>
    </summary>
    <div class="absolute right-0 z-40 mt-2 min-w-40 overflow-hidden rounded-xl border border-slate-200 bg-white p-1 shadow-xl" role="menu">
        @foreach ($formats as $format => $formatLabel)
            <a href="{{ route($routeName, array_merge($exportQuery, ['export' => $format])) }}" data-turbo="false" role="menuitem" class="block rounded-lg px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 focus:bg-slate-50 focus:outline-none">{{ $formatLabel }}</a>
        @endforeach
    </div>
</details>
