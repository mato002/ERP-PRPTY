<section class="rounded-2xl border border-slate-200 dark:border-slate-700 overflow-hidden mb-4">
    <div class="border-b border-slate-200 dark:border-slate-700 px-4 py-3">
        <h3 class="font-semibold">Collection reconciliation</h3>
        <p class="text-xs text-slate-500">Each completed receipt is grouped by property. Share and fee use the ownership percentage and commission rate currently registered; the ledger credit is the amount actually posted at the period end.</p>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 dark:bg-slate-900/60 text-left text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-3 py-2">Date / ref</th><th class="px-3 py-2">Tenant / invoice</th><th class="px-3 py-2">Property / unit</th>
                    <th class="px-3 py-2 text-right">Allocated</th><th class="px-3 py-2 text-right">Owner share</th><th class="px-3 py-2 text-right">Fee</th>
                    <th class="px-3 py-2 text-right">Expected net</th><th class="px-3 py-2 text-right">Ledger net credit</th><th class="px-3 py-2">Reconciliation</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($collectionRows as $collection)
                    <tr class="border-t border-slate-100 dark:border-slate-700/70 align-top">
                        <td class="px-3 py-2 whitespace-nowrap">{{ $collection->paid_at ? \Illuminate\Support\Carbon::parse($collection->paid_at)->format('Y-m-d') : '—' }}<div class="text-xs text-slate-500">{{ $collection->external_ref ?: 'Payment #'.$collection->payment_id }}</div></td>
                        <td class="px-3 py-2">{{ $collection->tenant_name }}<div class="text-xs text-slate-500">{{ $collection->invoice_numbers ?: 'No invoice reference' }}</div></td>
                        <td class="px-3 py-2">{{ $collection->property_name }}<div class="text-xs text-slate-500">{{ $collection->unit_labels }}</div></td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ \App\Services\Property\PropertyMoney::kes((float) $collection->allocated_amount) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ number_format((float) $collection->ownership_percent, 2) }}%<div class="text-xs">{{ \App\Services\Property\PropertyMoney::kes((float) $collection->owner_gross_share) }}</div></td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ \App\Services\Property\PropertyMoney::kes((float) $collection->owner_management_fee) }}<div class="text-xs text-slate-500">{{ number_format((float) $collection->commission_percent, 2) }}%</div></td>
                        <td class="px-3 py-2 text-right tabular-nums font-medium">{{ \App\Services\Property\PropertyMoney::kes((float) $collection->expected_owner_net) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ \App\Services\Property\PropertyMoney::kes((float) $collection->ledger_net_credit) }}</td>
                        <td class="px-3 py-2">{{ $collection->ledger_match_status }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-3 py-8 text-center text-slate-500">No completed rent allocations in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-200 dark:border-slate-700 px-4 py-3">{{ $collectionRows->links() }}</div>
</section>
