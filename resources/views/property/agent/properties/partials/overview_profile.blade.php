@php
    $profileRows = collect([
        ['Code', $property->code],
        ['City', $property->city],
        ['Address', $property->address_line],
        ['LR / title', $property->lr_number],
        ['Category', trim(collect([$property->category, $property->property_type])->filter()->implode(' · '))],
        ['Estate / zone', trim(collect([$property->estate, $property->zone])->filter()->implode(' · '))],
        ['Management', $property->management_mode === 'letting' ? 'Letting' : 'Managing'],
    ])->filter(fn ($row) => filled($row[1]));
@endphp
<div class="profile-beside-cards">
    <section class="profile-beside-cards__main rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold text-slate-900">Property summary</h3>
                <p class="mt-1 text-lg font-bold text-slate-900">{{ $property->name }}</p>
            </div>
            <div class="rounded-xl bg-slate-50 px-3 py-2 text-sm">
                <span class="text-slate-500">Units with active leases</span>
                <strong class="ml-2 text-slate-900">{{ (int) ($activeLeasesCount ?? 0) }}</strong>
                <span class="ml-1 text-slate-600">· {{ \App\Services\Property\PropertyMoney::kes((float) ($activeLeaseRent ?? 0)) }}/month</span>
            </div>
        </div>
        @if ($profileRows->isNotEmpty())
            <dl class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($profileRows as [$label, $value])
                    <div class="min-w-0"><dt class="text-xs text-slate-500">{{ $label }}</dt><dd class="mt-0.5 break-words font-medium text-slate-800">{{ $value }}</dd></div>
                @endforeach
                @if (count($ownerRows ?? []) > 0)
                    <div class="min-w-0 sm:col-span-2 xl:col-span-3">
                        <dt class="text-xs text-slate-500">Linked landlord{{ count($ownerRows) === 1 ? '' : 's' }}</dt>
                        <dd class="mt-0.5 font-medium text-slate-800">
                            @foreach ($ownerRows as $linkedOwner)
                                @if (! empty($linkedOwner['id']))
                                    <a href="{{ route('property.landlords.show', $linkedOwner['id'], false) }}" class="text-indigo-600 hover:underline">{{ $linkedOwner['name'] }}</a>@if (! $loop->last), @endif
                                @else
                                    {{ $linkedOwner['name'] }}@if (! $loop->last), @endif
                                @endif
                            @endforeach
                        </dd>
                    </div>
                @endif
            </dl>
        @endif
        @if ((int) ($occupiedUnitsWithoutActiveLease ?? 0) > 0)
            <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                {{ (int) ($occupiedUnitsWithoutActiveLease ?? 0) }} of {{ (int) ($occupiedUnits ?? 0) }} units marked occupied have no active lease linked.
                <a href="{{ route('property.properties.show', ['property' => $property->id, 'tab' => 'occupancy'], false) }}" data-turbo-frame="property-main" class="ml-1 font-semibold underline underline-offset-2">Review occupancy</a>
            </div>
        @endif
    </section>
    <div class="profile-beside-cards__aside auto-fit-cards">
        @include('property.agent.properties.partials.overview_rate_cards')
    </div>
</div>
