<x-property.crud-shell
    title="Transfer tenant"
    subtitle="Close this lease and start a linked lease for the same tenant in another vacant unit."
    back-route="property.tenants.leases"
    :stats="[
        ['label' => 'Tenant', 'value' => $lease->pmTenant->name, 'hint' => 'Tenant record and portal access stay the same'],
        ['label' => 'Current unit', 'value' => $lease->units->map(fn ($unit) => ($unit->property?->name ?? 'Property').' / '.$unit->label)->implode(', '), 'hint' => 'Outgoing lease #'.$lease->id],
        ['label' => 'Current deposit', 'value' => \App\Services\Property\PropertyMoney::kes((float) $lease->deposit_amount), 'hint' => 'Remains on outgoing lease for closeout'],
    ]"
    :columns="[]"
>
    <form method="post" action="{{ route('property.leases.transfer.store', $lease) }}" data-property-form-modal-alerts="1" class="w-full max-w-none rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5 dark:border-slate-700 dark:bg-gray-800/80">
        @csrf
        <div class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-950 dark:border-blue-500/40 dark:bg-blue-500/10 dark:text-blue-100">
            The transfer creates a new lease and preserves the outgoing lease as history. The old lease ends the day before the transfer date. Existing unpaid invoices and tenant credit remain on this tenant’s account. The old deposit is not automatically moved or refunded; settle it against the outgoing lease separately.
        </div>

        <div class="mt-4 grid gap-4 md:grid-cols-2">
            <div>
                <label for="transfer-destination" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">Destination unit <span class="text-rose-600">*</span></label>
                <select id="transfer-destination" name="destination_unit_id" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">
                    <option value="">Select a vacant unit</option>
                    @foreach($units as $unit)
                        <option value="{{ $unit->id }}" @selected((string) old('destination_unit_id') === (string) $unit->id)>{{ $unit->property?->name ?? 'Property' }} / {{ $unit->label }} · {{ \App\Services\Property\PropertyMoney::kes((float) ($unit->rent_amount ?? 0)) }} listed rent</option>
                    @endforeach
                </select>
                @if($units->isEmpty())<p class="mt-1 text-sm text-amber-700">There are no vacant units available in this workspace.</p>@endif
                @error('destination_unit_id')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="transfer-date" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">Transfer date <span class="text-rose-600">*</span></label>
                <input id="transfer-date" name="transfer_date" type="date" max="{{ now()->toDateString() }}" min="{{ $lease->start_date?->copy()->addDay()->toDateString() }}" value="{{ old('transfer_date', now()->toDateString()) }}" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">
                <p class="mt-1 text-xs text-slate-500">Future transfers are not scheduled yet. Use the move-out workflow to plan a future handover.</p>
                @error('transfer_date')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="transfer-rent" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">New monthly rent (KES) <span class="text-rose-600">*</span></label>
                <input id="transfer-rent" name="monthly_rent" type="number" min="0" step="0.01" value="{{ old('monthly_rent', $lease->monthly_rent) }}" required class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">
                <p class="mt-1 text-xs text-slate-500">Confirm this amount for the destination unit.</p>
                @error('monthly_rent')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="transfer-rent-day" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">Rent due day</label>
                <input id="transfer-rent-day" name="rent_due_day" type="number" min="1" max="31" value="{{ old('rent_due_day', $lease->rent_due_day) }}" placeholder="Keep current setting" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">
                @error('rent_due_day')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="transfer-end-date" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">New lease end date</label>
                <input id="transfer-end-date" name="end_date" type="date" min="{{ old('transfer_date', now()->toDateString()) }}" value="{{ old('end_date') }}" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">
                <p class="mt-1 text-xs text-slate-500">Leave blank for an open-ended lease.</p>
                @error('end_date')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="transfer-notes" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">Handover notes</label>
                <input id="transfer-notes" name="notes" maxlength="1000" value="{{ old('notes') }}" placeholder="Optional reason or handover note" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">
                @error('notes')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div class="md:col-span-2">
                <label for="transfer-terms" class="block text-sm font-semibold text-slate-700 dark:text-slate-200">New lease terms summary</label>
                <textarea id="transfer-terms" name="terms_summary" rows="3" maxlength="5000" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900">{{ old('terms_summary', $lease->terms_summary) }}</textarea>
                <p class="mt-1 text-xs text-slate-500">Review unit-specific terms before completing the transfer.</p>
                @error('terms_summary')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="mt-5 flex flex-wrap gap-2">
            <button type="submit" @disabled($units->isEmpty()) class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800 disabled:cursor-not-allowed disabled:opacity-50">Complete transfer</button>
            <a href="{{ route('property.leases.show', $lease, false) }}" data-turbo-frame="property-main" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 dark:border-slate-600 dark:text-slate-200">Cancel</a>
        </div>
    </form>
</x-property.crud-shell>
