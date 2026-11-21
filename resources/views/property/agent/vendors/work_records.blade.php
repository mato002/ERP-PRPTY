<x-property.workspace
    title="Before / after work records"
    subtitle="Photo timelines, measurements, and sign-off — evidence for landlords and warranty claims."
    back-route="property.vendors.index"
    :stats="$stats"
    :columns="$columns"
    :table-rows="$tableRows"
    empty-title="No work records"
    empty-hint="Mark maintenance jobs as done and assign vendors to populate completed work records."
>
    <x-slot name="actions">
        <a href="{{ route('property.vendors.work_records.export_zip') }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-teal-700 px-3 py-2 text-sm font-semibold text-white hover:bg-teal-800">
            <i class="fa-solid fa-download" aria-hidden="true"></i><span>Download work records ZIP</span>
        </a>
    </x-slot>
</x-property.workspace>
