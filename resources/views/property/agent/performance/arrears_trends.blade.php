<x-property.workspace
    title="Arrears trends"
    subtitle="Open invoice balances grouped by how long past due — operational aging view."
    back-route="property.performance.index"
    :stats="$stats"
    :columns="$columns"
    :table-rows="$tableRows"
    empty-title="No cohort data"
    empty-hint="No overdue invoices with a positive balance were found as of today."
>
    @include('property.agent.performance._filters', ['filterRoute' => 'property.performance.arrears_trends'])
    <x-property.chart-bar
        title="Aging buckets (balance due)"
        value-format="kes"
        :series="$agingBars ?? []"
    />
</x-property.workspace>
