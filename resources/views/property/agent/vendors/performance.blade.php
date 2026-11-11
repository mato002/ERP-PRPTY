<x-property.workspace
    title="Vendor performance"
    subtitle="Vendor completion and quote activity."
    back-route="property.vendors.index"
    :stats="$stats"
    :columns="$columns"
    :table-rows="$tableRows"
    empty-title="No performance history"
    empty-hint="Assign vendors to jobs and close work to build this view."
>
    <x-property.chart-scatter
        title="Vendor scatter"
        :points="$scatterPoints ?? []"
    />
</x-property.workspace>
