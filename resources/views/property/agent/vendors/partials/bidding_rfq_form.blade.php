<form method="post" action="{{ route('property.vendors.bidding.store') }}" class="max-w-3xl space-y-4" data-property-form-modal-alerts="1">
    @csrf
    @if ($errors->any())
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800" role="alert">
            <ul class="list-disc space-y-0.5 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <label class="block text-sm font-medium text-slate-700 dark:text-slate-200">
        Property / unit
        <select name="property_unit_id" required class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">
            <option value="">Select a unit</option>
            @foreach ($units as $unit)
                <option value="{{ $unit->id }}" @selected((string) old('property_unit_id') === (string) $unit->id)>{{ $unit->property?->name }} / {{ $unit->label }}</option>
            @endforeach
        </select>
        @error('property_unit_id')<span class="mt-1 block text-xs text-rose-600">{{ $message }}</span>@enderror
    </label>

    <label class="block text-sm font-medium text-slate-700 dark:text-slate-200">
        Scope of work
        <textarea name="scope" required rows="5" maxlength="5000" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">{{ old('scope') }}</textarea>
        @error('scope')<span class="mt-1 block text-xs text-rose-600">{{ $message }}</span>@enderror
    </label>

    <label class="block text-sm font-medium text-slate-700 dark:text-slate-200">
        Invite vendors
        <select name="vendor_ids[]" multiple required class="mt-1 h-32 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">
            @foreach ($vendors as $vendor)
                <option value="{{ $vendor->id }}" @selected(in_array((string) $vendor->id, array_map('strval', old('vendor_ids', [])), true))>{{ $vendor->name }} · {{ $vendor->email }}</option>
            @endforeach
        </select>
        <span class="mt-1 block text-xs text-slate-500">Select one or more active vendors with email addresses. They’ll receive a private quote link.</span>
        @error('vendor_ids')<span class="mt-1 block text-xs text-rose-600">{{ $message }}</span>@enderror
    </label>

    <div class="grid gap-3 sm:grid-cols-2">
        <label class="block text-sm font-medium text-slate-700 dark:text-slate-200">
            Quote deadline
            <input type="date" name="deadline" value="{{ old('deadline') }}" lang="en-GB" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">
            @error('deadline')<span class="mt-1 block text-xs text-rose-600">{{ $message }}</span>@enderror
        </label>
        <label class="block text-sm font-medium text-slate-700 dark:text-slate-200">
            Access notes
            <textarea name="access_notes" rows="2" maxlength="1000" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">{{ old('access_notes') }}</textarea>
            @error('access_notes')<span class="mt-1 block text-xs text-rose-600">{{ $message }}</span>@enderror
        </label>
    </div>

    <div class="flex justify-end gap-2 pt-2">
        @unless ($inPropertyFormModal ?? false)
            <a href="{{ route('property.vendors.bidding', absolute: false) }}" data-turbo-frame="property-main" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200">Cancel</a>
        @endunless
        <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Save RFQ draft</button>
    </div>
</form>
