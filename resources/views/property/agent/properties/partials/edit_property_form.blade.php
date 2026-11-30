<form method="post" action="{{ route('property.properties.update', $property) }}" class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-5 shadow-sm space-y-3">
    @csrf
    @method('PATCH')
    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Property details</h3>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Name</label>
        <input type="text" name="name" value="{{ old('name', $property->name) }}" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
        @error('name')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
    <div class="grid grid-cols-2 gap-3">
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Code</label>
            <input type="text" name="code" value="{{ old('code', $property->code) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
            @error('code')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">City</label>
            <input type="text" name="city" list="kenya-cities-property-edit" value="{{ old('city', $property->city) }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Town / city" />
            <datalist id="kenya-cities-property-edit">@foreach (config('kenya.cities', []) as $city)<option value="{{ $city }}">@endforeach</datalist>
            @error('city')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Address</label>
        <input
            type="text"
            name="address_line"
            value="{{ old('address_line', $property->address_line) }}"
            class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2"
            placeholder="Start typing an address…"
            autocomplete="off"
            data-ke-address-autocomplete
            data-ke-address-endpoint="{{ route('property.geo.kenya_addresses', absolute: false) }}"
            list="ke-address-suggestions-property-edit"
        />
        <datalist id="ke-address-suggestions-property-edit"></datalist>
        @error('address_line')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Rent due day (property default)</label>
        <input type="number" name="rent_due_day" value="{{ old('rent_due_day', $property->rent_due_day) }}" min="1" max="31" class="mt-1 w-full sm:max-w-xs rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Blank = system default" />
        @error('rent_due_day')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
    <div class="grid gap-3 sm:grid-cols-2">
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Branch / office
            <input type="text" name="branch" list="agency-branches-property-edit" value="{{ old('branch', $property->branch ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
            <datalist id="agency-branches-property-edit">@foreach (app(\App\Services\Property\PropertyWorkspaceCatalogService::class)->branches() as $branch)<option value="{{ $branch }}">@endforeach</datalist>
        </label>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Operating zone
            <input type="text" name="zone" list="agency-zones-property-edit" value="{{ old('zone', $property->zone ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
            <datalist id="agency-zones-property-edit">@foreach (app(\App\Services\Property\PropertyWorkspaceCatalogService::class)->zones() as $zone)<option value="{{ $zone }}">@endforeach</datalist>
        </label>
    </div>
    <div>
        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Payment allocation priority</label>
        <select name="payment_allocation_mode" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
            <option value="utilities_first" @selected(old('payment_allocation_mode', $property->payment_allocation_mode ?? 'utilities_first') === 'utilities_first')>Arrears, utilities, rent, then other charges</option>
            <option value="rent_first" @selected(old('payment_allocation_mode', $property->payment_allocation_mode ?? 'utilities_first') === 'rent_first')>Arrears, rent, utilities, then other charges</option>
            <option value="oldest_due_first" @selected(old('payment_allocation_mode', $property->payment_allocation_mode ?? 'utilities_first') === 'oldest_due_first')>Oldest due invoice first</option>
        </select>
        <p class="mt-1 text-xs text-slate-500">Used for automatic tenant payment allocation for this property.</p>
        @error('payment_allocation_mode')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
    </div>
    @unless (auth()->user()?->isSelfManagedLandlordWorkspace())
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Commission %</label>
            <input type="number" name="commission_percent" value="{{ old('commission_percent', $propertyCommissionPercent ?? null) }}" min="0" max="100" step="0.01" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Optional (uses default if empty)" />
            @error('commission_percent')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
    @endunless
    @if (($fieldOfficers ?? []) !== [])
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Field officer (employee)</label>
            <select name="field_officer_id" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                <option value="">None</option>
                @foreach ($fieldOfficers as $officer)
                    <option value="{{ $officer['id'] }}" @selected((string) old('field_officer_id', $property->field_officer_id) === (string) $officer['id'])>{{ $officer['label'] }}</option>
                @endforeach
            </select>
            @error('field_officer_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
        </div>
    @endif
    <input type="hidden" name="property_details_save" value="1" />
    <details class="rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50/70 dark:bg-slate-900/40 p-3" open>
        <summary class="cursor-pointer text-xs font-semibold text-slate-700 dark:text-slate-200">Title, location, area, listing &amp; alerts</summary>
        <div class="mt-3">
            @include('property.agent.properties.partials.property_record_fields', ['property' => $property])
        </div>
    </details>
    @include('property.agent.settings.system_setup.partials.record_custom_fields', ['module' => 'property_onboarding', 'record' => $property])
    <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Save changes</button>
</form>
