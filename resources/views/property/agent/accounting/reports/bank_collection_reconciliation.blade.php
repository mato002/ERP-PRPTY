<x-property.workspace
    title="Bank and M-Pesa collection reconciliation"
    subtitle="Statement lines, linked tenant, match state and bank/mobile-money reference."
    back-route="property.accounting.index"
    :stats="[['label' => 'Statement lines', 'value' => (string) count($rows), 'hint' => 'Filtered bank and collection activity']]"
    :columns="['Date', 'Statement / source', 'Reference', 'Counterparty', 'Phone', 'Tenant', 'Direction', 'Amount (KES)', 'Match status', 'Matched as', 'Narration']"
    :table-rows="$rows"
>
    <x-slot name="actions">
        @include('property.agent.partials.export_dropdown', ['csvUrl' => route('property.accounting.reports.collection_reconciliation', array_merge(request()->query(), ['export' => 'csv'])), 'xlsUrl' => route('property.accounting.reports.collection_reconciliation', array_merge(request()->query(), ['export' => 'xls'])), 'pdfUrl' => route('property.accounting.reports.collection_reconciliation', array_merge(request()->query(), ['export' => 'pdf']))])
    </x-slot>
    <x-slot name="toolbar">
        <form method="get" action="{{ route('property.accounting.reports.collection_reconciliation') }}" class="flex flex-wrap gap-2">
            <input type="date" name="from" value="{{ $from }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
            <input type="date" name="to" value="{{ $to }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
            <select name="status" class="rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">All match states</option>@foreach(['matched', 'unmatched', 'bank_only'] as $option)<option value="{{ $option }}" @selected($status === $option)>{{ ucfirst(str_replace('_', ' ', $option)) }}</option>@endforeach</select>
            <input type="search" name="q" value="{{ $q }}" placeholder="Reference, tenant or phone" class="rounded-lg border border-slate-300 px-3 py-2 text-sm" />
            <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm">Apply</button>
        </form>
    </x-slot>
</x-property.workspace>
