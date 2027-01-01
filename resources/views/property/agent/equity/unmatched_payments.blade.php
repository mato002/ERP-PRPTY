<x-property-layout>
    <x-slot name="header">Unmatched Payments</x-slot>

    <x-property.page
        title="Unmatched Payments"
        subtitle="Credits that could not be auto-linked to a tenant — bank statement, M-Pesa SMS, paybill API, or manual ingest. Assign a tenant here."
    >
        <div
            x-data="{ printOpen: false, printUrl: '{{ route('property.equity.unmatched.print', request()->query()) }}' }"
            class="space-y-4"
        >
        <form method="get" data-auto-apply-filters="true" class="mb-4 flex flex-wrap items-end gap-2 lg:flex-nowrap">
            <div class="min-w-[14rem] flex-1">
                <label class="text-xs text-slate-500">Search</label>
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Txn, phone, reason..." autocomplete="off" data-live-row-filter="1" class="block w-full rounded-xl border-slate-300 shadow-sm">
            </div>
            <div class="w-36 shrink-0">
                <label class="text-xs text-slate-500">From</label>
                <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="block w-full rounded-xl border-slate-300 shadow-sm">
            </div>
            <div class="w-36 shrink-0">
                <label class="text-xs text-slate-500">To</label>
                <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="block w-full rounded-xl border-slate-300 shadow-sm">
            </div>
            <div class="w-40 shrink-0">
                <label class="text-xs text-slate-500">Source</label>
                <select name="source" class="block w-full rounded-xl border-slate-300 shadow-sm">
                    <option value="">All sources</option>
                    @forelse (($sourceOptions ?? []) as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['source'] ?? '') === (string) $value)>{{ $label }}</option>
                    @empty
                        <option value="equity" @selected(($filters['source'] ?? '') === 'equity')>Equity</option>
                        <option value="sms_forwarder" @selected(($filters['source'] ?? '') === 'sms_forwarder')>SMS ingest</option>
                        <option value="statement_import" @selected(($filters['source'] ?? '') === 'statement_import')>Bank statement</option>
                    @endforelse
                </select>
            </div>
            <div class="w-28 shrink-0">
                <label class="text-xs text-slate-500">Per page</label>
                <select name="per_page" class="block w-full rounded-xl border-slate-300 shadow-sm">
                    @foreach ([10, 30, 50, 100, 200] as $size)
                        <option value="{{ $size }}" @selected((int) ($filters['per_page'] ?? 100) === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </div>
            <a href="{{ route('property.equity.unmatched') }}" class="shrink-0 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Reset</a>
        </form>

        <div class="mb-4 flex flex-wrap items-center gap-2">
            <a href="{{ route('property.revenue.reconciliation') }}" class="rounded-xl border border-teal-200 bg-teal-50 px-4 py-2 text-sm font-semibold text-teal-800">Payment reconciliation workspace</a>
            <form method="post" action="{{ route('property.equity.unmatched.rematch_all', request()->query()) }}" data-swal-confirm="Auto re-match all currently filtered unmatched payments?">
                @csrf
                <button
                    type="submit"
                    class="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700"
                >
                    Auto re-match all
                </button>
            </form>
            @include('property.agent.partials.export_dropdown', [
                'csvUrl' => route('property.equity.unmatched.export', array_merge(request()->query(), ['format' => 'csv'])),
                'xlsUrl' => route('property.equity.unmatched.export', array_merge(request()->query(), ['format' => 'xls'])),
                'pdfUrl' => route('property.equity.unmatched.export', array_merge(request()->query(), ['format' => 'pdf'])),
            ])
            <a href="{{ route('property.equity.matched', request()->only(['q', 'from', 'to', 'source'])) }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                View Matched Payments
            </a>
            <button
                type="button"
                @click="printOpen = true"
                class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
            >
                Print
            </button>
        </div>

        <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
            <table class="w-full min-w-[72rem] text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-4 py-3 text-left font-bold">Date</th>
                        <th class="px-4 py-3 text-left font-bold">Transaction</th>
                        <th class="px-4 py-3 text-right font-bold">Amount</th>
                        <th class="px-4 py-3 text-left font-bold">Account</th>
                        <th class="px-4 py-3 text-left font-bold">Phone</th>
                        <th class="px-4 py-3 text-left font-bold">Source</th>
                        <th class="px-4 py-3 text-left font-bold min-w-[20rem]">Message</th>
                        <th class="px-4 py-3 text-left font-bold">Reason</th>
                        <th class="px-4 py-3 text-right font-bold">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($items as $item)
                        <tr>
                            <td class="px-4 py-3">{{ optional($item->created_at)->format('Y-m-d H:i') }}</td>
                            <td class="px-4 py-3">{{ $item->transaction_id }}</td>
                            <td class="px-4 py-3 text-right">{{ number_format((float) $item->amount, 2) }}</td>
                            <td class="px-4 py-3">{{ $item->account_number ?: '—' }}</td>
                            <td class="px-4 py-3"><x-phone-link :value="$item->phone" /></td>
                            <td class="px-4 py-3">{{ $item->source_label ?? 'Equity' }}</td>
                            <td class="px-4 py-3 align-top">
                                @if (! empty($item->display_message))
                                    <div class="whitespace-pre-wrap break-words text-xs leading-relaxed text-slate-700">{{ $item->display_message }}</div>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $item->reason }}</td>
                            <td class="px-4 py-3 text-right">
                                <form method="post" action="{{ route('property.equity.unmatched.rematch', $item) }}" data-turbo="false" class="inline-block">
                                    @csrf
                                    <button
                                        type="submit"
                                        class="inline-flex items-center rounded-xl border border-indigo-300 bg-indigo-50 px-3 py-2 text-xs font-bold text-indigo-700 hover:bg-indigo-100"
                                    >
                                        Auto re-match
                                    </button>
                                </form>
                                <a
                                    href="{{ route('property.equity.unmatched.show', array_merge(['unassignedPayment' => $item], request()->query())) }}"
                                    class="ml-2 inline-flex items-center rounded-xl bg-emerald-600 px-3 py-2 text-xs font-bold text-white hover:bg-emerald-700"
                                >
                                    Allocate
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-4 py-8 text-center text-slate-500">No unmatched transactions.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-slate-600">
                Showing {{ $items->firstItem() ?? 0 }}-{{ $items->lastItem() ?? 0 }} of {{ $items->total() }}
            </p>
            {{ $items->links() }}
        </div>

        <section class="overflow-hidden rounded-2xl border border-amber-200 bg-white shadow-sm">
            <div class="border-b border-amber-100 px-4 py-3"><h2 class="font-bold text-slate-900">Unmatched Payments receipts</h2><p class="text-xs text-slate-600">These arrived as property payment records and can be allocated here, including a split across open invoices for one tenant.</p></div>
            <div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="bg-slate-50"><tr><th class="px-3 py-2 text-left">Date / reference</th><th class="px-3 py-2 text-left">Current tenant</th><th class="px-3 py-2 text-right">Amount</th><th class="px-3 py-2 text-left">Allocate</th></tr></thead><tbody class="divide-y divide-slate-100">
                @forelse ($pmUnmatchedPayments as $payment)
                    <tr><td class="px-3 py-3">{{ optional($payment->paid_at ?? $payment->created_at)->format('Y-m-d H:i') }}<br><span class="font-mono text-xs text-slate-500">{{ $payment->external_ref ?: 'PAY-'.$payment->id }}</span></td><td class="px-3 py-3">{{ $payment->tenant?->name ?: 'Tenant not linked' }}</td><td class="px-3 py-3 text-right font-semibold">{{ \App\Services\Property\PropertyMoney::kes((float) $payment->amount) }}</td><td class="px-3 py-3">
                        <form method="post" action="{{ route('property.payments.allocate_unmatched', $payment) }}" x-data="{ tenantUrl:@js(route('property.revenue.payments.reconciliation_tenant_options', absolute:false)), invoiceUrl:@js(route('property.revenue.payments.reconciliation_invoice_options', absolute:false)), q:'', tenants:[], tenantId:'', invoices:[], chosen:{}, amounts:{}, async find() { if(this.q.trim().length<2){this.tenants=[];return;} const u=new URL(this.tenantUrl,location.origin);u.searchParams.set('q',this.q);const r=await fetch(u,{headers:{Accept:'application/json'}});this.tenants=(await r.json()).tenants||[]; }, async load() { this.invoices=[];this.chosen={};this.amounts={};if(!this.tenantId)return;const u=new URL(this.invoiceUrl,location.origin);u.searchParams.set('tenant_id',this.tenantId);const r=await fetch(u,{headers:{Accept:'application/json'}});this.invoices=(await r.json()).invoices||[]; }, toggle(id) {this.chosen[id]=!this.chosen[id];if(this.chosen[id])this.amounts[id]=this.invoices.find(i=>i.id===id)?.balance||0;else delete this.amounts[id];} }" class="min-w-72 space-y-2">@csrf
                            <input type="search" x-model="q" @input.debounce.250ms="find()" placeholder="Search tenant, phone, account or unit" class="w-full rounded-lg border-slate-300 px-2 py-1.5 text-xs">
                            <select name="tenant_id" x-model="tenantId" @change="load()" required class="w-full rounded-lg border-slate-300 px-2 py-1.5 text-xs"><option value="">Choose tenant…</option><template x-for="t in tenants" :key="t.id"><option :value="t.id" x-text="t.label"></option></template></select>
                            <div x-show="invoices.length" class="max-h-32 space-y-1 overflow-y-auto rounded border border-slate-200 p-2"><template x-for="i in invoices" :key="i.id"><label class="flex items-center gap-2 text-xs"><input type="checkbox" @change="toggle(i.id)"><span class="min-w-0 flex-1 truncate" x-text="i.label"></span><input x-show="chosen[i.id]" :disabled="!chosen[i.id]" type="hidden" :name="'allocations['+i.id+'][invoice_id]'" :value="i.id"><input x-show="chosen[i.id]" :disabled="!chosen[i.id]" type="number" step="0.01" min="0.01" :max="i.balance" :name="'allocations['+i.id+'][amount]'" x-model="amounts[i.id]" class="w-20 rounded border-slate-300 px-1 py-1 text-right"></label></template></div>
                            <button class="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-bold text-white">Allocate to Tenant</button>
                        </form>
                    </td></tr>
                @empty<tr><td colspan="4" class="px-4 py-5 text-center text-slate-500">No unmatched Payments receipts.</td></tr>@endforelse
            </tbody></table></div>
        </section>

        <div
            x-show="printOpen"
            x-cloak
            class="fixed inset-0 z-[70] bg-slate-900/50 p-4"
        >
            <div class="mx-auto flex h-full max-w-5xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                    <h3 class="text-sm font-semibold text-slate-900">Print Preview - Unmatched Payments</h3>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="$refs.printFrame?.contentWindow?.print()"
                            class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700"
                        >
                            Print
                        </button>
                        <button
                            type="button"
                            @click="printOpen = false"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            Close
                        </button>
                    </div>
                </div>
                <iframe x-ref="printFrame" :src="printUrl" class="h-full w-full border-0"></iframe>
            </div>
        </div>
        </div>
    </x-property.page>
</x-property-layout>

