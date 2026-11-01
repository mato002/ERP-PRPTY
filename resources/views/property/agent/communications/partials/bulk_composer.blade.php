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
