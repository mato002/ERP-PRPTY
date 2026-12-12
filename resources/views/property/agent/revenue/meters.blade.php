<x-property.workspace title="Utility meters" subtitle="Register meters and manage their dated unit assignments." back-route="property.revenue.utilities" :show-search="false" :stats="[]" :columns="[]">
    <x-slot name="above">
        @if(session('success'))<div class="mb-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="mb-4 rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $errors->first() }}</div>@endif
        <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)]">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-4 text-lg font-semibold">Register meter</h2>
                <form method="post" action="{{ route('property.revenue.meters.store') }}" class="grid gap-3 sm:grid-cols-2">@csrf
                    <label class="text-sm">Property<select required name="property_id" class="mt-1 w-full rounded-lg border-slate-300">@foreach($properties as $property)<option value="{{ $property->id }}">{{ $property->name }}</option>@endforeach</select></label>
                    <label class="text-sm">Serial / account number<input required name="serial_number" maxlength="100" class="mt-1 w-full rounded-lg border-slate-300"></label>
                    <label class="text-sm">Utility<select name="utility_type" class="mt-1 w-full rounded-lg border-slate-300"><option value="water">Water</option><option value="electricity">Electricity</option><option value="gas">Gas</option><option value="other">Other</option></select></label>
                    <label class="text-sm">Meter type<select name="meter_type" class="mt-1 w-full rounded-lg border-slate-300"><option value="sub_meter">Unit sub-meter</option><option value="main_bulk">Main / bulk meter</option><option value="prepaid">Prepaid / token account</option><option value="postpaid">Postpaid account</option></select></label>
                    <label class="text-sm">Status<select name="status" class="mt-1 w-full rounded-lg border-slate-300"><option value="active">Active</option><option value="faulty">Faulty</option><option value="disconnected">Disconnected</option><option value="retired">Retired</option></select></label>
                    <label class="text-sm">Main meter<select name="parent_meter_id" class="mt-1 w-full rounded-lg border-slate-300"><option value="">No parent</option>@foreach($meters->where('meter_type','main_bulk') as $parent)<option value="{{ $parent->id }}">{{ $parent->property->name }} · {{ $parent->serial_number }} ({{ ucfirst($parent->utility_type) }})</option>@endforeach</select></label>
                    <label class="text-sm">Rate per unit (KES)<input type="number" name="rate_per_unit" min="0" step="0.01" class="mt-1 w-full rounded-lg border-slate-300"></label>
                    <label class="text-sm">Fixed charge (KES)<input type="number" name="fixed_charge" min="0" step="0.01" value="0" class="mt-1 w-full rounded-lg border-slate-300"></label>
                    <label class="text-sm">Opening reading<input type="number" name="opening_reading" min="0" step="0.001" value="0" class="mt-1 w-full rounded-lg border-slate-300"></label>
                    <label class="text-sm">Unit of measure<input name="unit_of_measure" maxlength="24" placeholder="m³, kWh" class="mt-1 w-full rounded-lg border-slate-300"></label>
                    <label class="text-sm sm:col-span-2">Assign to unit (optional)<select name="property_unit_id" class="mt-1 w-full rounded-lg border-slate-300"><option value="">Do not assign</option>@foreach($units as $unit)<option value="{{ $unit->id }}">{{ $unit->property->name }} · {{ $unit->label }}</option>@endforeach</select></label>
                    <label class="text-sm">Assigned from<input type="date" name="assigned_at" value="{{ today()->toDateString() }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                    <label class="text-sm sm:col-span-2">Notes<input name="notes" maxlength="1000" class="mt-1 w-full rounded-lg border-slate-300"></label>
                    <button class="rounded-lg bg-emerald-700 px-4 py-2 font-semibold text-white sm:col-span-2">Register meter</button>
                </form>
            </section>
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-4 text-lg font-semibold">Meter register and assignments</h2>
                <div class="overflow-x-auto"><table class="min-w-full text-left text-sm"><thead><tr class="border-b text-xs uppercase text-slate-500"><th class="p-2">Meter</th><th class="p-2">Property / parent</th><th class="p-2">Type</th><th class="p-2">Rate</th><th class="p-2">Assignment</th><th class="p-2">Status</th></tr></thead><tbody>
                    @forelse($meters as $meter)@php($latest = $meter->readings->first())<tr class="border-b"><td class="p-2 font-semibold">{{ $meter->serial_number }}<div class="text-xs font-normal text-slate-500">{{ ucfirst(str_replace('_',' ',$meter->meter_type)) }}</div></td><td class="p-2">{{ $meter->property->name }}@if($meter->parent)<div class="text-xs text-slate-500">Main meter: {{ $meter->parent->serial_number }}</div>@endif</td><td class="p-2">{{ ucfirst($meter->utility_type) }}</td><td class="p-2">{{ $meter->rate_per_unit === null ? '—' : 'KES '.number_format((float)$meter->rate_per_unit,2) }}</td><td class="p-2">@forelse($meter->assignments as $assignment)<div>{{ $assignment->unit->label }} · {{ $assignment->assigned_at->format('d/m/Y') }} – {{ $assignment->unassigned_at?->format('d/m/Y') ?? 'Current' }}@if($assignment->closing_reading !== null)<span class="text-xs text-slate-500"> · closed at {{ number_format((float)$assignment->closing_reading,3) }}</span>@endif</div>@empty—@endforelse</td><td class="p-2">{{ ucfirst($meter->status) }}@if($latest)<div class="text-xs text-slate-500">Latest: {{ number_format((float)$latest->reading,3) }} · {{ $latest->reading_date->format('d/m/Y') }}</div>@endif</td></tr>@empty<tr><td colspan="6" class="p-8 text-center text-slate-500">No meters registered.</td></tr>@endforelse
                </tbody></table></div>
            </section>
        </div>
        <section class="mt-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-4 text-lg font-semibold">Assign or replace a unit meter</h2>
            <form method="post" action="{{ route('property.revenue.meters.assign') }}" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">@csrf
                <label class="text-sm">Active meter / account<select required name="utility_meter_id" class="mt-1 w-full rounded-lg border-slate-300">@foreach($meters->whereIn('meter_type',['sub_meter','prepaid','postpaid'])->where('status','active') as $meter)<option value="{{ $meter->id }}">{{ $meter->property->name }} · {{ ucfirst($meter->utility_type) }} · {{ $meter->serial_number }}</option>@endforeach</select></label>
                <label class="text-sm">Unit<select required name="property_unit_id" class="mt-1 w-full rounded-lg border-slate-300">@foreach($units as $unit)<option value="{{ $unit->id }}">{{ $unit->property->name }} · {{ $unit->label }}</option>@endforeach</select></label>
                <label class="text-sm">Assigned from<input required type="date" name="assigned_at" value="{{ today()->toDateString() }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <label class="text-sm">New meter opening reading<input required type="number" min="0" step="0.001" name="opening_reading" value="0" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <label class="text-sm">Old meter closing reading<input type="number" min="0" step="0.001" name="previous_closing_reading" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <button class="rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white xl:col-span-5" data-swal-confirm="Assign this meter and close the unit’s current meter assignment?">Assign meter</button>
            </form>
        </section>
        <section class="mt-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-3 text-lg font-semibold">Record meter reading</h2>
            <form method="post" action="{{ route('property.revenue.meters.readings.store') }}" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">@csrf
                <label class="text-sm">Meter<select required name="utility_meter_id" class="mt-1 w-full rounded-lg border-slate-300">@foreach($meters->where('status','active') as $meter)<option value="{{ $meter->id }}">{{ $meter->property->name }} · {{ ucfirst($meter->utility_type) }} · {{ $meter->serial_number }} ({{ ucfirst(str_replace('_',' ',$meter->meter_type)) }})</option>@endforeach</select></label>
                <label class="text-sm">Reading date<input required type="date" name="reading_date" value="{{ today()->toDateString() }}" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <label class="text-sm">Reading<input required type="number" min="0" step="0.001" name="reading" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <label class="text-sm">Notes<input name="notes" maxlength="1000" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <button class="rounded-lg bg-emerald-700 px-4 py-2 font-semibold text-white sm:col-span-2 xl:col-span-4">Save main meter reading</button>
            </form>
            <div class="mt-4 overflow-x-auto"><table class="min-w-full text-left text-sm"><thead><tr class="border-b text-xs uppercase text-slate-500"><th class="p-2">Main meter</th><th class="p-2">Main consumption</th><th class="p-2">Sub-meter consumption</th><th class="p-2">Difference</th></tr></thead><tbody>
                @foreach($meters->where('meter_type','main_bulk') as $meter)
                    @php($latest = $meter->readings->first())
                    @php($previous = $latest ? $meter->readings->skip(1)->first() : null)
                    @php($mainUse = $latest && $previous ? (float)$latest->reading - (float)$previous->reading : null)
                    @php($subUse = $meter->children->sum(function($child) { $r = $child->readings; return $r->count() > 1 ? (float)$r->first()->reading - (float)$r->skip(1)->first()->reading : 0; }))
                    <tr class="border-b"><td class="p-2">{{ $meter->serial_number }} · {{ $meter->property->name }}</td><td class="p-2">{{ $mainUse === null ? 'Need two readings' : number_format($mainUse,3) }}</td><td class="p-2">{{ number_format($subUse,3) }}</td><td class="p-2">{{ $mainUse === null ? '—' : number_format($mainUse - $subUse,3) }}</td></tr>
                @endforeach
            </tbody></table></div>
        </section>
    </x-slot>
</x-property.workspace>
