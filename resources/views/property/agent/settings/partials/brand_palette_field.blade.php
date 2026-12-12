@php
    $brandPaletteOptions = \App\Support\Property\PropertyBrandPalette::all();
    $selectedPalette = \App\Support\Property\PropertyBrandPalette::normalize(old('brand_palette', $brandPalette ?? \App\Support\Property\PropertyBrandPalette::DEFAULT));
@endphp
<div>
    <p class="block text-xs font-medium text-slate-600 dark:text-slate-400">{{ $paletteFieldTitle ?? 'Brand color palette' }}</p>
    @unless ($compactBrandPalette ?? false)
        @if (filled($paletteFieldDescription ?? 'Used on the public website, portal, and documents.'))
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $paletteFieldDescription ?? 'Used on the public website, portal, and documents.' }}</p>
        @endif
    @endunless
    @if ($compactBrandPalette ?? false)
        <label class="mt-2 block">
            <span class="sr-only">Choose a brand color palette</span>
            <select name="brand_palette" class="min-h-[44px] w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 dark:border-slate-600 dark:bg-gray-900 dark:text-slate-100">
                @foreach ($brandPaletteOptions as $paletteKey => $palette)
                    <option value="{{ $paletteKey }}" @selected($selectedPalette === $paletteKey)>{{ $palette['label'] }}@if ($showPaletteHints ?? true) — {{ $palette['hint'] }}@endif</option>
                @endforeach
            </select>
        </label>
    @else
    <div class="mt-2 grid gap-2 sm:grid-cols-2">
        @foreach ($brandPaletteOptions as $paletteKey => $palette)
            <label class="relative flex cursor-pointer gap-3 rounded-xl border p-3 transition {{ $selectedPalette === $paletteKey ? 'border-slate-900 bg-slate-50 ring-1 ring-slate-900 dark:border-white dark:bg-slate-800 dark:ring-white' : 'border-slate-200 hover:border-slate-300 dark:border-slate-600' }}">
                <input type="radio" name="brand_palette" value="{{ $paletteKey }}" class="mt-1 h-4 w-4 accent-slate-900 dark:accent-white" aria-label="Select {{ $palette['label'] }} palette" @checked($selectedPalette === $paletteKey) />
                <span class="min-w-0">
                    <span class="flex items-center gap-1.5">
                        <span class="h-4 w-4 rounded-full ring-1 ring-black/10" style="background: {{ $palette['primary'] }}"></span>
                        <span class="h-4 w-4 rounded-full ring-1 ring-black/10" style="background: {{ $palette['cta'] }}"></span>
                        @if (strcasecmp($palette['gold'], $palette['cta']) !== 0)
                            <span class="h-4 w-4 rounded-full ring-1 ring-black/10" style="background: {{ $palette['gold'] }}"></span>
                        @endif
                        <span class="h-4 w-4 rounded-full ring-1 ring-black/10" style="background: {{ $palette['navy'] }}"></span>
                        @if ($selectedPalette === $paletteKey)
                            <span class="ml-auto rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200">Active</span>
                        @endif
                    </span>
                    <span class="mt-1.5 block text-sm font-semibold text-slate-900 dark:text-white">{{ $palette['label'] }}</span>
                    @if ($showPaletteHints ?? true)
                        <span class="mt-0.5 block text-[11px] leading-4 text-slate-500 dark:text-slate-400">{{ $palette['hint'] }}</span>
                    @endif
                    <span class="mt-2 flex items-center gap-1.5">
                        @foreach (($palette['chart_colors'] ?? []) as $paletteColor)
                            <span class="h-3 w-3 rounded-full ring-1 ring-black/10" style="background: {{ $paletteColor }}"></span>
                        @endforeach
                    </span>
                </span>
            </label>
        @endforeach
    </div>
    @endif
    @error('brand_palette')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
</div>
