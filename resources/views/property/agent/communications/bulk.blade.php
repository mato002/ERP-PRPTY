<x-property.workspace :compact-list="false"
    title="Bulk messaging"
    back-route="property.communications.index"
    :stats="$stats"
    :columns="$columns"
    :table-rows="$tableRows"
    :table-row-filters="$tableRowFilters"
    empty-title="No bulk jobs logged"
>
    <x-slot name="above">
        <section class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 shadow-sm">
            <div class="mb-3 flex flex-wrap items-end justify-between gap-2"><div><h2 class="font-semibold text-slate-900 dark:text-slate-100">Campaign performance</h2><p class="text-xs text-slate-500 dark:text-slate-400">Queue, acceptance, confirmed delivery, replies, and tracked SMS cost. WhatsApp fees are shown in Meta billing.</p></div><span class="text-xs text-slate-500">Last 20 campaigns</span></div>
            <div class="overflow-x-auto"><table class="w-full min-w-[680px] text-sm">
                <thead class="text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="border-b px-2 py-2">Campaign</th><th class="border-b px-2 py-2">Channel</th><th class="border-b px-2 py-2">Recipients</th><th class="border-b px-2 py-2">Pending</th><th class="border-b px-2 py-2">Accepted</th><th class="border-b px-2 py-2">Delivered</th><th class="border-b px-2 py-2">Failed</th><th class="border-b px-2 py-2">Replies</th><th class="border-b px-2 py-2">Cost (KSh)</th></tr></thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    @forelse(($campaigns ?? collect()) as $campaign)
                        @php($metric = ($campaignMetrics ?? collect())->get($campaign->id))
                        <tr><td class="px-2 py-2 font-medium text-slate-900 dark:text-slate-100">{{ $campaign->name ?: 'Campaign #'.$campaign->id }}</td><td class="px-2 py-2">{{ strtoupper($campaign->channel) }}</td><td class="px-2 py-2">{{ (int) ($metric->recipients_count ?? 0) }}</td><td class="px-2 py-2 text-amber-700">{{ (int) ($metric->pending_count ?? 0) }}</td><td class="px-2 py-2">{{ (int) ($metric->sent_count ?? 0) }}</td><td class="px-2 py-2 text-emerald-700">{{ (int) ($metric->delivered_count ?? 0) }}</td><td class="px-2 py-2 text-rose-700">{{ (int) ($metric->failed_count ?? 0) }}</td><td class="px-2 py-2">{{ (int) ($metric->replied_count ?? 0) }}</td><td class="px-2 py-2">{{ $campaign->channel === 'whatsapp' ? 'Meta billing' : number_format((float) ($metric->actual_cost ?? $campaign->estimated_cost ?? 0), 2) }}</td></tr>
                    @empty
                        <tr><td colspan="9" class="px-2 py-5 text-center text-sm text-slate-500">Campaign performance will appear after your first bulk send.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
        </section>
        <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 shadow-sm">
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('property.communications.bulk', absolute: false) }}" class="rounded-lg border border-slate-300 dark:border-slate-600 px-3 py-1.5 text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50">All bulk logs</a>
                <a href="{{ route('property.communications.bulk', array_merge((array) ($filters ?? []), ['channel' => 'sms']), absolute: false) }}" class="rounded-lg border border-emerald-300 px-3 py-1.5 text-xs font-medium text-emerald-700 hover:bg-emerald-50">SMS logs</a>
                <a href="{{ route('property.communications.bulk', array_merge((array) ($filters ?? []), ['channel' => 'email']), absolute: false) }}" class="rounded-lg border border-indigo-300 px-3 py-1.5 text-xs font-medium text-indigo-700 hover:bg-indigo-50">Email logs</a>
                <a href="{{ route('property.communications.bulk', array_merge((array) ($filters ?? []), ['channel' => 'whatsapp']), absolute: false) }}" class="rounded-lg border border-emerald-300 px-3 py-1.5 text-xs font-medium text-emerald-700 hover:bg-emerald-50">WhatsApp logs</a>
                <a href="{{ route('property.communications.bulk', array_merge((array) ($filters ?? []), ['status' => 'queued']), absolute: false) }}" class="rounded-lg border border-amber-300 px-3 py-1.5 text-xs font-medium text-amber-700 hover:bg-amber-50">Queued</a>
                <a href="{{ route('property.communications.bulk', array_merge((array) ($filters ?? []), ['status' => 'sent']), absolute: false) }}" class="rounded-lg border border-emerald-300 px-3 py-1.5 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Sent</a>
                @include('property.agent.partials.table_export_dropdown', ['route' => 'property.communications.bulk.export', 'query' => (array) ($filters ?? [])])
            </div>
        </div>

        <x-property.filter-toolbar
            :action="route('property.communications.bulk', absolute: false)"
            :reset-url="route('property.communications.bulk', absolute: false)"
            drawer-label="Bulk message filters"
            collapsible-secondary
            :more-filter-keys="['from', 'to']"
            :chip-labels="['q' => 'Search', 'channel' => 'Channel', 'status' => 'Status', 'from' => 'From', 'to' => 'To']"
        >
            <x-slot name="primary">
                <x-property.filter-field type="search" name="q" placeholder="Segment, notes…" :value="$filters['q'] ?? ''" wide />
                <x-property.filter-field type="select" name="channel" label="Channel" empty-option="All channels" :options="[
                    ['value' => 'sms', 'label' => 'SMS'],
                    ['value' => 'email', 'label' => 'Email'],
                    ['value' => 'whatsapp', 'label' => 'WhatsApp'],
                ]" :value="$filters['channel'] ?? ''" />
                <x-property.filter-field type="select" name="status" label="Status" empty-option="All statuses" :options="[
                    ['value' => 'sent', 'label' => 'Sent'],
                    ['value' => 'queued', 'label' => 'Queued'],
                    ['value' => 'failed', 'label' => 'Failed'],
                ]" :value="$filters['status'] ?? ''" />
            </x-slot>
            <x-slot name="secondary">
                <x-property.filter-field type="date" name="from" label="From" :value="$filters['from'] ?? ''" />
                <x-property.filter-field type="date" name="to" label="To" :value="$filters['to'] ?? ''" />
            </x-slot>
            <x-slot name="export">
                @include('property.agent.partials.table_export_dropdown', ['route' => 'property.communications.bulk.export', 'query' => (array) ($filters ?? [])])
            </x-slot>
        </x-property.filter-toolbar>

        @include('property.agent.communications.partials.bulk_composer')
        </x-slot>
</x-property.workspace>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const showAlert = (message, title = 'Notice', icon = 'warning') =>
        window.swalAlert(String(message || ''), { title, icon, confirmButtonText: 'OK' });

    const buttons = document.querySelectorAll('.pm-load-recipients');
    const recipientsEl = document.getElementById('pm-recipients');
    const campaignForm = recipientsEl?.closest('form');
    const campaignPreview = document.getElementById('pm-campaign-preview');
    const tenantRecipientsEl = document.getElementById('pm-tenant-recipients');
    const recipientContextEl = document.getElementById('pm-recipient-context');
    const channelEl = document.getElementById('pm-bulk-channel');
    const subjectWrap = document.getElementById('pm-email-subject-wrap');
    const scheduleHint = document.getElementById('pm-schedule-hint');
    const scheduleInput = document.getElementById('pm-schedule-at');
    const hint = document.getElementById('pm-load-hint');
    const tenantAdvanced = document.getElementById('pm-tenant-advanced');
    const tenantScopeEl = document.getElementById('pm-tenant-scope');
    const tenantPropertyEl = document.getElementById('pm-tenant-property');
    const tenantModeEl = document.getElementById('pm-tenant-mode');
    const tenantPickWrap = document.getElementById('pm-tenant-pick-wrap');
    const tenantPickEl = document.getElementById('pm-tenant-pick');
    const applyTenantsBtn = document.getElementById('pm-apply-tenants');
    const groupAdvanced = document.getElementById('pm-group-advanced');
    const groupTitle = document.getElementById('pm-group-title');
    const groupPickEl = document.getElementById('pm-group-pick');
    const groupSelectAllBtn = document.getElementById('pm-group-select-all');
    const applyGroupBtn = document.getElementById('pm-apply-group');
    let tenantItems = [];
    let groupItems = [];
    let groupType = '';
    let tenantRecipients = {};
    let recipientContext = {};
    try {
        const savedRecipients = JSON.parse(tenantRecipientsEl?.value || '{}') || {};
        tenantRecipients = Object.fromEntries(Object.entries(savedRecipients).map(([address, ids]) => [address, (Array.isArray(ids) ? ids : [ids]).map(Number).filter(Number.isFinite)]));
    } catch (_) { tenantRecipients = {}; }
    try { recipientContext = JSON.parse(recipientContextEl?.value || '{}') || {}; } catch (_) { recipientContext = {}; }

    function normalizeList(arr) {
        const seen = new Set();
        const out = [];
        arr.forEach(v => {
            const val = String(v || '').trim();
            if (!val || seen.has(val)) return;
            seen.add(val);
            out.push(val);
        });
        return out;
    }
    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
    }
    function appendRecipients(list) {
        if (!recipientsEl) return;
        const existing = recipientsEl.value ? recipientsEl.value.split(/[\n,;]+/).map(x => x.trim()).filter(Boolean) : [];
        const merged = normalizeList(existing.concat(list));
        recipientsEl.value = merged.join('\n');
        updateCampaignPreview();
    }
    function syncTenantRecipients() {
        if (tenantRecipientsEl) tenantRecipientsEl.value = JSON.stringify(tenantRecipients);
    }
    function syncRecipientContext() {
        if (recipientContextEl) recipientContextEl.value = JSON.stringify(recipientContext);
    }
    function rememberRecipientItems(items) {
        (Array.isArray(items) ? items : []).forEach(item => {
            const address = String(item.address || '').trim();
            const id = Number(item.id);
            const type = String(item.type || '');
            if (!address || !Number.isInteger(id) || id < 1 || !type) return;
            recipientContext[address] ||= { type, ids: [] };
            if (recipientContext[address].type === 'ambiguous') return;
            if (recipientContext[address].type !== type) {
                recipientContext[address] = { type: 'ambiguous', ids: [] };
                syncRecipientContext();
                return;
            }
            if (!recipientContext[address].ids.includes(id)) recipientContext[address].ids.push(id);
        });
        syncRecipientContext();
    }
    function updateTenantUi() {
        const propertyMode = tenantScopeEl && tenantScopeEl.value === 'property';
        if (tenantPropertyEl) {
            tenantPropertyEl.disabled = !propertyMode;
            if (!propertyMode) tenantPropertyEl.value = '';
        }
        const selectedMode = tenantModeEl && tenantModeEl.value === 'selected';
        tenantPickWrap && tenantPickWrap.classList.toggle('hidden', !selectedMode);
    }
    function renderTenantOptions() {
        if (!tenantPickEl) return;
        const propertyId = String(tenantPropertyEl?.value || '');
        const opts = tenantItems.filter(item => {
            if (!propertyId) return true;
            return (item.property_ids || []).map(String).includes(propertyId);
        });
        tenantPickEl.innerHTML = opts.map(item => {
            const text = `${escapeHtml(item.name)} (${escapeHtml(item.recipient)})`;
            return `<option value="${Number(item.id)}" data-recipient="${escapeHtml(item.recipient)}">${text}</option>`;
        }).join('');
    }
    async function loadTenantItems() {
        try {
            hint && (hint.classList.remove('hidden'), hint.textContent = 'Loading tenants…');
            const channel = channelEl ? channelEl.value : 'sms';
            const propertyId = String(tenantPropertyEl?.value || '');
            let url = "{{ route('property.communications.recipients') }}?type=tenants&detailed=1&channel=" + encodeURIComponent(channel);
            if (propertyId) {
                url += "&property_id=" + encodeURIComponent(propertyId);
            }
            const res = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const json = await res.json().catch(() => ({}));
            if (!res.ok) {
                throw new Error(json.error || json.message || `Server returned HTTP ${res.status}`);
            }
            if (!json.ok) {
                await showAlert(json.error || 'Failed to load tenant recipients.', 'Unable to load recipients', 'error');
                return;
            }
            tenantItems = Array.isArray(json.tenant_items) ? json.tenant_items : [];
            rememberRecipientItems(json.recipient_items);
            renderTenantOptions();
        } catch (e) {
            console.error(e);
            await showAlert(e?.message || 'Failed to load tenant recipients.', 'Unable to load recipients', 'error');
        } finally {
            hint && (hint.textContent = 'Done', setTimeout(() => hint.classList.add('hidden'), 800));
        }
    }
    function updateBulkChannelUi() {
        const isEmail = channelEl && channelEl.value === 'email';
        const isWhatsApp = channelEl && channelEl.value === 'whatsapp';
        if (subjectWrap) {
            subjectWrap.classList.toggle('hidden', !isEmail);
        }
        if (scheduleHint) {
            scheduleHint.textContent = isWhatsApp
                ? 'WhatsApp is immediate only and requires an active 24-hour reply window.'
                : 'Scheduled ' + (isEmail ? 'email' : 'SMS') + ' campaigns are released by the platform scheduler.';
        }
        if (scheduleInput) {
            scheduleInput.disabled = isWhatsApp;
            if (isWhatsApp) scheduleInput.value = '';
        }
        if (recipientsEl) {
            recipientsEl.placeholder = isEmail
                ? 'name@example.com, other@example.com'
                : '254712345678, 254723456789';
        }
        updateCampaignPreview();
    }
    function updateCampaignPreview() {
        if (!recipientsEl || !campaignPreview) return;
        const addresses = normalizeList(recipientsEl.value.split(/[\n,;]+/));
        const channel = channelEl?.value || 'sms';
        const estimatedCost = channel === 'sms' ? addresses.length * Number(@js($costPerSms ?? 0)) : 0;
        campaignPreview.textContent = addresses.length
            ? `${addresses.length} unique recipient(s) · ${channel === 'sms' ? 'estimated SMS provider cost KSh ' + estimatedCost.toFixed(2) : (channel === 'whatsapp' ? 'WhatsApp provider cost depends on your Meta account' : 'email delivery cost depends on your mail provider')}. Preferences and opt-outs are checked before dispatch.`
            : 'Campaign estimate will appear when recipients are added.';
    }
    async function loadPhones(type) {
        if (!recipientsEl) return;
        if (type === 'tenants') {
            groupAdvanced?.classList.add('hidden');
            tenantAdvanced && tenantAdvanced.classList.remove('hidden');
            await loadTenantItems();
            return;
        }
        try {
            hint && (hint.classList.remove('hidden'), hint.textContent = 'Loading…');
            const channel = channelEl ? channelEl.value : 'sms';
            const url = "{{ route('property.communications.recipients') }}?type=" + encodeURIComponent(type) + "&channel=" + encodeURIComponent(channel);
            const res = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const json = await res.json().catch(() => ({}));
            if (!res.ok) {
                throw new Error(json.error || json.message || `Server returned HTTP ${res.status}`);
            }
            if (!json.ok) {
                await showAlert(json.error || 'Failed to load recipients.', 'Unable to load recipients', 'error');
                return;
            }
            const items = Array.isArray(json.recipient_items) ? json.recipient_items : [];
            const list = Array.isArray(json.recipients) ? json.recipients : (Array.isArray(json.phones) ? json.phones : []);
            if (list.length === 0) {
                await showAlert('No recipients found for ' + type + ' (' + channel + ').', 'No recipients found', 'info');
                return;
            }
            groupItems = items;
            groupType = type;
            if (groupTitle) groupTitle.textContent = 'Select ' + type + ' (' + items.length + ' available)';
            if (groupPickEl) groupPickEl.innerHTML = items.map((item, index) => {
                const name = escapeHtml(item.name || item.address || 'Contact');
                const address = escapeHtml(item.address || '');
                return `<option value="${index}">${name} (${address})</option>`;
            }).join('');
            groupAdvanced?.classList.remove('hidden');
            tenantAdvanced?.classList.add('hidden');
        } catch (e) {
            console.error(e);
            await showAlert(e?.message || 'Failed to load recipients. Check your connection.', 'Unable to load recipients', 'error');
        } finally {
            hint && (hint.textContent = 'Done', setTimeout(() => hint.classList.add('hidden'), 800));
        }
    }
    buttons.forEach(btn => {
        btn.addEventListener('click', () => loadPhones(btn.getAttribute('data-segment')));
    });
    tenantScopeEl && tenantScopeEl.addEventListener('change', async () => {
        updateTenantUi();
        await loadTenantItems();
    });
    tenantPropertyEl && tenantPropertyEl.addEventListener('change', async () => {
        await loadTenantItems();
    });
    tenantModeEl && tenantModeEl.addEventListener('change', updateTenantUi);
    groupSelectAllBtn && groupSelectAllBtn.addEventListener('click', () => {
        const options = [...(groupPickEl?.options || [])];
        const selectAll = options.some(option => !option.selected);
        options.forEach(option => { option.selected = selectAll; });
        groupSelectAllBtn.textContent = selectAll ? 'Clear selection' : 'Select all';
    });
    applyGroupBtn && applyGroupBtn.addEventListener('click', async () => {
        const selected = [...(groupPickEl?.selectedOptions || [])]
            .map(option => groupItems[Number(option.value)])
            .filter(Boolean);
        if (!selected.length) {
            await showAlert('Select at least one contact.', 'No selection', 'info');
            return;
        }
        appendRecipients(selected.map(item => item.address));
        rememberRecipientItems(selected.map(item => ({ ...item, type: item.type || groupType })));
    });
    applyTenantsBtn && applyTenantsBtn.addEventListener('click', async () => {
        const mode = tenantModeEl ? tenantModeEl.value : 'all';
        let list = [];
        if (mode === 'selected') {
            const selected = [...(tenantPickEl?.selectedOptions || [])];
            list = selected.map(opt => opt.getAttribute('data-recipient') || '').filter(Boolean);
            selected.forEach(opt => {
                const address = opt.getAttribute('data-recipient') || '';
                if (address) {
                    tenantRecipients[address] ||= [];
                    if (!tenantRecipients[address].includes(Number(opt.value))) tenantRecipients[address].push(Number(opt.value));
                }
            });
        } else {
            const selected = [...(tenantPickEl?.options || [])];
            list = selected.map(opt => opt.getAttribute('data-recipient') || '').filter(Boolean);
            selected.forEach(opt => {
                const address = opt.getAttribute('data-recipient') || '';
                if (address) {
                    tenantRecipients[address] ||= [];
                    if (!tenantRecipients[address].includes(Number(opt.value))) tenantRecipients[address].push(Number(opt.value));
                }
            });
        }
        if (list.length === 0) {
            await showAlert('No tenant recipients selected.', 'No selection', 'info');
            return;
        }
        appendRecipients(list);
        syncTenantRecipients();
    });
    channelEl && channelEl.addEventListener('change', updateBulkChannelUi);
    recipientsEl && recipientsEl.addEventListener('input', () => {
        if (campaignForm) delete campaignForm.dataset.confirmed;
        updateCampaignPreview();
    });
    campaignForm && campaignForm.addEventListener('change', () => { delete campaignForm.dataset.confirmed; });
    campaignForm && campaignForm.addEventListener('submit', event => {
        if (campaignForm.dataset.confirmed === '1') return;
        const addresses = normalizeList((recipientsEl?.value || '').split(/[\n,;]+/));
        const channel = channelEl?.value || 'sms';
        const cost = channel === 'sms' ? (addresses.length * Number(@js($costPerSms ?? 0))).toFixed(2) : null;
        const summary = `Review campaign: ${addresses.length} recipient(s) via ${channel.toUpperCase()}${cost === null ? '' : ', estimated SMS cost KSh ' + cost}.\n\nContinue to send or schedule?`;
        if (!window.confirm(summary)) {
            event.preventDefault();
            return;
        }
        campaignForm.dataset.confirmed = '1';
    });
    channelEl && channelEl.addEventListener('change', async () => {
        if (tenantAdvanced && !tenantAdvanced.classList.contains('hidden')) {
            await loadTenantItems();
        }
    });
    updateBulkChannelUi();
    updateCampaignPreview();
    updateTenantUi();
});
</script>
