<x-property-layout>
    <x-slot name="header">Agency catalogs and service levels</x-slot>
    <x-property.page title="Agency catalogs" subtitle="Maintain branch, zone, property type, unit type, and maintenance SLA values used in workspace forms.">
        @include('property.agent.settings.partials.subnav')
        @if (session('success'))<p class="mb-4 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('success') }}</p>@endif
        @if ($errors->any())<div class="mb-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-800"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="post" action="{{ route('property.settings.catalogs.store') }}" class="space-y-5">
            @csrf
            <section class="grid gap-4 md:grid-cols-2">
                @foreach ([['branch_names','Branches / offices',$branches],['zone_names','Operating zones',$zones],['property_type_names','Property types',$propertyTypes],['layout_names','Property layouts',array_values($layouts)]] as [$field,$label,$values])
                    <label class="block rounded-xl border border-slate-200 bg-white p-4 text-sm font-semibold dark:border-slate-700 dark:bg-slate-900">{{ $label }}
                        <textarea name="{{ $field }}" rows="5" class="mt-2 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal dark:bg-slate-800">{{ old($field, implode("\n", $values)) }}</textarea>
                        <span class="mt-1 block text-xs font-normal text-slate-500">One value per line. Existing records keep their current value when catalog entries change.</span>
                    </label>
                @endforeach
            </section>
            <section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                <h2 class="font-semibold">Unit types</h2><p class="mb-3 text-xs text-slate-500">Keys are stable database values; labels are shown in unit forms.</p>
                <div class="space-y-2">
                    @foreach (old('unit_types', collect($unitTypes)->map(fn($label,$key)=>['key'=>$key,'label'=>$label])->concat([['key'=>'','label'=>''],['key'=>'','label'=>''],['key'=>'','label'=>'']])->all()) as $i => $row)
                        <div class="grid gap-2 sm:grid-cols-2"><input name="unit_types[{{ $i }}][key]" value="{{ $row['key'] ?? '' }}" placeholder="unit_key" class="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:bg-slate-800"><input name="unit_types[{{ $i }}][label]" value="{{ $row['label'] ?? '' }}" placeholder="Unit label" class="rounded-lg border border-slate-300 px-3 py-2 text-sm dark:bg-slate-800"></div>
                    @endforeach
                </div>
            </section>
            <section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                <h2 class="font-semibold">Maintenance categories and SLAs</h2><p class="mb-3 text-xs text-slate-500">Response hours target acknowledgement; resolution hours target completion. Zero response hours means no response target.</p>
                <div class="space-y-2">
                    @php($categoryRows = old('maintenance_categories', collect($maintenanceCategories)->map(fn($row,$key)=>['key'=>$key,...$row])->concat([['key'=>'','label'=>'','response_hours'=>24,'resolution_hours'=>120,'active'=>1],['key'=>'','label'=>'','response_hours'=>24,'resolution_hours'=>120,'active'=>1],['key'=>'','label'=>'','response_hours'=>24,'resolution_hours'=>120,'active'=>1]])->all()))
                    @foreach ($categoryRows as $i => $row)
                        <div class="grid gap-2 md:grid-cols-6"><input name="maintenance_categories[{{ $i }}][key]" value="{{ $row['key'] ?? '' }}" placeholder="plumbing" class="rounded-lg border border-slate-300 px-2 py-2 text-sm dark:bg-slate-800"><input name="maintenance_categories[{{ $i }}][label]" value="{{ $row['label'] ?? '' }}" placeholder="Category" class="rounded-lg border border-slate-300 px-2 py-2 text-sm dark:bg-slate-800"><input type="number" min="0" max="8760" name="maintenance_categories[{{ $i }}][response_hours]" value="{{ $row['response_hours'] ?? 24 }}" aria-label="Response hours" class="rounded-lg border border-slate-300 px-2 py-2 text-sm dark:bg-slate-800"><input type="number" min="1" max="8760" name="maintenance_categories[{{ $i }}][resolution_hours]" value="{{ $row['resolution_hours'] ?? 120 }}" aria-label="Resolution hours" class="rounded-lg border border-slate-300 px-2 py-2 text-sm dark:bg-slate-800"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="maintenance_categories[{{ $i }}][active]" value="1" @checked((bool) ($row['active'] ?? false))> Active</label><span class="self-center text-xs text-slate-500">hours</span></div>
                    @endforeach
                </div>
            </section>
            <button class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Save catalogs</button>
        </form>
    </x-property.page>
</x-property-layout>
