<x-property.workspace title="Lease expiry schedule" subtitle="Active leases ending within the selected renewal window." back-route="property.reports.center" :columns="['Lease','Tenant','Phone','Property / unit','End date','Days remaining','Monthly rent','Renewal status']" :table-rows="$rows">
    <x-slot name="actions">@include('property.agent.partials.export_dropdown', ['csvUrl' => route('property.reports.leases.expiry', array_merge(request()->query(), ['export' => 'csv'])), 'xlsUrl' => route('property.reports.leases.expiry', array_merge(request()->query(), ['export' => 'xlsx'])), 'pdfUrl' => route('property.reports.leases.expiry', array_merge(request()->query(), ['export' => 'pdf']))])</x-slot>
    <x-slot name="toolbar"><form method="get" action="{{ route('property.reports.leases.expiry') }}" class="flex flex-wrap items-end gap-2">
        <select name="days" class="rounded-lg border-slate-300">@foreach([30,60,90,180] as $option)<option value="{{ $option }}" @selected($days===$option)>{{ $option }} days</option>@endforeach</select>
        <select name="property_id" class="rounded-lg border-slate-300"><option value="0">All properties</option>@foreach($properties as $property)<option value="{{ $property->id }}" @selected($propertyId===$property->id)>{{ $property->name }}</option>@endforeach</select>
        <input type="date" name="as_at" value="{{ $asAt }}" class="rounded-lg border-slate-300"><button class="rounded-lg bg-emerald-700 px-4 py-2 font-semibold text-white">Apply</button>
    </form></x-slot>
    {{ $leases->links() }}
</x-property.workspace>
