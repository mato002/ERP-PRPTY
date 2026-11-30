<x-property.workspace title="Report builder" subtitle="Create and save custom reports from approved agency data." back-route="property.reports.center" :columns="$headers" :table-rows="$rows">
    <x-slot name="actions">
        @foreach(['csv'=>'CSV','xlsx'=>'Excel','pdf'=>'PDF'] as $format=>$label)
            <a class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-800 hover:bg-slate-50" href="{{ route('property.reports.builder', array_merge(request()->query(), ['export'=>$format])) }}">{{ $label }}</a>
        @endforeach
        <a class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-800" href="{{ route('property.reports.history') }}">Run history & schedules</a>
        @if($saved)<form method="post" action="{{ route('property.reports.builder.destroy') }}" onsubmit="return confirm('Delete this saved report?')" class="inline">@csrf @method('DELETE')<input type="hidden" name="id" value="{{ $saved->id }}"><button class="rounded-lg border border-rose-300 px-3 py-2 text-sm font-semibold text-rose-800">Delete saved report</button></form>@endif
    </x-slot>
    <x-slot name="toolbar">
        <form id="report-config" method="get" action="{{ route('property.reports.builder') }}" class="grid gap-4 rounded-xl border border-slate-200 bg-white p-4 lg:grid-cols-3">
            @if($saved)<input type="hidden" name="saved" value="{{ $saved->id }}">@endif
            <label class="text-sm font-medium text-slate-700">Data to report on<select name="dataset" class="mt-1 block w-full rounded-lg border-slate-300">@foreach($datasets as $key=>$dataset)<option value="{{ $key }}" @selected($definition['dataset']===$key)>{{ $dataset['label'] }}</option>@endforeach</select></label>
            <fieldset class="text-sm lg:col-span-2"><legend class="font-medium text-slate-700">Columns</legend><div class="mt-2 flex flex-wrap gap-x-4 gap-y-2">@foreach($datasets[$definition['dataset']]['fields'] as $key=>$field)<label class="inline-flex items-center gap-2"><input type="checkbox" name="fields[]" value="{{ $key }}" @checked(in_array($key,$definition['fields'],true)) class="rounded border-slate-400">{{ $field['label'] }}</label>@endforeach</div></fieldset>
            <fieldset class="text-sm lg:col-span-3"><legend class="font-medium text-slate-700">Filters</legend><div class="mt-2 grid gap-2 md:grid-cols-3">@foreach($filterSlots as $index=>$filter)<div class="grid grid-cols-3 gap-2"><select name="filters[{{ $index }}][field]" class="col-span-3 rounded-lg border-slate-300"><option value="">Choose field</option>@foreach($datasets[$definition['dataset']]['fields'] as $key=>$field)<option value="{{ $key }}" @selected(($filter['field']??'')===$key)>{{ $field['label'] }}</option>@endforeach</select><select name="filters[{{ $index }}][operator]" class="rounded-lg border-slate-300"><option value="=">is</option><option value="!=" @selected(($filter['operator']??'')==='!=')>is not</option><option value="contains" @selected(($filter['operator']??'')==='contains')>contains</option><option value="&gt;" @selected(($filter['operator']??'')==='&gt;')>greater than</option><option value="&gt;=" @selected(($filter['operator']??'')==='&gt;=')>at least</option><option value="&lt;" @selected(($filter['operator']??'')==='&lt;')>less than</option><option value="&lt;=" @selected(($filter['operator']??'')==='&lt;=')>at most</option></select><input name="filters[{{ $index }}][value]" value="{{ $filter['value']??'' }}" placeholder="Value" class="col-span-2 rounded-lg border-slate-300"></div>@endforeach</div></fieldset>
            <label class="text-sm font-medium text-slate-700">Group rows<select name="group_by" class="mt-1 block w-full rounded-lg border-slate-300"><option value="">No grouping</option>@foreach($datasets[$definition['dataset']]['fields'] as $key=>$field)<option value="{{ $key }}" @selected(($definition['group_by']??'')===$key)>{{ $field['label'] }}</option>@endforeach</select></label>
            <label class="text-sm font-medium text-slate-700">Calculation<select name="aggregate" class="mt-1 block w-full rounded-lg border-slate-300"><option value="">None</option>@foreach(['sum'=>'Sum','count'=>'Count','avg'=>'Average','min'=>'Minimum','max'=>'Maximum'] as $key=>$label)<option value="{{ $key }}" @selected(($definition['aggregate']??'')===$key)>{{ $label }}</option>@endforeach</select></label>
            <label class="text-sm font-medium text-slate-700">Numeric field<select name="measure" class="mt-1 block w-full rounded-lg border-slate-300"><option value="">Choose a number field</option>@foreach($datasets[$definition['dataset']]['fields'] as $key=>$field)@if($field['type']==='number')<option value="{{ $key }}" @selected(($definition['measure']??'')===$key)>{{ $field['label'] }}</option>@endif @endforeach</select></label>
            <div class="flex flex-wrap items-end gap-2 lg:col-span-3"><button class="rounded-lg bg-emerald-700 px-4 py-2 font-semibold text-white">Generate report</button><span class="pb-2 text-xs text-slate-500">Data is restricted to your agency workspace. Choose at most 20 columns.</span></div>
        </form>
        <form id="save-report" method="post" action="{{ route('property.reports.builder.store') }}" class="mt-3 flex flex-wrap items-end gap-2 rounded-xl border border-slate-200 bg-white p-4">@csrf<input type="hidden" name="definition" id="saved-definition"><input type="hidden" name="saved_id" value="{{ $saved->id ?? '' }}"><label class="text-sm font-medium">Save this report as<input required name="name" maxlength="120" value="{{ $saved->name ?? '' }}" placeholder="e.g. Nakuru rent arrears" class="mt-1 block rounded-lg border-slate-300"></label><button type="button" id="save-report-button" class="rounded-lg border border-emerald-700 px-4 py-2 font-semibold text-emerald-800">{{ $saved ? 'Update saved report' : 'Save report' }}</button></form>
    </x-slot>
    <div class="mt-4 rounded-xl border border-slate-200 bg-white p-4"><h2 class="font-semibold text-slate-900">Saved agency reports</h2><p class="mt-1 text-sm text-slate-600">Schedule sends a CSV to your account email. The system scheduler must be running for automatic delivery.</p><div class="mt-2 grid gap-2 md:grid-cols-2">@forelse($savedReports as $savedReport)<div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 p-3"><a href="{{ route('property.reports.builder',['saved'=>$savedReport->id]) }}" class="text-sm font-semibold text-blue-800 hover:underline">{{ $savedReport->name }}</a><form method="post" action="{{ route('property.reports.schedules.store') }}" class="flex flex-wrap items-center gap-2">@csrf<input type="hidden" name="saved_report_id" value="{{ $savedReport->id }}"><label class="sr-only" for="frequency-{{ $savedReport->id }}">Delivery frequency</label><select id="frequency-{{ $savedReport->id }}" name="frequency" class="rounded-lg border-slate-300 text-sm"><option value="daily">Daily</option><option value="weekly" selected>Weekly</option><option value="monthly">Monthly</option></select><button class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white">Schedule email</button></form></div>@empty<p class="text-sm text-slate-600">Save a report definition first to schedule delivery.</p>@endforelse</div></div>
    <div class="mt-4">{{ $paginator->links() }}</div>
    <script>
    (() => {
        const button = document.getElementById('save-report-button');
        if (!button) return;
        button.addEventListener('click', () => {
            const form = document.getElementById('report-config');
            const data = new FormData(form);
            const filters = [];
            for (let i = 0; i < 3; i++) {
                const field = data.get(`filters[${i}][field]`);
                const value = data.get(`filters[${i}][value]`);
                if (field && value) filters.push({field, operator: data.get(`filters[${i}][operator]`) || '=', value});
            }
            const definition = {dataset: data.get('dataset'), fields: data.getAll('fields[]'), filters, group_by: data.get('group_by'), aggregate: data.get('aggregate'), measure: data.get('measure')};
            document.getElementById('saved-definition').value = JSON.stringify(definition);
            document.getElementById('save-report').requestSubmit();
        });
    })();
    </script>
</x-property.workspace>
