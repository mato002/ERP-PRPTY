@php
    $linkLandlordFormHasErrors = $errors->has('property_id')
        || $errors->has('user_id')
        || $errors->has('ownership_percent');
    $registerImportFormHasErrors = $errors->has('file')
        || session()->has('property_register_import_stats')
        || (is_array(session('property_register_import_errors')) && count(session('property_register_import_errors')) > 0)
        || (is_array(session('property_register_import_warnings')) && count(session('property_register_import_warnings')) > 0);
    // Property details are composed from several reusable form sections. Open
    // the modal for any property validation error, not just its basic fields.
    $propertyFormHasErrors = $errors->any() && ! $linkLandlordFormHasErrors && ! $registerImportFormHasErrors;
    $propertyInitialTab = $errors->any() && ! $errors->hasAny(['name', 'category', 'city', 'landlord_user_id', 'address_line', 'field_officer_id']) ? 'collections' : 'property';
@endphp
<x-property.workspace
    :legacy-toolbar="false"
    title="Property list"
    back-route="property.properties.index"
    :stats="$stats"
    :columns="$columns"
    :table-rows="$tableRows"
    :table-row-tones="$tableRowTones ?? []"
    :show-search="false"
    empty-title="No properties"
    empty-hint="Add a property below, then open Units to add doors and rents."
>
    <x-slot name="pageModalsAttributes"
        x-data="{!! \Illuminate\Support\Js::from([
            'showPropertyForm' => $propertyFormHasErrors,
            'showLinkLandlordForm' => $linkLandlordFormHasErrors,
            'showRegisterImportForm' => $registerImportFormHasErrors,
        ]) !!}"
        x-init="
            if (window.location.hash === '#link-landlord-form') { showLinkLandlordForm = true }
            if (window.location.hash === '#import-register') { showRegisterImportForm = true }
        "
    ></x-slot>

    <x-slot name="actions">
        @if (auth()->user()?->hasPmPermission('properties.create') || auth()->user()?->hasPmPermission('properties.manage'))
        <button
            type="button"
            class="inline-flex items-center justify-center gap-2 rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700"
            data-property-modal-open="showPropertyForm" @click="showPropertyForm = true"
        >
            <i class="fa-solid fa-building-circle-plus" aria-hidden="true"></i>
            <span>Add property</span>
        </button>
        @endif
        @if (auth()->user()?->hasPmPermission('properties.update') || auth()->user()?->hasPmPermission('properties.manage'))
        <button
            type="button"
            class="inline-flex items-center justify-center gap-2 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200"
            data-property-modal-open="showLinkLandlordForm" @click="showLinkLandlordForm = true"
        >
            <i class="fa-solid fa-link" aria-hidden="true"></i>
            <span>Link landlord</span>
        </button>
        @endif
        @if (auth()->user()?->hasPmPermission('properties.create') || auth()->user()?->hasPmPermission('properties.manage'))
        <button
            type="button"
            class="inline-flex items-center justify-center gap-2 rounded-lg border border-indigo-300 bg-indigo-50 px-3 py-2 text-sm font-semibold text-indigo-800 hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-200"
            data-property-modal-open="showRegisterImportForm" @click="showRegisterImportForm = true"
        >
            <i class="fa-solid fa-file-import" aria-hidden="true"></i>
            <span>Import register</span>
        </button>
        @endif
    </x-slot>

    <x-slot name="modals">
        <div>
        <x-property.modal
            show="showPropertyForm"
            close="showPropertyForm = false"
            name="property-create"
            title="Add property"
            max-width="3xl"
        >
            <form
                method="post"
                action="{{ route('property.properties.store') }}"
                x-data="{
                    showChargeBuilder: @js(count((array) old('charge_templates', [])) > 0),
                    chargeTypeOptions: ['water', 'service', 'garbage', 'other'],
                    charges: (() => {
                        const seed = @js(old('charge_templates', []));
                        if (Array.isArray(seed) && seed.length > 0) return seed;
                        return [];
                    })(),
                    init() {
                        this.charges.forEach((charge) => {
                            const type = String(charge?.charge_type || '').trim().toLowerCase();
                            if (type !== '' && !this.chargeTypeOptions.includes(type)) {
                                this.chargeTypeOptions.push(type);
                            }
                        });
                    },
                    addCharge() {
                        this.showChargeBuilder = true;
                        this.charges.push({ charge_type: 'water', label: '', rate_per_unit: '', fixed_charge: '', notes: '' });
                    },
                    async addChargeType(index) {
                        let raw = '';
                        if (window.Swal) {
                            const result = await window.Swal.fire({
                                title: 'Add charge type',
                                text: 'Examples: internet, security, sewer',
                                input: 'text',
                                inputPlaceholder: 'Enter charge type',
                                showCancelButton: true,
                                confirmButtonText: 'Add',
                                cancelButtonText: 'Cancel',
                                inputValidator: (value) => {
                                    if (!String(value || '').trim()) return 'Charge type is required.';
                                    return null;
                                },
                            });
                            if (!result.isConfirmed) {
                                return;
                            }
                            raw = String(result.value || '').trim();
                        }
                        if (!raw) return;
                        const normalized = String(raw)
                            .trim()
                            .toLowerCase()
                            .replace(/[^a-z0-9]+/g, '_')
                            .replace(/^_+|_+$/g, '');
                        if (!normalized) return;
                        if (!this.chargeTypeOptions.includes(normalized)) {
                            this.chargeTypeOptions.push(normalized);
                        }
                        if (this.charges[index]) {
                            this.charges[index].charge_type = normalized;
                        }
                    },
                    removeCharge(index) {
                        this.charges.splice(index, 1);
                        if (this.charges.length === 0) this.showChargeBuilder = false;
                    }
                }"
                class="space-y-3"
            >
                @csrf
                <div x-data="{ propertyTab: @js($propertyInitialTab), selectPropertyTab(event) { const panel = event.target.closest('[data-property-tab-panel]'); if (panel) this.propertyTab = panel.dataset.propertyTabPanel; } }" @invalid.capture="selectPropertyTab($event)">
                    <div class="mb-3 flex gap-2 overflow-x-auto border-b border-slate-200 dark:border-slate-700" role="tablist" aria-label="Property details">
                        <button type="button" role="tab" @click="propertyTab = 'property'" :aria-selected="propertyTab === 'property'" :class="propertyTab === 'property' ? 'border-blue-600 text-blue-700 dark:text-blue-300' : 'border-transparent text-slate-600 dark:text-slate-300'" class="shrink-0 border-b-2 px-3 py-2 text-sm font-semibold">Property details</button>
                        <button type="button" role="tab" @click="propertyTab = 'collections'" :aria-selected="propertyTab === 'collections'" :class="propertyTab === 'collections' ? 'border-blue-600 text-blue-700 dark:text-blue-300' : 'border-transparent text-slate-600 dark:text-slate-300'" class="shrink-0 border-b-2 px-3 py-2 text-sm font-semibold">Collections &amp; settings</button>
                    </div>
                    <section data-property-tab-panel="property" x-show="propertyTab === 'property'" x-cloak class="space-y-3">
                <h3 class="property-attention-title dark:text-white">Property basics</h3>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Property name <span class="text-rose-600">*</span></label>
                    <input type="text" name="name" value="{{ old('name') }}" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    @error('name')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Property type</label>
                        <select name="category" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                            <option value="">Select type…</option>
                            @foreach (['residential' => 'Residential', 'commercial' => 'Commercial', 'mixed' => 'Mixed use', 'industrial' => 'Industrial', 'land' => 'Land'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('category') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('category')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">City</label>
                        <input type="text" name="city" list="kenya-cities-property-create" value="{{ old('city') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Town / city" />
                        <datalist id="kenya-cities-property-create">@foreach (config('kenya.cities', []) as $city)<option value="{{ $city }}">@endforeach</datalist>
                        @error('city')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Primary landlord / owner <span class="text-slate-400">(optional)</span></label>
                    <x-property.quick-create-select
                        name="landlord_user_id"
                        select-id="property-create-landlord-select"
                        :options="collect($landlordUsers ?? [])->map(fn($u) => ['value' => $u->id, 'label' => $u->name.' ('.($u->email ?: ($u->phone ?: 'no contact')).')', 'selected' => (string) old('landlord_user_id') === (string) $u->id])->all()"
                        :create="\App\Support\Property\PmLandlordQuickCreateFields::config()"
                    />
                    @error('landlord_user_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Address <span class="text-slate-400">(optional)</span></label>
                        <input type="text" name="address_line" value="{{ old('address_line') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Building or street address" />
                        @error('address_line')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Field officer <span class="text-slate-400">(optional)</span></label>
                        <select name="field_officer_id" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                            <option value="">Unassigned</option>
                            @foreach (($fieldOfficers ?? []) as $officer)
                                <option value="{{ $officer['id'] }}" @selected((string) old('field_officer_id') === (string) $officer['id'])>{{ $officer['label'] }}</option>
                            @endforeach
                        </select>
                        @error('field_officer_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>
                    </section>
                    <section data-property-tab-panel="collections" x-show="propertyTab === 'collections'" x-cloak class="space-y-3">
                @if ($canManagePropertyCollectionRouting ?? false)
                <div class="rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50/70 dark:bg-slate-900/40 p-3">
                    <h4 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Collection routing <span class="font-normal text-slate-500">(optional)</span></h4>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Paybill / till number</label>
                            <input type="text" name="collection_paybill_number" value="{{ old('collection_paybill_number') }}" maxlength="64" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="e.g. 247247" />
                            @error('collection_paybill_number')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                        @if (collect($bankAccountsForProperty ?? [])->isNotEmpty())
                        <div>
                            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Bank / cash account</label>
                            <select name="collection_bank_account_id" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                                <option value="">Use configured default</option>
                                @foreach ($bankAccountsForProperty as $account)
                                    <option value="{{ $account->id }}" @selected((string) old('collection_bank_account_id') === (string) $account->id)>{{ $account->code }} · {{ $account->name }}</option>
                                @endforeach
                            </select>
                            @error('collection_bank_account_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                        @endif
                    </div>
                </div>
                @endif
                <details class="rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50/70 dark:bg-slate-900/40 p-3">
                    <summary class="cursor-pointer text-sm font-semibold text-slate-700 dark:text-slate-200">Additional property settings</summary>
                    <div class="mt-3">
                        <div class="mb-4 grid gap-3 sm:grid-cols-2">
                            @unless (auth()->user()?->isSelfManagedLandlordWorkspace())
                                <div>
                                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Commission override %</label>
                                    <input type="number" name="commission_percent" value="{{ old('commission_percent') }}" min="0" max="100" step="0.01" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Blank uses system default" />
                                    @error('commission_percent')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                                </div>
                            @endunless
                            <div>
                                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Rent due day</label>
                                <input type="number" name="rent_due_day" value="{{ old('rent_due_day') }}" min="1" max="31" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Blank uses system default" />
                                @error('rent_due_day')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        @include('property.agent.properties.partials.property_record_fields', ['includeListingFields' => false, 'includeBuildingMetrics' => false, 'includeCategory' => false])
                    </div>
                <div class="rounded-xl border border-slate-200 dark:border-slate-600 bg-slate-50/70 dark:bg-slate-900/40 p-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p class="text-xs font-semibold text-slate-700 dark:text-slate-200">Utility charge templates (optional)</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">If this property has bills (e.g. water), tap <span class="font-medium">Add charge</span>.</p>
                        </div>
                        <button type="button" @click="addCharge()" class="rounded-lg border border-slate-300 dark:border-slate-500 bg-white dark:bg-gray-900 px-3 py-1.5 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-gray-800">Add charge</button>
                    </div>

                    <div x-show="showChargeBuilder" x-cloak class="mt-3 space-y-3">
                        <template x-for="(charge, index) in charges" :key="index">
                            <div class="rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 p-3 space-y-2">
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <div>
                                        <div class="flex items-center justify-between gap-2">
                                            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">
                                                Charge type <span class="text-red-600" aria-hidden="true">*</span>
                                            </label>
                                            <button type="button" @click="addChargeType(index)" class="rounded border border-slate-300 px-2 py-0.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">+</button>
                                        </div>
                                        <select :name="`charge_templates[${index}][charge_type]`" x-model="charge.charge_type" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                                            <template x-for="type in chargeTypeOptions" :key="`charge-type-${type}`">
                                                <option :value="type" x-text="type.charAt(0).toUpperCase() + type.slice(1).replace(/_/g, ' ')"></option>
                                            </template>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Label</label>
                                        <input :name="`charge_templates[${index}][label]`" x-model="charge.label" type="text" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="e.g. Water bill" />
                                    </div>
                                </div>
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <div>
                                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Rate / unit</label>
                                        <input :name="`charge_templates[${index}][rate_per_unit]`" x-model="charge.rate_per_unit" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="0.00" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Fixed charge</label>
                                        <input :name="`charge_templates[${index}][fixed_charge]`" x-model="charge.fixed_charge" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="0.00" />
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <input :name="`charge_templates[${index}][notes]`" x-model="charge.notes" type="text" class="flex-1 min-w-[12rem] rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Optional notes" />
                                    <button type="button" @click="removeCharge(index)" class="rounded-lg border border-rose-300 px-3 py-1.5 text-xs font-medium text-rose-700 hover:bg-rose-50">Remove</button>
                                </div>
                            </div>
                        </template>
                    </div>
                    @error('charge_templates')<p class="text-xs text-red-600 mt-2">{{ $message }}</p>@enderror
                </div>
                </details>
                @include('property.agent.settings.system_setup.partials.record_custom_fields', ['module' => 'property_onboarding'])
                    </section>
                </div>
                <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Save property</button>
            </form>
        </x-property.modal>

        <x-property.modal
            show="showLinkLandlordForm"
            close="showLinkLandlordForm = false"
            name="link-landlord"
            title="Link landlord to property"
            max-width="3xl"
        >
            <form
                id="link-landlord-form"
                method="post"
                action="{{ route('property.properties.landlords.attach') }}"
                data-turbo-frame="property-main"
                data-turbo="false"
                class="space-y-3 scroll-mt-24"
                x-data="{
                    showNewLandlord: false,
                    creating: false,
                    onboardUrl: '{{ route('property.landlords.onboard_json') }}',
                    async createLandlord() {
                        const name = (document.getElementById('new-landlord-name')?.value || '').trim();
                        const email = (document.getElementById('new-landlord-email')?.value || '').trim();
                        const phone = (document.getElementById('new-landlord-phone')?.value || '').trim();
                        if (!name || (!email && !phone)) {
                            Swal.fire({ icon: 'warning', title: 'Missing fields', text: 'Name and at least one of email or phone are required.' });
                            return;
                        }
                        this.creating = true;
                        try {
                            const token = document.querySelector('#link-landlord-form input[name=_token]')?.value;
                            const res = await fetch(this.onboardUrl, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': token || ''
                                },
                                body: JSON.stringify({ name, email: email || null, phone: phone || null })
                            });
                            const data = await res.json().catch(() => ({}));
                            if (!res.ok || !data.ok) {
                                const msg = (data && (data.message || data.error)) ? (data.message || data.error) : 'Could not create landlord.';
                                Swal.fire({ icon: 'error', title: 'Error', text: msg });
                                return;
                            }
                            const u = data.user;
                            const sel = document.getElementById('landlord-user-select');
                            if (sel && u && u.id) {
                                const opt = document.createElement('option');
                                opt.value = String(u.id);
                                opt.textContent = u.label || `${u.name} (${u.email || u.phone || u.id})`;
                                sel.appendChild(opt);
                                sel.value = String(u.id);
                            }
                            if (window.Swal) Swal.fire({ icon: 'success', title: 'Landlord created', text: data.message || 'Created.', timer: 1800, showConfirmButton: false });
                            this.showNewLandlord = false;
                        } catch (e) {
                            Swal.fire({ icon: 'error', title: 'Error', text: 'Network/server error while creating landlord.' });
                        } finally {
                            this.creating = false;
                        }
                    }
                }"
            >
                <div class="mb-1 flex items-center justify-between gap-3">
                    <h3 class="property-attention-title dark:text-white">Link Landlord User</h3>
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        @click="showLinkLandlordForm = false"
                    >
                        <i class="fa-solid fa-eye-slash" aria-hidden="true"></i>
                        Hide
                    </button>
                </div>
                @csrf
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Property</label>
                    <x-property.quick-create-select
                        name="property_id"
                        :required="true"
                        :options="collect($linkableProperties ?? [])->map(fn($p) => ['value' => $p->id, 'label' => $p->name, 'selected' => (string) old('property_id', request('property_id')) === (string) $p->id])->all()"
                        :create="\App\Support\Property\PmPropertyQuickCreateFields::config($fieldOfficers ?? [])"
                    />
                    @error('property_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    @if (collect($linkableProperties ?? [])->isEmpty())
                        <p class="text-xs text-amber-700 mt-1">All properties are already linked to landlord users.</p>
                    @endif
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Landlord user</label>
                    <x-property.quick-create-select
                        name="user_id"
                        :required="true"
                        select-id="landlord-user-select"
                        :options="collect($landlordUsers)->map(fn($u) => ['value' => $u->id, 'label' => $u->name.' ('.($u->email ?: ($u->phone ?: 'no contact')).')', 'selected' => (string) old('user_id') === (string) $u->id])->all()"
                        :create="\App\Support\Property\PmLandlordQuickCreateFields::config()"
                    />
                    @error('user_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Ownership % (this link)</label>
                    <input type="number" name="ownership_percent" value="{{ old('ownership_percent', '100') }}" min="0" max="100" step="0.01" class="mt-1 w-full max-w-xs rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                    @error('ownership_percent')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Co-owners on the same property cannot exceed 100% in total.</p>
                </div>
                @include('property.agent.properties.partials.agreed_pay_fields')
                <button type="submit" class="rounded-xl border border-slate-300 dark:border-slate-600 px-4 py-2 text-sm font-medium text-slate-800 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/80">Attach</button>

            </form>
        </x-property.modal>

        <x-property.modal
            show="showRegisterImportForm"
            close="showRegisterImportForm = false"
            name="property-register-import"
            title="Import property register"
            max-width="2xl"
        >
            @include('property.agent.properties.partials.register_import_form', [
                'expectedColumns' => $expectedColumns ?? [],
                'lastImportStats' => $lastImportStats ?? null,
                'lastImportWarnings' => $lastImportWarnings ?? [],
                'lastImportErrors' => $lastImportErrors ?? [],
            ])
        </x-property.modal>
        </div>
    </x-slot>

    <x-slot name="toolbar">
        @include('property.agent.partials.filter_toolbars.properties_list', [
            'filters' => $filters,
            'cities' => $cities ?? [],
        ])
    </x-slot>
    <x-slot name="footer">
        @isset($properties)
            <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-600 dark:text-slate-300">
                    Showing {{ $properties->firstItem() ?? 0 }}–{{ $properties->lastItem() ?? 0 }} of {{ $properties->total() }} propert{{ $properties->total() === 1 ? 'y' : 'ies' }}
                </p>
                <div>
                    {{ $properties->links() }}
                </div>
            </div>
        @endisset
    </x-slot>
</x-property.workspace>
