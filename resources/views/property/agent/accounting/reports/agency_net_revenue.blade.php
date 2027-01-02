<x-property.workspace
    title="Agency net revenue"
    subtitle="Recorded management commission invoices and agency-classified accounting entries, less agency expenses."
    back-route="property.accounting.index"
    :stats="[
        ['label' => 'Agency income', 'value' => \App\Services\Property\PropertyMoney::kes($incomeTotal), 'hint' => 'Commission invoices and posted agency income'],
        ['label' => 'Agency expenses', 'value' => \App\Services\Property\PropertyMoney::kes($expenseTotal), 'hint' => 'Posted agency expense entries'],
        ['label' => 'Net revenue', 'value' => \App\Services\Property\PropertyMoney::kes($netTotal), 'hint' => 'Income less recorded expenses'],
    ]"
    :columns="$columns"
    :table-rows="$rows"
>
    <x-slot name="actions">
        @include('property.agent.partials.export_dropdown', ['csvUrl' => route('property.accounting.reports.agency_net_revenue', array_merge(request()->query(), ['export'=>'csv'])), 'xlsUrl' => route('property.accounting.reports.agency_net_revenue', array_merge(request()->query(), ['export'=>'xlsx'])), 'pdfUrl' => route('property.accounting.reports.agency_net_revenue', array_merge(request()->query(), ['export'=>'pdf']))])
    </x-slot>
    <x-slot name="toolbar">
        <form method="get" action="{{ route('property.accounting.reports.agency_net_revenue') }}" class="flex flex-wrap items-end gap-2">
            <label class="text-xs text-slate-600">From<input type="date" name="from" value="{{ $from }}" class="mt-1 block rounded-lg border-slate-300 text-sm"></label>
            <label class="text-xs text-slate-600">To<input type="date" name="to" value="{{ $to }}" class="mt-1 block rounded-lg border-slate-300 text-sm"></label>
            <label class="text-xs text-slate-600">Property<select name="property_id" class="mt-1 block rounded-lg border-slate-300 text-sm"><option value="">All properties</option>@foreach($properties as $property)<option value="{{ $property->id }}" @selected((int)$propertyId === (int)$property->id)>{{ $property->name }}</option>@endforeach</select></label>
            <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold">Apply</button>
        </form>
    </x-slot>
</x-property.workspace>
