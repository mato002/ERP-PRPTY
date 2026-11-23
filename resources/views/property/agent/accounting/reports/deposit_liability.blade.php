<x-property.workspace
    title="Deposit liability report"
    subtitle="Tenant deposit held, used, and remaining liability."
    back-route="property.accounting.index"
    :stats="[['label' => 'Deposit rows', 'value' => (string) count($rows), 'hint' => 'Tenant deposit ledger']]"
    :columns="['Tenant', 'Deposit Held', 'Used', 'Balance']"
    :table-rows="collect($rows)->map(function($r){
        $held = (float) ($r->amount ?? 0);
        $used = strtolower((string) ($r->status ?? '')) === 'used' ? $held : 0.0;
        $bal = max(0, $held - $used);
        return [
            (string) ($r->tenant_name ?? '—'),
            \App\Services\Property\PropertyMoney::kes($held),
            \App\Services\Property\PropertyMoney::kes($used),
            \App\Services\Property\PropertyMoney::kes($bal),
        ];
    })->all()"
>
    <x-slot name="actions">
        @include('property.agent.partials.export_dropdown', ['csvUrl' => route('property.accounting.reports.deposit_liability', array_merge(request()->query(), ['export' => 'csv'])), 'xlsUrl' => route('property.accounting.reports.deposit_liability', array_merge(request()->query(), ['export' => 'xls'])), 'pdfUrl' => route('property.accounting.reports.deposit_liability', array_merge(request()->query(), ['export' => 'pdf']))])
    </x-slot>
</x-property.workspace>

