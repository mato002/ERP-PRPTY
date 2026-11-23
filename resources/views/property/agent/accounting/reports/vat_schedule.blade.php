<x-property.workspace
    title="VAT sales support schedule"
    subtitle="Tax amounts recorded on issued, itemized invoices. Reconcile this schedule with eTIMS and the agency's filing records."
    back-route="property.accounting.index"
    :stats="[['label' => 'Taxable invoice lines', 'value' => (string) count($rows), 'hint' => $from.' to '.$to]]"
    :columns="['Date', 'Invoice', 'Tenant', 'Property', 'Taxable line', 'Tax rate %', 'Taxable amount (KES)', 'Tax amount (KES)', 'Gross line (KES)']"
    :table-rows="$rows"
>
    <x-slot name="actions">
        @include('property.agent.partials.export_dropdown', ['csvUrl' => route('property.accounting.reports.vat_schedule', array_merge(request()->query(), ['export' => 'csv'])), 'xlsUrl' => route('property.accounting.reports.vat_schedule', array_merge(request()->query(), ['export' => 'xls'])), 'pdfUrl' => route('property.accounting.reports.vat_schedule', array_merge(request()->query(), ['export' => 'pdf']))])
    </x-slot>
    <x-slot name="toolbar">
        <form method="get" action="{{ route('property.accounting.reports.vat_schedule') }}" class="flex flex-wrap gap-2">
            <input type="date" name="from" value="{{ $from }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
            <input type="date" name="to" value="{{ $to }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
            <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm">Apply</button>
        </form>
    </x-slot>
</x-property.workspace>
