<x-property.workspace
    :legacy-toolbar="false"
    title="Landlord links"
    subtitle="Manage ownership shares and agreed payment schedules for each property and landlord."
    back-route="property.properties.index"
    :stats="$stats"
    :show-search="false"
    empty-title="No landlord links"
    empty-hint="Link a landlord to a property to manage the ownership share and payment schedule here."
>
    @php
        $landlordLinkFormContext = (string) old('form_context', '');
        $editingLink = preg_match('/^landlord_link_(\d+)_(\d+)$/', $landlordLinkFormContext, $linkMatches) === 1;
        $editingLinkKey = $editingLink ? $linkMatches[1].':'.$linkMatches[2] : '';
    @endphp
    <x-slot name="pageModalsAttributes" x-data="{!! \Illuminate\Support\Js::from([
        'showLinkLandlord' => $landlordLinkFormContext === 'link_create' || ($landlordLinkFormContext === '' && $errors->hasAny(['property_id', 'user_id'])),
        'showEditLandlordLink' => $editingLink,
        'editLandlordLinkId' => $editingLinkKey,
    ]) !!}"></x-slot>
    <x-slot name="actions">
        <button type="button" data-property-modal-open="showLinkLandlord" @click="showLinkLandlord = true" class="inline-flex items-center justify-center gap-2 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-100">
            <i class="fa-solid fa-link" aria-hidden="true"></i>
            <span>Link a landlord</span>
        </button>
    </x-slot>

    <x-slot name="modals">
        <x-property.modal show="showLinkLandlord" close="showLinkLandlord = false" name="landlord-links-create" title="Link landlord to property" max-width="2xl">
            <form method="post" action="{{ route('property.properties.landlords.attach') }}" data-turbo-frame="property-main" data-turbo="false" class="space-y-4">
                @csrf
                <input type="hidden" name="return_to" value="landlord_links" />
                <input type="hidden" name="form_context" value="link_create" />
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Property</label>
                    <select name="property_id" required data-property-searchable="true" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">
                        <option value="">Select a property…</option>
                        @foreach ($linkableProperties as $property)
                            <option value="{{ $property->id }}" @selected((string) old('property_id') === (string) $property->id)>{{ $property->name }}</option>
                        @endforeach
                    </select>
                    @error('property_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    @if ($linkableProperties->isEmpty())<p class="mt-1 text-xs text-amber-700">No unlinked properties are available. A property can only be linked to one landlord at this time.</p>@endif
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Landlord</label>
                    <select name="user_id" required data-property-searchable="true" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">
                        <option value="">Select a landlord…</option>
                        @foreach ($landlordUsers as $landlord)
                            <option value="{{ $landlord->id }}" @selected((string) old('user_id') === (string) $landlord->id)>{{ $landlord->name }}{{ $landlord->email ? ' — '.$landlord->email : '' }}</option>
                        @endforeach
                    </select>
                    @error('user_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Ownership percentage</label>
                    <input type="number" name="ownership_percent" value="{{ old('ownership_percent', 100) }}" min="0" max="100" step="0.01" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900" />
                    @error('ownership_percent')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                @include('property.agent.properties.partials.agreed_pay_fields', ['compact' => false])
                <button type="submit" @disabled($linkableProperties->isEmpty() || $landlordUsers->isEmpty()) class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50">Link landlord</button>
            </form>
        </x-property.modal>
        @foreach ($landlordLinks as $link)
            <x-property.modal
                show="showEditLandlordLink && editLandlordLinkId === '{{ (int) $link->property_id }}:{{ (int) $link->user_id }}'"
                close="showEditLandlordLink = false; editLandlordLinkId = ''"
                name="landlord-link-edit-{{ $link->property_id }}-{{ $link->user_id }}"
                title="Manage landlord link"
                max-width="2xl"
            >
                <div class="mb-4 rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800">
                    <p class="font-semibold text-slate-900 dark:text-white">{{ $link->property_name }}</p>
                    <p class="mt-1 text-slate-600 dark:text-slate-300">{{ $link->user_name }}{{ $link->user_email ? ' · '.$link->user_email : '' }}</p>
                </div>
                <form method="post" action="{{ route('property.properties.landlords.ownership') }}" data-turbo-frame="property-main" data-turbo="false" class="space-y-4">
                    @csrf
                    <input type="hidden" name="property_id" value="{{ $link->property_id }}" />
                    <input type="hidden" name="user_id" value="{{ $link->user_id }}" />
                    <input type="hidden" name="return_to" value="landlord_links" />
                    <input type="hidden" name="form_context" value="landlord_link_{{ $link->property_id }}_{{ $link->user_id }}" />
                    @if ($landlordLinkFormContext === 'landlord_link_'.$link->property_id.'_'.$link->user_id)
                        @error('property_id')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                        @error('user_id')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                    @endif
                    <div>
                        <label class="block text-sm font-medium text-slate-700 dark:text-slate-200">Ownership percentage</label>
                        <div class="mt-1 flex items-center gap-2">
                            <input type="number" name="ownership_percent" value="{{ old('ownership_percent', $link->ownership_percent) }}" min="0" max="100" step="0.01" required class="min-h-11 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900" />
                            <span class="text-sm text-slate-500">%</span>
                        </div>
                        @if ($landlordLinkFormContext === 'landlord_link_'.$link->property_id.'_'.$link->user_id) @error('ownership_percent')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror @endif
                    </div>
                    @include('property.agent.properties.partials.agreed_pay_fields', [
                        'agreedPayDay' => $link->agreed_pay_day ?? null,
                        'agreedPayNotes' => $link->agreed_pay_notes ?? null,
                        'settlementBasis' => $link->settlement_basis ?? 'collected',
                        'commissionBasis' => $link->commission_basis ?? 'all_collected',
                        'providerCostPayer' => $link->provider_cost_payer ?? 'agency',
                        'advancesAllowed' => $link->advances_allowed ?? true,
                        'remitRent' => $link->remit_rent ?? true, 'remitWater' => $link->remit_water ?? true,
                        'remitGarbage' => $link->remit_garbage ?? true, 'remitServiceCharge' => $link->remit_service_charge ?? true,
                        'commissionRent' => $link->commission_rent ?? true, 'commissionWater' => $link->commission_water ?? (($link->commission_basis ?? 'all_collected') !== 'rent_only'),
                        'commissionGarbage' => $link->commission_garbage ?? (($link->commission_basis ?? 'all_collected') !== 'rent_only'), 'commissionServiceCharge' => $link->commission_service_charge ?? (($link->commission_basis ?? 'all_collected') !== 'rent_only'),
                        'repairPolicy' => $link->repair_policy ?? 'landlord_auto_deduct', 'collectionMode' => $link->collection_mode ?? 'agency_collects',
                        'commissionType' => $link->commission_type ?? 'percentage', 'fixedCommissionAmount' => $link->fixed_commission_amount ?? 0,
                        'compact' => false,
                    ])
                    <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                        <button type="button" @click="showEditLandlordLink = false; editLandlordLinkId = ''" class="min-h-11 rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700 dark:border-slate-600 dark:text-slate-200">Cancel</button>
                        <button type="submit" class="min-h-11 rounded-lg bg-blue-600 px-5 text-sm font-semibold text-white hover:bg-blue-700">Save link settings</button>
                    </div>
                </form>
            </x-property.modal>
        @endforeach
    </x-slot>

    <div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 shadow-sm space-y-3">
        <p class="text-xs text-slate-500 dark:text-slate-400">Update ownership % or detach. New links are rejected if total ownership on a property would exceed 100%.</p>
        @if ($landlordLinks->isEmpty())
            <div class="rounded-lg border border-dashed border-slate-300 dark:border-slate-600 px-4 py-10 text-center">
                <p class="text-sm font-medium text-slate-700 dark:text-slate-200">No landlord links yet</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Use “Link a landlord” above to attach a landlord to an unlinked property.</p>
            </div>
        @else
            <div class="max-h-[70vh] overflow-auto">
                <table class="min-w-full border-collapse text-sm [&_th]:border [&_th]:border-slate-200 [&_td]:border [&_td]:border-slate-200 dark:[&_th]:border-slate-700 dark:[&_td]:border-slate-700">
                    <thead>
                        <tr class="text-left text-xs font-semibold uppercase text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-600">
                            <th class="sticky top-0 z-10 bg-white dark:bg-gray-800 px-3 py-2">Property</th>
                            <th class="sticky top-0 z-10 bg-white dark:bg-gray-800 px-3 py-2">Landlord</th>
                            <th class="sticky top-0 z-10 bg-white dark:bg-gray-800 px-3 py-2">Email</th>
                            <th class="sticky top-0 z-10 bg-white dark:bg-gray-800 px-3 py-2">Ownership &amp; pay schedule</th>
                            <th class="sticky top-0 z-10 bg-white dark:bg-gray-800 px-3 py-2">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($landlordLinks as $link)
                            <tr class="border-b border-slate-100 dark:border-slate-700/80">
                                <td class="px-3 py-2 text-slate-900 dark:text-white">{{ $link->property_name }}</td>
                                <td class="px-3 py-2">{{ $link->user_name }}</td>
                                <td class="px-3 py-2 text-slate-500 dark:text-slate-400">{{ $link->user_email ?: '—' }}</td>
                                <td class="px-3 py-2 text-sm">
                                    <span class="font-semibold text-slate-900 dark:text-white">{{ number_format((float) $link->ownership_percent, 2) }}%</span>
                                    <span class="ml-1 text-slate-500">ownership</span>
                                    <div class="mt-1 text-xs text-slate-500">{{ ($link->settlement_basis ?? 'collected') === 'guaranteed_rent' ? 'Agreed rent' : 'Collected rent and charges' }}</div>
                                </td>
                                <td class="px-3 py-2">
                                    <div class="flex flex-wrap items-center gap-3">
                                        <button type="button" data-property-modal-open="showEditLandlordLink" @click="showEditLandlordLink = true; editLandlordLinkId = '{{ (int) $link->property_id }}:{{ (int) $link->user_id }}'" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800">Manage</button>
                                        <form method="post" action="{{ route('property.properties.landlords.detach') }}" data-turbo-frame="property-main" data-turbo="false" data-swal-title="Detach landlord?" data-swal-confirm="Unlink this landlord from this property?" data-swal-confirm-text="Yes, detach">
                                            @csrf
                                            <input type="hidden" name="property_id" value="{{ $link->property_id }}" />
                                            <input type="hidden" name="user_id" value="{{ $link->user_id }}" />
                                            <input type="hidden" name="return_to" value="landlord_links" />
                                            <button type="submit" class="text-xs font-medium text-red-600 hover:underline dark:text-red-400">Detach</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-property.workspace>
