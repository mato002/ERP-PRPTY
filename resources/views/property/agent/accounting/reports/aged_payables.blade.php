<x-property.workspace
    title="Aged payables"
    subtitle="Supplier/landlord obligations by aging buckets."
    back-route="property.accounting.index"
    :stats="[['label' => 'Payable rows', 'value' => (string) count($rows), 'hint' => 'Supplier-side']]"
    :columns="['Supplier/Landlord', '0-30', '31-60', '61-90', '90+', 'Amount']"
    :table-rows="collect($rows)->map(function($r){
        $amount = (float) ($r->amount ?? 0);
        $days = isset($r->invoice_date) ? max(0, \Carbon\Carbon::parse($r->invoice_date)->startOfDay()->diffInDays(now()->startOfDay(), false)) : 0;
        return [
            (string) ($r->supplier_name ?? '—'),
            $days <= 30 ? \App\Services\Property\PropertyMoney::kes($amount) : \App\Services\Property\PropertyMoney::kes(0),
            $days > 30 && $days <= 60 ? \App\Services\Property\PropertyMoney::kes($amount) : \App\Services\Property\PropertyMoney::kes(0),
            $days > 60 && $days <= 90 ? \App\Services\Property\PropertyMoney::kes($amount) : \App\Services\Property\PropertyMoney::kes(0),
            $days > 90 ? \App\Services\Property\PropertyMoney::kes($amount) : \App\Services\Property\PropertyMoney::kes(0),
            \App\Services\Property\PropertyMoney::kes($amount),
        ];
    })->all()"
>
    <x-slot name="actions">
        @include('property.agent.partials.export_dropdown', ['csvUrl' => route('property.accounting.reports.aged_payables', array_merge(request()->query(), ['export' => 'csv'])), 'xlsUrl' => route('property.accounting.reports.aged_payables', array_merge(request()->query(), ['export' => 'xls'])), 'pdfUrl' => route('property.accounting.reports.aged_payables', array_merge(request()->query(), ['export' => 'pdf']))])
    </x-slot>
</x-property.workspace>

