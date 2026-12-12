<form
    method="post"
    action="{{ route('property.payments.store_advance') }}"
    enctype="multipart/form-data"
    data-turbo-frame="property-main"
    data-advance-preview-url="{{ $advancePreviewUrl ?? route('property.revenue.payments.advance_preview', absolute: false) }}"
    x-data="{ advanceTab: @js($errors->hasAny(['channel', 'amount', 'paid_at', 'external_ref']) ? 'transaction' : ($errors->hasAny(['bank_account_id', 'sender_name', 'sender_phone', 'proof_attachment', 'notes', 'send_receipt']) ? 'receipt' : 'payment')), selectAdvanceTab(event) { const panel = event.target.closest('[data-advance-tab-panel]'); if (panel) this.advanceTab = panel.dataset.advanceTabPanel; } }"
    @invalid.capture="selectAdvanceTab($event)"
    class="rounded-2xl border border-emerald-200/80 dark:border-emerald-800 bg-emerald-50/30 dark:bg-emerald-950/20 p-4 sm:p-5 space-y-3"
>
    @csrf
    <input type="hidden" name="payment_form" value="advance" />
    @if (! empty($returnTo))<input type="hidden" name="return_to" value="{{ $returnTo }}" />@endif
    @if (! empty($returnTenantId))<input type="hidden" name="return_tenant_id" value="{{ $returnTenantId }}" />@endif
    @if (! empty($returnTab))<input type="hidden" name="return_tab" value="{{ $returnTab }}" />@endif
    <h3 class="text-sm font-semibold text-emerald-900 dark:text-emerald-200">Record advance payment</h3>
    <div class="flex gap-2 overflow-x-auto border-b border-slate-200 dark:border-slate-700" role="tablist" aria-label="Advance payment details">
        <button type="button" role="tab" @click="advanceTab = 'payment'" :aria-selected="advanceTab === 'payment'" :class="advanceTab === 'payment' ? 'border-emerald-600 text-emerald-700 dark:text-emerald-300' : 'border-transparent text-slate-600 dark:text-slate-300'" class="shrink-0 border-b-2 px-3 py-2 text-sm font-semibold">Payment</button>
        <button type="button" role="tab" @click="advanceTab = 'transaction'" :aria-selected="advanceTab === 'transaction'" :class="advanceTab === 'transaction' ? 'border-emerald-600 text-emerald-700 dark:text-emerald-300' : 'border-transparent text-slate-600 dark:text-slate-300'" class="shrink-0 border-b-2 px-3 py-2 text-sm font-semibold">Transaction</button>
        <button type="button" role="tab" @click="advanceTab = 'receipt'" :aria-selected="advanceTab === 'receipt'" :class="advanceTab === 'receipt' ? 'border-emerald-600 text-emerald-700 dark:text-emerald-300' : 'border-transparent text-slate-600 dark:text-slate-300'" class="shrink-0 border-b-2 px-3 py-2 text-sm font-semibold">Payer &amp; receipt</button>
    </div>
    <section data-advance-tab-panel="payment" x-show="advanceTab === 'payment'" x-cloak>
    <div class="grid gap-3 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Advance type *</label>
            <select name="advance_type" required data-advance-type class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm">
                <option value="prepaid_rent" @selected(old('advance_type', 'prepaid_rent') === 'prepaid_rent')>Prepaid rent / future invoices (auto-applies)</option>
                <option value="general_credit" @selected(old('advance_type') === 'general_credit')>General tenant credit (manual application)</option>
                <option value="utilities_credit" @selected(old('advance_type') === 'utilities_credit')>Water / service charge credit (manual application)</option>
                <option value="held_security_deposit" @selected(old('advance_type') === 'held_security_deposit')>Held security deposit (restricted; refundable)</option>
            </select>
            @error('advance_type')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2">
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Tenant *</label>
            @if (! empty($fixedTenant))
                <input type="hidden" name="pm_tenant_id" value="{{ $fixedTenant->id }}" />
                <div class="mt-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800">{{ $fixedTenant->name }}</div>
            @else
                <x-property.quick-create-select
                    selectId="advance-payment-tenant-select"
                    name="pm_tenant_id"
                    :required="true"
                    :searchable="true"
                    :search-endpoint="$tenantOptionsUrl ?? null"
                    :options="\App\Support\Property\PmTenantSelectOptions::fromCollection($tenantsForAdvance, old('pm_tenant_id'))"
                    :create="\App\Support\Property\PmTenantQuickCreateFields::quickCreateConfig()"
                />
            @endif
            @error('pm_tenant_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            <div data-advance-outstanding class="mt-2 hidden rounded-lg border border-slate-200 bg-white/80 p-3 text-xs text-slate-700" aria-live="polite">
                <div class="grid grid-cols-3 gap-2">
                    <div><span class="block text-slate-500">Open invoices</span><strong data-advance-open>{{ $workspaceCurrency }} 0.00</strong></div>
                    <div><span class="block text-slate-500">Amount entered</span><strong data-advance-entered>{{ $workspaceCurrency }} 0.00</strong></div>
                    <div><span data-advance-credit-label class="block text-slate-500">Advance credit</span><strong data-advance-credit>{{ $workspaceCurrency }} 0.00</strong></div>
                </div>
                <p data-advance-invoices class="mt-2 text-slate-500"></p>
            </div>
        </div>
    </div>
    </section>
    <section data-advance-tab-panel="transaction" x-show="advanceTab === 'transaction'" x-cloak>
    <div class="grid gap-3 sm:grid-cols-2">
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Channel *</label>
            <select name="channel" required data-advance-channel class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm">
                @foreach (['mpesa' => 'M-Pesa', 'bank' => 'Bank transfer', 'cash' => 'Cash', 'card' => 'Card', 'cheque' => 'Cheque'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('channel', 'cash') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('channel')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Amount ({{ $workspaceCurrency }}) *</label>
            <input type="number" name="amount" value="{{ old('amount') }}" step="0.01" min="0.01" required data-advance-amount class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm" />
            @error('amount')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Paid at</label>
            <input type="datetime-local" name="paid_at" value="{{ old('paid_at', now()->format('Y-m-d\\TH:i')) }}" data-advance-paid-at class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm" />
            @error('paid_at')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label data-advance-ref-label for="advance-payment-external-ref" class="block text-xs font-medium text-slate-600 dark:text-slate-400">External reference</label>
            <input id="advance-payment-external-ref" type="text" name="external_ref" value="{{ old('external_ref') }}" maxlength="128" data-advance-ref class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm" placeholder="Optional for cash" />
            @error('external_ref')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2 rounded-lg border border-sky-200 bg-sky-50/70 p-3 dark:border-sky-900 dark:bg-sky-950/20" data-mpesa-parser>
            <label for="advance-payment-mpesa-sms" class="block text-xs font-semibold text-sky-900 dark:text-sky-200">Paste M-Pesa SMS to auto-fill</label>
            <div class="mt-2 flex flex-col gap-2 sm:flex-row">
                <textarea id="advance-payment-mpesa-sms" rows="2" data-mpesa-sms class="w-full rounded-lg border border-sky-200 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-gray-900" placeholder="Paste the M-Pesa confirmation message here"></textarea>
                <button type="button" data-parse-mpesa class="shrink-0 self-start rounded-lg bg-sky-700 px-3 py-2 text-sm font-semibold text-white hover:bg-sky-800">Fill payment details</button>
            </div>
            <p data-mpesa-parse-status class="mt-1 text-xs text-sky-800 dark:text-sky-200" aria-live="polite">Extracts the code, amount, payer, phone and date when present. Review before saving.</p>
        </div>
    </div>
    </section>
    <section data-advance-tab-panel="receipt" x-show="advanceTab === 'receipt'" x-cloak>
    <div class="grid gap-3 sm:grid-cols-2">
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Deposit to (bank / cash account)</label>
            <select name="bank_account_id" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm">
                <option value="">Select account (optional)</option>
                @foreach (($cashAccounts ?? collect()) as $account)
                    <option value="{{ $account->id }}" @selected((string) old('bank_account_id', ($cashAccounts ?? collect())->firstWhere('code', '1100')?->id) === (string) $account->id)>{{ trim(($account->code ? $account->code.' · ' : '').$account->name) }}</option>
                @endforeach
            </select>
            @error('bank_account_id')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Payer name (defaults to tenant)</label>
            <input type="text" name="sender_name" value="{{ old('sender_name') }}" maxlength="160" data-advance-payer-name class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm" placeholder="Tenant name if blank" />
            @error('sender_name')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Payer phone (defaults to tenant)</label>
            <input type="text" name="sender_phone" value="{{ old('sender_phone') }}" maxlength="40" data-advance-payer-phone class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm" placeholder="Tenant phone if blank" />
            @error('sender_phone')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2">
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Attach slip / receipt image (optional)</label>
            <input type="file" name="proof_attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm" />
            @error('proof_attachment')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2">
            <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Notes (optional)</label>
            <input type="text" name="notes" value="{{ old('notes') }}" maxlength="500" placeholder="e.g. Prepaid rent for upcoming months" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 px-3 py-2 text-sm" />
            @error('notes')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>
    </div>
    <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
        <input type="hidden" name="send_receipt" value="0" />
        <input type="checkbox" name="send_receipt" value="1" @checked(old('send_receipt', '1') === '1') class="h-4 w-4 shrink-0 flex-none self-center accent-emerald-600 focus:ring-2 focus:ring-emerald-500" />
        Send SMS/email receipt to tenant
    </label>
    </section>
    <div class="flex flex-wrap gap-2">
        <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700">Save advance payment</button>
        <button type="submit" name="save_and_print" value="1" formtarget="_blank" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Save &amp; print advance receipt</button>
    </div>
</form>

@once
<script>
(() => {
    const money = value => `{{ $workspaceCurrency }} ${Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    const updateChannel = form => {
        const channel = form.querySelector('[data-advance-channel]')?.value || 'cash';
        const ref = form.querySelector('[data-advance-ref]');
        const label = form.querySelector('[data-advance-ref-label]');
        if (!ref || !label) return;
        const prompts = {
            mpesa: ['M-Pesa confirmation code *', 'e.g. QHG82K19M0'],
            bank: ['Bank reference number *', 'Bank slip / transaction reference'],
            cheque: ['Cheque number *', 'Enter cheque number'],
            card: ['Card transaction reference *', 'Enter card transaction reference'],
            cash: ['External reference', 'Optional for cash'],
        };
        const [caption, placeholder] = prompts[channel] || prompts.cash;
        label.textContent = caption;
        ref.placeholder = placeholder;
        ref.required = channel !== 'cash';
        const parser = form.querySelector('[data-mpesa-parser]');
        if (parser) parser.classList.toggle('hidden', channel !== 'mpesa');
    };
    const parseMpesaMessage = form => {
        const text = form.querySelector('[data-mpesa-sms]')?.value?.trim() || '';
        const status = form.querySelector('[data-mpesa-parse-status]');
        if (!text) { if (status) status.textContent = 'Paste an M-Pesa confirmation message first.'; return; }
        const set = (selector, value) => { const input = form.querySelector(selector); if (input && value) input.value = value; };
        const code = text.match(/\b([A-Z0-9]{8,12})\s+Confirmed\b/i)?.[1]
            || text.match(/\b(?:transaction(?:\s+code)?|receipt|reference)\s*(?:number|no\.?|:)?\s*([A-Z0-9]{8,12})\b/i)?.[1];
        const amount = text.match(/\bK(?:sh|ES)?\s*([\d,]+(?:\.\d{1,2})?)/i)?.[1];
        const phoneMatch = text.match(/(?:\+?254|0)\s?\d{2,3}[\s-]?\d{3}[\s-]?\d{3}\b/);
        const phone = phoneMatch?.[0]?.replace(/[\s-]/g, '');
        let payer = '';
        if (phoneMatch) {
            const beforePhone = text.slice(0, phoneMatch.index);
            const fromMatch = beforePhone.match(/(?:received from|from|paid by|payer)\s+(.{2,60})$/i);
            payer = fromMatch?.[1]?.replace(/[,:;\s-]+$/, '').trim() || '';
        }
        // Kenyan confirmations normally use dd/MM/yy. Capture the nearest date/time independently of other dates in the message.
        const dt = text.match(/\b(\d{1,2})[\/.](\d{1,2})[\/.](\d{2,4})(?:\s+at\s+(\d{1,2}):(\d{2})\s*([AP]M))?/i);
        let paidAt = '';
        if (dt) {
            const day = Number(dt[1]), month = Number(dt[2]);
            let year = Number(dt[3]); if (year < 100) year += 2000;
            let hour = Number(dt[4] || 0), minute = Number(dt[5] || 0);
            if (dt[6]) hour = hour % 12 + (/PM/i.test(dt[6]) ? 12 : 0);
            paidAt = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}T${String(hour).padStart(2, '0')}:${String(minute).padStart(2, '0')}`;
        }
        if (code) set('[data-advance-ref]', code.toUpperCase());
        if (amount) set('[data-advance-amount]', amount.replace(/,/g, ''));
        if (phone) set('[data-advance-payer-phone]', phone);
        if (payer) set('[data-advance-payer-name]', payer);
        if (paidAt) set('[data-advance-paid-at]', paidAt);
        const found = [code, amount, phone, payer, paidAt].filter(Boolean).length;
        if (status) status.textContent = found ? `Filled ${found} field${found === 1 ? '' : 's'}. Review all details before saving.` : 'Could not recognize payment details. Enter them manually.';
        loadPreview(form);
    };
    const loadPreview = async form => {
        const tenant = form.querySelector('[name="pm_tenant_id"]')?.value;
        const panel = form.querySelector('[data-advance-outstanding]');
        if (!panel) return;
        if (!tenant) { panel.classList.add('hidden'); return; }
        panel.classList.remove('hidden');
        panel.dataset.loading = 'true';
        try {
            const url = new URL(form.dataset.advancePreviewUrl, window.location.href);
            url.searchParams.set('pm_tenant_id', tenant);
            const paidAt = form.querySelector('[data-advance-paid-at]')?.value;
            if (paidAt) url.searchParams.set('paid_at', paidAt);
            const response = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok) throw new Error('Unable to load tenant balance');
            const data = await response.json();
            const payerName = form.querySelector('[data-advance-payer-name]');
            const payerPhone = form.querySelector('[data-advance-payer-phone]');
            if (payerName && (!payerName.value || payerName.dataset.tenantDefault === 'true')) {
                payerName.value = data.payer?.name || '';
                payerName.dataset.tenantDefault = 'true';
            }
            if (payerPhone && (!payerPhone.value || payerPhone.dataset.tenantDefault === 'true')) {
                payerPhone.value = data.payer?.phone || '';
                payerPhone.dataset.tenantDefault = 'true';
            }
            const amount = Math.max(0, Number(form.querySelector('[data-advance-amount]')?.value || 0));
            const outstanding = Math.max(0, Number(data.outstanding || 0));
            const type = form.querySelector('[data-advance-type]')?.value || 'prepaid_rent';
            const isRestricted = type === 'held_security_deposit';
            const isManualCredit = ['general_credit', 'utilities_credit'].includes(type);
            const applied = isRestricted || isManualCredit ? 0 : Math.min(amount, outstanding);
            const creditLabel = panel.querySelector('[data-advance-credit-label]');
            if (creditLabel) creditLabel.textContent = isRestricted ? 'Held deposit' : (type === 'utilities_credit' ? 'Utilities credit' : (isManualCredit ? 'General credit' : 'Advance credit'));
            panel.querySelector('[data-advance-open]').textContent = money(outstanding);
            panel.querySelector('[data-advance-entered]').textContent = money(amount);
            panel.querySelector('[data-advance-credit]').textContent = money(isRestricted || isManualCredit ? amount : Math.max(0, amount - outstanding));
            panel.querySelector('[data-advance-invoices]').textContent = isRestricted
                ? 'No invoices will be settled. The full payment is held as a restricted security deposit.'
                : isManualCredit
                ? (type === 'utilities_credit' ? 'No invoices will be settled automatically. Apply this credit manually to water or service-charge invoices.' : 'No invoices will be settled. The full payment is held as general credit for manual application.')
                : applied > 0
                ? `Will settle ${money(applied)} of open invoices, oldest first.`
                : outstanding > 0 ? 'Enter an amount to preview invoice settlement.' : 'No open invoices; the payment will be held as advance credit.';
        } catch (error) {
            panel.querySelector('[data-advance-invoices]').textContent = 'Could not load the invoice preview. The server will still apply the payment using its standard oldest-first rules.';
        } finally { delete panel.dataset.loading; }
    };
    const bind = root => root.querySelectorAll('form[data-advance-preview-url]').forEach(form => {
        if (form.dataset.advanceBound) return;
        form.dataset.advanceBound = 'true';
        updateChannel(form);
        form.querySelector('[data-parse-mpesa]')?.addEventListener('click', () => parseMpesaMessage(form));
        form.addEventListener('change', event => {
            if (event.target.matches('[data-advance-channel]')) updateChannel(form);
            if (event.target.matches('[data-advance-type]')) {
                loadPreview(form);
            }
            if (event.target.matches('[name="pm_tenant_id"], [data-advance-paid-at]')) loadPreview(form);
        });
        form.querySelectorAll('[data-advance-payer-name], [data-advance-payer-phone]').forEach(input => input.addEventListener('input', () => {
            if (input.value !== '') delete input.dataset.tenantDefault;
        }));
        form.querySelector('[data-advance-amount]')?.addEventListener('input', () => loadPreview(form));
        const tenant = form.querySelector('[name="pm_tenant_id"]');
        if (tenant?.value) loadPreview(form);
    });
    bind(document);
    document.addEventListener('turbo:load', () => bind(document));
    document.addEventListener('turbo:frame-load', event => bind(event.target));
})();
</script>
@endonce
