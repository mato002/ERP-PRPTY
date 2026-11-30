<x-property.workspace
    title="Tenant reliability scoring"
    subtitle="Review tenant profiles and their risk flags."
    back-route="property.performance.index"
    :stats="$stats"
    :columns="$columns"
    :table-rows="$tableRows"
    empty-title="No tenants yet"
    empty-hint="Tenant risk information will appear here once profiles are available."
>
    @include('property.agent.performance._filters', ['filterRoute' => 'property.performance.tenant_reliability'])
    <x-slot name="footer">
        <p class="font-medium text-slate-800 dark:text-slate-200">Ethical checklist</p>
        <ul class="mt-2 list-disc list-inside space-y-1 text-sm">
            <li>Explain every factor that can move the score.</li>
            <li>Allow tenant dispute and data correction.</li>
            <li>Never use protected characteristics as inputs.</li>
        </ul>
    </x-slot>
</x-property.workspace>
