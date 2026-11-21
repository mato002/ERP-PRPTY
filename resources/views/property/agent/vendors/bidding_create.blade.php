<x-property.crud-shell
    :in-property-form-modal="$inPropertyFormModal ?? false"
    title="Create RFQ"
    subtitle="Describe the work, select vendors, and set a response deadline."
    back-route="property.vendors.bidding"
    :stats="[]"
    :columns="[]"
>
    @include('property.agent.vendors.partials.bidding_rfq_form')
</x-property.crud-shell>
