<x-property-layout>
    <x-slot name="header">Allocate Unmatched Payment</x-slot>

    <x-property.page
        title="Allocate Unmatched Payment"
        subtitle="Match the receipt to a tenant and, when needed, split it across that tenant’s open invoices."
    >
        <div class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="text-xs font-bold uppercase tracking-widest text-slate-500">Unmatched receipt</div>
            <div class="mt-1 text-lg font-black text-slate-900">{{ $item->transaction_id }}</div>
            <div class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                <div><div class="text-xs text-slate-500">Amount</div><div class="font-bold text-slate-900">KES {{ number_format((float) $item->amount, 2) }}</div></div>
                <div><div class="text-xs text-slate-500">Date</div><div class="font-bold text-slate-900">{{ optional($item->created_at)->format('Y-m-d H:i') }}</div></div>
                <div><div class="text-xs text-slate-500">Account</div><div class="font-bold text-slate-900">{{ $item->account_number ?: '—' }}</div></div>
                <div><div class="text-xs text-slate-500">Phone</div><div class="font-bold text-slate-900"><x-phone-link :value="$item->phone" /></div></div>
            </div>
            <div class="mt-3 text-sm"><span class="text-xs text-slate-500">Reason: </span><span class="font-semibold text-slate-800">{{ $item->reason }}</span></div>
        </div>

        <form
            method="POST"
            action="{{ route('property.equity.unmatched.assign', $item) }}"
            data-invoice-url-template="{{ route('property.equity.unmatched.tenant_invoices', ['tenant' => '__TENANT__']) }}"
            class="space-y-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
        >
            @csrf
            <div class="grid gap-3 md:grid-cols-[minmax(14rem,1fr)_2fr]">
                <div>
                    <label for="tenant-search" class="text-xs font-bold uppercase tracking-widest text-slate-600">Search tenant</label>
                    <input id="tenant-search" type="search" autocomplete="off" placeholder="Name, phone, account number" class="mt-1 block w-full rounded-xl border-slate-300 shadow-sm">
                </div>
                <div>
                    <label for="tenant-id" class="text-xs font-bold uppercase tracking-widest text-slate-600">Tenant</label>
                    <select id="tenant-id" name="tenant_id" class="mt-1 block w-full rounded-xl border-slate-300 shadow-sm" required>
                        <option value="">Choose tenant…</option>
                        @foreach ($tenants as $tenant)
                            <option value="{{ $tenant->id }}" data-search="{{ strtolower($tenant->name.' '.$tenant->phone.' '.$tenant->account_number) }}" @selected((int) old('tenant_id') === (int) $tenant->id)>
                                {{ $tenant->name }}{{ $tenant->account_number ? ' • '.$tenant->account_number : '' }}{{ $tenant->phone ? ' • '.$tenant->phone : '' }}
                            </option>
                        @endforeach
                    </select>
                    @error('tenant_id')<div class="mt-1 text-sm text-rose-600">{{ $message }}</div>@enderror
                </div>
            </div>

            <section class="rounded-xl border border-slate-200 bg-slate-50 p-4" aria-live="polite">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 class="font-bold text-slate-900">Split across open invoices</h2>
                        <p class="mt-1 text-sm text-slate-600">Enter an amount beside each unit or invoice you want to pay. Leave all amounts blank to use automatic oldest-invoice allocation.</p>
                    </div>
                    <div id="invoice-loading" class="hidden text-sm text-slate-500">Loading invoices…</div>
                </div>
                <input id="invoice-search" type="search" autocomplete="off" placeholder="Filter open invoices by property or unit" class="mt-3 block w-full rounded-lg border-slate-300 text-sm shadow-sm" disabled>
                <div id="invoice-list" class="mt-3 space-y-2">
                    <p class="text-sm text-slate-500">Choose a tenant to see open invoices.</p>
                </div>
                @error('allocation_plan')<div class="mt-2 text-sm text-rose-600">{{ $message }}</div>@enderror
            </section>

            <div>
                <label for="allocation-note" class="text-xs font-bold uppercase tracking-widest text-slate-600">Internal note (optional)</label>
                <input id="allocation-note" type="text" name="note" value="{{ old('note') }}" maxlength="255" class="mt-1 block w-full rounded-xl border-slate-300 shadow-sm" placeholder="Verified with tenant or payer by phone">
                @error('note')<div class="mt-1 text-sm text-rose-600">{{ $message }}</div>@enderror
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <a href="{{ route('property.equity.unmatched') }}" class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50">Back to unmatched</a>
                <button type="submit" class="rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">Allocate & Post Payment</button>
            </div>
        </form>
    </x-property.page>

    <script>
        (() => {
            const form = document.querySelector('form[data-invoice-url-template]');
            if (!form) return;
            const tenantSearch = document.getElementById('tenant-search');
            const tenantSelect = document.getElementById('tenant-id');
            const invoiceSearch = document.getElementById('invoice-search');
            const invoiceList = document.getElementById('invoice-list');
            const loading = document.getElementById('invoice-loading');
            let requestId = 0;

            tenantSearch.addEventListener('input', () => {
                const term = tenantSearch.value.trim().toLowerCase();
                Array.from(tenantSelect.options).forEach((option, index) => {
                    if (index === 0) return;
                    option.hidden = term !== '' && !(option.dataset.search || '').includes(term);
                });
            });

            tenantSelect.addEventListener('change', async () => {
                const tenantId = tenantSelect.value;
                invoiceList.replaceChildren();
                invoiceSearch.value = '';
                invoiceSearch.disabled = !tenantId;
                if (!tenantId) {
                    invoiceList.textContent = 'Choose a tenant to see open invoices.';
                    return;
                }
                const currentRequest = ++requestId;
                loading.classList.remove('hidden');
                const url = form.dataset.invoiceUrlTemplate.replace('__TENANT__', encodeURIComponent(tenantId));
                try {
                    const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (!response.ok) throw new Error('Could not load this tenant’s invoices.');
                    const payload = await response.json();
                    if (currentRequest !== requestId) return;
                    invoiceList.replaceChildren();
                    if (!payload.invoices?.length) {
                        invoiceList.textContent = 'This tenant has no open invoices. The payment will remain available as tenant credit.';
                        return;
                    }
                    payload.invoices.forEach((invoice, index) => {
                        const row = document.createElement('div');
                        row.className = 'grid gap-2 rounded-lg border border-slate-200 bg-white p-3 md:grid-cols-[1fr_12rem] md:items-center';
                        row.dataset.search = `${invoice.property} ${invoice.unit} ${invoice.invoice_no} ${invoice.type}`.toLowerCase();
                        const detail = document.createElement('div');
                        const title = document.createElement('div');
                        title.className = 'font-semibold text-slate-900';
                        title.textContent = `${invoice.property} · ${invoice.unit}`;
                        const sub = document.createElement('div');
                        sub.className = 'mt-0.5 text-xs text-slate-600';
                        sub.textContent = `${invoice.invoice_no} · ${invoice.type}${invoice.due_date ? ` · Due ${invoice.due_date}` : ''} · Balance KES ${Number(invoice.balance).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
                        detail.append(title, sub);
                        const inputWrap = document.createElement('div');
                        const label = document.createElement('label');
                        label.className = 'mb-1 block text-xs font-semibold text-slate-600';
                        label.textContent = 'Amount to allocate (KES)';
                        const invoiceId = document.createElement('input');
                        invoiceId.type = 'hidden';
                        invoiceId.name = `allocation_plan[${index}][invoice_id]`;
                        invoiceId.value = invoice.id;
                        const amount = document.createElement('input');
                        amount.type = 'number';
                        amount.name = `allocation_plan[${index}][amount]`;
                        amount.min = '0';
                        amount.max = Number(invoice.balance).toFixed(2);
                        amount.step = '0.01';
                        amount.inputMode = 'decimal';
                        amount.placeholder = 'Leave blank for auto';
                        amount.className = 'block w-full rounded-lg border-slate-300 text-sm shadow-sm';
                        inputWrap.append(label, invoiceId, amount);
                        row.append(detail, inputWrap);
                        invoiceList.append(row);
                    });
                } catch (error) {
                    invoiceList.textContent = error.message || 'Could not load open invoices.';
                } finally {
                    if (currentRequest === requestId) loading.classList.add('hidden');
                }
            });
            invoiceSearch.addEventListener('input', () => {
                const term = invoiceSearch.value.trim().toLowerCase();
                invoiceList.querySelectorAll('[data-search]').forEach((row) => {
                    row.hidden = term !== '' && !row.dataset.search.includes(term);
                });
            });
            if (tenantSelect.value) tenantSelect.dispatchEvent(new Event('change'));
        })();
    </script>
</x-property-layout>
