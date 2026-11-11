@php
    $lease = $lease ?? null;
    $variationOptions = ['New Lease', 'Renewal', 'Revision'];
    $currentVariation = old('lease_variation_type', $lease?->lease_variation_type);
@endphp

<div class="{{ $registerGridSpan ?? 'sm:col-span-2' }} rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/30 p-3 space-y-2">
    <div>
        <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Lease register</h4>
    </div>
    <div class="grid gap-3 sm:grid-cols-2 md:grid-cols-3">
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Lease variation</label>
            <select name="lease_variation_type" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                <option value="">Not set</option>
                @foreach ($variationOptions as $option)
                    <option value="{{ $option }}" @selected($currentVariation === $option)>{{ $option }}</option>
                @endforeach
                @if ($currentVariation && ! in_array($currentVariation, $variationOptions, true))
                    <option value="{{ $currentVariation }}" selected>{{ $currentVariation }}</option>
                @endif
            </select>
            @error('lease_variation_type')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Escalation / review start</label>
            <input type="date" name="escalation_review_start" value="{{ old('escalation_review_start', optional($lease?->escalation_review_start)?->format('Y-m-d')) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
            @error('escalation_review_start')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Annual rent escalation (%)</label>
            <input type="number" name="escalation_rate_percent" value="{{ old('escalation_rate_percent', $lease?->escalation_rate_percent) }}" min="0" max="100" step="0.01" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="e.g. 10" />
            @error('escalation_rate_percent')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Maximum occupants</label>
            <input type="number" name="max_occupants" value="{{ old('max_occupants', $lease?->max_occupants) }}" min="1" max="1000" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
            @error('max_occupants')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Maximum adults</label>
            <input type="number" name="max_adults" value="{{ old('max_adults', $lease?->max_adults) }}" min="0" max="1000" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Maximum children</label>
            <input type="number" name="max_children" value="{{ old('max_children', $lease?->max_children) }}" min="0" max="1000" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Guarantor name</label>
            <input type="text" name="guarantor_name" value="{{ old('guarantor_name', $lease?->guarantor_name) }}" maxlength="160" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Guarantor phone</label>
            <input type="text" name="guarantor_phone" value="{{ old('guarantor_phone', $lease?->guarantor_phone) }}" maxlength="64" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Witness name</label>
            <input type="text" name="witness_name" value="{{ old('witness_name', $lease?->witness_name) }}" maxlength="160" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Witness phone</label>
            <input type="text" name="witness_phone" value="{{ old('witness_phone', $lease?->witness_phone) }}" maxlength="64" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
        </div>
    </div>
</div>
