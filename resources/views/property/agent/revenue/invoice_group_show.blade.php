<x-property.workspace
    title="Consolidated bill {{ $group->group_no }}"
    subtitle="One tenant statement for multiple units. The listed unit invoices remain the individual accounting and payment records."
    back-route="property.revenue.invoices"
>
    <div class="mx-auto max-w-5xl space-y-5">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-gray-800">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Consolidated tenant bill</p>
                    <h2 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ $group->group_no }}</h2>
                    <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ $group->tenant?->name ?? 'Tenant' }} · Billing period {{ $group->billing_period ?: '—' }}</p>
                    <p class="text-sm text-slate-500">Issued {{ $group->issue_date?->format('d M Y') ?: '—' }} · Due {{ $group->due_date?->format('d M Y') ?: '—' }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" onclick="window.print()" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold">Print</button>
                    <a href="{{ $sharedUrl }}" target="_blank" rel="noopener" class="rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white">Open tenant view</a>
                </div>
            </div>
            <div class="mt-5 grid gap-3 sm:grid-cols-3">
                @foreach ([['Billed', $totals['billed']], ['Paid', $totals['paid']], ['Balance due', $totals['due']]] as [$label, $value])
                    <div class="rounded-xl bg-slate-50 p-4 dark:bg-gray-900"><p class="text-xs uppercase text-slate-500">{{ $label }}</p><p class="mt-1 text-xl font-bold text-slate-900 dark:text-white">{{ $workspaceCurrency }} {{ number_format($value, 2) }}</p></div>
                @endforeach
            </div>
        </section>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-gray-800">
            <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-700"><h3 class="font-bold text-slate-900 dark:text-white">Unit invoice breakdown</h3><p class="mt-1 text-xs text-slate-500">Payments and adjustments are still applied to each invoice below.</p></div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-gray-900"><tr><th class="px-4 py-3">Invoice</th><th class="px-4 py-3">Property / unit</th><th class="px-4 py-3">Charge</th><th class="px-4 py-3 text-right">Billed</th><th class="px-4 py-3 text-right">Paid</th><th class="px-4 py-3 text-right">Due</th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @foreach ($group->invoices as $invoice)
                            <tr>
                                <td class="px-4 py-3"><a class="font-semibold text-blue-700 hover:underline" href="{{ route('property.revenue.invoices.show', $invoice) }}">{{ $invoice->invoice_no }}</a></td>
                                <td class="px-4 py-3">{{ $invoice->unit?->property?->name ?? '—' }} / {{ $invoice->unit?->label ?? '—' }}</td>
                                <td class="px-4 py-3">{{ $invoice->chargeCategoryLabel() }}</td>
                                <td class="px-4 py-3 text-right">{{ $workspaceCurrency }} {{ number_format((float) $invoice->amount, 2) }}</td>
                                <td class="px-4 py-3 text-right">{{ $workspaceCurrency }} {{ number_format((float) $invoice->amount_paid, 2) }}</td>
                                <td class="px-4 py-3 text-right font-semibold">{{ $workspaceCurrency }} {{ number_format($invoice->balanceFloat(), 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-slate-50 font-bold dark:bg-gray-900"><tr><td colspan="3" class="px-4 py-3 text-right">Total</td><td class="px-4 py-3 text-right">{{ $workspaceCurrency }} {{ number_format($totals['billed'], 2) }}</td><td class="px-4 py-3 text-right">{{ $workspaceCurrency }} {{ number_format($totals['paid'], 2) }}</td><td class="px-4 py-3 text-right">{{ $workspaceCurrency }} {{ number_format($totals['due'], 2) }}</td></tr></tfoot>
                </table>
            </div>
        </section>
        <section class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900"><strong>Tenant share link:</strong> <a class="break-all underline" href="{{ $sharedUrl }}" target="_blank" rel="noopener">{{ $sharedUrl }}</a></section>
    </div>
</x-property.workspace>
