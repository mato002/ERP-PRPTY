<x-property.workspace
    title="Landlord remittance reconciliation"
    subtitle="Payout items with period, property, landlord, payment status and reference."
    back-route="property.accounting.index"
    :stats="[['label' => 'Payout lines', 'value' => (string) count($rows), 'hint' => 'Filtered period and portfolio']]"
    :columns="['Payout #', 'Period', 'Landlord', 'Property', 'Line type', 'Amount (KES)', 'Payout status', 'Paid date', 'Payment reference']"
    :table-rows="$rows"
>
    <x-slot name="actions">
        @include('property.agent.partials.export_dropdown', ['csvUrl' => route('property.accounting.reports.landlord_remittance', array_merge(request()->query(), ['export' => 'csv'])), 'xlsUrl' => route('property.accounting.reports.landlord_remittance', array_merge(request()->query(), ['export' => 'xls'])), 'pdfUrl' => route('property.accounting.reports.landlord_remittance', array_merge(request()->query(), ['export' => 'pdf']))])
    </x-slot>
    <x-slot name="toolbar">
        <form method="get" action="{{ route('property.accounting.reports.landlord_remittance') }}" class="flex flex-wrap gap-2">
            <input type="month" name="from" value="{{ $from }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm" aria-label="From period" />
            <input type="month" name="to" value="{{ $to }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm" aria-label="To period" />
            <select name="landlord_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="0">All landlords</option>@foreach($landlords as $landlord)<option value="{{ $landlord->id }}" @selected($landlordId === (int) $landlord->id)>{{ $landlord->name }}</option>@endforeach</select>
            <select name="property_id" class="rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="0">All properties</option>@foreach($properties as $property)<option value="{{ $property->id }}" @selected($propertyId === (int) $property->id)>{{ $property->name }}</option>@endforeach</select>
            <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm">Apply</button>
        </form>
    </x-slot>
</x-property.workspace>
