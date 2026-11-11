<x-property.workspace
    title="Water & Utility Operations"
    subtitle="Standing extras on leases, plus readings, billing, and posted charge lines — utility AR stays separate from core rent."
    back-route="property.revenue.index"
    :legacy-toolbar="false"
    :show-search="false"
    :stats="[]"
    :columns="[]"
    empty-title="No utility charges"
    empty-hint="Use the workspace tabs to capture readings and manage charge lines."
>
    <x-slot name="above">
        @include('property.agent.revenue.utilities._workspace')
    </x-slot>
</x-property.workspace>
