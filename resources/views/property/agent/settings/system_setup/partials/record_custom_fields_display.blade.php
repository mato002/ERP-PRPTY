@php
    $customFieldDefinitions = app(\App\Services\Property\WorkspaceDynamicFields::class)->customDefinitions($module);
    $customFieldValues = app(\App\Services\Property\WorkspaceDynamicFields::class)->valuesFor($record, $module);
    $customFieldRows = array_values(array_filter($customFieldDefinitions, fn (array $field) => array_key_exists($field['key'], $customFieldValues)));
@endphp

@if ($customFieldRows !== [])
    <section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-gray-800">
        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Additional details</h2>
        <dl class="mt-3 grid gap-x-6 gap-y-3 sm:grid-cols-2">
            @foreach ($customFieldRows as $customField)
                @php($value = $customFieldValues[$customField['key']])
                <div class="min-w-0">
                    <dt class="text-xs font-semibold text-slate-600 dark:text-slate-300">{{ $customField['label'] }}</dt>
                    <dd class="mt-0.5 whitespace-pre-wrap break-words text-sm text-slate-900 dark:text-slate-100">
                        @if ($customField['type'] === 'checkbox')
                            {{ filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'Yes' : 'No' }}
                        @elseif (is_scalar($value))
                            {{ $value === '' ? '—' : $value }}
                        @else
                            {{ json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>
    </section>
@endif
