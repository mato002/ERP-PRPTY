@php
    $hubModalDefaults = [
        'showHubInvoiceForm' => $errors->hasAny(['pm_lease_id','property_unit_id','pm_tenant_id','issue_date','due_date','amount','status','description','invoice_type','billing_period'])
            && old('return_to') === 'tenant_show'
            && (string) old('return_tab') === 'invoices',
        'showHubPaymentForm' => $errors->hasAny(['pm_invoice_id','amount','channel','external_ref','paid_at'])
            && old('payment_form', 'invoice') === 'invoice'
            && old('return_to') === 'tenant_show',
        'showHubAdvanceForm' => ($errors->has('advance') || ($errors->hasAny(['amount','channel','external_ref']) && old('payment_form') === 'advance'))
            && old('return_to') === 'tenant_show',
        'showHubNoticeForm' => $errors->hasAny(['notice_type','status','due_on','notes','property_unit_id'])
            && old('return_to') === 'tenant_show',
        'showHubMaintenanceForm' => $errors->hasAny(['property_id','property_unit_id','category','urgency','description'])
            && old('return_to') === 'tenant_show',
        'showCollectionContactForm' => request()->boolean('log_collection_contact')
            || ($errors->hasAny(['contact_method','outcome','contacted_at','promised_payment_date','promised_amount','follow_up_at','notes'])
                && in_array(old('return_to'), ['tenant_show', 'arrears'], true)),
        'showHubDepositRefundForm' => $errors->hasAny(['refunded_at','amount','bank_name','bank_branch','bank_account_name','bank_account_number'])
            && old('refund_form') === 'deposit',
        'showHubCreditApplyForm' => $errors->hasAny(['pm_invoice_id','amount','notes'])
            && old('credit_form') === 'apply',
        'showHubCreditRefundForm' => $errors->hasAny(['amount','reference','notes'])
            && old('credit_form') === 'refund',
        'showLeaseCreateForm' => false,
    ];
@endphp
<x-property.workspace :compact-list="false"
    :title="'Tenant: '.$tenant->name"
    subtitle="360° tenant workspace — occupancy, billing, deposits, notices, and statement."
    back-route="property.tenants.directory"
    :stats="[
        ['label' => 'Status', 'value' => (string) (($profileStatus['label'] ?? '—')), 'hint' => (string) (($profileStatus['hint'] ?? 'Occupancy'))],
        ['label' => 'Account', 'value' => (string) ($tenant->account_number ?: '—'), 'hint' => $occupancyLabel ?? 'Unit'],
        ['label' => 'Monthly rent', 'value' => \App\Services\Property\PropertyMoney::kes((float) ($monthlyRentTotal ?? 0)), 'hint' => ((int) ($activeLeaseCount ?? 0)).' active lease(s)'],
        ['label' => 'Total due', 'value' => \App\Services\Property\PropertyMoney::kes((float) ($totalDue['total_due'] ?? 0)), 'hint' => 'AR + uninvoiced CF − credit'],
    ]"
    :columns="[]"
>
    <x-slot name="pageModalsAttributes" x-data="{!! \Illuminate\Support\Js::from($hubModalDefaults) !!}"></x-slot>

    <x-slot name="actions">
        <a href="{{ route('property.tenants.directory', ['q' => $tenant->name], false) }}" data-turbo-frame="property-main" class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Directory</a>
        <a href="{{ route('property.tenants.edit', $tenant, false) }}" data-turbo-frame="property-main" class="inline-flex items-center gap-2 rounded-xl border border-indigo-300 bg-white px-3 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">Edit tenant</a>
        @if (auth()->user()?->hasPmPermission('communications.manage'))
            <button type="button" data-property-modal-open="showCollectionContactForm" @click="showCollectionContactForm = true" class="inline-flex items-center gap-2 rounded-xl border border-indigo-300 bg-white px-3 py-2 text-sm font-medium text-indigo-700 hover:bg-indigo-50">Log collection call</button>
        @endif
        <a href="{{ route('property.tenants.statement', $tenant, false) }}" data-turbo-frame="property-main" class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700">Statement</a>
    </x-slot>

    <x-slot name="modals">
        @include('property.agent.tenants.partials.hub_modals', [
            'tenant' => $tenant,
            'hubOpenInvoices' => $hubOpenInvoices ?? collect(),
            'hubLeases' => $hubLeases ?? collect(),
            'hubUnits' => $hubUnits ?? collect(),
            'advanceCreditsEnabled' => $advanceCreditsEnabled ?? false,
            'noticeTemplate' => $noticeTemplate ?? '',
            'creditBalance' => $creditBalance ?? 0,
            'depositSnapshot' => $depositSnapshot ?? ['held' => 0.0],
        ])
        @include('property.agent.partials.lease_create_shell', [
            'openLeaseCreateModal' => false,
            'leaseCreateFormUrl' => route('property.leases.create_form', [
                'pm_tenant_id' => $tenant->id,
                'return_to' => 'tenant_show',
                'return_tenant_id' => $tenant->id,
                'return_tab' => 'leases',
            ], false),
        ])
        <x-property.modal
            show="showCollectionContactForm"
            close="showCollectionContactForm = false"
            name="tenant-collection-contact"
            title="Log collection contact"
            max-width="xl"
        >
            <form method="post" action="{{ route('property.tenants.collection_contacts.store', $tenant, false) }}" class="space-y-4" x-data="{ outcome: @js(old('outcome', 'reached')) }">
                @csrf
                <input type="hidden" name="return_to" value="{{ old('return_to', request()->boolean('log_collection_contact') ? 'arrears' : 'tenant_show') }}" />
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-500">Contact method</label>
                        <select name="contact_method" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            @foreach (['call' => 'Phone call', 'sms' => 'SMS', 'email' => 'Email', 'in_person' => 'In person'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('contact_method', 'call') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('contact_method')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-500">Outcome</label>
                        <select name="outcome" x-model="outcome" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            @foreach (['reached' => 'Reached tenant', 'no_answer' => 'No answer', 'promise_to_pay' => 'Promise to pay', 'callback_requested' => 'Callback requested', 'dispute' => 'Disputes balance', 'refused' => 'Refused to pay', 'other' => 'Other'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('outcome', 'reached') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('outcome')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-slate-500">Contacted at</label>
                        <input type="datetime-local" name="contacted_at" required value="{{ old('contacted_at', now()->format('Y-m-d\\TH:i')) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                        @error('contacted_at')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div x-show="outcome === 'promise_to_pay'" x-cloak>
                        <label class="block text-xs font-semibold uppercase text-slate-500">Promised payment date</label>
                        <input type="date" name="promised_payment_date" :required="outcome === 'promise_to_pay'" value="{{ old('promised_payment_date') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                        @error('promised_payment_date')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div x-show="outcome === 'promise_to_pay'" x-cloak>
                        <label class="block text-xs font-semibold uppercase text-slate-500">Promised amount ({{ $workspaceCurrency }})</label>
                        <input type="number" name="promised_amount" min="0.01" step="0.01" :required="outcome === 'promise_to_pay'" value="{{ old('promised_amount') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                        @error('promised_amount')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div x-show="outcome === 'callback_requested'" x-cloak>
                        <label class="block text-xs font-semibold uppercase text-slate-500">Callback follow-up date</label>
                        <input type="date" name="follow_up_at" :required="outcome === 'callback_requested'" value="{{ old('follow_up_at') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                        @error('follow_up_at')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <p x-show="outcome === 'promise_to_pay'" x-cloak class="text-xs text-amber-700 sm:col-span-2">A follow-up will be scheduled for the promised payment date.</p>
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase text-slate-500">Notes</label>
                    <textarea name="notes" rows="4" required maxlength="3000" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="Discussion, amount promised, callback details…">{{ old('notes') }}</textarea>
                    @error('notes')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="showCollectionContactForm = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700">Cancel</button>
                    <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Save contact log</button>
                </div>
            </form>
        </x-property.modal>
    </x-slot>

    @include('property.agent.tenants.partials.hub')
</x-property.workspace>
