<x-property.workspace
    title="Rental withholding credits"
    subtitle="Recorded tenant rental withholding credits and KRA certificate references. This is a reconciliation schedule, not an iTax return."
    back-route="property.accounting.index"
    :stats="[['label' => 'Credits', 'value' => (string) count($rows), 'hint' => $from.' to '.$to]]"
    :columns="['Date', 'KRA certificate', 'Tenant', 'Property', 'Rent invoice', 'Credit amount (KES)', 'Rate %']"
    :table-rows="$rows"
>
    <x-slot name="actions">
        @include('property.agent.partials.export_dropdown', ['csvUrl' => route('property.accounting.reports.rental_withholding', array_merge(request()->query(), ['export' => 'csv'])), 'xlsUrl' => route('property.accounting.reports.rental_withholding', array_merge(request()->query(), ['export' => 'xls'])), 'pdfUrl' => route('property.accounting.reports.rental_withholding', array_merge(request()->query(), ['export' => 'pdf']))])
    </x-slot>
    <x-slot name="toolbar">
        <form method="get" action="{{ route('property.accounting.reports.rental_withholding') }}" class="flex flex-wrap gap-2">
            <input type="date" name="from" value="{{ $from }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
            <input type="date" name="to" value="{{ $to }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
            <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm">Apply</button>
        </form>
    </x-slot>
</x-property.workspace>
