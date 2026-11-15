<x-property.workspace
    title="Maintenance trends"
    subtitle="Monthly actual cost from completed maintenance jobs."
    back-route="property.performance.index"
    :stats="$stats"
    :columns="$columns"
    :table-rows="$tableRows"
    empty-title="No maintenance history"
    empty-hint="Complete maintenance jobs and record actual costs to populate this chart."
>
    <x-property.chart-bar
        title="Completed maintenance actual cost by month"
        value-format="kes"
        :series="$maintBars ?? []"
    />
</x-property.workspace>
