<x-property.workspace
    title="Quote comparison"
    subtitle="Normalize line items, warranty, and schedule — side-by-side decision support."
    back-route="property.vendors.index"
    :stats="$stats"
    :columns="$columns"
    :table-rows="$tableRows"
    empty-title="No quotes"
    empty-hint="Add a quote amount to maintenance jobs to populate this page."
>
</x-property.workspace>
