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
        <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 shadow-sm">
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('property.communications.bulk', absolute: false) }}" class="rounded-lg border border-slate-300 dark:border-slate-600 px-3 py-1.5 text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50">All bulk logs</a>
                <a href="{{ route('property.communications.bulk', array_merge((array) ($filters ?? []), ['channel' => 'sms']), absolute: false) }}" class="rounded-lg border border-emerald-300 px-3 py-1.5 text-xs font-medium text-emerald-700 hover:bg-emerald-50">SMS logs</a>
                <a href="{{ route('property.communications.bulk', array_merge((array) ($filters ?? []), ['channel' => 'email']), absolute: false) }}" class="rounded-lg border border-indigo-300 px-3 py-1.5 text-xs font-medium text-indigo-700 hover:bg-indigo-50">Email logs</a>
                <a href="{{ route('property.communications.bulk', array_merge((array) ($filters ?? []), ['channel' => 'whatsapp']), absolute: false) }}" class="rounded-lg border border-green-300 px-3 py-1.5 text-xs font-medium text-green-700 hover:bg-green-50">WhatsApp logs</a>
                <a href="{{ route('property.communications.bulk', array_merge((array) ($filters ?? []), ['status' => 'queued']), absolute: false) }}" class="rounded-lg border border-amber-300 px-3 py-1.5 text-xs font-medium text-amber-700 hover:bg-amber-50">Queued</a>
                <a href="{{ route('property.communications.bulk', array_merge((array) ($filters ?? []), ['status' => 'sent']), absolute: false) }}" class="rounded-lg border border-emerald-300 px-3 py-1.5 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Sent</a>
                @include('property.agent.partials.table_export_dropdown', ['route' => 'property.communications.bulk.export', 'query' => (array) ($filters ?? [])])
            </div>
        </div>

        <form method="get" action="{{ route('property.communications.bulk') }}" class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 p-4 shadow-sm space-y-3">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
                <div class="lg:col-span-2">
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Search</label>
                    <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Segment, notes..." class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Channel</label>
                    <select name="channel" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                        <option value="">All</option>
                        <option value="sms" @selected(($filters['channel'] ?? '') === 'sms')>SMS</option>
                        <option value="email" @selected(($filters['channel'] ?? '') === 'email')>EMAIL</option>
                        <option value="whatsapp" @selected(($filters['channel'] ?? '') === 'whatsapp')>WhatsApp</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Status</label>
                    <select name="status" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                        <option value="">All</option>
                        @foreach (['sent', 'queued', 'failed'] as $st)
                            <option value="{{ $st }}" @selected(($filters['status'] ?? '') === $st)>{{ strtoupper($st) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">From</label>
                    <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">To</label>
                    <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Apply filters</button>
                <a href="{{ route('property.communications.bulk', absolute: false) }}" class="rounded-xl border border-slate-300 dark:border-slate-600 px-4 py-2 text-sm font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50">Reset</a>
            </div>
        </form>

        @if(($campaigns ?? collect())->isNotEmpty())
            <section class="overflow-hidden rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-800/80 shadow-sm" aria-labelledby="campaign-report-title">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 dark:border-slate-700 px-4 py-3">
                    <div>
                        <h2 id="campaign-report-title" class="font-semibold text-slate-900 dark:text-slate-100">Campaign delivery report</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Recipient delivery, replies, and recorded provider cost for the latest campaigns.</p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600 dark:bg-slate-700 dark:text-slate-200">{{ $campaigns->count() }} latest</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[980px] text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500 dark:bg-slate-900/50 dark:text-slate-400"><tr><th class="px-3 py-2.5">Campaign</th><th class="px-3 py-2.5">Channel</th><th class="px-3 py-2.5">Sent</th><th class="px-3 py-2.5">Delivered</th><th class="px-3 py-2.5">Pending</th><th class="px-3 py-2.5">Failed</th><th class="px-3 py-2.5">Replies</th><th class="px-3 py-2.5">Delivery rate</th><th class="px-3 py-2.5">Actual cost</th><th class="px-3 py-2.5">Created</th></tr></thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                            @foreach($campaigns as $campaign)
                                @php
                                    $metric = $campaignMetrics->get($campaign->id);
                                    $recipientTotal = (int) ($metric->recipients_count ?? $campaign->recipient_count ?? 0);
                                    $deliveredTotal = (int) ($metric->delivered_count ?? 0);
                                    $deliveryRate = $recipientTotal > 0 ? round(($deliveredTotal / $recipientTotal) * 100) : null;
                                @endphp
                                <tr>
                                    <td class="px-3 py-2.5"><div class="font-semibold text-slate-900 dark:text-slate-100">{{ $campaign->name }}</div><div class="text-xs text-slate-500">{{ $recipientTotal }} recipient{{ $recipientTotal === 1 ? '' : 's' }}</div></td>
                                    <td class="px-3 py-2.5 uppercase">{{ $campaign->channel }}</td>
                                    <td class="px-3 py-2.5">{{ (int) ($metric->sent_count ?? 0) }}</td>
                                    <td class="px-3 py-2.5">{{ $deliveredTotal }}</td>
                                    <td class="px-3 py-2.5">{{ (int) ($metric->pending_count ?? 0) }}</td>
                                    <td class="px-3 py-2.5">{{ (int) ($metric->failed_count ?? 0) }}</td>
                                    <td class="px-3 py-2.5">{{ (int) ($metric->replied_count ?? 0) }}</td>
                                    <td class="px-3 py-2.5">{{ $deliveryRate === null ? '—' : $deliveryRate.'%' }}</td>
                                    <td class="px-3 py-2.5">{{ $campaign->channel === 'sms' ? 'KES '.number_format((float) ($metric->actual_cost ?? 0), 2) : '—' }}</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">{{ $campaign->created_at?->format('d M Y, H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @php
            $showBulkFormByDefault = $errors->hasAny(['channel','segment_label','recipients','subject','message','schedule_at']);
        @endphp
        <div x-data="{ showBulkForm: @js($showBulkFormByDefault) }">
        <button type="button" @click="showBulkForm = true" class="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
            <i class="fa-solid fa-bullhorn" aria-hidden="true"></i>
            <span>Send bulk message</span>
        </button>
        <x-property.modal show="showBulkForm" close="showBulkForm = false" name="bulk-message" title="Send bulk communication" max-width="2xl" :close-on-escape="true">
        <form method="post" action="{{ route('property.communications.bulk.store') }}" class="space-y-3" x-data="{
            channel: @js(old('channel', 'sms')),
            bodyText: @js(old('message', '')),
            subjectText: @js(old('subject', '')),
            templateId: @js(old('message_template_id', '')),
            templates: @js($composeTemplates ?? []),
            templatesForChannel() {
                return this.templates.filter(t => t.channel === this.channel);
            },
            applyTemplate() {
                const t = this.templates.find(x => String(x.id) === String(this.templateId));
                if (!t) return;
                this.bodyText = t.body || '';
                if (t.subject) this.subjectText = t.subject;
            }
        }">
            @csrf
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Channel</label>
                <select id="pm-bulk-channel" name="channel" x-model="channel" @change="templateId = ''" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    <option value="sms" @selected(old('channel', 'sms') === 'sms')>SMS</option>
                    <option value="email" @selected(old('channel') === 'email')>Email</option>
                    <option value="whatsapp" @selected(old('channel') === 'whatsapp')>WhatsApp (open 24-hour reply window)</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Message purpose</label>
                <select name="category" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    <option value="general_notice" @selected(old('category', 'general_notice') === 'general_notice')>Service / general notice</option>
                    <option value="promotional" @selected(old('category') === 'promotional')>Promotional message</option>
                </select>
                <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Promotional sends are restricted to selected tenants with recorded marketing permission.</p>
            </div>
            <x-communications.send-template-picker />
            <div class="rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-gray-900/40 p-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs text-slate-600 dark:text-slate-400 mr-1">Load recipients:</span>
                    <button type="button" data-segment="tenants" class="pm-load-recipients rounded border border-slate-300 dark:border-slate-600 px-2 py-1 text-xs text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800">Tenants</button>
                    <button type="button" data-segment="landlords" class="pm-load-recipients rounded border border-slate-300 dark:border-slate-600 px-2 py-1 text-xs text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800">Landlords</button>
                    <button type="button" data-segment="staff" class="pm-load-recipients rounded border border-slate-300 dark:border-slate-600 px-2 py-1 text-xs text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800">Staff</button>
                    <span id="pm-load-hint" class="text-[11px] text-slate-500 dark:text-slate-400 hidden">Loading…</span>
                </div>
                <div id="pm-tenant-advanced" class="mt-3 rounded border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-900 p-3 hidden space-y-2">
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Tenant targeting</p>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                        <div>
                            <label class="block text-[11px] text-slate-600 dark:text-slate-400">Scope</label>
                            <select id="pm-tenant-scope" class="mt-1 w-full rounded border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-xs px-2 py-1.5">
                                <option value="all">All tenants</option>
                                <option value="property">By property</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] text-slate-600 dark:text-slate-400">Property</label>
                            <select id="pm-tenant-property" class="mt-1 w-full rounded border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-xs px-2 py-1.5" disabled>
                                <option value="">All properties</option>
                                @foreach (($propertyOptions ?? collect()) as $p)
                                    <option value="{{ $p->id }}">{{ $p->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] text-slate-600 dark:text-slate-400">Tenant selection</label>
                            <select id="pm-tenant-mode" class="mt-1 w-full rounded border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-xs px-2 py-1.5">
                                <option value="all">All in scope</option>
                                <option value="selected">Select specific</option>
                            </select>
                        </div>
                    </div>
                    <div id="pm-tenant-pick-wrap" class="hidden">
                        <label class="block text-[11px] text-slate-600 dark:text-slate-400">Pick tenants</label>
                        <select id="pm-tenant-pick" multiple class="mt-1 w-full min-h-[120px] rounded border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-xs px-2 py-1.5"></select>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Hold Ctrl/Cmd to select multiple.</p>
                    </div>
                    <button type="button" id="pm-apply-tenants" class="rounded border border-emerald-300 px-2 py-1 text-xs text-emerald-700 hover:bg-emerald-50">Apply tenant recipients</button>
                </div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-2">This app loads recipients for the selected group and appends them below based on channel. Review before sending.</p>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Segment label</label>
                <input type="text" name="segment_label" value="{{ old('segment_label') }}" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="e.g. All tenants — Block A" />
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Recipients</label>
                <textarea id="pm-recipients" name="recipients" rows="4" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="254712345678, 254723456789">{{ old('recipients') }}</textarea>
                <input type="hidden" name="recipient_context" id="pm-recipient-context" value="{{ old('recipient_context', '{}') }}">
                @error('recipients')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div id="pm-email-subject-wrap" @class(['hidden' => old('channel', 'sms') !== 'email'])>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Email subject</label>
                <input type="text" name="subject" x-model="subjectText" value="{{ old('subject') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Optional subject for bulk email" />
                @error('subject')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Message body</label>
                <textarea name="message" x-model="bodyText" rows="4" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">{{ old('message') }}</textarea>
                @error('message')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Schedule at (optional)</label>
                <input type="datetime-local" name="schedule_at" value="{{ old('schedule_at') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                <p id="pm-schedule-hint" class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">SMS and email can be scheduled. WhatsApp is immediate only.</p>
                @error('schedule_at')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Send / schedule</button>
        </form>
        </x-property.modal>
        </div>
    </x-slot>
</x-property.workspace>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const showAlert = (message, title = 'Notice', icon = 'warning') =>
        window.swalAlert(String(message || ''), { title, icon, confirmButtonText: 'OK' });

    const buttons = document.querySelectorAll('.pm-load-recipients');
    const recipientsEl = document.getElementById('pm-recipients');
    const recipientContextEl = document.getElementById('pm-recipient-context');
    const channelEl = document.getElementById('pm-bulk-channel');
    const subjectWrap = document.getElementById('pm-email-subject-wrap');
    const scheduleHint = document.getElementById('pm-schedule-hint');
    const hint = document.getElementById('pm-load-hint');
    const tenantAdvanced = document.getElementById('pm-tenant-advanced');
    const tenantScopeEl = document.getElementById('pm-tenant-scope');
    const tenantPropertyEl = document.getElementById('pm-tenant-property');
    const tenantModeEl = document.getElementById('pm-tenant-mode');
    const tenantPickWrap = document.getElementById('pm-tenant-pick-wrap');
    const tenantPickEl = document.getElementById('pm-tenant-pick');
    const applyTenantsBtn = document.getElementById('pm-apply-tenants');
    let tenantItems = [];
    const selectedContactContext = new Map();
    try {
        const previousContext = JSON.parse(recipientContextEl?.value || '{}');
        Object.entries(previousContext).forEach(([address, context]) => {
            if (context?.type === 'ambiguous') {
                selectedContactContext.set(address, { type: 'ambiguous', ids: [] });
            } else if (['tenant', 'landlord', 'staff', 'prospect', 'vendor'].includes(context?.type)) {
                const ids = [...new Set((Array.isArray(context.ids) ? context.ids : []).map(Number).filter(id => id > 0))];
                if (ids.length) selectedContactContext.set(address, { type: context.type, ids });
            }
        });
    } catch (error) {
        console.warn('Could not restore selected recipient context.');
    }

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
    function appendRecipients(list) {
        if (!recipientsEl) return;
        const existing = recipientsEl.value ? recipientsEl.value.split(/[\n,;]+/).map(x => x.trim()).filter(Boolean) : [];
        const merged = normalizeList(existing.concat(list));
        recipientsEl.value = merged.join('\n');
    }
    function rememberRecipientItems(items) {
        (Array.isArray(items) ? items : []).forEach(item => {
            const address = String(item?.address || item?.recipient || '').trim();
            const type = String(item?.type || '');
            const id = Number(item?.id || 0);
            if (!address || !['tenant', 'landlord', 'staff', 'prospect', 'vendor'].includes(type) || id < 1) return;
            const existing = selectedContactContext.get(address);
            if (!existing) {
                selectedContactContext.set(address, { type, ids: [id] });
            } else if (existing.type !== type) {
                selectedContactContext.set(address, { type: 'ambiguous', ids: [] });
            } else if (!existing.ids.includes(id)) {
                existing.ids.push(id);
            }
        });
    }
    function syncRecipientContext() {
        if (!recipientContextEl || !recipientsEl) return;
        const entered = new Set(recipientsEl.value.split(/[\n,;]+/).map(value => value.trim()).filter(Boolean));
        const context = {};
        selectedContactContext.forEach((value, address) => {
            if (entered.has(address)) context[address] = value;
        });
        recipientContextEl.value = JSON.stringify(context);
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
        tenantPickEl.replaceChildren();
        opts.forEach(item => {
            const option = document.createElement('option');
            option.value = String(item.id);
            option.dataset.recipient = String(item.recipient || '');
            option.textContent = `${item.name || 'Tenant'} (${item.recipient || ''})`;
            tenantPickEl.append(option);
        });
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
            renderTenantOptions();
        } catch (e) {
            console.error(e);
            await showAlert(e?.message || 'Failed to load tenant recipients.', 'Unable to load recipients', 'error');
        } finally {
            hint && (hint.textContent = 'Done', setTimeout(() => hint.classList.add('hidden'), 800));
        }
    }
    function updateBulkChannelUi() {
        const channel = channelEl?.value || 'sms';
        const isEmail = channel === 'email';
        const isWhatsApp = channel === 'whatsapp';
        if (subjectWrap) {
            subjectWrap.classList.toggle('hidden', !isEmail);
        }
        if (scheduleHint) {
            scheduleHint.textContent = isWhatsApp
                ? 'WhatsApp sends immediately and only to selected contacts with an open 24-hour reply window.'
                : 'SMS and email campaigns can be scheduled.';
        }
        const scheduleInput = document.querySelector('input[name="schedule_at"]');
        if (scheduleInput) {
            scheduleInput.disabled = isWhatsApp;
            if (isWhatsApp) scheduleInput.value = '';
        }
        if (recipientsEl) {
            recipientsEl.placeholder = isEmail
                ? 'name@example.com, other@example.com'
                : '254712345678, 254723456789';
        }
    }
    async function loadPhones(type) {
        if (!recipientsEl) return;
        if (type === 'tenants') {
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
            const list = Array.isArray(json.recipients) ? json.recipients : (Array.isArray(json.phones) ? json.phones : []);
            if (list.length === 0) {
                await showAlert('No recipients found for ' + type + ' (' + channel + ').', 'No recipients found', 'info');
                return;
            }
            rememberRecipientItems(json.recipient_items);
            appendRecipients(list);
            syncRecipientContext();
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
    applyTenantsBtn && applyTenantsBtn.addEventListener('click', async () => {
        const mode = tenantModeEl ? tenantModeEl.value : 'all';
        let list = [];
        if (mode === 'selected') {
            list = [...(tenantPickEl?.selectedOptions || [])].map(opt => opt.getAttribute('data-recipient') || '').filter(Boolean);
        } else {
            list = [...(tenantPickEl?.options || [])].map(opt => opt.getAttribute('data-recipient') || '').filter(Boolean);
        }
        if (list.length === 0) {
            await showAlert('No tenant recipients selected.', 'No selection', 'info');
            return;
        }
        const selectedOptions = mode === 'selected' ? [...(tenantPickEl?.selectedOptions || [])] : [...(tenantPickEl?.options || [])];
        rememberRecipientItems(selectedOptions.map(option => ({ address: option.dataset.recipient, type: 'tenant', id: option.value })));
        appendRecipients(list);
        syncRecipientContext();
    });
    channelEl && channelEl.addEventListener('change', updateBulkChannelUi);
    recipientsEl && recipientsEl.addEventListener('input', syncRecipientContext);
    const composeForm = recipientsEl?.closest('form');
    composeForm && composeForm.addEventListener('submit', syncRecipientContext);
    channelEl && channelEl.addEventListener('change', async () => {
        if (tenantAdvanced && !tenantAdvanced.classList.contains('hidden')) {
            await loadTenantItems();
        }
    });
    updateBulkChannelUi();
    updateTenantUi();
});
</script>
