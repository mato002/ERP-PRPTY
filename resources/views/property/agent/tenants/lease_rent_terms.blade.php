<x-property.workspace
    :title="'Lease #'.$lease->id.' · Terms & parties'"
    subtitle="Dated rent schedule, concessions, escalation rules, amendment history, and co-tenants."
    back-route="property.leases.show"
    :back-route-params="['lease' => $lease->id]"
    :columns="[]"
>
    <div class="space-y-6">
        <section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
            <h2 class="font-semibold">Add a rent term or temporary concession</h2>
            <p class="mt-1 text-sm text-slate-500">Each term overrides rent from its effective date. A term with an end date can represent a temporary discount; the earlier term resumes after it ends.</p>
            <form method="post" action="{{ route('property.leases.rent_terms.store', $lease, false) }}" class="mt-4 grid gap-3 md:grid-cols-4">
                @csrf
                <label class="text-sm">Effective from<input required type="date" name="effective_from" class="mt-1 block w-full rounded border-slate-300" value="{{ old('effective_from') }}"></label>
                <label class="text-sm">Effective to (optional)<input type="date" name="effective_to" class="mt-1 block w-full rounded border-slate-300" value="{{ old('effective_to') }}"></label>
                <label class="text-sm">Base monthly rent<input required type="number" min="0" step="0.01" name="monthly_rent" class="mt-1 block w-full rounded border-slate-300" value="{{ old('monthly_rent', $lease->monthly_rent) }}"></label>
                <label class="text-sm">Discount amount / month<input type="number" min="0" step="0.01" name="discount_amount" class="mt-1 block w-full rounded border-slate-300" value="{{ old('discount_amount', 0) }}"></label>
                <label class="text-sm">Discount percent<input type="number" min="0" max="100" step="0.001" name="discount_percent" class="mt-1 block w-full rounded border-slate-300" value="{{ old('discount_percent', 0) }}"></label>
                <label class="text-sm">Annual escalation percent<input type="number" min="0" max="100" step="0.001" name="escalation_percent" class="mt-1 block w-full rounded border-slate-300" value="{{ old('escalation_percent') }}"></label>
                <label class="text-sm">Escalation interval (months)<input type="number" min="1" max="120" name="escalation_interval_months" class="mt-1 block w-full rounded border-slate-300" value="{{ old('escalation_interval_months', 12) }}"></label>
                <label class="text-sm">Label<input name="label" maxlength="120" class="mt-1 block w-full rounded border-slate-300" placeholder="Introductory discount / Annual review" value="{{ old('label') }}"></label>
                <label class="text-sm md:col-span-4">Reason / amendment note<textarea required name="reason" rows="2" maxlength="2000" class="mt-1 block w-full rounded border-slate-300">{{ old('reason') }}</textarea></label>
                <div class="md:col-span-4"><button class="rounded bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Save dated term</button></div>
            </form>
            @if ($errors->any())<div class="mt-3 text-sm text-rose-700">{{ $errors->first() }}</div>@endif
        </section>

        <section class="rounded-xl border border-amber-200 bg-white p-4 dark:border-amber-900 dark:bg-slate-900">
            <h2 class="font-semibold">Notice and move-out workflow</h2>
            <p class="mt-1 text-sm text-slate-500">Opening a case records the vacate date and limits generated rent through that date. Finish final utility billing and refund clearance from their respective ledgers.</p>
            <form method="post" action="{{ route('property.leases.moveout.store', $lease, false) }}" class="mt-4 grid gap-3 md:grid-cols-4">
                @csrf
                <label class="text-sm">Notice received<input type="date" name="notice_received_on" class="mt-1 block w-full rounded border-slate-300"></label>
                <label class="text-sm">Vacate date<input required type="date" name="vacate_on" class="mt-1 block w-full rounded border-slate-300"></label>
                <label class="text-sm">Unit<select name="property_unit_id" class="mt-1 block w-full rounded border-slate-300">@foreach ($lease->units as $unit)<option value="{{ $unit->id }}">{{ $unit->property?->name }} / {{ $unit->label }}</option>@endforeach</select></label>
                <label class="text-sm">Final water meter<input type="number" min="0" step="0.001" name="final_water_reading" class="mt-1 block w-full rounded border-slate-300"></label>
                <label class="text-sm">Final electricity meter<input type="number" min="0" step="0.001" name="final_electricity_reading" class="mt-1 block w-full rounded border-slate-300"></label>
                <label class="text-sm md:col-span-3">Checkout notes<textarea name="checkout_notes" rows="2" class="mt-1 block w-full rounded border-slate-300"></textarea></label>
                <button class="md:col-span-4 justify-self-start rounded bg-amber-600 px-4 py-2 text-sm font-semibold text-white">Open move-out case</button>
            </form>
            <div class="mt-4 space-y-3">@foreach ($lease->moveoutCases as $case)<div class="border-t pt-3 text-sm"><strong>{{ ucfirst(str_replace('_', ' ', $case->status)) }} · vacate {{ $case->vacate_on->format('Y-m-d') }}</strong>
                <dl class="mt-2 grid gap-x-4 gap-y-1 text-slate-600 sm:grid-cols-2">
                    <div><dt class="inline font-medium">Unit:</dt> <dd class="inline">{{ $case->unit?->property?->name ? $case->unit->property->name.' / ' : '' }}{{ $case->unit?->label ?? '—' }}</dd></div>
                    <div><dt class="inline font-medium">Notice received:</dt> <dd class="inline">{{ $case->notice_received_on?->format('Y-m-d') ?? 'Not recorded' }}</dd></div>
                    <div><dt class="inline font-medium">Final water:</dt> <dd class="inline">{{ data_get($case->final_meter_readings, 'water') ?? 'Not recorded' }}</dd></div>
                    <div><dt class="inline font-medium">Final electricity:</dt> <dd class="inline">{{ data_get($case->final_meter_readings, 'electricity') ?? 'Not recorded' }}</dd></div>
                    @if (filled(data_get($case->final_meter_readings, 'notes')))
                        <div class="sm:col-span-2"><dt class="inline font-medium">Checkout notes:</dt> <dd class="inline whitespace-pre-line">{{ data_get($case->final_meter_readings, 'notes') }}</dd></div>
                    @endif
                </dl>
                @if ($case->status !== 'completed')<form method="post" action="{{ route('property.leases.moveout.checklist', [$lease, $case], false) }}" class="mt-2 flex flex-wrap gap-x-4 gap-y-2">@csrf
                    @foreach (['keys_returned' => 'Keys returned', 'inspection_complete' => 'Inspection complete', 'utilities_finalized' => 'Utilities finalized', 'account_reconciled' => 'Account reconciled'] as $key => $label)<label class="inline-flex items-center gap-1"><input type="hidden" name="{{ $key }}" value="0"><input type="checkbox" name="{{ $key }}" value="1" @checked((bool) data_get($case->checklist, $key))> {{ $label }}</label>@endforeach
                    <button class="rounded bg-amber-600 px-3 py-1 font-semibold text-white">Save checklist</button>
                </form>@else<div class="mt-2 text-emerald-700">Checkout checklist completed {{ $case->completed_at?->format('Y-m-d') }}.</div>@endif
            </div>@endforeach</div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
            <h2 class="font-semibold">Itemized deposit deductions</h2>
            <p class="mt-1 text-sm text-slate-500">Claims are limited to amounts paid against each lease deposit line. Drafts require approval before they count in the settlement.</p>
            @php($paidDepositTotal = (float) $lease->depositLines->where('is_refundable', true)->sum('paid_amount'))
            @php($approvedDeductionsTotal = (float) $lease->depositDeductions->where('status', 'approved')->sum('amount'))
            @php($draftDeductionsTotal = (float) $lease->depositDeductions->where('status', 'draft')->sum('amount'))
            <div class="mt-3 grid gap-2 rounded bg-slate-50 p-3 text-sm md:grid-cols-3 dark:bg-slate-800"><div>Paid refundable deposits: <strong>{{ number_format($paidDepositTotal, 2) }}</strong></div><div>Approved deductions: <strong>{{ number_format($approvedDeductionsTotal, 2) }}</strong></div><div>Estimated balance before other clearance: <strong>{{ number_format(max(0, $paidDepositTotal - $approvedDeductionsTotal), 2) }}</strong>@if($draftDeductionsTotal > 0)<span class="block text-amber-700">{{ number_format($draftDeductionsTotal, 2) }} in draft deductions</span>@endif</div></div>
            <form method="post" action="{{ route('property.leases.deposit_deductions.store', $lease, false) }}" class="mt-4 grid gap-3 md:grid-cols-5">
                @csrf
                <label class="text-sm md:col-span-2">Deposit line<select required name="lease_deposit_line_id" class="mt-1 block w-full rounded border-slate-300"><option value="">Select deposit</option>@foreach ($lease->depositLines as $line)<option value="{{ $line->id }}">{{ $line->label }} · paid {{ number_format((float) $line->paid_amount, 2) }}</option>@endforeach</select></label>
                <label class="text-sm">Amount<input required type="number" min="0.01" step="0.01" name="amount" class="mt-1 block w-full rounded border-slate-300"></label>
                <label class="text-sm">Category<select name="category" class="mt-1 block w-full rounded border-slate-300"><option value="rent_arrears">Rent arrears</option><option value="utilities">Utilities</option><option value="damage">Damage</option><option value="cleaning">Cleaning</option><option value="other">Other</option></select></label>
                <label class="text-sm">Date<input type="date" name="incurred_on" class="mt-1 block w-full rounded border-slate-300"></label>
                <label class="text-sm md:col-span-4">Description<input required maxlength="255" name="description" class="mt-1 block w-full rounded border-slate-300"></label>
                <button class="self-end rounded bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Add deduction draft</button>
            </form>
            <div class="mt-4 overflow-x-auto"><table class="min-w-full text-left text-sm"><thead><tr><th class="p-2">Deposit</th><th class="p-2">Category</th><th class="p-2">Description</th><th class="p-2">Amount</th><th class="p-2">Status</th><th class="p-2">Action</th></tr></thead><tbody>@forelse ($lease->depositDeductions as $deduction)<tr class="border-t"><td class="p-2">{{ $deduction->depositLine?->label }}</td><td class="p-2">{{ ucfirst(str_replace('_', ' ', $deduction->category)) }}</td><td class="p-2">{{ $deduction->description }}</td><td class="p-2">{{ number_format((float) $deduction->amount, 2) }}</td><td class="p-2">{{ ucfirst($deduction->status) }}</td><td class="p-2">@if ($deduction->status === 'draft')<form method="post" action="{{ route('property.leases.deposit_deductions.approve', [$lease, $deduction], false) }}">@csrf<button class="font-semibold text-emerald-700">Approve</button></form>@endif</td></tr>@empty<tr><td colspan="6" class="p-3 text-slate-500">No deductions recorded.</td></tr>@endforelse</tbody></table></div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
            <h2 class="font-semibold">Lease parties and payers</h2>
            <p class="mt-1 text-sm text-slate-500">Invoices remain on the primary tenant account. Listed co-tenants can pay those invoices and their payments are attributed to their own payment records.</p>
            <form method="post" action="{{ route('property.leases.parties.store', $lease, false) }}" class="mt-4 grid gap-3 md:grid-cols-5">
                @csrf
                <label class="text-sm md:col-span-2">Tenant<select required name="pm_tenant_id" class="mt-1 block w-full rounded border-slate-300"><option value="">Select tenant</option>@foreach ($tenants as $tenant)<option value="{{ $tenant->id }}">{{ $tenant->name }} · {{ $tenant->phone }}</option>@endforeach</select></label>
                <label class="text-sm">Role<select name="role" class="mt-1 block w-full rounded border-slate-300"><option value="tenant">Tenant</option><option value="roommate">Roommate</option><option value="corporate">Corporate</option><option value="guarantor">Guarantor</option></select></label>
                <label class="text-sm">Payment share %<input required type="number" min="0" max="100" step="0.001" name="payment_share_percent" value="0" class="mt-1 block w-full rounded border-slate-300"></label>
                <label class="flex items-end gap-2 pb-2 text-sm"><input type="checkbox" name="is_primary_payer" value="1"> Primary payer</label>
                <button class="md:col-span-5 justify-self-start rounded bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Add or update party</button>
            </form>
            <div class="mt-4 overflow-x-auto"><table class="min-w-full text-left text-sm"><thead><tr><th class="p-2">Tenant</th><th class="p-2">Role</th><th class="p-2">Share</th><th class="p-2">Primary payer</th></tr></thead><tbody>@foreach ($lease->parties as $party)<tr class="border-t"><td class="p-2">{{ $party->tenant?->name }}</td><td class="p-2">{{ ucfirst($party->role) }}</td><td class="p-2">{{ number_format((float) $party->payment_share_percent, 3) }}%</td><td class="p-2">{{ $party->is_primary_payer ? 'Yes' : 'No' }}</td></tr>@endforeach</tbody></table></div>
        </section>

        <section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
            <h2 class="font-semibold">Rent schedule and audit history</h2>
            <div class="mt-3 overflow-x-auto"><table class="min-w-full text-left text-sm"><thead><tr><th class="p-2">Period</th><th class="p-2">Base</th><th class="p-2">Discount</th><th class="p-2">Escalation</th><th class="p-2">Label / notes</th></tr></thead><tbody>
                @forelse ($lease->rentTerms as $term)<tr class="border-t"><td class="p-2">{{ $term->effective_from->format('Y-m-d') }} – {{ $term->effective_to?->format('Y-m-d') ?? 'Open' }}</td><td class="p-2">{{ number_format((float) $term->monthly_rent, 2) }}</td><td class="p-2">{{ number_format((float) $term->discount_amount, 2) }} + {{ number_format((float) $term->discount_percent, 3) }}%</td><td class="p-2">{{ $term->escalation_percent ? number_format((float) $term->escalation_percent, 3).'%' : '—' }} / {{ $term->escalation_interval_months ?? '—' }} mo.</td><td class="p-2">{{ $term->label }} {{ $term->notes }}</td></tr>@empty<tr><td colspan="5" class="p-3 text-slate-500">No dated terms yet. Billing uses the lease’s current monthly rent until a term is added.</td></tr>@endforelse
            </tbody></table></div>
            <div class="mt-4 space-y-2">@foreach ($lease->amendments as $amendment)<div class="border-t pt-2 text-sm"><strong>{{ $amendment->effective_date->format('Y-m-d') }} · {{ str_replace('_', ' ', ucfirst($amendment->amendment_type)) }}</strong><span class="ml-2 text-slate-500">{{ $amendment->reason }}</span></div>@endforeach</div>
        </section>
    </div>
</x-property.workspace>
