@php
    $doc = $doc ?? \App\Support\Property\PropertyWorkspaceBranding::documentSnapshot($brandingAgentUserId ?? null);
    $brandName = $doc['company_name'];
    $logoSrc = (string) (($doc['logo_embed'] ?? '')
        ?: \App\Support\Property\PropertyWorkspaceBranding::embeddableLogoSrc($doc)
        ?: ($doc['logo_url'] ?? ''));
    $method = \App\Support\Property\PmPaymentPresentation::paymentMethod($payment, strtoupper((string) $payment->channel));
    $ref = \App\Support\Property\PmPaymentPresentation::transactionRef($payment, (string) ($payment->external_ref ?: '—'));
    $printUrl = route('property.payments.receipt.download', ['payment' => $payment, 'print' => 1]);
@endphp

<x-property.workspace
    workspace="collections"
    title="{{ $brandName }} receipt"
    subtitle="Proof of payment · RCP-PAY-{{ $payment->id }}"
    back-route="property.revenue.payments"
>
    <x-slot name="actions">
        <a
            href="{{ route('property.payments.receipt.download', $payment) }}"
            data-turbo="false"
            target="_blank"
            rel="noopener"
            class="inline-flex items-center justify-center rounded-xl px-4 py-2 text-sm font-semibold text-[var(--brand-on-primary,#fff)] hover:opacity-95"
            style="background: var(--brand-cta, #059669);"
        >Open printable</a>
        <a
            href="{{ $printUrl }}"
            data-turbo="false"
            target="_blank"
            rel="noopener"
            class="inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
        >Print / Save PDF</a>
        @if (auth()->user()?->hasPmPermission('settings.manage'))
            <a href="{{ route('property.settings.branding') }}" class="inline-flex items-center justify-center rounded-xl border border-teal-200 bg-white px-4 py-2 text-sm font-semibold text-teal-700 hover:bg-teal-50">Adjust receipt branding</a>
        @endif
        @if (auth()->user()?->hasPmPermission('payments.settle') && $payment->status === \App\Models\PmPayment::STATUS_COMPLETED && ! in_array($payment->reversal_status, [\App\Models\PmPayment::REVERSAL_STATUS_PENDING, \App\Models\PmPayment::REVERSAL_STATUS_REVERSED], true))
            <details class="relative">
                <summary class="inline-flex cursor-pointer items-center justify-center rounded-xl border border-amber-300 bg-white px-4 py-2 text-sm font-semibold text-amber-800">Request correction</summary>
                <form method="post" action="{{ route('property.payments.reversal.request', $payment) }}" class="absolute right-0 z-20 mt-2 w-[min(24rem,90vw)] space-y-2 rounded-xl border border-slate-200 bg-white p-4 text-left shadow-xl">
                    @csrf
                    <p class="text-sm font-semibold text-slate-900">Request a controlled reversal</p>
                    <p class="text-xs text-slate-600">Choose the correct tenant, even if it is the current one to reallocate a misapplied payment. A different authorised user must approve it. The system will apply the payment using the standard open-invoice priority and leave any remainder as tenant credit. This does not refund the payer.</p>
                    <div x-data="{ endpoint: @js(route('property.revenue.payments.reconciliation_tenant_options', absolute: false)), q: '', options: [], async search() { if (this.q.trim().length < 2) { this.options = []; return; } const url = new URL(this.endpoint, window.location.origin); url.searchParams.set('q', this.q); const response = await fetch(url, { headers: { Accept: 'application/json' } }); const data = await response.json(); this.options = data.tenants || []; } }" class="space-y-1">
                        <label class="block text-xs font-semibold text-slate-700" for="correction_tenant_search">Correct tenant</label>
                        <input id="correction_tenant_search" type="search" x-model="q" @input.debounce.300ms="search()" placeholder="Search name, account or phone" class="w-full rounded-lg border border-slate-300 p-2 text-sm" autocomplete="off">
                        <select name="correction_tenant_id" required class="w-full rounded-lg border border-slate-300 bg-white p-2 text-sm"><option value="">Select tenant…</option><option value="{{ $payment->tenant?->id }}">{{ $payment->tenant?->name ?? 'Current tenant' }} · {{ $payment->tenant?->account_number ?: $payment->tenant?->phone ?: ('Tenant #'.$payment->pm_tenant_id) }}</option><template x-for="tenant in options" :key="tenant.id"><option :value="tenant.id" x-text="tenant.label"></option></template></select>
                        @error('correction_tenant_id')<p class="text-xs font-medium text-rose-700">{{ $message }}</p>@enderror
                    </div>
                    <textarea name="reason" required maxlength="500" rows="3" class="w-full rounded-lg border border-slate-300 p-2 text-sm" placeholder="What needs correcting and why?"></textarea>
                    <button type="submit" class="rounded-lg bg-amber-700 px-3 py-2 text-sm font-semibold text-white">Submit correction for approval</button>
                </form>
            </details>
        @endif
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-4 print:max-w-none">
        <div
            class="relative overflow-hidden rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
            style="border-color: color-mix(in srgb, var(--brand-primary, #059669) 18%, #e2e8f0);"
        >
            <div
                class="pointer-events-none absolute inset-x-0 top-0 h-1.5"
                style="background: var(--brand-primary, #059669);"
            ></div>

            @include('property.partials.document_letterhead', [
                'branding' => $doc,
                'title' => 'Payment receipt',
                'subtitle' => 'RCP-PAY-'.$payment->id,
                'showAccentBar' => false,
            ])

            <div class="mt-4 flex flex-wrap items-start justify-between gap-4 border-t border-slate-100 pt-4">
                <div class="text-sm text-slate-600">
                    <p class="text-xs uppercase tracking-wide text-slate-500">Tenant</p>
                    <p class="font-semibold text-slate-900">{{ $payment->tenant?->name ?? '—' }}</p>
                </div>
                <div class="text-left sm:text-right">
                    <p class="text-xs uppercase tracking-wide text-slate-500">Receipt no</p>
                    <p class="font-mono text-sm font-semibold" style="color: var(--brand-primary, #047857);">RCP-PAY-{{ $payment->id }}</p>
                    <p class="mt-2 text-xs uppercase tracking-wide text-slate-500">Date</p>
                    <p class="text-sm font-semibold text-slate-800">{{ $payment->paid_at?->format('d M Y') ?? now()->format('d M Y') }}</p>
                    <p class="mt-3 inline-flex rounded-full px-3 py-1 text-xs font-semibold"
                       style="background: var(--brand-primary-soft, #ecfdf5); color: var(--brand-primary-hover, #047857);">
                        {{ \App\Services\Property\PropertyMoney::kes((float) $payment->amount) }}
                    </p>
                </div>
            </div>
            @if (in_array($payment->reversal_status, [\App\Models\PmPayment::REVERSAL_STATUS_PENDING, \App\Models\PmPayment::REVERSAL_STATUS_REVERSED], true))
                <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    {{ $payment->reversal_status === \App\Models\PmPayment::REVERSAL_STATUS_REVERSED ? 'This payment has been reversed in the system.' : 'A reversal request is awaiting approval.' }}
                    This status does not mean an external M-Pesa or bank refund was made.
                </div>
            @endif
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Tenant</p>
                <p class="mt-1 font-semibold text-slate-900">{{ $payment->tenant?->name ?? '—' }}</p>
                @if ($payment->tenant?->account_number)
                    <p class="font-mono text-xs text-slate-500">{{ $payment->tenant->account_number }}</p>
                @endif
                <p class="text-sm text-slate-500">
                    @if ($payment->tenant?->email)
                        <a href="mailto:{{ $payment->tenant->email }}" class="hover:underline">{{ $payment->tenant->email }}</a>
                    @elseif ($payment->tenant?->phone)
                        <x-phone-link :value="$payment->tenant->phone" />
                    @else
                        —
                    @endif
                </p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Payment details</p>
                <p class="mt-1 text-sm text-slate-700">Method: <span class="font-semibold">{{ $method }}</span></p>
                <p class="text-sm text-slate-700">Reference: <span class="font-mono font-semibold">{{ $ref }}</span></p>
                <p class="text-sm text-slate-700">Paid at: <span class="font-semibold">{{ $payment->paid_at?->format('Y-m-d H:i') ?? '—' }}</span></p>
                <p class="text-sm text-slate-700">Payer: <span class="font-semibold">{{ data_get($payment->meta, 'sender_name') ?: ($payment->tenant?->name ?? '—') }}</span></p>
                <p class="text-sm text-slate-700">Payer phone: <span class="font-semibold">{{ data_get($payment->meta, 'sender_phone') ?: ($payment->tenant?->phone ?? '—') }}</span></p>
                @if (data_get($payment->meta, 'proof_path'))
                    <a href="{{ route('property.payments.proof.download', $payment) }}" class="mt-2 inline-flex text-sm font-semibold text-indigo-700 hover:underline">Download attached proof</a>
                @endif
                @if ((string) data_get($payment->meta, 'advance_type') === 'held_security_deposit')
                    <p class="mt-2 text-sm font-semibold text-amber-800">Restricted held security deposit — not available for rent allocation.</p>
                @endif
                <p class="text-sm text-slate-500">Origin: {{ \App\Support\Property\PmPaymentPresentation::originLabel($payment) }}</p>
            </div>
        </div>

        @foreach ((array) data_get($payment->meta, 'correction_history', []) as $correction)
            <section class="rounded-xl border border-indigo-200 bg-indigo-50 p-4 text-sm text-indigo-950">
                <h2 class="font-semibold">Payment allocation corrected</h2>
                <p class="mt-1">{{ $correction['old_tenant_name'] ?? ('Tenant #'.(int) ($correction['old_tenant_id'] ?? 0)) }} → {{ $correction['new_tenant_name'] ?? ('Tenant #'.(int) ($correction['new_tenant_id'] ?? 0)) }} · {{ ! empty($correction['corrected_at']) ? \Illuminate\Support\Carbon::parse($correction['corrected_at'])->format('d/m/Y H:i') : 'Date unavailable' }}</p>
                <p class="mt-1 text-indigo-800">{{ $correction['reason'] ?? 'No reason recorded' }}</p>
                <p class="mt-1 text-xs text-indigo-700">{{ $correction['allocation'] ?? 'Reallocated under the standard invoice priority.' }}</p>
            </section>
        @endforeach

        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <table class="min-w-full text-sm">
                <thead class="text-left text-xs font-semibold uppercase tracking-wide text-[var(--brand-on-primary,#fff)]"
                       style="background: var(--brand-primary, #059669);">
                    <tr>
                        <th class="px-4 py-3">Property / unit / invoice</th>
                        <th class="px-4 py-3 text-right">Allocated amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($payment->allocations->where('is_reversed', false) as $allocation)
                        <tr>
                            <td class="px-4 py-3 text-slate-700">
                                <span class="font-medium">{{ $allocation->invoice?->unit?->property?->name ?? 'Property unavailable' }}</span>
                                <span class="text-slate-500"> · {{ $allocation->invoice?->unit?->label ?? 'Unit unavailable' }}</span>
                                <span class="block font-mono text-xs text-slate-500">{{ $allocation->invoice?->invoice_no ?? ('INV-'.$allocation->pm_invoice_id) }}</span>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold tabular-nums text-slate-900">{{ \App\Services\Property\PropertyMoney::kes((float) $allocation->amount) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="2" class="px-4 py-6 text-center text-slate-500">No allocations recorded.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div class="rounded-2xl border border-dashed border-slate-300 bg-slate-50/70 p-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Payment method</p>
                <p class="mt-2 text-sm font-semibold text-slate-900">{{ $method }}</p>
                <p class="mt-1 font-mono text-sm text-slate-600">{{ $ref }}</p>
            </div>
            <div class="rounded-2xl border p-4 shadow-sm"
                 style="border-color: color-mix(in srgb, var(--brand-primary, #059669) 25%, #e2e8f0); background: var(--brand-primary-soft, #ecfdf5);">
                <div class="flex items-center justify-between text-sm text-slate-600">
                    <span>Allocated</span>
                    <span class="tabular-nums">{{ \App\Services\Property\PropertyMoney::kes((float) ($allocatedTotal ?? $payment->allocations->sum('amount'))) }}</span>
                </div>
                @if (($creditCreated ?? 0) > 0)
                    <div class="mt-2 flex items-center justify-between text-sm text-slate-600">
                        <span>Tenant credit</span>
                        <span class="tabular-nums">{{ \App\Services\Property\PropertyMoney::kes((float) $creditCreated) }}</span>
                    </div>
                @endif
                @if ((float) data_get($payment->meta, 'tenant_deposit_amount', 0) > 0)
                    <div class="mt-2 flex items-center justify-between text-sm text-amber-800">
                        <span>Held security deposit</span>
                        <span class="tabular-nums">{{ \App\Services\Property\PropertyMoney::kes((float) data_get($payment->meta, 'tenant_deposit_amount')) }}</span>
                    </div>
                @endif
                <div class="mt-3 flex items-center justify-between border-t pt-3"
                     style="border-color: color-mix(in srgb, var(--brand-primary, #059669) 20%, #cbd5e1);">
                    <span class="text-xs font-semibold uppercase tracking-wide" style="color: var(--brand-primary-hover, #047857);">Grand total</span>
                    <span class="text-2xl font-black tabular-nums text-slate-900">{{ \App\Services\Property\PropertyMoney::kes((float) $payment->amount) }}</span>
                </div>
            </div>
        </div>

        <p class="text-xs text-slate-500">This document confirms receipt of payment. Keep it for your records and account reconciliation. Use <span class="font-semibold">Print / Save PDF</span> for the branded letterhead copy.</p>
    </div>
</x-property.workspace>
