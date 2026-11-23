<x-property.workspace
    title="Deposit liability report"
    subtitle="Tenant deposit held, used, and remaining liability."
    back-route="property.accounting.index"
    :stats="[['label' => 'Deposit rows', 'value' => (string) count($rows), 'hint' => 'Tenant deposit ledger']]"
    :columns="['Source', 'Tenant', 'Deposit Held', 'Used', 'Refunded', 'Remaining Liability', 'Status']"
    :table-rows="collect($rows)->map(fn($r) => [
        $r['source'], $r['tenant'] ?: '—',
        \App\Services\Property\PropertyMoney::kes($r['held']),
        \App\Services\Property\PropertyMoney::kes($r['used']),
        \App\Services\Property\PropertyMoney::kes($r['refunded']),
        \App\Services\Property\PropertyMoney::kes($r['liability']),
        ucfirst($r['status']),
    ])->all()"
>
    <x-slot name="actions">
        @include('property.agent.partials.export_dropdown', ['csvUrl' => route('property.accounting.reports.deposit_liability', array_merge(request()->query(), ['export' => 'csv'])), 'xlsUrl' => route('property.accounting.reports.deposit_liability', array_merge(request()->query(), ['export' => 'xls'])), 'pdfUrl' => route('property.accounting.reports.deposit_liability', array_merge(request()->query(), ['export' => 'pdf']))])
    </x-slot>
</x-property.workspace>

