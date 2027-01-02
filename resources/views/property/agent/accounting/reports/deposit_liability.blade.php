<x-property.workspace
    title="Deposit liability report"
    subtitle="Tenant deposit held, used, and remaining liability."
    back-route="property.accounting.index"
    :stats="[['label' => 'Deposit rows', 'value' => (string) count($rows), 'hint' => 'Tenant deposit ledger']]"
    :columns="['Source', 'Tenant', 'Deposit Held', 'Used', 'Refunded', 'Remaining Liability', 'Status']"
    :table-rows="collect($rows)->map(fn($r) => [
        $r['source'], $r['tenant'] ?: '—',
        \App\Services\Property\PropertyMoney::kes($r['held']),
        \App\Services\Property\PropertyMoney::kes($r['used']),
        \App\Services\Property\PropertyMoney::kes($r['refunded']),
        \App\Services\Property\PropertyMoney::kes($r['liability']),
        ucfirst($r['status']),
    ])->all()"
>
    <x-slot name="actions">
        @include('property.agent.partials.export_dropdown', ['csvUrl' => route('property.accounting.reports.deposit_liability', array_merge(request()->query(), ['export' => 'csv'])), 'xlsUrl' => route('property.accounting.reports.deposit_liability', array_merge(request()->query(), ['export' => 'xls'])), 'pdfUrl' => route('property.accounting.reports.deposit_liability', array_merge(request()->query(), ['export' => 'pdf']))])
    </x-slot>
    <x-slot name="toolbar">
        <form method="get" action="{{ route('property.accounting.reports.deposit_liability') }}" class="flex flex-wrap items-end gap-2">
            <label class="text-xs font-medium text-slate-600">Property<select name="property_id" class="mt-1 block rounded-lg border-slate-300 text-sm"><option value="">All properties</option>@foreach($properties as $property)<option value="{{ $property->id }}" @selected((int)$propertyId === (int)$property->id)>{{ $property->name }}</option>@endforeach</select></label>
            <label class="text-xs font-medium text-slate-600">Landlord<select name="landlord_id" class="mt-1 block rounded-lg border-slate-300 text-sm"><option value="">All landlords</option>@foreach($landlords as $landlord)<option value="{{ $landlord->id }}" @selected((int)$landlordId === (int)$landlord->id)>{{ $landlord->name }}</option>@endforeach</select></label>
            <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold">Apply</button>
        </form>
    </x-slot>
</x-property.workspace>

