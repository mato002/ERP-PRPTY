<x-property.workspace
    title="Vacancy overview"
    subtitle="Current vacant units by property and portfolio-level exposure from unit asking rents."
    back-route="property.performance.index"
    :stats="$stats"
    :columns="$columns ?? []"
    :table-rows="$tableRows ?? []"
>
    <x-slot name="actions">
        @include('property.agent.partials.export_dropdown', ['csvUrl' => route('property.performance.vacancy', array_merge(request()->query(), ['export' => 'csv'])), 'xlsUrl' => route('property.performance.vacancy', array_merge(request()->query(), ['export' => 'xls'])), 'pdfUrl' => route('property.performance.vacancy', array_merge(request()->query(), ['export' => 'pdf']))])
    </x-slot>
    @include('property.agent.performance._filters', ['filterRoute' => 'property.performance.vacancy', 'showDateFilters' => false])
    <x-property.chart-bar
        title="Vacant unit count by property (top 12)"
        value-format="number"
        :series="$vacancyByProperty ?? []"
    />
    <x-property.chart-bar title="Vacancy age distribution" value-format="number" :series="$vacancyAging ?? []" />
</x-property.workspace>
