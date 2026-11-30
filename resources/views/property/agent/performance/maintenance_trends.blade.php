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
    @include('property.agent.performance._filters', ['property_options' => $property_options, 'filterRoute' => 'property.performance.maintenance_trends'])
    <x-property.chart-bar
        title="Completed maintenance actual cost by month"
        value-format="kes"
        :series="$maintBars ?? []"
    />
    <x-property.chart-bar title="Maintenance spend by category (selected period)" value-format="kes" :series="$maintenanceByCategory ?? []" />
    <x-property.chart-bar title="Maintenance cost per current unit by month" value-format="kes" :series="$costPerUnitSeries ?? []" />
</x-property.workspace>
