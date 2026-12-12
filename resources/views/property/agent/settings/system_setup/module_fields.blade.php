<x-property-layout>
    <x-slot name="header">System setup  -  {{ $title }}</x-slot>

    <x-property.page
        :title="$title"
        :subtitle="$subtitle"
    >
        @include('property.agent.settings.system_setup.partials.field_nav')
        <form method="post" action="{{ route('property.settings.system_setup.'.$module.'_fields.store') }}" class="space-y-4" x-data="{
            rows: @js(old('fields', $fields)),
            addRow() {
                this.rows.push({ key: '', label: '', type: 'text', required: false, enabled: true, help_text: '', options: '', custom: true });
            },
            removeRow(index) {
                this.rows.splice(index, 1);
            },
            async confirmRemoveRow(index) {
                if (window.Swal && typeof window.Swal.fire === 'function') {
                    const result = await window.Swal.fire({
                        icon: 'warning',
                        title: 'Remove this field row?',
                        text: 'This only removes it from the current form until you save.',
                        showCancelButton: true,
                        confirmButtonText: 'Yes, remove',
                        cancelButtonText: 'Cancel',
                    });
                    if (!result.isConfirmed) return;
                }
                this.removeRow(index);
            }
        }">
            @csrf

            <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 shadow-sm overflow-x-auto">
                <table class="w-full min-w-[1240px] table-fixed text-sm">
                    <colgroup>
                        <col class="w-[160px]" />
                        <col class="w-[170px]" />
                        <col class="w-[130px]" />
                        <col class="w-[95px]" />
                        <col class="w-[95px]" />
                        <col class="w-[230px]" />
                        <col class="w-[230px]" />
                        <col class="w-[130px]" />
                    </colgroup>
                    <thead class="bg-slate-50 dark:bg-slate-900/50 text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                        <tr>
                            <th class="px-3 py-2 text-left">Field key</th>
                            <th class="px-3 py-2 text-left">Label</th>
                            <th class="px-3 py-2 text-left">Type</th>
                            <th class="px-3 py-2 text-left">Required</th>
                            <th class="px-3 py-2 text-left">Enabled</th>
                            <th class="px-3 py-2 text-left">Help text</th>
                            <th class="px-3 py-2 text-left">Select options</th>
                            <th class="px-3 py-2 text-left">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(row, index) in rows" :key="index">
                            <tr class="border-t border-slate-100 dark:border-slate-700/80">
                                <td class="px-3 py-2 align-top">
                                    <input type="hidden" :name="`fields[${index}][custom]`" :value="row.custom ? '1' : '0'" />
                                    <input :name="`fields[${index}][key]`" :value="row.key || ((row.custom ? 'custom_' : '') + String(row.label || '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, ''))" type="text" readonly class="w-full min-w-0 rounded-lg border border-slate-200 dark:border-slate-600 bg-slate-50 dark:bg-gray-800 px-2 py-1.5 text-sm" placeholder="Generated from label" />
                                </td>
                                <td class="px-3 py-2 align-top">
                                    <input :name="`fields[${index}][label]`" x-model="row.label" type="text" class="w-full min-w-0 rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-2 py-1.5 text-sm" placeholder="Email" :readonly="!row.custom" />
                                </td>
                                <td class="px-3 py-2 align-top">
                                    <input x-show="!row.custom" :disabled="row.custom" type="hidden" :name="`fields[${index}][type]`" :value="row.type" />
                                    <select x-show="row.custom" :disabled="!row.custom" :name="`fields[${index}][type]`" x-model="row.type" class="w-full min-w-0 rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-2 py-1.5 text-sm">
                                        <option value="text">Text</option>
                                        <option value="textarea">Textarea</option>
                                        <option value="number">Number</option>
                                        <option value="select">Select</option>
                                        <option value="date">Date</option>
                                        <option value="checkbox">Checkbox</option>
                                    </select>
                                </td>
                                <td class="px-3 py-2 align-top">
                                    <input type="hidden" :name="`fields[${index}][required]`" value="0" />
                                    <label class="inline-flex items-center gap-2 text-xs">
                                        <input :name="`fields[${index}][required]`" x-model="row.required" value="1" type="checkbox" />
                                        Yes
                                    </label>
                                </td>
                                <td class="px-3 py-2 align-top">
                                    <input type="hidden" :name="`fields[${index}][enabled]`" value="0" />
                                    <label class="inline-flex items-center gap-2 text-xs">
                                        <input :name="`fields[${index}][enabled]`" x-model="row.enabled" value="1" type="checkbox" />
                                        Active
                                    </label>
                                </td>
                                <td class="px-3 py-2 align-top">
                                    <input :name="`fields[${index}][help_text]`" x-model="row.help_text" type="text" class="w-full min-w-0 rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-2 py-1.5 text-sm" placeholder="Helper text under field" :readonly="!row.custom" />
                                </td>
                                <td class="px-3 py-2 align-top">
                                    <input :name="`fields[${index}][options]`" x-model="row.options" type="text" class="w-full min-w-0 rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-2 py-1.5 text-sm" placeholder="Comma-separated options" :readonly="!row.custom" />
                                </td>
                                <td class="px-3 py-2 align-top">
                                    <span x-show="!row.custom" class="text-xs text-slate-400">Built-in</span>
                                    <button x-show="row.custom" type="button" @click="confirmRemoveRow(index)" class="rounded border border-rose-300 px-2 py-1 text-xs text-rose-700 hover:bg-rose-50">Remove</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            @error('fields')
                <p class="text-xs text-red-600">{{ $message }}</p>
            @enderror

            <div class="flex flex-wrap items-center gap-2">
                <p class="w-full text-xs text-slate-500 dark:text-slate-400">Built-in fields support visibility and required settings. Add field to create a fully configurable field stored with its record.</p>
                <button type="button" @click="addRow()" class="rounded-lg border border-slate-300 dark:border-slate-600 px-3 py-2 text-sm text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50">+ Add field</button>
                <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Save {{ strtolower($title) }}</button>
            </div>
        </form>
    </x-property.page>
</x-property-layout>
