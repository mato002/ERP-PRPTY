<x-property-layout>
    <x-slot name="header">eTIMS submission outbox</x-slot>
    <x-property.page title="eTIMS submission outbox" subtitle="Prepare invoice snapshots, validate mappings, and exercise the configured provider adapter.">
        <div class="space-y-5">
            <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950">
                The local sandbox simulation is for software checks only. It does not contact KRA and does not issue a fiscal receipt. Production stays blocked until a taxpayer-approved KRA adapter and taxpayer/device approval are configured.
                <a href="{{ route('property.settings.etims', absolute: false) }}" class="ml-1 font-semibold underline">Open eTIMS setup</a>.
            </div>
            @error('etims')<div class="rounded-lg bg-rose-50 p-3 text-sm text-rose-800">{{ $message }}</div>@enderror
            @if (session('status'))<div class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</div>@endif

            <section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-gray-800">
                <h2 class="font-semibold">Workspace connection</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $connection?->kra_pin ?? 'No taxpayer configured' }} · {{ $connection?->provider ?? 'disabled' }} · {{ $connection?->environment ?? 'sandbox' }} · {{ str_replace('_', ' ', $connection?->status ?? 'not configured') }}</p>
                <p class="mt-1 text-xs text-slate-500">Production readiness: <strong>{{ ($productionReady ?? false) ? 'adapter and approval checks passed' : 'blocked' }}</strong>. This status does not replace KRA certification or provider verification.</p>
                <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                    @foreach (($readiness ?? []) as $check)
                        <li class="rounded-lg border px-3 py-2 text-sm {{ $check['ready'] ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50' }}">
                            <span class="font-semibold">{{ $check['ready'] ? 'Ready' : 'Action needed' }} · {{ $check['label'] }}</span>
                            <p class="mt-0.5 text-xs text-slate-600">{{ $check['detail'] }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-gray-800">
                <div class="p-4"><h2 class="font-semibold">Landlord commission tax invoices</h2><p class="mt-1 text-xs text-slate-500">Issued when a remittance is approved. VAT is calculated from the agency tax profile.</p></div>
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900"><tr><th class="px-3 py-2">Invoice</th><th class="px-3 py-2">Landlord / property</th><th class="px-3 py-2">Period</th><th class="px-3 py-2">Commission</th><th class="px-3 py-2">VAT</th><th class="px-3 py-2">Total</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">Action</th></tr></thead>
                    <tbody>
                        @forelse ($commissionInvoices as $invoice)
                            <tr class="border-t border-slate-100 dark:border-slate-700"><td class="px-3 py-2 font-medium">{{ $invoice->invoice_no }}</td><td class="px-3 py-2">{{ $invoice->landlord?->name }} · {{ $invoice->property?->name }}</td><td class="px-3 py-2">{{ $invoice->period_month }}</td><td class="px-3 py-2">KES {{ number_format((float) $invoice->commission_amount, 2) }}</td><td class="px-3 py-2">KES {{ number_format((float) $invoice->vat_amount, 2) }} ({{ number_format((float) $invoice->vat_rate, 2) }}%)</td><td class="px-3 py-2">KES {{ number_format((float) $invoice->total_amount, 2) }}</td><td class="px-3 py-2" title="{{ $invoice->etims_error }}">{{ str_replace('_', ' ', ucfirst($invoice->status)) }}</td><td class="px-3 py-2">@if (in_array($invoice->status, ['issued', 'etims_blocked'], true))<form method="post" action="{{ route('property.revenue.etims.commission.prepare', $invoice, false) }}">@csrf<button class="rounded-lg border border-teal-300 px-3 py-1.5 text-xs font-semibold text-teal-800">Prepare eTIMS</button></form>@endif</td></tr>
                        @empty
                            <tr><td colspan="8" class="px-3 py-8 text-center text-slate-500">No landlord commission invoices issued yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>

            <section class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-gray-800">
                <div class="p-4"><h2 class="font-semibold">Prepare an issued invoice</h2><p class="mt-1 text-xs text-slate-500">Invoices with missing itemized lines, KRA tax classifications, or item codes will be rejected before entering the outbox.</p></div>
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900"><tr><th class="px-3 py-2">Invoice</th><th class="px-3 py-2">Tenant</th><th class="px-3 py-2">Issue date</th><th class="px-3 py-2">Amount</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">Action</th></tr></thead>
                    <tbody>
                        @forelse ($invoices as $invoice)
                            <tr class="border-t border-slate-100 dark:border-slate-700">
                                <td class="px-3 py-2 font-medium">{{ $invoice->invoice_no }}</td><td class="px-3 py-2">{{ $invoice->tenant?->name ?? '—' }}</td><td class="px-3 py-2">{{ $invoice->issue_date?->format('Y-m-d') }}</td><td class="px-3 py-2">{{ $invoice->currency }} {{ number_format((float) ($invoice->total_amount ?? $invoice->amount), 2) }}</td><td class="px-3 py-2">{{ ucfirst($invoice->status) }}</td>
                                <td class="px-3 py-2"><form method="post" action="{{ route('property.revenue.etims.prepare', $invoice, false) }}">@csrf<button class="rounded-lg border border-teal-300 px-3 py-1.5 text-xs font-semibold text-teal-800">Prepare snapshot</button></form></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-8 text-center text-slate-500">No issued invoices available.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>

            <section class="overflow-x-auto rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-gray-800">
                <div class="p-4"><h2 class="font-semibold">Recent submissions</h2></div>
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900"><tr><th class="px-3 py-2">Invoice</th><th class="px-3 py-2">Environment</th><th class="px-3 py-2">Provider</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">Reference / error</th><th class="px-3 py-2">Action</th></tr></thead>
                    <tbody>
                        @forelse ($recent as $submission)
                            <tr class="border-t border-slate-100 dark:border-slate-700"><td class="px-3 py-2">{{ $submission->invoice?->invoice_no ?? $submission->commissionInvoice?->invoice_no ?? $submission->document_key }}</td><td class="px-3 py-2">{{ $submission->environment }}</td><td class="px-3 py-2">{{ $submission->provider }}</td><td class="px-3 py-2">{{ ucfirst($submission->status) }}</td><td class="px-3 py-2">{{ $submission->control_number ?: $submission->last_error ?: '—' }}</td><td class="px-3 py-2">@if (! in_array($submission->status, [\App\Models\PmEtimsSubmission::STATUS_SUBMITTED, \App\Models\PmEtimsSubmission::STATUS_SIMULATED], true))<form method="post" action="{{ route('property.revenue.etims.submit', $submission, false) }}">@csrf<button @disabled($submission->environment === 'production' && ! ($productionReady ?? false)) title="{{ $submission->environment === 'production' && ! ($productionReady ?? false) ? 'Production readiness checks are incomplete.' : '' }}" class="rounded-lg bg-teal-700 px-3 py-1.5 text-xs font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">Run adapter</button></form>@endif</td></tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-8 text-center text-slate-500">No eTIMS documents prepared yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="border-t border-slate-100 p-3">{{ $recent->links() }}</div>
            </section>
        </div>
    </x-property.page>
</x-property-layout>
