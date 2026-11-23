@php
    $customFieldDefinitions = app(\App\Services\Property\WorkspaceDynamicFields::class)->customDefinitions($module);
    $customFieldValues = isset($record) && $record instanceof \Illuminate\Database\Eloquent\Model
        ? app(\App\Services\Property\WorkspaceDynamicFields::class)->valuesFor($record, $module)
        : [];
@endphp

@if ($customFieldDefinitions !== [])
    <fieldset class="rounded-xl border border-slate-200 bg-slate-50/70 p-3 dark:border-slate-700 dark:bg-slate-900/30">
        <legend class="px-1 text-sm font-bold text-slate-800 dark:text-slate-100">Additional {{ str_replace('_', ' ', $module) }} details</legend>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach ($customFieldDefinitions as $customField)
                @php
                    $fieldName = 'custom_fields['.$customField['key'].']';
                    $fieldPath = 'custom_fields.'.$customField['key'];
                    $fieldValue = old($fieldPath, $customFieldValues[$customField['key']] ?? '');
                    $fieldInputClass = 'mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-900 focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-600 dark:bg-gray-900 dark:text-white';
                @endphp
                <div class="min-w-0">
                    <label for="custom-field-{{ $module }}-{{ $customField['key'] }}" class="block text-sm font-bold text-slate-800 dark:text-slate-100">
                        {{ $customField['label'] }}@if ($customField['required']) <span class="text-rose-600" aria-label="required">*</span>@endif
                    </label>
                    @if ($customField['type'] === 'textarea')
                        <textarea id="custom-field-{{ $module }}-{{ $customField['key'] }}" name="{{ $fieldName }}" rows="3" class="{{ $fieldInputClass }}" @required($customField['required'])>{{ $fieldValue }}</textarea>
                    @elseif ($customField['type'] === 'select')
                        <select id="custom-field-{{ $module }}-{{ $customField['key'] }}" name="{{ $fieldName }}" class="{{ $fieldInputClass }}" @required($customField['required'])>
                            <option value="">Select {{ strtolower($customField['label']) }}</option>
                            @foreach (array_filter(array_map('trim', explode(',', $customField['options']))) as $option)
                                <option value="{{ $option }}" @selected((string) $fieldValue === $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                    @elseif ($customField['type'] === 'checkbox')
                        <input type="hidden" name="{{ $fieldName }}" value="0" />
                        <label class="mt-2 inline-flex items-center gap-2 text-sm font-semibold text-slate-700 dark:text-slate-200">
                            <input id="custom-field-{{ $module }}-{{ $customField['key'] }}" type="checkbox" name="{{ $fieldName }}" value="1" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" @required($customField['required']) @checked(filter_var($fieldValue, FILTER_VALIDATE_BOOLEAN)) />
                            <span>{{ $customField['label'] }}</span>
                        </label>
                    @else
                        <input id="custom-field-{{ $module }}-{{ $customField['key'] }}" type="{{ in_array($customField['type'], ['number', 'date'], true) ? $customField['type'] : 'text' }}" name="{{ $fieldName }}" value="{{ $fieldValue }}" class="{{ $fieldInputClass }}" @required($customField['required']) @if ($customField['type'] === 'number') step="any" @endif />
                    @endif
                    @if ($customField['help_text'] !== '')
                        <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">{{ $customField['help_text'] }}</p>
                    @endif
                    @error($fieldPath)<p class="mt-1 text-xs font-semibold text-rose-700">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </div>
    </fieldset>
@endif
