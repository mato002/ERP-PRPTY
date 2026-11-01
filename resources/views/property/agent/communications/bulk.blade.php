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
                        <option value="whatsapp" @selected(($filters['channel'] ?? '') === 'whatsapp')>WHATSAPP</option>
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

        @php
            $showBulkFormByDefault = $errors->hasAny(['channel','category','segment_label','recipients','subject','message','schedule_at']);
        @endphp
        <div x-data="{ showBulkForm: @js($showBulkFormByDefault) }">
        @if ($canManageCommunications ?? false)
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
                    <option value="whatsapp" @selected(old('channel') === 'whatsapp')>WhatsApp (active replies only)</option>
                </select>
            </div>
            <x-communications.send-template-picker />
            <div class="rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-gray-900/40 p-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs text-slate-600 dark:text-slate-400 mr-1">Load recipients:</span>
                    <button type="button" data-segment="tenants" class="pm-load-recipients rounded border border-slate-300 dark:border-slate-600 px-2 py-1 text-xs text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800">Tenants</button>
                    <button type="button" data-segment="landlords" class="pm-load-recipients rounded border border-slate-300 dark:border-slate-600 px-2 py-1 text-xs text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800">Landlords</button>
                    <button type="button" data-segment="staff" class="pm-load-recipients rounded border border-slate-300 dark:border-slate-600 px-2 py-1 text-xs text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800">Staff</button>
                    <button type="button" data-segment="prospects" class="pm-load-recipients rounded border border-slate-300 dark:border-slate-600 px-2 py-1 text-xs text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800">Prospects</button>
                    <button type="button" data-segment="vendors" class="pm-load-recipients rounded border border-slate-300 dark:border-slate-600 px-2 py-1 text-xs text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800">Vendors</button>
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
                <div id="pm-group-advanced" class="mt-3 hidden rounded border border-slate-200 dark:border-slate-700 bg-white dark:bg-gray-900 p-3 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2"><p id="pm-group-title" class="text-[11px] text-slate-500 dark:text-slate-400">Select contacts</p><button type="button" id="pm-group-select-all" class="text-xs font-medium text-emerald-700">Select all</button></div>
                    <select id="pm-group-pick" multiple class="w-full min-h-[120px] rounded border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-xs px-2 py-1.5"></select>
                    <button type="button" id="pm-apply-group" class="rounded border border-emerald-300 px-2 py-1 text-xs text-emerald-700 hover:bg-emerald-50">Add selected contacts</button>
                </div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-2">This app loads recipients for the selected group and appends them below based on channel. Review before sending.</p>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Segment label</label>
                <input type="text" name="segment_label" value="{{ old('segment_label') }}" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="e.g. All tenants — Block A" />
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Message purpose</label>
                <select name="category" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">
                    <option value="general_notice" @selected(old('category', 'general_notice') === 'general_notice')>Service / property notice</option>
                    <option value="promotional" @selected(old('category') === 'promotional')>Promotion (requires tenant opt-in)</option>
                </select>
                @error('category')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Recipients</label>
                <textarea id="pm-recipients" name="recipients" rows="4" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="254712345678, 254723456789">{{ old('recipients') }}</textarea>
                <input id="pm-tenant-recipients" type="hidden" name="tenant_recipients" value="{{ old('tenant_recipients') }}" />
                <input id="pm-recipient-context" type="hidden" name="recipient_context" value="{{ old('recipient_context', '{}') }}" />
                <p id="pm-campaign-preview" class="mt-1 text-[11px] text-slate-500" aria-live="polite">Campaign estimate will appear when recipients are added.</p>
                @error('recipients')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div id="pm-email-subject-wrap" class="@if(old('channel', 'sms') !== 'email') hidden @endif">
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Email subject</label>
                <input type="text" name="subject" x-model="subjectText" value="{{ old('subject') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" placeholder="Optional subject for bulk email" />
                @error('subject')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Message body</label>
                <textarea name="message" x-model="bodyText" rows="4" required class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2">{{ old('message') }}</textarea>
                @error('message')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                <p x-show="channel === 'whatsapp'" class="mt-1 text-xs text-amber-700">WhatsApp campaigns are immediate and limited to selected contacts who messaged within the last 24 hours. Promotional sends also require tenant opt-in. Approved template sends outside this window are not enabled.</p>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 dark:text-slate-400">Schedule at (optional)</label>
                <input id="pm-schedule-at" type="datetime-local" name="schedule_at" value="{{ old('schedule_at') }}" class="mt-1 w-full rounded-lg border border-slate-200 dark:border-slate-600 bg-white dark:bg-gray-900 text-sm px-3 py-2" />
                <p id="pm-schedule-hint" class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Scheduled SMS and email are released by the platform scheduler.</p>
                @error('schedule_at')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Send / schedule</button>
        </form>
        </x-property.modal>
        @else
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
            You can view bulk message history, but sending requires the <strong>Manage communications</strong> permission. Ask your workspace administrator to grant it.
        </div>
        @endif
        </div>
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
