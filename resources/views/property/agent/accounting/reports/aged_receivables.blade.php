<x-property.workspace
    title="Aged receivables"
    subtitle="Receivable balances split by overdue buckets."
    back-route="property.accounting.index"
    :stats="[['label' => 'Open receivables', 'value' => (string) count($rows), 'hint' => 'Invoice-level']]"
    :columns="['Tenant', 'Phone', 'Property', 'Invoices', 'Last payment', '0-30', '31-60', '61-90', '90+', 'Balance']"
    :table-rows="collect($rows)->map(function($r){
        $b = (float) $r['balance'];
        return [
            optional($r['invoice']->tenant)->name ?? '—',
            optional($r['invoice']->tenant)->phone ?? '—',
            optional(optional($r['invoice']->unit)->property)->name ?? '—',
            $r['invoices']->pluck('invoice_no')->filter()->implode(', '),
            $r['last_payment_date'] ?? '—',
            \App\Services\Property\PropertyMoney::kes($r['buckets']['0-30']),
            \App\Services\Property\PropertyMoney::kes($r['buckets']['31-60']),
            \App\Services\Property\PropertyMoney::kes($r['buckets']['61-90']),
            \App\Services\Property\PropertyMoney::kes($r['buckets']['90+']),
            \App\Services\Property\PropertyMoney::kes($b),
        ];
    })->all()"
>
    <x-slot name="actions">
        @include('property.agent.partials.export_dropdown', ['csvUrl' => route('property.accounting.reports.aged_receivables', array_merge(request()->query(), ['export' => 'csv'])), 'xlsUrl' => route('property.accounting.reports.aged_receivables', array_merge(request()->query(), ['export' => 'xls'])), 'pdfUrl' => route('property.accounting.reports.aged_receivables', array_merge(request()->query(), ['export' => 'pdf']))])
    </x-slot>
    <x-slot name="toolbar">
        <form method="get" action="{{ route('property.accounting.reports.aged_receivables') }}" class="flex flex-wrap items-end gap-2">
            <label class="text-xs font-medium text-slate-600">Property<select name="property_id" class="mt-1 block rounded-lg border-slate-300 text-sm"><option value="">All properties</option>@foreach($properties as $property)<option value="{{ $property->id }}" @selected((int)$propertyId === (int)$property->id)>{{ $property->name }}</option>@endforeach</select></label>
            <label class="text-xs font-medium text-slate-600">As of<input type="date" name="as_of" value="{{ $asOf }}" class="mt-1 block rounded-lg border-slate-300 text-sm"></label>
            <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold">Apply</button>
        </form>
    </x-slot>
</x-property.workspace>

