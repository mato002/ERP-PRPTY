@php
    $showMeterRegister = $errors->has('serial_number') || $errors->has('utility_type') || $errors->has('meter_type') || $errors->has('status') || $errors->has('parent_meter_id') || $errors->has('rate_per_unit') || $errors->has('fixed_charge') || $errors->has('opening_reading') || $errors->has('unit_of_measure');
    $showMeterAssignment = $errors->has('utility_meter_id') || $errors->has('property_unit_id') || $errors->has('assigned_at') || $errors->has('previous_closing_reading');
    $showMainMeterReading = $errors->has('main_utility_meter_id') || $errors->has('reading_date') || $errors->has('reading');
@endphp
<x-property.workspace title="Utility meters" subtitle="Meters, account numbers and assignment history." back-route="property.revenue.utilities" :show-search="false" :stats="[]" :columns="[]">
    <x-slot name="pageModalsAttributes" x-data="{ ...{!! \Illuminate\Support\Js::from(['showMeterRegister' => $showMeterRegister, 'showMeterAssignment' => $showMeterAssignment, 'showMainMeterReading' => $showMainMeterReading, 'showBulkMeterSetup' => $errors->has('rows') || collect($errors->keys())->contains(fn ($key) => str_starts_with((string) $key, 'rows.')) || collect($errors->keys())->intersect(['bulk_property_id','bulk_utility_type','bulk_parent_meter_id','bulk_rate_per_unit','bulk_fixed_charge','bulk_unit_of_measure','bulk_assigned_at'])->isNotEmpty()]) !!}, bulkPropertyId: {!! \Illuminate\Support\Js::from((int) old('bulk_property_id', 0)) !!}, bulkUtilityType: {!! \Illuminate\Support\Js::from((string) old('bulk_utility_type', 'water')) !!}, bulkOldRows: {!! \Illuminate\Support\Js::from(old('rows', [])) !!}, bulkUnits: {!! \Illuminate\Support\Js::from($units->map(fn ($unit) => ['id' => (int) $unit->id, 'property_id' => (int) $unit->property_id, 'label' => $unit->label])->values()) !!}, bulkMeters: {!! \Illuminate\Support\Js::from($bulkMeterOptions) !!}, assignedUnitIdsByUtility: {!! \Illuminate\Support\Js::from($assignedUnitIdsByUtility) !!}, assignedMeterIds: {!! \Illuminate\Support\Js::from($assignedMeterIds) !!}, bulkSetupUnits() { const assigned = (this.assignedUnitIdsByUtility[this.bulkUtilityType] || []).map(Number); return this.bulkUnits.filter(unit => Number(unit.property_id) === Number(this.bulkPropertyId) && !assigned.includes(Number(unit.id))); }, bulkAvailableMeters() { const used = this.assignedMeterIds.map(Number); return this.bulkMeters.filter(meter => Number(meter.property_id) === Number(this.bulkPropertyId) && meter.utility_type === this.bulkUtilityType && ['sub_meter','prepaid','postpaid'].includes(meter.meter_type) && meter.status === 'active' && !used.includes(Number(meter.id))); }, bulkMainMeters() { return this.bulkMeters.filter(meter => Number(meter.property_id) === Number(this.bulkPropertyId) && meter.utility_type === this.bulkUtilityType && meter.meter_type === 'main_bulk' && meter.status === 'active'); } }"></x-slot>
    <x-slot name="above">
        @if(session('success'))<div class="mb-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="mb-4 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errors->first() }}</div>@endif
        <div class="mb-4 flex flex-wrap justify-end gap-2">
            <button type="button" @click="showMeterRegister = true" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Register meter</button>
            <button type="button" @click="showBulkMeterSetup = true" class="rounded-lg border border-emerald-700 bg-white px-4 py-2 text-sm font-semibold text-emerald-800">Bulk setup / assign</button>
            <button type="button" @click="showMeterAssignment = true" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800">Assign / replace meter</button>
            @if($meters->where('meter_type','main_bulk')->isNotEmpty())<button type="button" @click="showMainMeterReading = true" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800">Record main meter reading</button>@endif
            <a href="{{ route('property.revenue.utilities', ['ops_tab' => 'readings']) }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800">Record readings</a>
        </div>
        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="overflow-x-auto"><table class="min-w-full text-left text-sm"><thead><tr class="border-b text-xs uppercase text-slate-500"><th class="p-2">Meter / account</th><th class="p-2">Property / parent</th><th class="p-2">Utility / type</th><th class="p-2">Rate</th><th class="p-2">Assignment history</th><th class="p-2">Status / latest reading</th></tr></thead><tbody>
                @forelse($meters as $meter)@php($latest = $meter->readings->first())<tr class="border-b align-top"><td class="p-2 font-semibold">{{ $meter->serial_number }}<div class="text-xs font-normal text-slate-500">{{ ucfirst(str_replace('_',' ',$meter->meter_type)) }}</div></td><td class="p-2">{{ $meter->property->name }}@if($meter->parent)<div class="text-xs text-slate-500">Main meter: {{ $meter->parent->serial_number }}</div>@endif</td><td class="p-2">{{ ucfirst($meter->utility_type) }} · {{ $meter->unit_of_measure ?: 'units' }}</td><td class="p-2">{{ $meter->rate_per_unit === null ? '—' : 'KES '.number_format((float)$meter->rate_per_unit,2) }}@if((float)$meter->fixed_charge > 0)<div class="text-xs text-slate-500">+ KES {{ number_format((float)$meter->fixed_charge,2) }} fixed</div>@endif</td><td class="p-2">@forelse($meter->assignments as $assignment)<div>{{ $assignment->unit->label }} · {{ $assignment->assigned_at->format('d/m/Y') }} – {{ $assignment->unassigned_at?->format('d/m/Y') ?? 'Current' }}@if($assignment->closing_reading !== null)<span class="text-xs text-slate-500"> · close {{ number_format((float)$assignment->closing_reading,3) }}</span>@endif</div>@empty—@endforelse</td><td class="p-2">{{ ucfirst($meter->status) }}@if($latest)<div class="text-xs text-slate-500">{{ number_format((float)$latest->reading,3) }} · {{ $latest->reading_date->format('d/m/Y') }}</div>@endif</td></tr>@empty<tr><td colspan="6" class="p-8 text-center text-slate-500">No meters registered.</td></tr>@endforelse
            </tbody></table></div>
        </section>
        @if($meters->where('meter_type','main_bulk')->isNotEmpty())
            <section class="mt-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"><h2 class="mb-3 font-semibold">Main meter reconciliation</h2><div class="overflow-x-auto"><table class="min-w-full text-left text-sm"><thead><tr class="border-b text-xs uppercase text-slate-500"><th class="p-2">Main meter</th><th class="p-2">Main consumption</th><th class="p-2">Sub-meter consumption</th><th class="p-2">Difference</th></tr></thead><tbody>
                @foreach($meters->where('meter_type','main_bulk') as $meter)
                    @php($latest = $meter->readings->first()) @php($previous = $latest ? $meter->readings->skip(1)->first() : null) @php($mainUse = $latest && $previous ? (float)$latest->reading - (float)$previous->reading : null)
                    @php($subUse = $meter->children->sum(function($child) { $r = $child->readings; return $r->count() > 1 ? (float)$r->first()->reading - (float)$r->skip(1)->first()->reading : 0; }))
                    <tr class="border-b"><td class="p-2">{{ $meter->property->name }} · {{ $meter->serial_number }}</td><td class="p-2">{{ $mainUse === null ? 'Need two readings' : number_format($mainUse,3) }}</td><td class="p-2">{{ number_format($subUse,3) }}</td><td class="p-2">{{ $mainUse === null ? '—' : number_format($mainUse - $subUse,3) }}</td></tr>
                @endforeach
            </tbody></table></div></section>
        @endif
    </x-slot>
    <x-slot name="modals">
        <x-property.modal show="showBulkMeterSetup" close="showBulkMeterSetup = false" name="utility-meter-bulk-setup" title="Bulk meter setup / assignment" max-width="full">
            <form method="post" action="{{ route('property.revenue.meters.bulk_setup') }}" class="space-y-4">@csrf
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <label class="text-sm">Property *<select required name="bulk_property_id" x-model.number="bulkPropertyId" class="mt-1 w-full rounded-lg border-slate-300"><option value="0">Select property...</option>@foreach($properties as $property)<option value="{{ $property->id }}">{{ $property->name }}</option>@endforeach</select></label>
                    <label class="text-sm">Utility *<select required name="bulk_utility_type" x-model="bulkUtilityType" class="mt-1 w-full rounded-lg border-slate-300"><option value="water">Water</option><option value="electricity">Electricity</option><option value="gas">Gas</option><option value="other">Other</option></select></label>
                    <label class="text-sm">Main meter<select name="bulk_parent_meter_id" class="mt-1 w-full rounded-lg border-slate-300"><option value="">No parent</option><template x-for="meter in bulkMainMeters()" :key="'bulk-parent-' + meter.id"><option :value="meter.id" x-text="meter.serial_number"></option></template></select></label>
                    <label class="text-sm">Assigned date *<input required type="date" name="bulk_assigned_at" value="{{ old('bulk_assigned_at',today()->toDateString()) }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                    <label class="text-sm">Rate per unit (KES)<input type="number" min="0" step="0.01" name="bulk_rate_per_unit" value="{{ old('bulk_rate_per_unit') }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                    <label class="text-sm">Fixed charge (KES)<input type="number" min="0" step="0.01" name="bulk_fixed_charge" value="{{ old('bulk_fixed_charge',0) }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                    <label class="text-sm">Unit of measure<input name="bulk_unit_of_measure" maxlength="24" value="{{ old('bulk_unit_of_measure') }}" placeholder="m³, kWh" class="mt-1 w-full rounded-lg border-slate-300"></label>
                </div>
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="min-w-full text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="p-2">Unit</th><th class="p-2">Existing unassigned meter</th><th class="p-2">New serial / account number</th><th class="p-2">Opening reading</th></tr></thead>
                        <tbody>
                            <template x-for="unit in bulkSetupUnits()" :key="'bulk-unit-' + unit.id">
                                <tr class="border-t">
                                    <td class="whitespace-nowrap p-2 font-medium" x-text="unit.label"></td>
                                    <td class="p-2"><select :name="`rows[${unit.id}][meter_id]`" :value="bulkOldRows?.[unit.id]?.meter_id || ''" class="w-full rounded-lg border-slate-300"><option value="">Create new meter</option><template x-for="meter in bulkAvailableMeters()" :key="'bulk-meter-' + meter.id"><option :value="meter.id" x-text="meter.serial_number"></option></template></select></td>
                                    <td class="p-2"><input :name="`rows[${unit.id}][serial_number]`" :value="bulkOldRows?.[unit.id]?.serial_number || ''" maxlength="100" placeholder="Leave blank to skip" class="w-full rounded-lg border-slate-300"></td>
                                    <td class="p-2"><input type="number" min="0" step="0.001" :name="`rows[${unit.id}][opening_reading]`" :value="bulkOldRows?.[unit.id]?.opening_reading ?? '0'" class="w-32 rounded-lg border-slate-300"></td>
                                </tr>
                            </template>
                            <tr x-show="bulkPropertyId && bulkSetupUnits().length === 0"><td colspan="4" class="p-5 text-center text-slate-500">No unassigned units for this utility.</td></tr>
                            <tr x-show="!bulkPropertyId"><td colspan="4" class="p-5 text-center text-slate-500">Choose a property to load its unassigned units.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="flex justify-end"><button class="rounded-lg bg-emerald-700 px-5 py-2 font-semibold text-white" data-swal-confirm="Create meters and assign them to the selected units?">Save meter setup</button></div>
            </form>
        </x-property.modal>
        <x-property.modal show="showMeterRegister" close="showMeterRegister = false" name="utility-meter-register" title="Register meter" max-width="3xl">
            <form method="post" action="{{ route('property.revenue.meters.store') }}" class="grid gap-3 sm:grid-cols-2">@csrf
                <label class="text-sm">Property *<select required name="property_id" class="mt-1 w-full rounded-lg border-slate-300">@foreach($properties as $property)<option value="{{ $property->id }}" @selected(old('property_id') == $property->id)>{{ $property->name }}</option>@endforeach</select></label>
                <label class="text-sm">Serial / account number *<input required name="serial_number" maxlength="100" value="{{ old('serial_number') }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <label class="text-sm">Utility<select name="utility_type" class="mt-1 w-full rounded-lg border-slate-300"><option value="water">Water</option><option value="electricity">Electricity</option><option value="gas">Gas</option><option value="other">Other</option></select></label>
                <label class="text-sm">Meter type<select name="meter_type" class="mt-1 w-full rounded-lg border-slate-300"><option value="sub_meter">Unit sub-meter</option><option value="main_bulk">Main / bulk meter</option><option value="prepaid">Prepaid / token account</option><option value="postpaid">Postpaid account</option></select></label>
                <label class="text-sm">Status<select name="status" class="mt-1 w-full rounded-lg border-slate-300"><option value="active">Active</option><option value="faulty">Faulty</option><option value="disconnected">Disconnected</option><option value="retired">Retired</option></select></label>
                <label class="text-sm">Main meter<select name="parent_meter_id" class="mt-1 w-full rounded-lg border-slate-300"><option value="">No parent</option>@foreach($meters->where('meter_type','main_bulk') as $parent)<option value="{{ $parent->id }}">{{ $parent->property->name }} · {{ $parent->serial_number }}</option>@endforeach</select></label>
                <label class="text-sm">Rate per unit (KES)<input type="number" name="rate_per_unit" min="0" step="0.01" value="{{ old('rate_per_unit') }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <label class="text-sm">Fixed charge (KES)<input type="number" name="fixed_charge" min="0" step="0.01" value="{{ old('fixed_charge',0) }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <label class="text-sm">Opening reading<input type="number" name="opening_reading" min="0" step="0.001" value="{{ old('opening_reading',0) }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <label class="text-sm">Unit of measure<input name="unit_of_measure" maxlength="24" value="{{ old('unit_of_measure') }}" placeholder="m³, kWh" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <label class="text-sm sm:col-span-2">Notes<input name="notes" maxlength="1000" value="{{ old('notes') }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <button class="rounded-lg bg-emerald-700 px-4 py-2 font-semibold text-white sm:col-span-2">Register meter</button>
            </form>
        </x-property.modal>
        <x-property.modal show="showMeterAssignment" close="showMeterAssignment = false" name="utility-meter-assign" title="Assign or replace meter" max-width="3xl">
            <form method="post" action="{{ route('property.revenue.meters.assign') }}" class="grid gap-3 sm:grid-cols-2">@csrf
                <label class="text-sm">Active meter / account<select required name="utility_meter_id" class="mt-1 w-full rounded-lg border-slate-300"><option value="">Select meter...</option>@foreach($meters->whereIn('meter_type',['sub_meter','prepaid','postpaid'])->where('status','active') as $meter)<option value="{{ $meter->id }}" @selected(old('utility_meter_id') == $meter->id)>{{ $meter->property->name }} · {{ ucfirst($meter->utility_type) }} · {{ $meter->serial_number }}</option>@endforeach</select></label>
                <label class="text-sm">Unit<select required name="property_unit_id" class="mt-1 w-full rounded-lg border-slate-300"><option value="">Select unit...</option>@foreach($units as $unit)<option value="{{ $unit->id }}" @selected(old('property_unit_id') == $unit->id)>{{ $unit->property->name }} · {{ $unit->label }}</option>@endforeach</select></label>
                <label class="text-sm">Assigned from<input required type="date" name="assigned_at" value="{{ old('assigned_at',today()->toDateString()) }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <label class="text-sm">New meter opening reading<input required type="number" min="0" step="0.001" name="opening_reading" value="{{ old('opening_reading',0) }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <label class="text-sm sm:col-span-2">Old meter closing reading<input type="number" min="0" step="0.001" name="previous_closing_reading" value="{{ old('previous_closing_reading') }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <button class="rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white sm:col-span-2" data-swal-confirm="Assign this meter and close the unit’s current meter assignment?">Assign meter</button>
            </form>
        </x-property.modal>
        <x-property.modal show="showMainMeterReading" close="showMainMeterReading = false" name="utility-main-meter-reading" title="Record main meter reading" max-width="2xl">
            <form method="post" action="{{ route('property.revenue.meters.main_readings.store') }}" class="grid gap-3 sm:grid-cols-2">@csrf
                <label class="text-sm sm:col-span-2">Main / bulk meter<select required name="main_utility_meter_id" class="mt-1 w-full rounded-lg border-slate-300"><option value="">Select main meter...</option>@foreach($meters->where('meter_type','main_bulk')->where('status','active') as $meter)<option value="{{ $meter->id }}" @selected(old('main_utility_meter_id') == $meter->id)>{{ $meter->property->name }} · {{ ucfirst($meter->utility_type) }} · {{ $meter->serial_number }}</option>@endforeach</select></label>
                <label class="text-sm">Reading date<input required type="date" name="reading_date" value="{{ old('reading_date',today()->toDateString()) }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <label class="text-sm">Reading<input required type="number" min="0" step="0.001" name="reading" value="{{ old('reading') }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <label class="text-sm sm:col-span-2">Notes<input name="notes" maxlength="1000" value="{{ old('notes') }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <button class="rounded-lg bg-emerald-700 px-4 py-2 font-semibold text-white sm:col-span-2">Save main reading</button>
            </form>
        </x-property.modal>
    </x-slot>
</x-property.workspace>
