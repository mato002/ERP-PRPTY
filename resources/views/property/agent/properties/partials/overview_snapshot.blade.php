<div class="mt-4 grid gap-4 xl:grid-cols-3">
    <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="flex items-center justify-between gap-2"><h3 class="text-sm font-semibold text-slate-900">Unit &amp; tenant snapshot</h3><a href="{{ route('property.properties.show', ['property' => $property->id, 'tab' => 'occupancy'], false) }}" data-turbo-frame="property-main" class="text-xs font-semibold text-indigo-700 hover:underline">Occupancy →</a></div>
        <div class="mt-3 divide-y divide-slate-100">
            @forelse (($units ?? collect())->take(6) as $unitModel)
                @php($activeUnitLease = $unitModel->leases->first())
                <div class="flex items-center justify-between gap-2 py-2 text-sm first:pt-0"><span class="font-medium">{{ $unitModel->label }} <span class="font-normal text-slate-500">· {{ $activeUnitLease?->pmTenant?->name ?? 'No active tenant' }}</span></span><span class="text-right text-xs text-slate-500">{{ ucfirst(str_replace('_', ' ', (string) $unitModel->status)) }}<span class="block">{{ \App\Services\Property\PropertyMoney::kes((float) $unitModel->listedRentAmount()) }}</span></span></div>
            @empty
                <p class="py-3 text-sm text-slate-500">No units are registered for this property.</p>
            @endforelse
        </div>
    </section>
    <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="flex items-center justify-between gap-2"><h3 class="text-sm font-semibold text-slate-900">Recent collections</h3><a href="{{ route('property.properties.show', ['property' => $property->id, 'tab' => 'revenue'], false) }}" data-turbo-frame="property-main" class="text-xs font-semibold text-indigo-700 hover:underline">Revenue →</a></div>
        <div class="mt-3 divide-y divide-slate-100">
            @forelse (($recentCollections ?? collect())->take(5) as $collection)
                <div class="flex items-center justify-between gap-2 py-2 text-sm first:pt-0"><span>{{ $collection->tenant_name ?: 'Tenant' }}<span class="block text-xs text-slate-500">{{ $collection->paid_at ? \Illuminate\Support\Carbon::parse($collection->paid_at)->format('Y-m-d') : '—' }} · {{ strtoupper((string) ($collection->channel ?? '—')) }}</span></span><strong class="tabular-nums">{{ \App\Services\Property\PropertyMoney::kes((float) $collection->amount) }}</strong></div>
            @empty
                <p class="py-3 text-sm text-slate-500">No collections in {{ $periodLabel }}.</p>
            @endforelse
        </div>
    </section>
    <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="flex items-center justify-between gap-2"><h3 class="text-sm font-semibold text-slate-900">Recent maintenance</h3><a href="{{ route('property.properties.show', ['property' => $property->id, 'tab' => 'maintenance'], false) }}" data-turbo-frame="property-main" class="text-xs font-semibold text-indigo-700 hover:underline">Maintenance →</a></div>
        <div class="mt-3 divide-y divide-slate-100">
            @forelse (($maintenanceRequests ?? collect())->take(5) as $requestItem)
                <div class="py-2 text-sm first:pt-0"><span class="font-medium">{{ $requestItem->unit?->label ?? 'Property' }} · {{ ucfirst(str_replace('_', ' ', (string) $requestItem->category)) }}</span><span class="block text-xs text-slate-500">{{ ucfirst(str_replace('_', ' ', (string) $requestItem->status)) }} · {{ $requestItem->created_at?->format('Y-m-d') }}</span></div>
            @empty
                <p class="py-3 text-sm text-slate-500">No maintenance requests for this property.</p>
            @endforelse
        </div>
    </section>
</div>
