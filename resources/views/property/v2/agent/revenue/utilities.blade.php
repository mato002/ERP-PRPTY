<x-property.workspace
    title="Utility bills and readings"
    subtitle="Record meter use, create tenant utility bills, review payments, and close each month."
    back-route="property.revenue.index"
    :legacy-toolbar="false"
    :show-search="false"
    :stats="[]"
    :columns="[]"
    empty-title="No utility charges"
    empty-hint="Use the tabs to record readings, create bills, and review utility payments."
>
    <x-slot name="above">
        @include('property.v2.agent.revenue.utilities._workspace')
    </x-slot>
</x-property.workspace>
