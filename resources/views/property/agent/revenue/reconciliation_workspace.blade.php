<x-property.workspace
    workspace="payments"
    title="Payment reconciliation"
    subtitle="Review incoming payments, confirm tenant matches, and reconcile imported statement lines."
    back-route="property.revenue.payments"
    :stats="[
        ['label' => 'Needs a tenant', 'value' => (string) ($counts['unmatched'] ?? 0), 'hint' => 'Unmatched and unassigned receipts'],
        ['label' => 'Pending confirmation', 'value' => (string) ($counts['pending'] ?? 0), 'hint' => 'Awaiting provider confirmation'],
        ['label' => 'Statement lines', 'value' => (string) ($counts['statement_lines'] ?? 0), 'hint' => 'Awaiting tenant link'],
    ]"
>
    <x-slot name="actions">
        <a href="{{ route('property.revenue.mpesa_inbox') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700">M-Pesa inbox</a>
        <a href="{{ route('property.revenue.statements.index') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700">Bank statements</a>
        <a href="{{ route('property.equity.unmatched') }}" class="rounded-xl bg-teal-700 px-4 py-2 text-sm font-semibold text-white">Open unmatched queue</a>
    </x-slot>

    @php
        $card = 'overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm';
        $th = 'px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500';
        $td = 'px-3 py-2.5 align-top text-sm text-slate-700';
    @endphp
    <div class="space-y-5">
        <section class="grid gap-3 sm:grid-cols-3">
            @foreach ([['Received '.$period['label'], $period['received']], ['Allocated to invoices', $period['allocated']], ['Not allocated to invoices¹', $period['awaiting_allocation']]] as [$label, $amount])
                <div class="rounded-xl border border-slate-200 bg-white p-4"><p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $label }}</p><p class="mt-1 text-lg font-bold text-slate-900">{{ \App\Services\Property\PropertyMoney::kes((float) $amount) }}</p></div>
            @endforeach
        </section>
        <p class="-mt-4 text-xs text-slate-500">¹ May include tenant credit, advance rent, or held deposits; this is not automatically an exception or refund amount.</p>
        <section class="{{ $card }}">
            <div class="border-b border-slate-100 px-4 py-3"><h2 class="font-semibold text-slate-900">Payments that need a tenant</h2><p class="text-xs text-slate-500">Match by account number or verified payer details. Do not match using amount alone.</p></div>
            <div class="overflow-x-auto"><table class="min-w-full"><thead class="bg-slate-50"><tr><th class="{{ $th }}">Received</th><th class="{{ $th }}">Reference</th><th class="{{ $th }}">Payer details</th><th class="{{ $th }}">Channel</th><th class="{{ $th }}">Amount</th><th class="{{ $th }}">Reason / next step</th></tr></thead><tbody class="divide-y divide-slate-100">
                @forelse ($unassigned as $item)
                    <tr><td class="{{ $td }} whitespace-nowrap">{{ $item->created_at?->format('d/m/Y H:i') ?? '—' }}</td><td class="{{ $td }} font-mono">{{ $item->transaction_id ?: '—' }}</td><td class="{{ $td }}">{{ $item->account_number ?: 'No account reference' }}<br><span class="text-xs text-slate-500">{{ $item->phone ?: 'No phone' }}</span></td><td class="{{ $td }}">{{ str($item->payment_method)->replace('_', ' ')->title() }}</td><td class="{{ $td }} font-semibold">{{ \App\Services\Property\PropertyMoney::kes((float) $item->amount) }}</td><td class="{{ $td }}">
                        <form method="post" action="{{ route('property.equity.unmatched.assign', $item) }}" class="min-w-64 space-y-1.5">
                            @csrf
                            <div x-data="{ endpoint: @js($tenantSearchUrl), q: '', options: [], async search() { if (this.q.trim().length < 2) { this.options = []; return; } const url = new URL(this.endpoint, window.location.origin); url.searchParams.set('q', this.q); const response = await fetch(url, { headers: { Accept: 'application/json' } }); const data = await response.json(); this.options = data.tenants || []; } }" class="space-y-1.5">
                                <input type="search" x-model="q" @input.debounce.300ms="search()" placeholder="Search tenant name, account or phone" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-xs" aria-label="Search tenant to assign">
                                <select name="tenant_id" required class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs"><option value="">Choose tenant…</option><template x-for="tenant in options" :key="tenant.id"><option :value="tenant.id" x-text="tenant.label"></option></template></select>
                            </div>
                            <input type="text" name="note" maxlength="255" placeholder="Reason / matching note (optional)" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
                            <button class="rounded-lg bg-teal-700 px-3 py-1.5 text-xs font-semibold text-white">Assign payment</button>
                        </form>
                    </td></tr>
                @empty
                    @if ($unmatchedPayments->isEmpty())<tr><td colspan="6" class="px-4 py-8 text-center text-sm text-slate-500">No unmatched receipts.</td></tr>@endif
                @endforelse
                @foreach ($unmatchedPayments as $payment)
                    <tr><td class="{{ $td }} whitespace-nowrap">{{ optional($payment->paid_at ?? $payment->created_at)->format('d/m/Y H:i') ?? '—' }}</td><td class="{{ $td }} font-mono">{{ $payment->external_ref ?: 'Payment #'.$payment->id }}</td><td class="{{ $td }}">{{ $payment->tenant?->name ?: 'Tenant not linked' }}<br><span class="text-xs text-slate-500">{{ $payment->tenant?->account_number ?: 'No account reference' }} · {{ $payment->tenant?->phone ?: 'No phone' }}</span></td><td class="{{ $td }}">{{ str($payment->channel)->replace('_', ' ')->title() }}</td><td class="{{ $td }} font-semibold">{{ \App\Services\Property\PropertyMoney::kes((float) $payment->amount) }}</td><td class="{{ $td }}">
                        <form method="post" action="{{ route('property.payments.allocate_unmatched', $payment) }}" x-data="{ tenantUrl: @js($tenantSearchUrl), invoiceUrl: @js(route('property.revenue.payments.reconciliation_invoice_options', absolute: false)), q: '', tenants: [], tenantId: '', invoices: [], chosen: {}, amounts: {}, async searchTenants() { if (this.q.trim().length < 2) { this.tenants = []; return; } const u = new URL(this.tenantUrl, location.origin); u.searchParams.set('q', this.q); const r = await fetch(u, {headers:{Accept:'application/json'}}); this.tenants = (await r.json()).tenants || []; }, async loadInvoices() { this.invoices=[]; this.chosen={}; this.amounts={}; if (!this.tenantId) return; const u = new URL(this.invoiceUrl, location.origin); u.searchParams.set('tenant_id', this.tenantId); const r=await fetch(u,{headers:{Accept:'application/json'}}); this.invoices=(await r.json()).invoices||[]; }, toggle(id) { this.chosen[id] = !this.chosen[id]; if (this.chosen[id]) this.amounts[id] = this.invoices.find(x=>x.id===id)?.balance || 0; else delete this.amounts[id]; } }" class="min-w-72 space-y-2">
                            @csrf
                            <input type="search" x-model="q" @input.debounce.250ms="searchTenants()" placeholder="Search tenant, phone, account or unit" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
                            <select name="tenant_id" x-model="tenantId" @change="loadInvoices()" required class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs"><option value="">Choose tenant…</option><template x-for="t in tenants" :key="t.id"><option :value="t.id" x-text="t.label"></option></template></select>
                            <div x-show="invoices.length" class="max-h-40 space-y-1 overflow-y-auto rounded border border-slate-200 p-2">
                                <template x-for="invoice in invoices" :key="invoice.id"><label class="flex items-center gap-2 text-xs"><input type="checkbox" @change="toggle(invoice.id)"><span class="min-w-0 flex-1 truncate" x-text="invoice.label"></span><input x-show="chosen[invoice.id]" :disabled="!chosen[invoice.id]" type="hidden" :name="'allocations['+invoice.id+'][invoice_id]'" :value="invoice.id"><input x-show="chosen[invoice.id]" :disabled="!chosen[invoice.id]" type="number" step="0.01" min="0.01" :max="invoice.balance" :name="'allocations['+invoice.id+'][amount]'" x-model="amounts[invoice.id]" class="w-20 rounded border-slate-300 px-1 py-1 text-right"></label></template>
                            </div>
                            <input type="text" name="note" maxlength="255" placeholder="Matching note (optional)" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
                            <button class="rounded-lg bg-teal-700 px-3 py-1.5 text-xs font-semibold text-white">Allocate to tenant</button>
                        </form>
                    </td></tr>
                @endforeach
            </tbody></table></div>
            @if ($unassigned->hasPages())<div class="border-t border-slate-100 p-3">{{ $unassigned->links() }}</div>@endif
            @if ($unmatchedPayments->hasPages())<div class="border-t border-slate-100 p-3">{{ $unmatchedPayments->links() }}</div>@endif
        </section>

        <section class="{{ $card }}">
            <div class="border-b border-slate-100 px-4 py-3"><h2 class="font-semibold text-slate-900">Pending payment confirmation</h2><p class="text-xs text-slate-500">Pending means the provider has not yet confirmed success; it is not yet a completed receipt.</p></div>
            <div class="overflow-x-auto"><table class="min-w-full"><thead class="bg-slate-50"><tr><th class="{{ $th }}">Started</th><th class="{{ $th }}">Tenant</th><th class="{{ $th }}">Channel</th><th class="{{ $th }}">Amount</th><th class="{{ $th }}">Status</th><th class="{{ $th }}">Action</th></tr></thead><tbody class="divide-y divide-slate-100">
                @forelse ($pendingPayments as $payment)
                    <tr><td class="{{ $td }}">{{ optional($payment->created_at)->format('d/m/Y H:i') ?? '—' }}</td><td class="{{ $td }}">{{ $payment->tenant?->name ?: 'Tenant not linked' }}<br><span class="text-xs text-slate-500">{{ $payment->tenant?->account_number ?: '—' }} · {{ $payment->tenant?->phone ?: '—' }}</span></td><td class="{{ $td }}">{{ str($payment->channel)->replace('_', ' ')->title() }}</td><td class="{{ $td }} font-semibold">{{ \App\Services\Property\PropertyMoney::kes((float) $payment->amount) }}</td><td class="{{ $td }}"><span class="rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">Awaiting confirmation</span></td><td class="{{ $td }}">
                        @if ($payment->channel === 'mpesa_stk')
                            <form method="post" action="{{ route('property.revenue.mpesa_inbox.verify_stk', $payment) }}">@csrf<button class="font-semibold text-indigo-700 hover:underline">Check M-Pesa status</button></form>
                        @else
                            <a href="{{ route('property.revenue.mpesa_inbox') }}" class="font-semibold text-indigo-700 hover:underline">Open M-Pesa inbox</a>
                        @endif
                    </td></tr>
                @empty<tr><td colspan="6" class="px-4 py-8 text-center text-sm text-slate-500">No payments are awaiting confirmation.</td></tr>@endforelse
            </tbody></table></div>
            @if ($pendingPayments->hasPages())<div class="border-t border-slate-100 p-3">{{ $pendingPayments->links() }}</div>@endif
        </section>

        <section class="{{ $card }}">
            <div class="border-b border-slate-100 px-4 py-3"><h2 class="font-semibold text-slate-900">Imported statement lines to review</h2><p class="text-xs text-slate-500">A line may already be linked to an unmatched receipt; use the statement to complete the match.</p></div>
            <div class="overflow-x-auto"><table class="min-w-full"><thead class="bg-slate-50"><tr><th class="{{ $th }}">Date</th><th class="{{ $th }}">Statement</th><th class="{{ $th }}">Reference / payer</th><th class="{{ $th }}">Amount</th><th class="{{ $th }}">Next step</th></tr></thead><tbody class="divide-y divide-slate-100">
                @forelse ($statementLines as $line)
                    <tr><td class="{{ $td }}">{{ $line->txn_date?->format('d/m/Y') ?? '—' }}</td><td class="{{ $td }}">{{ $line->statement?->bank_name ?: 'Imported statement' }} · {{ $line->statement?->account_name }}</td><td class="{{ $td }} font-mono">{{ $line->reference ?: ($line->counterparty ?: 'No reference') }}<br><span class="font-sans text-xs text-slate-500">{{ $line->counterparty ?: 'Payer unavailable' }} · {{ $line->phone ?: 'No phone' }}</span></td><td class="{{ $td }} font-semibold">{{ \App\Services\Property\PropertyMoney::kes((float) $line->amount) }}</td><td class="{{ $td }}">
                        @if ($line->statement && ! $line->isAllocatedToTenant())
                            <form method="post" action="{{ route('property.revenue.statements.lines.assign', [$line->statement, $line]) }}" class="min-w-64 space-y-1.5">@csrf
                                <div x-data="{ endpoint: @js($tenantSearchUrl), q: '', options: [], async search() { if (this.q.trim().length < 2) { this.options = []; return; } const url = new URL(this.endpoint, window.location.origin); url.searchParams.set('q', this.q); const response = await fetch(url, { headers: { Accept: 'application/json' } }); const data = await response.json(); this.options = data.tenants || []; } }" class="space-y-1.5">
                                    <input type="search" x-model="q" @input.debounce.300ms="search()" placeholder="Search tenant name, account or phone" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-xs" aria-label="Search tenant to assign">
                                    <select name="tenant_id" required class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs"><option value="">Choose tenant…</option><template x-for="tenant in options" :key="tenant.id"><option :value="tenant.id" x-text="tenant.label"></option></template></select>
                                </div>
                                <button class="rounded-lg bg-teal-700 px-3 py-1.5 text-xs font-semibold text-white">Match to tenant</button>
                            </form>
                        @else
                            <a class="font-semibold text-indigo-700 hover:underline" href="{{ $line->statement ? route('property.revenue.statements.show', $line->statement) : route('property.revenue.statements.index') }}">Open statement</a>
                        @endif
                    </td></tr>
                @empty<tr><td colspan="5" class="px-4 py-8 text-center text-sm text-slate-500">No statement lines need tenant matching.</td></tr>@endforelse
            </tbody></table></div>
            @if ($statementLines->hasPages())<div class="border-t border-slate-100 p-3">{{ $statementLines->links() }}</div>@endif
        </section>
        <p class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600">This workspace does not expose raw provider payloads. @if (auth()->user()?->hasPmPermission('settings.manage')) Review your agency’s record-retention period and privacy contact under <a class="font-semibold text-indigo-700 underline" href="{{ route('property.settings.onboarding') }}">Agency onboarding</a>. @endif A system match or internal reversal does not confirm a refund from Safaricom or a bank.</p>
    </div>
</x-property.workspace>
