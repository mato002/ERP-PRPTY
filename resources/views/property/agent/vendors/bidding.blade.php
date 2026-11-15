<x-property.workspace
    title="Job bidding"
    subtitle="Issue scoped RFQs to shortlisted vendors — attach photos, access window, and deadline."
    back-route="property.vendors.index"
    :stats="$stats"
    :columns="$columns"
    :table-rows="$tableRows"
    empty-title="No bidding events"
    empty-hint="Create an RFQ draft to start collecting and tracking vendor quotes."
>
    <x-slot name="pageModalsAttributes" x-data="{!! \Illuminate\Support\Js::from(['showRfqForm' => $errors->any()]) !!}"></x-slot>
    <x-slot name="actions">
        <button
            type="button"
            data-property-modal-open="showRfqForm" @click="showRfqForm = true"
            class="inline-flex justify-center items-center rounded-xl bg-blue-600 px-3 py-2 text-sm font-medium text-white hover:bg-blue-700 w-full sm:w-auto"
        >
            Create RFQ
        </button>
    </x-slot>
    <x-slot name="modals">
        <x-property.modal show="showRfqForm" close="showRfqForm = false" name="vendor-rfq-create" title="Create RFQ draft" max-width="2xl">
            <form method="post" action="{{ route('property.vendors.bidding.store') }}" class="space-y-4" data-property-form-modal-alerts="1">
                @csrf
                <label class="block text-sm font-medium">Property / unit
                    <select name="property_unit_id" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Select a unit</option>
                        @foreach (($units ?? collect()) as $unit)
                            <option value="{{ $unit->id }}" @selected((string) old('property_unit_id') === (string) $unit->id)>{{ $unit->property?->name }} / {{ $unit->label }}</option>
                        @endforeach
                    </select>
                    @error('property_unit_id')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </label>
                <label class="block text-sm font-medium">Scope of work
                    <textarea name="scope" required rows="5" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">{{ old('scope') }}</textarea>
                    @error('scope')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </label>
                <label class="block text-sm font-medium">Invite vendors
                    <select name="vendor_ids[]" multiple required class="mt-1 h-32 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        @foreach (($vendors ?? collect()) as $vendor)
                            <option value="{{ $vendor->id }}" @selected(in_array((string) $vendor->id, array_map('strval', old('vendor_ids', [])), true))>{{ $vendor->name }}{{ $vendor->email ? ' · '.$vendor->email : ' · no email' }}</option>
                        @endforeach
                    </select>
                    <span class="mt-1 block text-xs text-slate-500">Select vendors with an email address. Each receives a private quote response link.</span>
                    @error('vendor_ids')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                </label>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block text-sm font-medium">Quote deadline
                        <input type="date" name="deadline" value="{{ old('deadline') }}" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        @error('deadline')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                    </label>
                    <label class="block text-sm font-medium">Access notes
                        <textarea name="access_notes" rows="2" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">{{ old('access_notes') }}</textarea>
                    </label>
                </div>
                @if ($errors->any())<div class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>@endif
                <div class="flex justify-end gap-2">
                    <button type="button" @click="showRfqForm = false" class="rounded-xl border px-4 py-2 text-sm">Cancel</button>
                    <button class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white">Save RFQ draft</button>
                </div>
            </form>
        </x-property.modal>
    </x-slot>
</x-property.workspace>
