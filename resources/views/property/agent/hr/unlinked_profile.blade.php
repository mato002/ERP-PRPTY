<x-property.workspace
    title="HR profile unavailable"
    subtitle="Your login is not linked to an employee record in this workspace."
    back-route="property.dashboard"
    :columns="[]"
>
    <section class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-100">
        <h2 class="font-semibold">Ask your workspace administrator to link your employee record</h2>
        <p class="mt-2">Once your account is linked, your HR profile, leave information, and other self-service details will appear here.</p>
    </section>
</x-property.workspace>
