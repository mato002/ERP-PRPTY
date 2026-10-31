<section class="rounded-2xl border border-slate-200 dark:border-slate-700 overflow-hidden mb-4">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 dark:border-slate-700 px-4 py-3">
        <div>
            <h3 class="font-semibold">Owner money trail</h3>
            <p class="text-xs text-slate-500">Ledger movements and payout requests for {{ $snapshot['periodLabel'] }}.</p>
        </div>
        <a href="{{ route('property.landlord.reports.owner_statement.money_trail', array_filter(['month' => request('month', $month), 'fy' => request('fy', $fy)])) }}" data-turbo="false" class="rounded-lg border border-slate-200 dark:border-slate-600 px-3 py-2 text-sm">Download CSV</a>
    </div>

    <div class="p-4">
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 mb-4">
            @foreach ([
                'Opening balance' => $ledgerReconciliation['opening'],
                'Credits posted' => $ledgerReconciliation['credits'],
                'Debits posted' => $ledgerReconciliation['debits'],
                'Period closing balance' => $ledgerReconciliation['closing'],
                'Current balance' => $ledgerReconciliation['current'],
            ] as $label => $amount)
                <div class="rounded-xl bg-slate-50 dark:bg-slate-900/50 p-3">
                    <p class="text-xs text-slate-500">{{ $label }}</p>
                    <p class="mt-1 font-semibold tabular-nums">{{ \App\Services\Property\PropertyMoney::kes((float) $amount) }}</p>
                </div>
            @endforeach
        </div>
        <p class="text-xs text-slate-500 mb-4">Closing balance reconciles as opening balance + posted credits − posted debits. Rental earnings above are calculated from collections and management fees; timing and other ledger adjustments can make them differ from posted cash movements.</p>
        <h4 class="text-sm font-semibold mb-2">Posted ledger movements</h4>
        <div class="rounded-xl border border-slate-200 dark:border-slate-700 overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 dark:bg-slate-900/60 text-left text-xs uppercase text-slate-500">
                    <tr><th class="px-3 py-2">Date</th><th class="px-3 py-2">Type / description</th><th class="px-3 py-2">Property</th><th class="px-3 py-2">Source</th><th class="px-3 py-2 text-right">Debit</th><th class="px-3 py-2 text-right">Credit</th><th class="px-3 py-2 text-right">Balance after</th></tr>
                </thead>
                <tbody>
                    @forelse ($moneyTrail as $entry)
                        <tr class="border-t border-slate-100 dark:border-slate-700/70">
                            <td class="px-3 py-2 whitespace-nowrap">{{ $entry->occurred_at?->format('Y-m-d H:i') ?? '—' }}</td>
                            <td class="px-3 py-2"><span class="font-medium">{{ ucfirst($entry->direction) }}</span><div class="text-xs text-slate-500">{{ $entry->description ?: 'Ledger adjustment' }}</div></td>
                            <td class="px-3 py-2">{{ $entry->property?->name ?? 'Portfolio' }}</td>
                            <td class="px-3 py-2 text-xs">
                                @if ($entry->reference_type === 'pm_invoice' && $entry->reference_id)
                                    <a href="{{ route('property.landlord.documents.invoice', ['invoice' => $entry->reference_id]) }}" class="text-emerald-700 underline">Invoice #{{ $entry->reference_id }}</a>
                                @elseif ($entry->reference_type === 'pm_landlord_remittance_request')
                                    <a href="{{ route('property.landlord.earnings.remittances') }}" class="text-emerald-700 underline">Payout request #{{ $entry->reference_id }}</a>
                                @elseif ($entry->reference_type === 'maintenance_vendor_payment' && $entry->reference_id)
                                    <a href="{{ route('property.landlord.maintenance.jobs.show', ['job' => $entry->reference_id]) }}" class="text-emerald-700 underline">Maintenance job #{{ $entry->reference_id }}</a>
                                @elseif ($entry->reference_type)
                                    {{ $entry->reference_type }}{{ $entry->reference_id ? ' #'.$entry->reference_id : '' }}
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ $entry->direction === \App\Models\PmLandlordLedgerEntry::DIRECTION_DEBIT ? \App\Services\Property\PropertyMoney::kes((float) $entry->amount) : '—' }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ $entry->direction === \App\Models\PmLandlordLedgerEntry::DIRECTION_CREDIT ? \App\Services\Property\PropertyMoney::kes((float) $entry->amount) : '—' }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ \App\Services\Property\PropertyMoney::kes((float) $entry->balance_after) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-3 py-6 text-center text-slate-500">No ledger movements posted in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($moneyTrail->count() >= 250)
            <p class="mt-2 text-xs text-slate-500">Showing the latest 250 entries here. Download the CSV for the full period.</p>
        @endif
    </div>

    <div class="px-4 pb-4">
        <h4 class="text-sm font-semibold mb-2">Payout requests</h4>
        <div class="rounded-xl border border-slate-200 dark:border-slate-700 overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-50 dark:bg-slate-900/60 text-left text-xs uppercase text-slate-500">
                    <tr><th class="px-3 py-2">Requested</th><th class="px-3 py-2">Destination</th><th class="px-3 py-2 text-right">Amount</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">Payment confirmation / agency update</th></tr>
                </thead>
                <tbody>
                    @forelse ($remittanceRequests as $requestRow)
                        <tr class="border-t border-slate-100 dark:border-slate-700/70">
                            <td class="px-3 py-2 whitespace-nowrap">{{ $requestRow->created_at?->format('Y-m-d H:i') ?? '—' }}</td>
                            <td class="px-3 py-2">{{ strtoupper($requestRow->destination) }} · {{ $requestRow->destination_detail }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ \App\Services\Property\PropertyMoney::kes((float) $requestRow->amount) }}</td>
                            <td class="px-3 py-2">{{ $requestRow->statusLabel() }}</td>
                            <td class="px-3 py-2">{{ $requestRow->paid_at?->format('Y-m-d') ?? '—' }}{{ $requestRow->paid_reference ? ' · '.$requestRow->paid_reference : '' }}@if ($requestRow->receipt_path)<a href="{{ route('property.landlord.earnings.remittances.proof', $requestRow) }}" class="block text-emerald-700 underline">{{ $requestRow->receipt_original_name ?: 'Download proof' }}</a>@endif @if ($requestRow->agency_notes)<div class="mt-1 text-xs text-slate-500">{{ $requestRow->agency_notes }}</div>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-6 text-center text-slate-500">No payout requests created or paid in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($remittanceRequests->count() >= 100)
            <p class="mt-2 text-xs text-slate-500">Showing the latest 100 requests here. The CSV includes all matching requests.</p>
        @endif
    </div>
</section>
